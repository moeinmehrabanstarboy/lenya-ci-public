<?php

namespace Tests\Feature\Tax;

use App\Jobs\Tax\DispatchTaxInvoiceSubmission;
use App\Jobs\Tax\ReconcileTaxInvoiceSubmission;
use App\Models\Plan;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tax\AssignTaxInvoiceSubmissionFiscalMemory;
use App\Services\Tax\ClaimTaxInvoiceOutboxDispatch;
use App\Services\Tax\CreateTaxFiscalMemory;
use App\Services\Tax\CreateTaxInvoiceLifecycleRevision;
use App\Services\Tax\Credentials\TaxCertificateInspector;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\MarkTaxInvoiceAttemptDispatched;
use App\Services\Tax\RecordTaxInvoiceAttemptReceipt;
use App\Services\Tax\ResolveTaxInvoiceAttemptReconciliation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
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
            'taxpayer_identifier' => Crypt::encryptString('1234567890'),
            'terminal_id' => Crypt::encryptString('TERMINAL-ASSIGNMENT'),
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

    private function validCertificatePem(): string
    {
        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);

        if ($privateKey === false) {
            throw new RuntimeException('Unable to generate a test certificate key.');
        }

        $request = openssl_csr_new(
            ['commonName' => 'moadian-assignment.test'],
            $privateKey,
            ['digest_alg' => 'sha256'],
        );

        if ($request === false) {
            throw new RuntimeException('Unable to create a test certificate request.');
        }

        $certificate = openssl_csr_sign($request, null, $privateKey, 2, ['digest_alg' => 'sha256']);

        if ($certificate === false) {
            throw new RuntimeException('Unable to sign a test certificate.');
        }

        $pem = '';

        if (! openssl_x509_export($certificate, $pem)) {
            throw new RuntimeException('Unable to export a test certificate.');
        }

        return $pem;
    }

    private function createActiveCredential(
        User $owner,
        Workspace $workspace,
        int $memoryId,
        ?CarbonImmutable $validUntil = null,
    ): int {
        $certificatePem = $this->validCertificatePem();
        $metadata = app(TaxCertificateInspector::class)->inspect($certificatePem);

        $credential = TaxCredential::query()->create([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'tax_fiscal_memory_id' => $memoryId,
            'version' => 1,
            'provider_key' => 'test-hsm',
            'key_reference' => 'hsm-test://moadian/assignment/key-1',
            'certificate_pem' => $certificatePem,
            'certificate_fingerprint' => $metadata->fingerprint,
            'certificate_serial' => $metadata->serialNumber,
            'certificate_valid_from' => $metadata->validFrom,
            'certificate_valid_until' => $validUntil ?? $metadata->validUntil,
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

    private function useAvailableTestProvider(): void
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
                    || ! str_contains($certificatePem, '-----BEGIN CERTIFICATE-----')) {
                    throw new RuntimeException('Key/certificate fixture mismatch.');
                }
            }

            public function sign(string $keyReference, string $algorithm, string $message): string
            {
                return base64_encode('test-signature');
            }
        });

        app()->instance(TaxCertificateInspector::class, new TaxCertificateInspector);
    }

    private function assignedDispatchedSubmission(User $owner, Workspace $workspace): array
    {
        $profileId = $this->createProfile($owner, $workspace);
        $memoryId = $this->createVerifiedMemory($owner, $workspace, $profileId);
        $credentialId = $this->createActiveCredential($owner, $workspace, $memoryId);
        $submissionId = $this->createSubmission($owner, $workspace, $profileId);
        $this->useAvailableTestProvider();

        app(AssignTaxInvoiceSubmissionFiscalMemory::class)->execute(
            $workspace,
            $owner,
            $submissionId,
            $memoryId,
            $credentialId,
        );

        config(['tax.self_tsp.enabled' => true, 'tax.self_tsp.protocol_approved' => true]);
        $claim = app(ClaimTaxInvoiceOutboxDispatch::class)->execute($workspace, $submissionId);
        app(MarkTaxInvoiceAttemptDispatched::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            'a1a1a1a1-a1a1-41a1-81a1-a1a1a1a1a1a1',
            hash('sha256', 'reconciliation-test-packet'),
        );

        $memory = TaxFiscalMemory::query()->whereKey($memoryId)->firstOrFail();
        $submission = DB::table('tax_invoice_outbox')->where('id', $submissionId)->first();

        return [$submissionId, $claim, (string) $memory->fiscal_memory_identifier, (string) $submission->invoice_uid];
    }

    public function test_reconciliation_failure_keeps_quarantine_and_applies_polling_backoff(): void
    {
        [$owner, , $workspace] = $this->business();
        [$submissionId, $claim] = $this->assignedDispatchedSubmission($owner, $workspace);

        DB::table('tax_invoice_submission_attempts')->where('attempt_uuid', $claim['attempt_uuid'])
            ->update(['status' => 'reconciliation_required']);
        DB::table('tax_invoice_outbox')->where('id', $submissionId)->update([
            'status' => 'reconciliation_required',
            'dispatch_lease_token' => null,
            'dispatch_locked_until' => null,
        ]);

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.username' => 'sandbox-test-user',
        ]);

        app()->instance(TaxCredentialKeyProvider::class, new class implements TaxCredentialKeyProvider
        {
            public function driverName(): string
            {
                return 'test-hsm';
            }

            public function isAvailable(): bool
            {
                return false;
            }

            public function assertKeyMatchesCertificate(string $keyReference, string $certificatePem): void {}

            public function sign(string $keyReference, string $algorithm, string $message): string
            {
                return 'unused';
            }
        });

        $job = new ReconcileTaxInvoiceSubmission(
            (int) $workspace->tenant_id,
            (int) $workspace->getKey(),
            $submissionId,
            $claim['attempt_uuid'],
        );

        app()->call([$job, 'handle']);

        $attempt = DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $claim['attempt_uuid'])
            ->first();

        $this->assertSame('reconciliation_required', $attempt->status);
        $this->assertTrue(now()->addMinutes(14)->lt($attempt->next_inquiry_at));
        $this->assertSame('reconciliation_required', DB::table('tax_invoice_outbox')->where('id', $submissionId)->value('status'));
        $this->assertSame(1, DB::table('tax_invoice_outbox_events')
            ->where('submission_id', $submissionId)
            ->where('event_key', 'provider_inquiry_retry_scheduled')
            ->count());
    }

    public function test_ambiguous_attempt_reconciliation_job_inquires_provider_and_applies_final_acceptance(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        [$submissionId, $claim, $fiscalId, $uid] = $this->assignedDispatchedSubmission($owner, $workspace);
        $providerReference = (string) str()->uuid();
        $confirmationReference = (string) str()->uuid();

        DB::table('tax_invoice_submission_attempts')->where('attempt_uuid', $claim['attempt_uuid'])
            ->update(['status' => 'reconciliation_required']);
        DB::table('tax_invoice_outbox')->where('id', $submissionId)->update([
            'status' => 'reconciliation_required',
            'dispatch_lease_token' => null,
            'dispatch_locked_until' => null,
        ]);

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.username' => 'sandbox-test-user',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
            'tax.self_tsp.client_type' => 'self-tsp',
            'tax.self_tsp.timeout' => 20,
        ]);

        $jwtPart = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $token = $jwtPart('{"alg":"RS256","typ":"JWT"}').'.'
            .$jwtPart(json_encode(['exp' => time() + 3600], JSON_THROW_ON_ERROR))
            .'.signature';

        Http::fake([
            'tp.tax.gov.ir/*' => Http::sequence()
                ->push([
                    'result' => [
                        'packetType' => 'TOKEN_RESULT',
                        'data' => ['token' => $token, 'expiresIn' => time() + 3600],
                    ],
                ], 200)
                ->push([
                    'result' => [
                        'packetType' => 'INQUIRY_RESULT',
                        'data' => [[
                            'uid' => $uid,
                            'referenceNumber' => $providerReference,
                            'status' => 'SUCCESS',
                            'packetType' => 'INVOICE.V01',
                            'fiscalId' => $fiscalId,
                            'data' => [
                                'taxResult' => 'SUCCESS',
                                'confirmationReferenceId' => $confirmationReference,
                            ],
                        ]],
                    ],
                ], 200),
        ]);

        $job = new ReconcileTaxInvoiceSubmission(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $submissionId,
            $claim['attempt_uuid'],
        );
        app()->call([$job, 'handle']);

        $attempt = DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $claim['attempt_uuid'])
            ->first();
        $submission = DB::table('tax_invoice_outbox')
            ->where('id', $submissionId)
            ->first();

        $this->assertSame('provider_accepted', $attempt->status);
        $this->assertSame($providerReference, $attempt->provider_tracking_id);
        $this->assertSame($confirmationReference, $attempt->provider_confirmation_reference_id);
        $this->assertSame('accepted', $submission->status);
        $this->assertSame($confirmationReference, $submission->provider_confirmation_reference_id);
        $this->assertNull($attempt->next_inquiry_at);

        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/sync/INQUIRY_BY_UID')
            && $request['packet']['packetType'] === 'INQUIRY_BY_UID'
            && $request['packet']['data'][0]['uid'] === $uid
            && $request['packet']['data'][0]['fiscalId'] === $fiscalId
        );
    }

    public function test_ambiguous_attempt_pending_inquiry_stays_quarantined_and_schedules_next_check(): void
    {
        [$owner, , $workspace] = $this->business();
        [$submissionId, $claim, $fiscalId, $uid] = $this->assignedDispatchedSubmission($owner, $workspace);

        DB::table('tax_invoice_submission_attempts')->where('attempt_uuid', $claim['attempt_uuid'])
            ->update(['status' => 'reconciliation_required']);
        DB::table('tax_invoice_outbox')->where('id', $submissionId)->update([
            'status' => 'reconciliation_required',
            'dispatch_lease_token' => null,
            'dispatch_locked_until' => null,
        ]);

        $result = app(ResolveTaxInvoiceAttemptReconciliation::class)->execute($workspace, $claim['attempt_uuid'], [
            'uid' => $uid,
            'referenceNumber' => 'b1b1b1b1-b1b1-41b1-81b1-b1b1b1b1b1b1',
            'status' => 'PENDING',
            'taxResult' => null,
            'confirmationReferenceId' => null,
            'packetType' => 'INVOICE.V01',
            'fiscalId' => $fiscalId,
        ]);

        $this->assertSame('pending', $result);
        $this->assertSame('reconciliation_required', DB::table('tax_invoice_outbox')->where('id', $submissionId)->value('status'));
        $this->assertNotNull(DB::table('tax_invoice_submission_attempts')->where('attempt_uuid', $claim['attempt_uuid'])->value('next_inquiry_at'));
    }

    public function test_receipt_attempt_can_be_reconciled_to_final_tax_acceptance(): void
    {
        [$owner, , $workspace] = $this->business();
        [$submissionId, $claim, $fiscalId, $uid] = $this->assignedDispatchedSubmission($owner, $workspace);
        $providerReference = 'c1c1c1c1-c1c1-41c1-81c1-c1c1c1c1c1c1';
        $confirmationReference = 'd1d1d1d1-d1d1-41d1-81d1-d1d1d1d1d1d1';

        app(RecordTaxInvoiceAttemptReceipt::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            $uid,
            $providerReference,
            'a1a1a1a1-a1a1-41a1-81a1-a1a1a1a1a1a1',
        );

        $result = app(ResolveTaxInvoiceAttemptReconciliation::class)->execute($workspace, $claim['attempt_uuid'], [
            'uid' => $uid,
            'referenceNumber' => $providerReference,
            'status' => 'SUCCESS',
            'taxResult' => 'SUCCESS',
            'confirmationReferenceId' => $confirmationReference,
            'packetType' => 'INVOICE.V01',
            'fiscalId' => $fiscalId,
        ]);

        $this->assertSame('accepted', $result);
        $this->assertSame('accepted', DB::table('tax_invoice_outbox')->where('id', $submissionId)->value('status'));
        $this->assertSame($confirmationReference, DB::table('tax_invoice_outbox')->where('id', $submissionId)->value('provider_confirmation_reference_id'));
        $this->assertSame('provider_accepted', DB::table('tax_invoice_submission_attempts')->where('attempt_uuid', $claim['attempt_uuid'])->value('status'));
    }

    public function test_receipt_attempt_can_be_reconciled_to_final_provider_rejection(): void
    {
        [$owner, , $workspace] = $this->business();
        [$submissionId, $claim, $fiscalId, $uid] = $this->assignedDispatchedSubmission($owner, $workspace);
        $providerReference = 'e1e1e1e1-e1e1-41e1-81e1-e1e1e1e1e1e1';

        app(RecordTaxInvoiceAttemptReceipt::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            $uid,
            $providerReference,
            'a1a1a1a1-a1a1-41a1-81a1-a1a1a1a1a1a1',
        );

        $result = app(ResolveTaxInvoiceAttemptReconciliation::class)->execute($workspace, $claim['attempt_uuid'], [
            'uid' => $uid,
            'referenceNumber' => $providerReference,
            'status' => 'FAILED',
            'taxResult' => 'invoice.validation.failed',
            'confirmationReferenceId' => null,
            'packetType' => 'INVOICE.V01',
            'fiscalId' => $fiscalId,
        ]);

        $this->assertSame('rejected_by_provider', $result);
        $this->assertSame('rejected_by_provider', DB::table('tax_invoice_outbox')->where('id', $submissionId)->value('status'));
        $this->assertSame('invoice.validation.failed', DB::table('tax_invoice_outbox')->where('id', $submissionId)->value('last_error_code'));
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
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);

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
        $this->useAvailableTestProvider();

        $this->expectException(AuthorizationException::class);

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

    public function test_worker_sends_only_an_approved_provider_snapshot_and_persists_receipt_to_its_attempt(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, $workspace);
        $memoryId = $this->createVerifiedMemory($owner, $workspace, $profileId);
        $credentialId = $this->createActiveCredential($owner, $workspace, $memoryId);
        $submissionId = $this->createSubmission($owner, $workspace, $profileId);
        $this->useAvailableTestProvider();

        app(AssignTaxInvoiceSubmissionFiscalMemory::class)->execute(
            $workspace,
            $owner,
            $submissionId,
            $memoryId,
            $credentialId,
        );

        $invoiceUid = (string) DB::table('tax_invoice_outbox')->where('id', $submissionId)->value('invoice_uid');
        $providerInvoice = [
            'header' => [
                'taxid' => 'A111220E1B9155CB1F18C7',
                'indatim' => '1796668200000',
                'tins' => '1234567890',
                'inty' => '1',
                'inno' => '0000000001',
                'inp' => '1',
                'ins' => '1',
                'tob' => '2',
            ],
            'body' => [[
                'sstid' => '1234567890123',
                'sstt' => 'Test product',
                'am' => '1',
                'mu' => 'H87',
                'fee' => '1000.00',
                'prdis' => '1000.00',
                'dis' => '0.00',
                'adis' => '1000.00',
                'vra' => '0',
                'vam' => '0.00',
            ]],
        ];
        $snapshot = [
            'snapshot_schema' => 'lenya.tax_invoice_provider.v1',
            'provider_invoice' => $providerInvoice,
            'invoice_schema_version' => 'RC_IITP.IS_V7.9',
            'provenance' => [
                'source' => 'server_reviewed_provider_invoice',
                // Backward compatibility: prior snapshots recorded the same explicit owner/admin attestation under these two legacy keys.
                'official_schema_verified' => true,
                'official_schema_verified_by_operator' => true,
                'external_submission_performed' => false,
            ],
        ];
        $snapshotJson = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        DB::table('tax_invoice_outbox')->where('id', $submissionId)->update([
            'payload_ciphertext' => Crypt::encryptString($snapshotJson),
            'payload_hash' => hash('sha256', $snapshotJson),
            'provider_tax_id' => 'A111220E1B9155CB1F18C7',
            'provider_schema_verified_at' => now(),
        ]);

        $serverPrivateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 4096,
        ]);
        $this->assertNotFalse($serverPrivateKey);
        $serverKeyDetails = openssl_pkey_get_details($serverPrivateKey);
        $this->assertIsArray($serverKeyDetails);
        $serverPublicKeyPem = (string) $serverKeyDetails['key'];
        $serverPublicKeyDer = base64_decode(
            preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\\s+/', '', $serverPublicKeyPem) ?? '',
            true,
        );
        $this->assertIsString($serverPublicKeyDer);

        $encryptionKeyId = 'a6a6a6a6-a6a6-46a6-86a6-a6a6a6a6a6a6';
        $providerReference = 'b7b7b7b7-b7b7-47b7-87b7-b7b7b7b7b7b7';
        $jwtPart = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $token = $jwtPart('{"alg":"RS256","typ":"JWT"}').'.'
            .$jwtPart(json_encode(['exp' => time() + 3600], JSON_THROW_ON_ERROR))
            .'.signature';

        Http::fake([
            'tp.tax.gov.ir/*' => Http::sequence()
                ->push([
                    'result' => [
                        'packetType' => 'SERVER_INFORMATION',
                        'data' => [
                            'serverTime' => time(),
                            'publicKeys' => [[
                                'id' => $encryptionKeyId,
                                'algorithm' => 'RSA',
                                'purpose' => 1,
                                'key' => base64_encode($serverPublicKeyDer),
                            ]],
                        ],
                    ],
                ], 200)
                ->push([
                    'result' => [
                        'packetType' => 'TOKEN_RESULT',
                        'data' => ['token' => $token, 'expiresIn' => time() + 3600],
                    ],
                ], 200)
                ->push([
                    'result' => [[
                        'uid' => $invoiceUid,
                        'referenceNumber' => $providerReference,
                        'errorCode' => null,
                        'errorDetail' => null,
                    ]],
                ], 200),
        ]);

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.username' => 'sandbox-test-user',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
            'tax.self_tsp.client_type' => 'self-tsp',
            'tax.self_tsp.timeout' => 20,
        ]);

        $job = new DispatchTaxInvoiceSubmission(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $submissionId,
        );
        app()->call([$job, 'handle']);

        $attempt = DB::table('tax_invoice_submission_attempts')
            ->where('submission_id', $submissionId)
            ->first();
        $submission = DB::table('tax_invoice_outbox')->where('id', $submissionId)->first();

        $this->assertNotNull($attempt);
        $this->assertSame(
            'succeeded',
            $attempt->status,
            'Worker stopped before receipt persistence: '.($attempt->error_code ?? 'no_error_code'),
        );
        $this->assertSame('queued', $submission->status);
        $this->assertSame($providerReference, $attempt->provider_tracking_id);
        $this->assertSame($providerReference, $submission->provider_tracking_id);
        $this->assertNotNull($attempt->request_trace_id);
        $this->assertNotNull($attempt->dispatched_at);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://tp.tax.gov.ir/req/api/self-tsp/async/normal-enqueue'
            && $request->header('requestTraceId')[0] === $attempt->request_trace_id
            && $request['packets'][0]['uid'] === $invoiceUid
            && $request['packets'][0]['retry'] === false
        );
    }

    public function test_correction_cancellation_and_return_revisions_reach_provider_tax_acceptance(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, $workspace);
        $this->useAvailableTestProvider();
        $sellerTin = '1234567890';
        $fixtures = [
            ['correction', '2', 'A222220E1B9155CB1F18C7', 'B222220E1B9155CB1F18C7', '2'],
            ['cancellation', '3', 'A333220E1B9155CB1F18C7', 'B333220E1B9155CB1F18C7', '2'],
            ['return', '4', 'A444220E1B9155CB1F18C7', 'B444220E1B9155CB1F18C7', '1'],
        ];
        $dispatches = [];

        foreach ($fixtures as $index => [$kind, $subject, $originalTaxId, $childTaxId, $quantity]) {
            $originalId = $this->createSubmission($owner, $workspace, $profileId, 'accepted');
            $originalUid = (string) DB::table('tax_invoice_outbox')
                ->where('id', $originalId)
                ->value('invoice_uid');
            $originalConfirmation = (string) str()->uuid();
            $originalInvoice = [
                'header' => [
                    'taxid' => $originalTaxId,
                    'tins' => $sellerTin,
                    'indatim' => '1796668200000',
                    'inty' => '1',
                    'inno' => sprintf('%010d', 100 + $index),
                    'inp' => '1',
                    'ins' => '1',
                    'tob' => '2',
                ],
                'body' => [[
                    'sstid' => '1234567890123',
                    'sstt' => 'Test product',
                    'am' => '2',
                    'mu' => 'H87',
                    'fee' => '1000.00',
                    'prdis' => '2000.00',
                    'dis' => '0.00',
                    'adis' => '2000.00',
                    'vra' => '0',
                    'vam' => '0.00',
                ]],
            ];
            $originalSnapshot = [
                'snapshot_schema' => 'lenya.tax_invoice_provider.v1',
                'provider_invoice' => $originalInvoice,
                'invoice_schema_version' => 'RC_IITP.IS_V7.9',
                'provenance' => [
                    'operator_schema_review_attested' => true,
                    'external_submission_performed' => true,
                ],
            ];
            $originalJson = json_encode($originalSnapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            DB::table('tax_invoice_outbox')->where('id', $originalId)->update([
                'payload_ciphertext' => Crypt::encryptString($originalJson),
                'payload_hash' => hash('sha256', $originalJson),
                'provider_tax_id' => $originalTaxId,
                'provider_key' => 'self-tsp-v1.1',
                'confirmed_at' => now(),
                'provider_confirmation_reference_id' => $originalConfirmation,
            ]);

            $invoiceUid = (string) str()->uuid();
            $providerReference = (string) str()->uuid();
            $confirmationReference = (string) str()->uuid();
            $invoiceNumber = strtoupper(substr(str_replace('-', '', $invoiceUid), 0, 10));
            $providerInvoice = [
                'header' => [
                    'taxid' => $childTaxId,
                    'irtaxid' => $originalTaxId,
                    'ins' => $subject,
                    'indatim' => '1796668200001',
                    'inty' => '1',
                    'inno' => $invoiceNumber,
                    'inp' => '1',
                    'tins' => $sellerTin,
                    'tob' => '2',
                ],
                'body' => [[
                    'sstid' => '1234567890123',
                    'sstt' => 'Test product',
                    'am' => $quantity,
                    'mu' => 'H87',
                    'fee' => '1000.00',
                    'prdis' => $quantity === '1' ? '1000.00' : '2000.00',
                    'dis' => '0.00',
                    'adis' => $quantity === '1' ? '1000.00' : '2000.00',
                    'vra' => '0',
                    'vam' => '0.00',
                ]],
            ];

            app(CurrentTenant::class)->set($tenant);
            $revisionId = app(CreateTaxInvoiceLifecycleRevision::class)->execute(
                $workspace,
                $owner,
                $originalId,
                $kind,
                $originalTaxId,
                $invoiceUid,
                'lifecycle-'.$kind.'-'.str()->uuid(),
                $providerInvoice,
            );

            $memoryId = $this->createVerifiedMemory($owner, $workspace, $profileId);
            $credentialId = $this->createActiveCredential($owner, $workspace, $memoryId);
            $this->useAvailableTestProvider();
            app()->forgetInstance(AssignTaxInvoiceSubmissionFiscalMemory::class);

            $testKeyProvider = app(TaxCredentialKeyProvider::class);
            $testCredential = TaxCredential::query()->whereKey($credentialId)->firstOrFail();

            $this->assertSame('test-hsm', $testKeyProvider->driverName());
            $this->assertTrue($testKeyProvider->isAvailable());
            $this->assertSame($testKeyProvider->driverName(), $testCredential->provider_key);
            $this->assertNotNull($testCredential->certificate_valid_from);
            $this->assertNotNull($testCredential->certificate_valid_until);
            $this->assertFalse($testCredential->certificate_valid_from->isFuture());
            $this->assertFalse($testCredential->certificate_valid_until->isPast());

            app(AssignTaxInvoiceSubmissionFiscalMemory::class)->execute(
                $workspace,
                $owner,
                $revisionId,
                $memoryId,
                $credentialId,
            );

            $revisionSnapshot = json_decode(
                Crypt::decryptString((string) DB::table('tax_invoice_outbox')->where('id', $revisionId)->value('payload_ciphertext')),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
            $revisionSnapshot['provenance']['operator_schema_review_attested'] = true;
            $revisionSnapshot['provenance']['source'] = 'server_reviewed_lifecycle_provider_invoice';
            $revisionJson = json_encode($revisionSnapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            DB::table('tax_invoice_outbox')->where('id', $revisionId)->update([
                'payload_ciphertext' => Crypt::encryptString($revisionJson),
                'payload_hash' => hash('sha256', $revisionJson),
                'provider_tax_id' => $childTaxId,
                'provider_schema_verified_at' => now(),
            ]);

            $dispatches[] = [
                'id' => $revisionId,
                'uid' => $invoiceUid,
                'kind' => $kind,
                'subject' => $subject,
                'parent_id' => $originalId,
                'memory_id' => $memoryId,
                'provider_reference' => $providerReference,
                'confirmation_reference' => $confirmationReference,
                'fiscal_id' => (string) TaxFiscalMemory::query()->whereKey($memoryId)->firstOrFail()->fiscal_memory_identifier,
            ];
        }

        $serverPrivateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 4096,
        ]);
        $this->assertNotFalse($serverPrivateKey);
        $serverKeyDetails = openssl_pkey_get_details($serverPrivateKey);
        $this->assertIsArray($serverKeyDetails);
        $serverPublicKeyPem = (string) $serverKeyDetails['key'];
        $serverPublicKeyDer = base64_decode(
            preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\\s+/', '', $serverPublicKeyPem) ?? '',
            true,
        );
        $this->assertIsString($serverPublicKeyDer);

        $encryptionKeyId = (string) str()->uuid();
        $jwtPart = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $token = $jwtPart('{"alg":"RS256","typ":"JWT"}').'.'
            .$jwtPart(json_encode(['exp' => time() + 3600], JSON_THROW_ON_ERROR))
            .'.signature';

        $sequence = Http::sequence();
        foreach ($dispatches as $dispatch) {
            $sequence
                ->push([
                    'result' => [
                        'packetType' => 'SERVER_INFORMATION',
                        'data' => [
                            'serverTime' => time(),
                            'publicKeys' => [[
                                'id' => $encryptionKeyId,
                                'algorithm' => 'RSA',
                                'purpose' => 1,
                                'key' => base64_encode($serverPublicKeyDer),
                            ]],
                        ],
                    ],
                ], 200)
                ->push([
                    'result' => [
                        'packetType' => 'TOKEN_RESULT',
                        'data' => ['token' => $token, 'expiresIn' => time() + 3600],
                    ],
                ], 200)
                ->push([
                    'result' => [[
                        'uid' => $dispatch['uid'],
                        'referenceNumber' => $dispatch['provider_reference'],
                        'errorCode' => null,
                        'errorDetail' => null,
                    ]],
                ], 200);
        }

        Http::fake(['tp.tax.gov.ir/*' => $sequence]);
        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.invoice_schema_version' => 'RC_IITP.IS_V7.9',
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.username' => 'sandbox-test-user',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
            'tax.self_tsp.client_type' => 'self-tsp',
            'tax.self_tsp.timeout' => 20,
        ]);

        foreach ($dispatches as $dispatch) {
            app(CurrentTenant::class)->set($tenant);
            app()->call([new DispatchTaxInvoiceSubmission(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $dispatch['id'],
            ), 'handle']);

            $attempt = DB::table('tax_invoice_submission_attempts')
                ->where('submission_id', $dispatch['id'])
                ->first();

            $this->assertNotNull($attempt);
            $this->assertSame('succeeded', $attempt->status, 'Dispatch did not persist a receipt for '.$dispatch['kind'].': '.($attempt->error_code ?? 'unknown'));
            $this->assertSame('queued', DB::table('tax_invoice_outbox')->where('id', $dispatch['id'])->value('status'));
            $this->assertSame($dispatch['provider_reference'], $attempt->provider_tracking_id);

            app(CurrentTenant::class)->set($tenant);
            $resolved = app(ResolveTaxInvoiceAttemptReconciliation::class)->execute(
                $workspace,
                (string) $attempt->attempt_uuid,
                [
                    'uid' => $dispatch['uid'],
                    'referenceNumber' => $dispatch['provider_reference'],
                    'status' => 'SUCCESS',
                    'taxResult' => 'SUCCESS',
                    'confirmationReferenceId' => $dispatch['confirmation_reference'],
                    'packetType' => 'INVOICE.V01',
                    'fiscalId' => $dispatch['fiscal_id'],
                ],
            );

            $this->assertSame('accepted', $resolved);
            $revision = DB::table('tax_invoice_outbox')->where('id', $dispatch['id'])->first();
            $this->assertSame('accepted', $revision->status);
            $this->assertSame($dispatch['kind'], $revision->lifecycle_kind);
            $this->assertSame($dispatch['subject'], $revision->official_subject_code);
            $this->assertSame($dispatch['parent_id'], (int) $revision->related_submission_id);
            $this->assertSame($dispatch['confirmation_reference'], $revision->provider_confirmation_reference_id);
            $this->assertSame('provider_accepted', DB::table('tax_invoice_submission_attempts')
                ->where('attempt_uuid', $attempt->attempt_uuid)
                ->value('status'));
        }

        Http::assertSentCount(9);
    }

    public function test_worker_refuses_internal_snapshot_without_server_approved_provider_schema(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $profileId = $this->createProfile($owner, $workspace);
        $submissionId = $this->createSubmission($owner, $workspace, $profileId);
        $snapshot = [
            'snapshot_schema' => 'lenya.tax_invoice.internal.v1',
            'provider_invoice' => [
                'header' => ['taxid' => 'TAX-ASSIGNMENT-TEST'],
                'body' => [['sstid' => '123']],
            ],
            'provider_schema_version' => 'RC_TICS.IS_V1.1',
            'provenance' => [
                'operator_schema_review_attested' => false,
                'external_submission_performed' => false,
            ],
        ];
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        DB::table('tax_invoice_outbox')->where('id', $submissionId)->update([
            'payload_ciphertext' => Crypt::encryptString($json),
            'payload_hash' => hash('sha256', $json),
            'provider_schema_verified_at' => null,
        ]);

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.username' => 'sandbox-test-user',
        ]);
        Http::fake();

        $job = new DispatchTaxInvoiceSubmission(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $submissionId,
        );
        app()->call([$job, 'handle']);

        $this->assertSame('awaiting_provider', DB::table('tax_invoice_outbox')->where('id', $submissionId)->value('status'));
        $this->assertSame(0, DB::table('tax_invoice_submission_attempts')->where('submission_id', $submissionId)->count());
        Http::assertNothingSent();
    }

    public function test_disabled_main_account_cannot_create_a_tax_invoice_lifecycle_revision(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);

        app(CreateTaxInvoiceLifecycleRevision::class)->execute(
            $workspace,
            $owner,
            999999,
            'correction',
            str_repeat('A', 22),
            'a1111111-1111-4111-8111-111111111111',
            'disabled-lifecycle-revision-0001',
            ['header' => ['taxid' => str_repeat('A', 22)]],
        );
    }


}
