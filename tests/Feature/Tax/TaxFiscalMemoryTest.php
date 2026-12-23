<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxInvoiceProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tax\CreateTaxFiscalMemory;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Credentials\TaxCredentialProviderUnavailable;
use App\Services\Tax\DisableTaxCredential;
use App\Services\Tax\RegisterTaxCredential;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TaxFiscalMemoryTest extends TestCase
{
    use RefreshDatabase;

    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Tax fiscal memory test'],
            ['name' => 'Tax fiscal memory test organization', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        config(['tax.self_tsp.identifier_hmac_key' => str_repeat('k', 32)]);

        return [$owner, $tenant, $workspace];
    }

    private function createProfile(User $owner, int $tenantId, int $workspaceId): int
    {
        return (int) DB::table('tax_invoice_profiles')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => null,
            'scope_key' => 'workspace',
            'seller_legal_name' => 'فروشگاه آزمایشی',
            'taxpayer_identifier' => Crypt::encryptString('TAX-IDENTIFIER-TEST'),
            'terminal_id' => Crypt::encryptString('TERMINAL-TEST'),
            'economic_code' => null,
            'credential_reference' => null,
            'environment' => 'sandbox',
            'provider_key' => 'unconfigured',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
            'updated_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createMemory(User $owner, Workspace $workspace, string $identifier = 'FM-TEST-IDENTIFIER-1234'): int
    {
        config(['tax.self_tsp.identifier_hmac_key' => str_repeat('k', 32)]);
        $profileId = $this->createProfile(
            $owner,
            (int) $workspace->tenant_id,
            (int) $workspace->getKey(),
        );

        return app(CreateTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            $profileId,
            'حافظه اصلی',
            $identifier,
        );
    }

    public function test_tax_invoice_profile_identifiers_are_encrypted_and_hidden_from_serialization(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, (int) $tenant->getKey(), (int) $workspace->getKey());

        $profile = TaxInvoiceProfile::query()->findOrFail($profileId);
        $stored = DB::table('tax_invoice_profiles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $profileId)
            ->first(['taxpayer_identifier', 'terminal_id', 'economic_code']);

        $this->assertSame('TAX-IDENTIFIER-TEST', $profile->taxpayer_identifier);
        $this->assertSame('TERMINAL-TEST', $profile->terminal_id);
        $this->assertNotSame('TAX-IDENTIFIER-TEST', $stored->taxpayer_identifier);
        $this->assertNotSame('TERMINAL-TEST', $stored->terminal_id);
        $this->assertArrayNotHasKey('taxpayer_identifier', $profile->toArray());
        $this->assertArrayNotHasKey('terminal_id', $profile->toArray());
        $this->assertArrayNotHasKey('economic_code', $profile->toArray());
        $this->assertArrayNotHasKey('credential_reference', $profile->toArray());
    }

    public function test_fiscal_memory_identifier_is_encrypted_and_hidden_from_serialization(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        config(['tax.self_tsp.identifier_hmac_key' => str_repeat('k', 32)]);
        $profileId = $this->createProfile($owner, (int) $tenant->getKey(), (int) $workspace->getKey());

        $memoryId = app(CreateTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            $profileId,
            'حافظه اصلی',
            'FM-TEST-IDENTIFIER-1234',
        );

        $memory = TaxFiscalMemory::query()->findOrFail($memoryId);
        $stored = (string) DB::table('tax_fiscal_memories')
            ->where('id', $memoryId)
            ->value('fiscal_memory_identifier');

        $this->assertSame('FM-TEST-IDENTIFIER-1234', $memory->fiscal_memory_identifier);
        $this->assertNotSame('FM-TEST-IDENTIFIER-1234', $stored);
        $this->assertStringNotContainsString('FM-TEST-IDENTIFIER-1234', $stored);
        $this->assertArrayNotHasKey('fiscal_memory_identifier', $memory->toArray());
        $this->assertArrayNotHasKey('identifier_fingerprint', $memory->toArray());
        $this->assertDatabaseHas('tax_fiscal_memory_events', [
            'tax_fiscal_memory_id' => $memoryId,
            'event_key' => 'created',
            'to_status' => 'draft',
        ]);
    }

    public function test_duplicate_fiscal_memory_identifier_is_rejected_within_the_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, (int) $tenant->getKey(), (int) $workspace->getKey());
        $service = app(CreateTaxFiscalMemory::class);

        $service->execute($workspace, $owner, $profileId, 'حافظه اول', 'FM-DUPLICATE-1234');

        try {
            $service->execute($workspace, $owner, $profileId, 'حافظه دوم', 'FM-DUPLICATE-1234');
            $this->fail('A duplicate fiscal-memory identifier must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('fiscal_memory_identifier', $exception->errors());
        }

        $this->assertDatabaseCount('tax_fiscal_memories', 1);
    }

    public function test_fiscal_memory_registration_fails_closed_without_a_dedicated_hmac_key(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, (int) $tenant->getKey(), (int) $workspace->getKey());
        config(['tax.self_tsp.identifier_hmac_key' => null]);

        $this->expectException(ValidationException::class);

        app(CreateTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            $profileId,
            'حافظه اصلی',
            'FM-TEST-IDENTIFIER-1234',
        );
    }

    public function test_foreign_workspace_profile_cannot_be_used_for_fiscal_memory(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, (int) $tenant->getKey(), (int) $workspace->getKey());

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Other tax workspace'],
            ['name' => 'Other tax organization', 'business_type' => 'retail'],
        );

        $this->expectException(HttpException::class);

        app(CreateTaxFiscalMemory::class)->execute(
            $otherWorkspace,
            $owner,
            $profileId,
            'Foreign profile',
            'FM-FOREIGN-1234',
        );
    }

    public function test_tax_credential_reference_and_certificate_are_encrypted_and_hidden(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $memoryId = $this->createMemory($owner, $workspace);

        $keyReference = 'hsm-test://taxpayer/key-version-1';
        $certificatePem = "-----BEGIN CERTIFICATE-----\nTEST-CERTIFICATE-DATA\n-----END CERTIFICATE-----";
        $credential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'tax_fiscal_memory_id' => $memoryId,
            'version' => 1,
            'provider_key' => 'test-hsm',
            'key_reference' => $keyReference,
            'certificate_pem' => $certificatePem,
            'certificate_fingerprint' => str_repeat('a', 64),
            'certificate_serial' => 'TEST-SERIAL',
            'certificate_valid_from' => now()->subDay(),
            'certificate_valid_until' => now()->addYear(),
            'status' => 'pending_review',
            'created_by' => $owner->getKey(),
        ]);

        $raw = DB::table('tax_credentials')
            ->where('id', $credential->getKey())
            ->first(['key_reference', 'certificate_pem']);
        $reloaded = TaxCredential::query()->findOrFail($credential->getKey());

        $this->assertNotSame($keyReference, $raw->key_reference);
        $this->assertNotSame($certificatePem, $raw->certificate_pem);
        $this->assertSame($keyReference, $reloaded->key_reference);
        $this->assertSame($certificatePem, $reloaded->certificate_pem);
        $this->assertArrayNotHasKey('key_reference', $reloaded->toArray());
        $this->assertArrayNotHasKey('certificate_pem', $reloaded->toArray());
    }

    public function test_tax_credential_key_material_is_immutable_after_registration(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $memoryId = $this->createMemory($owner, $workspace);

        $credential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'tax_fiscal_memory_id' => $memoryId,
            'version' => 1,
            'provider_key' => 'test-hsm',
            'key_reference' => 'hsm-test://taxpayer/immutable-key',
            'certificate_pem' => 'public-certificate-immutable',
            'certificate_fingerprint' => str_repeat('f', 64),
            'certificate_serial' => 'IMMUTABLE-SERIAL',
            'certificate_valid_from' => now()->subDay(),
            'certificate_valid_until' => now()->addYear(),
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        try {
            DB::table('tax_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $credential->getKey())
                ->update(['certificate_pem' => 'replaced-public-certificate']);
            $this->fail('A registered credential certificate must be immutable.');
        } catch (QueryException) {
            $this->assertSame(
                'public-certificate-immutable',
                TaxCredential::query()->findOrFail($credential->getKey())->certificate_pem,
            );
        }

        $this->expectException(QueryException::class);

        DB::table('tax_credentials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $credential->getKey())
            ->update(['key_reference' => 'hsm-test://attacker/replaced-key']);
    }

    public function test_tax_fiscal_memory_identity_and_profile_binding_are_immutable(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $memoryId = $this->createMemory($owner, $workspace);

        $this->expectException(QueryException::class);

        DB::table('tax_fiscal_memories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $memoryId)
            ->update(['identifier_fingerprint' => str_repeat('g', 64)]);
    }

    public function test_default_tax_credential_provider_is_unavailable_and_cannot_sign(): void
    {
        $provider = app(TaxCredentialKeyProvider::class);

        $this->assertFalse($provider->isAvailable());
        $this->expectException(TaxCredentialProviderUnavailable::class);

        $provider->sign('hsm://key/1', 'unverified-algorithm', 'message');
    }

    public function test_private_key_pem_is_rejected_before_provider_or_database_access(): void
    {
        $this->expectException(ValidationException::class);

        app(RegisterTaxCredential::class)->execute(
            new Workspace,
            new User,
            1,
            'hsm://keys/test-key',
            "-----BEGIN PRIVATE KEY-----\nnot-a-private-key\n-----END PRIVATE KEY-----",
        );
    }

    public function test_credential_can_be_disabled_locally_and_records_a_non_destructive_event(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $memoryId = $this->createMemory($owner, $workspace);

        $credential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'tax_fiscal_memory_id' => $memoryId,
            'version' => 1,
            'provider_key' => 'test-hsm',
            'key_reference' => 'hsm-test://taxpayer/key-version-1',
            'certificate_pem' => 'public-certificate-fixture',
            'certificate_fingerprint' => str_repeat('b', 64),
            'certificate_serial' => 'TEST-DISABLE',
            'certificate_valid_from' => now()->subDay(),
            'certificate_valid_until' => now()->addYear(),
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        app(DisableTaxCredential::class)->execute(
            $workspace,
            $owner,
            $memoryId,
            (int) $credential->getKey(),
        );

        $this->assertDatabaseHas('tax_credentials', [
            'id' => $credential->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'disabled',
        ]);
        $this->assertDatabaseHas('tax_credential_events', [
            'tax_credential_id' => $credential->getKey(),
            'event_key' => 'disabled_local',
        ]);
        $this->assertDatabaseCount('tax_credentials', 1);
    }

    public function test_credential_from_another_workspace_cannot_be_disabled(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $memoryId = $this->createMemory($owner, $workspace);

        $credential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'tax_fiscal_memory_id' => $memoryId,
            'version' => 1,
            'provider_key' => 'test-hsm',
            'key_reference' => 'hsm-test://taxpayer/key-version-2',
            'certificate_pem' => 'public-certificate-fixture',
            'certificate_fingerprint' => str_repeat('c', 64),
            'certificate_serial' => 'TEST-FOREIGN',
            'certificate_valid_from' => now()->subDay(),
            'certificate_valid_until' => now()->addYear(),
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Other workspace for credential isolation'],
            ['name' => 'Other organization for credential isolation', 'business_type' => 'retail'],
        );

        $this->expectException(HttpException::class);

        app(DisableTaxCredential::class)->execute(
            $otherWorkspace,
            $owner,
            $memoryId,
            (int) $credential->getKey(),
        );
    }

    public function test_outbox_fiscal_assignment_rejects_a_credential_from_another_memory_and_is_immutable(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        config(['tax.self_tsp.identifier_hmac_key' => str_repeat('k', 32)]);

        $profileId = $this->createProfile(
            $owner,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        );

        $memoryService = app(CreateTaxFiscalMemory::class);
        $firstMemoryId = $memoryService->execute(
            $workspace,
            $owner,
            $profileId,
            'حافظه اول',
            'FM-ASSIGNMENT-FIRST-1234',
        );
        $secondMemoryId = $memoryService->execute(
            $workspace,
            $owner,
            $profileId,
            'حافظه دوم',
            'FM-ASSIGNMENT-SECOND-1234',
        );

        $firstCredential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'tax_fiscal_memory_id' => $firstMemoryId,
            'version' => 1,
            'provider_key' => 'test-hsm',
            'key_reference' => 'hsm-test://assignment/first',
            'certificate_pem' => 'public-certificate-first',
            'certificate_fingerprint' => str_repeat('d', 64),
            'certificate_serial' => 'ASSIGNMENT-FIRST',
            'certificate_valid_from' => now()->subDay(),
            'certificate_valid_until' => now()->addYear(),
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        $secondCredential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'tax_fiscal_memory_id' => $secondMemoryId,
            'version' => 1,
            'provider_key' => 'test-hsm',
            'key_reference' => 'hsm-test://assignment/second',
            'certificate_pem' => 'public-certificate-second',
            'certificate_fingerprint' => str_repeat('e', 64),
            'certificate_serial' => 'ASSIGNMENT-SECOND',
            'certificate_valid_from' => now()->subDay(),
            'certificate_valid_until' => now()->addYear(),
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        $now = now();
        $submissionId = (int) DB::table('tax_invoice_outbox')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'tax_profile_id' => $profileId,
            'source_type' => 'sale_order',
            'source_id' => 123,
            'invoice_uid' => 'a1111111-1111-4111-8111-111111111111',
            'idempotency_key' => 'assignment-test-key-0001',
            'payload_ciphertext' => 'encrypted-test-snapshot',
            'payload_hash' => hash('sha256', 'test-snapshot'),
            'status' => 'awaiting_provider',
            'provider_key' => 'unconfigured',
            'attempts' => 0,
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $assignmentId = DB::table('tax_invoice_outbox_fiscal_assignments')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'submission_id' => $submissionId,
            'tax_profile_id' => $profileId,
            'tax_fiscal_memory_id' => $firstMemoryId,
            'tax_credential_id' => $firstCredential->getKey(),
            'created_by' => $owner->getKey(),
            'created_at' => $now,
        ]);

        $this->assertDatabaseHas('tax_invoice_outbox_fiscal_assignments', [
            'id' => $assignmentId,
            'submission_id' => $submissionId,
            'tax_fiscal_memory_id' => $firstMemoryId,
            'tax_credential_id' => $firstCredential->getKey(),
        ]);

        $invalidSubmissionId = (int) DB::table('tax_invoice_outbox')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'tax_profile_id' => $profileId,
            'source_type' => 'sale_order',
            'source_id' => 124,
            'invoice_uid' => 'a2222222-2222-4222-8222-222222222222',
            'idempotency_key' => 'assignment-test-key-0002',
            'payload_ciphertext' => 'encrypted-test-snapshot-2',
            'payload_hash' => hash('sha256', 'test-snapshot-2'),
            'status' => 'awaiting_provider',
            'provider_key' => 'unconfigured',
            'attempts' => 0,
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            DB::table('tax_invoice_outbox_fiscal_assignments')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'submission_id' => $invalidSubmissionId,
                'tax_profile_id' => $profileId,
                'tax_fiscal_memory_id' => $firstMemoryId,
                'tax_credential_id' => $secondCredential->getKey(),
                'created_by' => $owner->getKey(),
                'created_at' => $now,
            ]);
            $this->fail('A credential belonging to another fiscal memory must be rejected.');
        } catch (QueryException) {
            $this->assertDatabaseCount('tax_invoice_outbox_fiscal_assignments', 1);
        }

        $this->expectException(QueryException::class);

        DB::table('tax_invoice_outbox_fiscal_assignments')
            ->where('id', $assignmentId)
            ->update(['tax_credential_id' => $secondCredential->getKey()]);
    }

    public function test_fiscal_memory_events_are_append_only(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $memoryId = $this->createMemory($owner, $workspace);

        $this->expectException(QueryException::class);

        DB::table('tax_fiscal_memory_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('tax_fiscal_memory_id', $memoryId)
            ->update(['summary' => 'tampered']);
    }

    public function test_disabled_main_account_cannot_create_a_tax_fiscal_memory(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, (int) $tenant->getKey(), (int) $workspace->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);

        app(CreateTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            $profileId,
            'نباید ایجاد شود',
            'FM-DISABLED-ACCOUNT-001',
        );
    }

    public function test_suspended_tenant_member_cannot_register_a_tax_credential_or_call_key_provider(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);
        // createMemory provisions its own unique Workspace-scope profile.
        $memoryId = $this->createMemory($owner, $workspace, 'FM-SUSPENDED-TENANT-001');

        app(\App\Services\Tenancy\ManageTenantMembers::class)->updateStatus($owner, $member, 'inactive');

        $provider = \Mockery::mock(TaxCredentialKeyProvider::class);
        $provider->shouldNotReceive('isAvailable');
        $provider->shouldNotReceive('assertKeyMatchesCertificate');
        $this->app->instance(TaxCredentialKeyProvider::class, $provider);

        $this->expectException(AuthorizationException::class);

        app(RegisterTaxCredential::class)->execute(
            $workspace,
            $member,
            $memoryId,
            'hsm-test://taxpayer/credential-001',
            "-----BEGIN CERTIFICATE-----\n".str_repeat('A', 64)."\n-----END CERTIFICATE-----",
        );
    }


}
