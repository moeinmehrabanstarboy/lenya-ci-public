<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\TaxCredential;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tax\AssignTaxInvoiceSubmissionFiscalMemory;
use App\Services\Tax\CreateTaxFiscalMemory;
use App\Services\Tax\Credentials\TaxCertificateInspector;
use App\Services\Tax\Credentials\TaxCertificateMetadata;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TaxMoadianV11FiscalAssignmentTest extends TestCase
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
            ['name' => 'Moadian fiscal assignment'],
            ['name' => 'Moadian fiscal assignment organization', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        config(['tax.self_tsp.identifier_hmac_key' => str_repeat('k', 32)]);

        return [$owner, $tenant, $workspace];
    }

    private function createProfile(User $owner, Workspace $workspace): int
    {
        return (int) DB::table('tax_invoice_profiles')->insertGetId([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'scope_key' => 'workspace',
            'seller_legal_name' => 'فروشگاه آزمایشی',
            'taxpayer_identifier' => 'TAX-ASSIGNMENT-TEST',
            'terminal_id' => 'TERMINAL-ASSIGNMENT',
            'economic_code' => null,
            'credential_reference' => null,
            'environment' => 'sandbox',
            'provider_key' => 'unconfigured',
            'status' => 'ready_for_sandbox',
            'created_by' => $owner->getKey(),
            'updated_by' => $owner->getKey(),
            'reviewed_at' => now(),
            'reviewed_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createVerifiedMemory(User $owner, Workspace $workspace, int $profileId): int
    {
        $memoryId = app(CreateTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            $profileId,
            'حافظه تأییدشده آزمایشی',
            'FM-ASSIGNMENT-'.strtoupper(substr((string) str()->uuid(), 0, 8)),
        );

        DB::table('tax_fiscal_memories')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $memoryId)
            ->update(['status' => 'verified', 'updated_at' => now()]);

        return $memoryId;
    }

    private function createActiveCredential(
        User $owner,
        Workspace $workspace,
        int $memoryId,
        ?CarbonImmutable $validUntil = null,
    ): int {
        $credential = TaxCredential::query()->create([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'tax_fiscal_memory_id' => $memoryId,
            'version' => 1,
            'provider_key' => 'test-hsm',
            'key_reference' => 'hsm-test://moadian/assignment/key-1',
            'certificate_pem' => 'PUBLIC-CERTIFICATE-FIXTURE',
            'certificate_fingerprint' => str_repeat('a', 64),
            'certificate_serial' => 'ASSIGNMENT-TEST-SERIAL',
            'certificate_valid_from' => now()->subDay(),
            'certificate_valid_until' => $validUntil ?? now()->addYear(),
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        return (int) $credential->getKey();
    }

    private function createSubmission(
        User $owner,
        Workspace $workspace,
        int $profileId,
        string $status = 'awaiting_provider',
    ): int {
        $now = now();

        return (int) DB::table('tax_invoice_outbox')->insertGetId([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'tax_profile_id' => $profileId,
            'source_type' => 'sale_order',
            'source_id' => 100,
            'invoice_uid' => (string) str()->uuid(),
            'idempotency_key' => 'moadian-assignment-'.str()->uuid(),
            'payload_ciphertext' => 'encrypted-internal-snapshot',
            'payload_hash' => hash('sha256', 'internal-snapshot'),
            'status' => $status,
            'provider_key' => 'unconfigured',
            'attempts' => 0,
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function useAvailableTestProvider(bool $expectCertificateInspection = true): void
    {
        app()->instance(TaxCredentialKeyProvider::class, new class implements TaxCredentialKeyProvider
        {
            public function driverName(): string
            {
                return 'test-hsm';
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function assertKeyMatchesCertificate(string $keyReference, string $certificatePem): void
            {
                if ($keyReference !== 'hsm-test://moadian/assignment/key-1'
                    || $certificatePem !== 'PUBLIC-CERTIFICATE-FIXTURE') {
                    throw new \RuntimeException('Key/certificate fixture mismatch.');
                }
            }

            public function sign(string $keyReference, string $algorithm, string $message): string
            {
                return 'test-signature';
            }
        });

        $metadata = new TaxCertificateMetadata(
            str_repeat('a', 64),
            'ASSIGNMENT-TEST-SERIAL',
            CarbonImmutable::now()->subDay(),
            CarbonImmutable::now()->addYear(),
        );
        $inspector = \\Mockery::mock(TaxCertificateInspector::class);

        if ($expectCertificateInspection) {
            $inspector->shouldReceive('inspect')
                ->once()
                ->with('PUBLIC-CERTIFICATE-FIXTURE')
                ->andReturn($metadata);
        } else {
            $inspector->shouldNotReceive('inspect');
        }
        app()->instance(TaxCertificateInspector::class, $inspector);
    }

    public function test_verified_memory_and_active_credential_are_assigned_once_and_audited(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, $workspace);
        $memoryId = $this->createVerifiedMemory($owner, $workspace, $profileId);
        $credentialId = $this->createActiveCredential($owner, $workspace, $memoryId);
        $submissionId = $this->createSubmission($owner, $workspace, $profileId);
        $this->useAvailableTestProvider();

        $service = app(AssignTaxInvoiceSubmissionFiscalMemory::class);
        $assignmentId = $service->execute(
            $workspace,
            $owner,
            $submissionId,
            $memoryId,
            $credentialId,
        );

        $this->assertSame(
            $assignmentId,
            $service->execute($workspace, $owner, $submissionId, $memoryId, $credentialId),
        );

        $this->assertDatabaseHas('tax_invoice_outbox_fiscal_assignments', [
            'id' => $assignmentId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'submission_id' => $submissionId,
            'tax_profile_id' => $profileId,
            'tax_fiscal_memory_id' => $memoryId,
            'tax_credential_id' => $credentialId,
        ]);
        $this->assertDatabaseHas('tax_invoice_outbox_events', [
            'submission_id' => $submissionId,
            'event_key' => 'fiscal_assignment_created',
            'from_status' => 'awaiting_provider',
            'to_status' => 'awaiting_provider',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'tax_invoice.outbox.fiscal_assignment_created',
            'subject_id' => $submissionId,
        ]);
        $this->assertSame('awaiting_provider', DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->value('status'));
        $this->assertSame(1, DB::table('tax_invoice_outbox_fiscal_assignments')
            ->where('submission_id', $submissionId)
            ->count());
    }

    public function test_workspace_level_memory_cannot_be_assigned_by_a_non_admin_member(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, $workspace);
        $memoryId = $this->createVerifiedMemory($owner, $workspace, $profileId);
        $credentialId = $this->createActiveCredential($owner, $workspace, $memoryId);
        $submissionId = $this->createSubmission($owner, $workspace, $profileId);
        $member = User::factory()->create();

        DB::table('workspace_user')->insert([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $this->useAvailableTestProvider(false);

        $this->expectException(HttpException::class);

        app(AssignTaxInvoiceSubmissionFiscalMemory::class)->execute(
            $workspace,
            $member,
            $submissionId,
            $memoryId,
            $credentialId,
        );
    }

    public function test_expired_credential_is_rejected_without_creating_assignment(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, $workspace);
        $memoryId = $this->createVerifiedMemory($owner, $workspace, $profileId);
        $credentialId = $this->createActiveCredential(
            $owner,
            $workspace,
            $memoryId,
            CarbonImmutable::now()->subMinute(),
        );
        $submissionId = $this->createSubmission($owner, $workspace, $profileId);
        $this->useAvailableTestProvider(false);

        try {
            app(AssignTaxInvoiceSubmissionFiscalMemory::class)->execute(
                $workspace,
                $owner,
                $submissionId,
                $memoryId,
                $credentialId,
            );
            $this->fail('An expired certificate must not be assigned.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('credential_id', $exception->errors());
        }

        $this->assertSame(0, DB::table('tax_invoice_outbox_fiscal_assignments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_credential_from_another_memory_cannot_be_assigned(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, $workspace);
        $firstMemoryId = $this->createVerifiedMemory($owner, $workspace, $profileId);
        $secondMemoryId = $this->createVerifiedMemory($owner, $workspace, $profileId);
        $credentialId = $this->createActiveCredential($owner, $workspace, $secondMemoryId);
        $submissionId = $this->createSubmission($owner, $workspace, $profileId);
        $this->useAvailableTestProvider();

        $this->expectException(HttpException::class);

        app(AssignTaxInvoiceSubmissionFiscalMemory::class)->execute(
            $workspace,
            $owner,
            $submissionId,
            $firstMemoryId,
            $credentialId,
        );
    }

    public function test_submission_must_be_awaiting_provider_before_assignment(): void
    {
        [$owner, , $workspace] = $this->business();
        $profileId = $this->createProfile($owner, $workspace);
        $memoryId = $this->createVerifiedMemory($owner, $workspace, $profileId);
        $credentialId = $this->createActiveCredential($owner, $workspace, $memoryId);
        $submissionId = $this->createSubmission($owner, $workspace, $profileId, 'queued');
        $this->useAvailableTestProvider(false);

        $this->expectException(ValidationException::class);

        app(AssignTaxInvoiceSubmissionFiscalMemory::class)->execute(
            $workspace,
            $owner,
            $submissionId,
            $memoryId,
            $credentialId,
        );
    }
}
