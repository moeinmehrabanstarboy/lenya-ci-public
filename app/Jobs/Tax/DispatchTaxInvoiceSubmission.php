<?php

namespace App\Jobs\Tax;

use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxInvoiceOutboxFiscalAssignment;
use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Tax\ClaimTaxInvoiceOutboxDispatch;
use App\Services\Tax\Credentials\TaxCertificateInspector;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Exceptions\TaxMoadianApiException;
use App\Services\Tax\MarkTaxInvoiceAttemptDispatched;
use App\Services\Tax\Protocol\TaxMoadianV11AsyncResponseParser;
use App\Services\Tax\Protocol\TaxMoadianV11Client;
use App\Services\Tax\Protocol\TaxMoadianV11InvoicePacketBuilder;
use App\Services\Tax\Protocol\TaxMoadianV11ServerInformationParser;
use App\Services\Tax\RecordTaxInvoiceAttemptReceipt;
use App\Services\Tax\RecordTaxInvoiceDispatchFailure;
use App\Services\Tax\TaxMoadianV11TokenManager;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class DispatchTaxInvoiceSubmission implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 300;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $workspaceId,
        public readonly int $submissionId,
    ) {
        $this->onQueue('tax-moadian');
    }

    public function uniqueId(): string
    {
        return implode(':', [$this->tenantId, $this->workspaceId, $this->submissionId]);
    }

    public function handle(
        CurrentTenant $currentTenant,
        TaxCredentialKeyProvider $keyProvider,
        TaxCertificateInspector $certificateInspector,
        TaxMoadianV11Client $client,
        TaxMoadianV11ServerInformationParser $serverInformationParser,
        TaxMoadianV11InvoicePacketBuilder $packetBuilder,
        TaxMoadianV11TokenManager $tokenManager,
        TaxMoadianV11AsyncResponseParser $responseParser,
        ClaimTaxInvoiceOutboxDispatch $claimService,
        MarkTaxInvoiceAttemptDispatched $markDispatched,
        RecordTaxInvoiceAttemptReceipt $recordReceipt,
        RecordTaxInvoiceDispatchFailure $recordFailure,
    ): void {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant
            || ! (bool) config('tax.self_tsp.enabled', false)
            || ! (bool) config('tax.self_tsp.protocol_approved', false)
            || ! filled(config('tax.self_tsp.username'))) {
            return;
        }

        $currentTenant->set($tenant);
        $workspace = null;
        $claim = null;
        $dispatched = false;
        $dispatchStage = 'workspace_lookup';

        try {
            $workspace = Workspace::query()
                ->where('tenant_id', $this->tenantId)
                ->whereKey($this->workspaceId)
                ->first();

            if (! $workspace || ! $workspace->isBusiness() || $workspace->isArchived()) {
                return;
            }

            $dispatchStage = 'outbox_lookup';
            $submission = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->where('id', $this->submissionId)
                ->where('provider_key', 'unconfigured')
                ->whereNotNull('provider_schema_verified_at')
                ->whereIn('status', ['awaiting_provider', 'retry_scheduled'])
                ->first();

            if (! $submission
                || ($submission->next_attempt_at !== null && now()->lt($submission->next_attempt_at))) {
                return;
            }

            $dispatchStage = 'snapshot_decrypt';
            $snapshotJson = Crypt::decryptString((string) $submission->payload_ciphertext);

            if (! hash_equals((string) $submission->payload_hash, hash('sha256', $snapshotJson))) {
                throw new RuntimeException('The encrypted invoice snapshot failed its integrity check.');
            }

            $dispatchStage = 'snapshot_validation';
            $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);
            $transportProtocolVersion = (string) config('tax.self_tsp.protocol_version', 'RC_TICS.IS_V1.1');
            $invoiceSchemaVersion = (string) config('tax.self_tsp.invoice_schema_version', 'RC_IITP.IS_V7.9');
            $storedInvoiceSchemaVersion = $snapshot['invoice_schema_version']
                ?? $snapshot['provider_schema_version']
                ?? null;
            $invoice = $snapshot['provider_invoice'] ?? null;
            $provenance = $snapshot['provenance'] ?? [];
            $operatorReviewAttested = ($provenance['operator_schema_review_attested'] ?? false) === true
                // Preserve snapshots written before the attestation key was renamed; both legacy flags were set only by the explicit owner/admin action.
                || (($provenance['official_schema_verified'] ?? false) === true
                    && ($provenance['official_schema_verified_by_operator'] ?? false) === true);

            if ($transportProtocolVersion !== 'RC_TICS.IS_V1.1'
                || ! $operatorReviewAttested
                || $storedInvoiceSchemaVersion !== $invoiceSchemaVersion
                || ! is_array($invoice)
                || ! is_array($invoice['header'] ?? null)
                || ! is_array($invoice['body'] ?? null)
                || ! array_is_list($invoice['body'])
                || $invoice['body'] === []) {
                throw new RuntimeException('This internal snapshot has no explicit operator schema-review attestation; dispatch was blocked.');
            }

            $dispatchStage = 'profile_validation';
            $profile = DB::table('tax_invoice_profiles')
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->where('id', $submission->tax_profile_id)
                ->first(['taxpayer_identifier', 'environment', 'provider_key', 'status']);

            $storedTaxpayerId = '';

            if (is_object($profile)) {
                try {
                    $storedTaxpayerId = trim(Crypt::decryptString((string) $profile->taxpayer_identifier));
                } catch (Throwable $exception) {
                    throw new RuntimeException(
                        'The reviewed tax profile identifier could not be decrypted; dispatch was stopped.',
                        previous: $exception,
                    );
                }
            }
            $invoiceTaxpayerId = $invoice['header']['tins'] ?? null;
            $invoiceTaxId = $invoice['header']['taxid'] ?? null;

            if (! $profile
                || $profile->status !== 'ready_for_sandbox'
                || $profile->environment !== config('tax.self_tsp.environment', 'sandbox')
                || $profile->provider_key !== 'unconfigured'
                || $storedTaxpayerId === ''
                || (! is_string($invoiceTaxpayerId) && ! is_int($invoiceTaxpayerId))
                || ! hash_equals($storedTaxpayerId, trim((string) $invoiceTaxpayerId))
                || ! is_string($invoiceTaxId)
                || preg_match('/^[A-Fa-f0-9]{22}$/D', $invoiceTaxId) !== 1
                || ! is_string($submission->provider_tax_id ?? null)
                || ! hash_equals(strtoupper($invoiceTaxId), strtoupper($submission->provider_tax_id))) {
                throw new RuntimeException('The provider invoice seller TIN (tins) must match the reviewed workspace tax profile and taxid must be a valid 22-character invoice identifier.');
            }

            $dispatchStage = 'fiscal_assignment_lookup';
            $assignment = TaxInvoiceOutboxFiscalAssignment::query()
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->where('submission_id', $this->submissionId)
                ->first();

            if (! $assignment) {
                throw new RuntimeException('A fiscal-memory and credential assignment is required before dispatch.');
            }

            $dispatchStage = 'memory_validation';
            $memory = TaxFiscalMemory::query()
                ->where('tenant_id', $this->tenantId)
                ->where('workspace_id', $this->workspaceId)
                ->whereKey($assignment->tax_fiscal_memory_id)
                ->first();

            $dispatchStage = 'credential_validation';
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
                throw new RuntimeException('The assigned fiscal memory or external signing credential is not currently usable.');
            }

            $fiscalId = trim((string) $memory->fiscal_memory_identifier);
            $keyReference = trim((string) $credential->key_reference);
            $signatureKeyId = trim((string) $credential->certificate_serial);

            if ($fiscalId === '' || $keyReference === '' || $signatureKeyId === '') {
                throw new RuntimeException('The fiscal-memory identifier, key reference and certificate serial are required.');
            }

            $dispatchStage = 'certificate_validation';
            $metadata = $certificateInspector->inspect((string) $credential->certificate_pem);

            if (! hash_equals((string) $credential->certificate_fingerprint, $metadata->fingerprint)
                || $metadata->validFrom->isFuture()
                || $metadata->validUntil->isPast()) {
                throw new RuntimeException('The assigned signing certificate is expired or has changed since registration.');
            }

            $dispatchStage = 'key_binding';
            $keyProvider->assertKeyMatchesCertificate($keyReference, (string) $credential->certificate_pem);

            $dispatchStage = 'lifecycle_parent_validation';
            $this->assertLifecycleParent($submission, $snapshot, $invoice);

            // Own the durable lease before any provider round-trip or signing work.
            $dispatchStage = 'dispatch_claim';
            $claim = $claimService->execute($workspace, $this->submissionId, 180);

            if (($claim['status'] ?? null) !== 'claimed') {
                return;
            }

            $dispatchStage = 'server_information_http';
            $serverInformationResponse = $client->getServerInformation($keyReference, $signatureKeyId);

            $dispatchStage = 'server_information_parse';
            $serverInformation = $serverInformationParser->parse($serverInformationResponse);

            $dispatchStage = 'token_acquisition';
            $token = $tokenManager->tokenFor(
                $workspace,
                $fiscalId,
                (string) config('tax.self_tsp.username'),
                $keyReference,
                $signatureKeyId,
            );

            $dispatchStage = 'packet_build';
            $packet = $packetBuilder->build(
                $invoice,
                (string) $submission->invoice_uid,
                $fiscalId,
                $keyReference,
                $serverInformation['publicKey'],
                $serverInformation['encryptionKeyId'],
                (int) $submission->attempts > 0,
                $invoiceSchemaVersion,
            );

            $traceId = (string) Str::uuid();
            $fingerprint = hash('sha256', json_encode([$packet], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            $dispatchStage = 'persist_trace';
            $markDispatched->execute(
                $workspace,
                $claim['attempt_uuid'],
                $claim['lease_token'],
                $traceId,
                $fingerprint,
            );

            $dispatched = true;
            $dispatchStage = 'provider_enqueue';
            $response = $client->enqueueInvoices(
                [$packet],
                $keyReference,
                $signatureKeyId,
                $token,
                false,
                $traceId,
            );
            $dispatchStage = 'receipt_parse';
            $receipts = $responseParser->parse($response, [(string) $submission->invoice_uid]);
            $receipt = $receipts[0];

            if ($receipt['errorCode'] !== null) {
                $recordFailure->execute(
                    $workspace,
                    $claim['attempt_uuid'],
                    $claim['lease_token'],
                    'provider_enqueue_rejected',
                    'Provider declined the asynchronous invoice enqueue request.',
                    false,
                );

                return;
            }

            $dispatchStage = 'receipt_persist';
            $recordReceipt->execute(
                $workspace,
                $claim['attempt_uuid'],
                $claim['lease_token'],
                (string) $submission->invoice_uid,
                (string) $receipt['referenceNumber'],
                $traceId,
            );
        } catch (Throwable $exception) {
            if ($claim !== null && ($claim['status'] ?? null) === 'claimed' && $workspace !== null) {
                try {
                    $failureCode = $dispatched
                        ? 'provider_response_ambiguous'
                        : 'worker_pre_dispatch_failed_'.$dispatchStage;

                    if ($exception instanceof TaxMoadianApiException) {
                        $failureCode .= '_http_'.$exception->httpStatus;
                    }

                    $failureCode = mb_substr(preg_replace('/[^A-Za-z0-9._-]/', '_', $failureCode) ?: 'worker_dispatch_failed', 0, 80);

                    $recordFailure->execute(
                        $workspace,
                        $claim['attempt_uuid'],
                        $claim['lease_token'],
                        $failureCode,
                        $dispatched
                            ? 'The provider request was started but its outcome could not be durably correlated.'
                            : 'The invoice could not be prepared for dispatch; no provider invoice request was started.',
                        ! $dispatched,
                    );
                } catch (Throwable) {
                    // Lease recovery will quarantine a dispatched attempt or recover a pre-dispatch claim.
                }
            }

            Log::warning('Tax invoice dispatch job stopped safely.', [
                'tenant_id' => $this->tenantId,
                'workspace_id' => $this->workspaceId,
                'submission_id' => $this->submissionId,
                'attempt_uuid' => $claim['attempt_uuid'] ?? null,
                'exception' => $exception::class,
            ]);
        } finally {
            $currentTenant->set(null);
        }
    }

    private function assertLifecycleParent(object $submission, array $snapshot, array $invoice): void
    {
        $kind = (string) ($submission->lifecycle_kind ?? 'original');

        if ($kind === 'original' && $submission->related_submission_id === null) {
            return;
        }

        if ($submission->related_submission_id === null) {
            throw new RuntimeException('A lifecycle invoice must reference its accepted original invoice.');
        }

        $parent = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $this->tenantId)
            ->where('workspace_id', $this->workspaceId)
            ->where('id', $submission->related_submission_id)
            ->where('status', 'accepted')
            ->whereNotNull('confirmed_at')
            ->whereNotNull('provider_confirmation_reference_id')
            ->first();

        if (! $parent || ($parent->lifecycle_kind ?? 'original') === 'cancellation') {
            throw new RuntimeException('A lifecycle invoice can only be sent against an accepted, non-voided reference invoice.');
        }

        $parentJson = Crypt::decryptString((string) $parent->payload_ciphertext);

        if (! hash_equals((string) $parent->payload_hash, hash('sha256', $parentJson))) {
            throw new RuntimeException('The original accepted invoice snapshot failed its integrity check.');
        }

        $parentPayload = json_decode($parentJson, true, 512, JSON_THROW_ON_ERROR);
        $originalTaxId = $parentPayload['provider_invoice']['header']['taxid']
            ?? $parentPayload['header']['taxid']
            ?? null;

        $originalTin = $parentPayload['provider_invoice']['header']['tins']
            ?? $parentPayload['header']['tins']
            ?? null;
        $childTin = $invoice['header']['tins'] ?? null;
        $referencedTaxId = $invoice['header']['irtaxid'] ?? null;
        $childTaxId = $invoice['header']['taxid'] ?? null;
        $subject = (string) ($submission->official_subject_code ?? '');

        if (! is_string($originalTaxId)
            || preg_match('/^[A-Fa-f0-9]{22}$/D', $originalTaxId) !== 1
            || ! is_string($referencedTaxId)
            || ! hash_equals(strtoupper($originalTaxId), strtoupper(trim($referencedTaxId)))
            || ! is_string($childTaxId)
            || preg_match('/^[A-Fa-f0-9]{22}$/D', $childTaxId) !== 1
            || hash_equals(strtoupper($originalTaxId), strtoupper($childTaxId))
            || ! is_string($originalTin)
            || ! is_string($childTin)
            || ! hash_equals(trim($originalTin), trim($childTin))
            || ! is_string($parent->provider_tax_id ?? null)
            || ! hash_equals(strtoupper($originalTaxId), strtoupper($parent->provider_tax_id))
            || (string) ($invoice['header']['ins'] ?? '') !== $subject
            || ! in_array($subject, ['2', '3', '4'], true)) {
            throw new RuntimeException('The lifecycle invoice must have a new 22-character taxid and reference the exact accepted parent with the correct subject code.');
        }

        if (($snapshot['related_submission_id'] ?? (int) $submission->related_submission_id) !== (int) $parent->id) {
            throw new RuntimeException('The lifecycle snapshot parent reference does not match its stored outbox relation.');
        }
    }
}
