<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tax\RegisterTaxCredentialReference;
use App\Services\Tax\RegisterTaxFiscalMemory;
use App\Services\Tax\RegisterTaxpayerProfile;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TaxRegistrationServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_services_create_multiple_memories_and_never_accept_private_key_material(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $taxpayer = app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'شرکت آزمایشی',
            'TAXPAYER-SERVICE-001',
            'ECONOMIC-SERVICE-001',
        );

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه ثبت حافظه',
            'code' => 'TAX-SVC-01',
            'is_main' => true,
        ]);

        $firstMemory = app(RegisterTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
            (int) $branch->getKey(),
            'FISCAL-SERVICE-001',
            'صندوق یک',
        );

        $secondMemory = app(RegisterTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
            (int) $branch->getKey(),
            'FISCAL-SERVICE-002',
            'صندوق دو',
        );

        $this->assertNotSame($firstMemory->getKey(), $secondMemory->getKey());
        $this->assertCount(2, $taxpayer->fiscalMemories()->get());

        try {
            app(RegisterTaxpayerProfile::class)->execute(
                $workspace,
                $owner,
                'شرکت تکراری',
                'TAXPAYER-SERVICE-001',
            );
            $this->fail('A duplicate taxpayer identifier must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('taxpayer_identifier', $exception->errors());
        }

        try {
            app(RegisterTaxFiscalMemory::class)->execute(
                $workspace,
                $owner,
                (int) $taxpayer->getKey(),
                (int) $branch->getKey(),
                'FISCAL-SERVICE-001',
                'شناسه تکراری',
            );
            $this->fail('A duplicate fiscal-memory identifier must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('fiscal_memory_identifier', $exception->errors());
        }

        $credential = app(RegisterTaxCredentialReference::class)->execute(
            $workspace,
            $owner,
            (int) $firstMemory->getKey(),
            [
                'secret_provider' => 'test-vault',
                'secret_reference' => 'vault://tenant-test/tax/signing-key/version-1',
                'public_certificate_fingerprint' => str_repeat('b', 64),
                'certificate_serial' => 'SERIAL-TEST-001',
                'valid_from' => '2026-01-01 00:00:00',
                'valid_until' => '2027-01-01 00:00:00',
            ],
        );

        $storedReference = DB::table('tax_credentials')
            ->where('id', $credential->getKey())
            ->value('secret_reference');

        $this->assertNotSame('vault://tenant-test/tax/signing-key/version-1', $storedReference);
        $this->assertSame(
            'vault://tenant-test/tax/signing-key/version-1',
            $credential->fresh()->secret_reference,
        );
        $this->assertSame('draft', $credential->status);
        $this->assertArrayNotHasKey('secret_reference', $credential->toArray());

        try {
            app(RegisterTaxCredentialReference::class)->execute(
                $workspace,
                $owner,
                (int) $firstMemory->getKey(),
                [
                    'secret_provider' => 'test-vault',
                    'secret_reference' => "-----BEGIN PRIVATE KEY-----\nTEST-ONLY-NOT-A-KEY\n-----END PRIVATE KEY-----",
                ],
            );
            $this->fail('Private key material must not be accepted as a Secret Manager reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('secret_reference', $exception->errors());
        }
    }

    public function test_credential_reference_requires_a_sha256_certificate_fingerprint(): void
    {
        [$owner, , $workspace] = $this->business();

        $taxpayer = app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'مؤدی بدون اثر انگشت',
            'TAXPAYER-CREDENTIAL-FINGERPRINT-001',
        );
        $memory = app(RegisterTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
            null,
            'FISCAL-MEMORY-CREDENTIAL-FINGERPRINT-001',
        );

        try {
            app(RegisterTaxCredentialReference::class)->execute(
                $workspace,
                $owner,
                (int) $memory->getKey(),
                [
                    'secret_provider' => 'test-vault',
                    'secret_reference' => 'vault://taxpayer/credential/version-1',
                ],
            );
            $this->fail('A credential without a registered public-certificate fingerprint must not be stored.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('public_certificate_fingerprint', $exception->errors());
        }

        $this->assertDatabaseCount('tax_credentials', 0);
    }

    public function test_identifier_blind_indexes_write_every_configured_key_version_and_detect_duplicates(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $taxpayer = app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'مؤدی چندکلیدی',
            'TAXPAYER-ROTATION-001',
        );

        $indexes = DB::table('tax_identifier_blind_indexes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('subject_type', 'taxpayer')
            ->where('subject_id', $taxpayer->getKey())
            ->orderBy('key_version')
            ->pluck('key_version')
            ->all();

        $this->assertSame(['test-v1', 'test-v2'], $indexes);

        try {
            app(\App\Services\Tax\TaxIdentifierBlindIndex::class)->assertAvailable(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'taxpayer',
                'TAXPAYER-ROTATION-001',
                'taxpayer_identifier',
                'شناسه مؤدی تکراری است.',
            );
            $this->fail('The keyed blind index must reject a duplicate identifier.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('taxpayer_identifier', $exception->errors());
        }
    }

    public function test_registration_fails_closed_when_existing_records_lack_the_current_index_key_version(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $taxpayer = app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'مؤدی بدون ایندکس نسخه جدید',
            'TAXPAYER-MISSING-CURRENT-KEY-001',
        );

        DB::table('tax_identifier_blind_indexes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('subject_type', 'taxpayer')
            ->where('subject_id', $taxpayer->getKey())
            ->where('key_version', 'test-v2')
            ->delete();

        // An orphaned index row must not hide a missing index on a persisted record.
        DB::table('tax_identifier_blind_indexes')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'subject_type' => 'taxpayer',
            'subject_id' => $taxpayer->getKey() + 1000000,
            'key_version' => 'test-v2',
            'digest' => hash('sha256', 'orphaned-current-version-index'),
            'created_at' => now(),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Tax identifier indexes are missing the current key version; complete the index rebuild before registering more identifiers.');

        app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'مؤدی جدید',
            'TAXPAYER-NEW-WHILE-REINDEX-INCOMPLETE',
        );
    }

    public function test_registration_fails_closed_when_existing_fiscal_memory_lacks_the_current_index_key_version(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $taxpayer = app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'مؤدی حافظه بدون ایندکس',
            'TAXPAYER-MEMORY-REINDEX-001',
        );
        $memory = app(RegisterTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
            null,
            'FISCAL-MEMORY-MISSING-CURRENT-KEY-001',
        );

        DB::table('tax_identifier_blind_indexes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('subject_type', 'fiscal_memory')
            ->where('subject_id', $memory->getKey())
            ->where('key_version', 'test-v2')
            ->delete();

        DB::table('tax_identifier_blind_indexes')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'subject_type' => 'fiscal_memory',
            'subject_id' => $memory->getKey() + 1000000,
            'key_version' => 'test-v2',
            'digest' => hash('sha256', 'orphaned-memory-current-version-index'),
            'created_at' => now(),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Tax identifier indexes are missing the current key version; complete the index rebuild before registering more identifiers.');

        app(RegisterTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
            null,
            'FISCAL-MEMORY-NEW-WHILE-REINDEX-INCOMPLETE',
        );
    }

    public function test_identifier_registration_fails_closed_without_a_current_blind_index_key(): void
    {
        [$owner, , $workspace] = $this->business();
        config()->set('tax.identifier_index.keys', []);

        $this->expectException(\RuntimeException::class);

        app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'مؤدی بدون کلید',
            'TAXPAYER-NO-KEY-001',
        );
    }

    public function test_branch_manager_cannot_register_a_fiscal_memory_for_an_unassigned_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $firstBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز',
            'code' => 'TAX-AUTH-01',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه غیرمجاز',
            'code' => 'TAX-AUTH-02',
            'is_main' => false,
        ]);

        $taxpayer = app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'شرکت محدوده شعبه',
            'TAXPAYER-AUTH-001',
        );

        $manager = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $firstBranch->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        try {
            app(RegisterTaxFiscalMemory::class)->execute(
                $workspace,
                $manager,
                (int) $taxpayer->getKey(),
                (int) $otherBranch->getKey(),
                'FISCAL-UNAUTHORIZED-001',
            );
            $this->fail('A branch manager must not create data for an unassigned branch.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertDatabaseMissing('tax_fiscal_memories', [
                'fiscal_memory_identifier' => 'FISCAL-UNAUTHORIZED-001',
            ]);
        }
    }

    /**
     * @return array{User, \App\Models\Tenant, \App\Models\Workspace}
     */
    private function business(): array
    {
        config()->set('tax.identifier_index.current_version', 'test-v2');
        config()->set('tax.identifier_index.keys', [
            'test-v1' => str_repeat('v', 64),
            'test-v2' => str_repeat('w', 64),
        ]);

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Tax registration test'],
            ['name' => 'Tax registration test organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}
