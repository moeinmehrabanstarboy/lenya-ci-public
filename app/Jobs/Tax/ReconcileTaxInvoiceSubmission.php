<?php

namespace App\Jobs\Tax;

use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxInvoiceOutboxFiscalAssignment;
use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Tax\Credentials\TaxCertificateInspector;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Protocol\TaxMoadianV11Client;
use App\Services\Tax\Protocol\TaxMoadianV11InquiryResponseParser;
use App\Services\Tax\ResolveTaxInvoiceAttemptReconciliation;
use App\Services\Tax\TaxMoadianV11TokenManager;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ReconcileTaxInvoiceSubmission implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 180;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $workspaceId,
        public readonly int $submissionId,
        public readonly string $attemptUuid,
    ) {
        $this->onQueue('tax-moadian');
    }

    public function uniqueId(): string
    {
        return implode(':', [$this->tenantId, $this->workspaceId, $this->submissionId, $this->attemptUuid]);
    }

    public function handle(
        CurrentTenant $currentTenant,
        TaxCredentialKeyProvider $keyProvider,
        TaxCertificateInspector $certificateInspector,
        TaxMoadianV11Client $client,
        TaxMoadianV11InquiryResponseParser $responseParser,
        TaxMoadianV11TokenManager $tokenManager,
        ResolveTaxInvoiceAttemptReconciliation $resolver,
    ): void {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant
            || ! (bool) config('tax.self_tsp.enabled', false)
            || ! (bool) config('tax.self_tsp.protocol_approved', false)
            || ! filled(config('tax.self_tsp.username'))) {
            return;
        }

        $currentTenant->set($tenant);

        try {
            $workspace = Workspace::query()
                ->where('tenant_id', $this->tenantId)
                ->whereKey($this->workspaceId)
                ->first();

            if (! $workspace || ! $workspace->isBusiness() || $workspace->isArchived()) {
                return;
            }

            $attempt = DB::table('tax_invoice_submission_attempts')
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->where('submission_id', $this->submissionId)
                ->where('attempt_uuid', $this->attemptUuid)
                ->whereIn('status', ['reconciliation_required', 'succeeded'])
                ->where(function ($query): void {
                    $query->whereNull('next_inquiry_at')->orWhere('next_inquiry_at', '<=', now());
                })
                ->whereNotNull('request_trace_id')
                ->whereNotNull('dispatched_at')
                ->first();

            $submission = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->where('id', $this->submissionId)
                ->whereIn('status', ['reconciliation_required', 'queued', 'submitted'])
                ->first();

            if (! $attempt || ! $submission) {
                return;
            }

            $assignment = TaxInvoiceOutboxFiscalAssignment::query()
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->where('submission_id', $this->submissionId)
                ->first();

            if (! $assignment) {
                throw new \RuntimeException('A fiscal-memory assignment is required to reconcile an ambiguous attempt.');
            }

            $memory = TaxFiscalMemory::query()
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->whereKey($assignment->tax_fiscal_memory_id)
                ->first();

            $credential = TaxCredential::query()
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->where('tax_fiscal_memory_id', $assignment->tax_fiscal_memory_id)
                ->whereKey($assignment->tax_credential_id)
                ->first();

            if (! $memory || ! $credential
                || $memory->status !== 'verified'
                || $memory->environment !== config('tax.self_tsp.environment', 'sandbox')
                || $credential->status !== 'active'
                || $credential->provider_key !== $keyProvider->driverName()
                || $credential->certificate_valid_from === null
                || $credential->certificate_valid_from->isFuture()
                || $credential->certificate_valid_until === null
                || $credential->certificate_valid_until->isPast()
                || ! $keyProvider->isAvailable()) {
                throw new \RuntimeException('The assigned fiscal memory or signing credential is no longer valid for reconciliation.');
            }

            $fiscalId = trim((string) $memory->fiscal_memory_identifier);
            $keyReference = trim((string) $credential->key_reference);
            $signatureKeyId = trim((string) $credential->certificate_serial);

            if ($fiscalId === '' || $keyReference === '' || $signatureKeyId === '') {
                throw new \RuntimeException('The assigned fiscal ID or signing-key metadata is missing.');
            }

            $metadata = $certificateInspector->inspect((string) $credential->certificate_pem);

            if (! hash_equals((string) $credential->certificate_fingerprint, $metadata->fingerprint)
                || $metadata->validFrom->isFuture()
                || $metadata->validUntil->isPast()) {
                throw new \RuntimeException('The signing certificate is expired or no longer matches its registered fingerprint.');
            }

            $keyProvider->assertKeyMatchesCertificate($keyReference, (string) $credential->certificate_pem);

            $token = $tokenManager->tokenFor(
                $workspace,
                $fiscalId,
                (string) config('tax.self_tsp.username'),
                $keyReference,
                $signatureKeyId,
            );

            $response = $client->inquireByUid(
                [['uid' => (string) $submission->invoice_uid, 'fiscalId' => $fiscalId]],
                $keyReference,
                $signatureKeyId,
                $token,
            );

            $results = $responseParser->parse($response, [(string) $submission->invoice_uid]);
            $result = $results[0];

            if (! is_string($result['fiscalId'] ?? null)
                || ! hash_equals($fiscalId, trim($result['fiscalId']))) {
                throw new \RuntimeException('The provider inquiry response does not identify the assigned fiscal memory.');
            }

            if ($attempt->provider_tracking_id !== null
                && $result['referenceNumber'] !== null
                && ! hash_equals((string) $attempt->provider_tracking_id, (string) $result['referenceNumber'])) {
                throw new \RuntimeException('The provider inquiry response reference does not match this attempt.');
            }

            $resolver->execute($workspace, $this->attemptUuid, $result);
        } catch (Throwable $exception) {
            try {
                $this->scheduleNextInquiryAfterFailure();
            } catch (Throwable $scheduleException) {
                Log::error('Tax invoice reconciliation retry could not be scheduled.', [
                    'tenant_id' => $this->tenantId,
                    'workspace_id' => $this->workspaceId,
                    'submission_id' => $this->submissionId,
                    'attempt_uuid' => $this->attemptUuid,
                    'exception' => $scheduleException::class,
                ]);
            }

            Log::warning('Tax invoice reconciliation job stopped without changing the quarantined attempt.', [
                'tenant_id' => $this->tenantId,
                'workspace_id' => $this->workspaceId,
                'submission_id' => $this->submissionId,
                'attempt_uuid' => $this->attemptUuid,
                'exception' => $exception::class,
            ]);
        } finally {
            $currentTenant->set(null);
        }
    }

    private function scheduleNextInquiryAfterFailure(): void
    {
        DB::transaction(function (): void {
            $attempt = DB::table('tax_invoice_submission_attempts')
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->where('submission_id', $this->submissionId)
                ->where('attempt_uuid', $this->attemptUuid)
                ->whereIn('status', ['reconciliation_required', 'succeeded'])
                ->lockForUpdate()
                ->first();

            if (! $attempt) {
                return;
            }

            $submission = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->where('id', $this->submissionId)
                ->whereIn('status', ['reconciliation_required', 'queued', 'submitted'])
                ->lockForUpdate()
                ->first();

            if (! $submission) {
                return;
            }

            $nextInquiryAt = now()->addMinutes(15);

            DB::table('tax_invoice_submission_attempts')
                ->where('id', $attempt->id)
                ->update([
                    'next_inquiry_at' => $nextInquiryAt,
                    'updated_at' => now(),
                ]);

            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $this->tenantId,
                'workspace_id' => $this->workspaceId,
                'submission_id' => $this->submissionId,
                'event_key' => 'provider_inquiry_retry_scheduled',
                'from_status' => (string) $submission->status,
                'to_status' => (string) $submission->status,
                'response_code' => 'provider_inquiry_temporarily_unavailable',
                'response_summary' => 'استعلام وضعیت از سامانه انجام نشد؛ تلاش بعدی پس از فاصله ایمنی برنامه‌ریزی شد.',
                'actor_user_id' => null,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }

}
