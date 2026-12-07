<?php

namespace App\\Services\\Tax;

use App\\Models\\Workspace;
use App\\Support\\Tenancy\\CurrentTenant;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
use RuntimeException;

final class RecordTaxInvoiceAttemptReceipt
{
    public function __construct(private readonly CurrentTenant $currentTenant) {}

    /** Correlate an asynchronous enqueue receipt to the exact durable dispatch attempt. */
    public function execute(
        Workspace $workspace,
        string $attemptUuid,
        string $leaseToken,
        string $invoiceUid,
        string $providerReference,
        ?string $requestTraceId = null,
    ): void {
        if (!Str::isUuid($attemptUuid) || !Str::isUuid($invoiceUid) || !Str::isUuid($providerReference)) {
            throw new \\InvalidArgumentException('Attempt, invoice and provider references must be UUIDs.');
        }
        if ($requestTraceId !== null && (trim($requestTraceId) === '' || strlen($requestTraceId) > 100)) {
            throw new \\InvalidArgumentException('The request trace identifier is invalid.');
        }

        $tenant = $this->currentTenant->require();
        DB::transaction(function () use ($tenant, $workspace, $attemptUuid, $leaseToken, $invoiceUid, $providerReference, $requestTraceId): void {
            $lockedWorkspace = Workspace::query()->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            $attempt = DB::table('tax_invoice_submission_attempts')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())->where('attempt_uuid', $attemptUuid)
                ->lockForUpdate()->first();

            if (!$attempt || !hash_equals((string) $attempt->lease_token, $leaseToken)
                || !in_array((string) $attempt->status, ['claimed', 'dispatching'], true)
                || $attempt->lease_expires_at === null
                || now()->greaterThanOrEqualTo($attempt->lease_expires_at)) {
                throw new RuntimeException('The receipt does not match an active dispatch attempt lease.');
            }

            $submission = DB::table('tax_invoice_outbox')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())->where('id', $attempt->submission_id)
                ->lockForUpdate()->first();
            if (!$submission || !hash_equals((string) $submission->dispatch_lease_token, $leaseToken)
                || !hash_equals((string) $submission->invoice_uid, $invoiceUid)
                || !hash_equals((string) $submission->payload_hash, (string) $attempt->payload_hash)) {
                throw new RuntimeException('The receipt UID or snapshot does not match the leased outbox attempt.');
            }

            if ($requestTraceId !== null && $attempt->request_trace_id !== null
                && !hash_equals((string) $attempt->request_trace_id, $requestTraceId)) {
                throw new RuntimeException('The receipt request trace does not match the dispatch attempt.');
            }

            DB::table('tax_invoice_submission_attempts')->where('id', $attempt->id)->update([
                'status' => 'succeeded',
                'request_trace_id' => $requestTraceId ?? $attempt->request_trace_id,
                'provider_tracking_id' => $providerReference,
                'response_code' => 'receipt_received',
                'dispatched_at' => $attempt->dispatched_at ?? now(),
                'completed_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tax_invoice_outbox')->where('id', $submission->id)->update([
                'status' => 'queued',
                'provider_key' => 'self-tsp-v1.1',
                'provider_tracking_id' => $providerReference,
                'submitted_at' => $submission->submitted_at ?? now(),
                'dispatch_lease_token' => null,
                'dispatch_locked_until' => null,
                'next_attempt_at' => null,
                'last_error_code' => null,
                'last_error_message' => null,
                'updated_at' => now(),
            ]);
            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submission->id,
                'event_key' => 'provider_queued',
                'from_status' => (string) $submission->status,
                'to_status' => 'queued',
                'response_code' => 'receipt_received',
                'response_summary' => 'پاسخ دریافت به تلاش ارسال مشخص متصل و ثبت شد.',
                'actor_user_id' => null,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }
}
