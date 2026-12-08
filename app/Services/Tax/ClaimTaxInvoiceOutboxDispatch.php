<?php

namespace App\Services\Tax;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class ClaimTaxInvoiceOutboxDispatch
{
    public function __construct(private readonly CurrentTenant $currentTenant) {}

    /** Claim one outbox row and create a durable lease; this method never sends HTTP. */
    public function execute(Workspace $workspace, int $submissionId, int $leaseSeconds = 120): array
    {
        if (! (bool) config('tax.self_tsp.enabled', false)
            || ! (bool) config('tax.self_tsp.protocol_approved', false)) {
            throw new RuntimeException('Tax dispatch is disabled until the current protocol is explicitly approved.');
        }

        $tenant = $this->currentTenant->require();
        $leaseSeconds = max(30, min(600, $leaseSeconds));

        return DB::transaction(function () use ($tenant, $workspace, $submissionId, $leaseSeconds): array {
            $lockedWorkspace = Workspace::query()->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            $row = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submissionId)->lockForUpdate()->first();

            if (! $row) {
                throw new RuntimeException('The tax invoice outbox record was not found in the active workspace.');
            }

            if (! in_array((string) $row->status, ['awaiting_provider', 'retry_scheduled'], true)
                || (string) $row->provider_key !== 'unconfigured'
                || $row->dead_lettered_at !== null
                || ($row->next_attempt_at !== null && now()->lt($row->next_attempt_at))) {
                throw new RuntimeException('This tax invoice is not currently eligible for dispatch.');
            }

            if ($row->dispatch_locked_until !== null && now()->lt($row->dispatch_locked_until)) {
                throw new RuntimeException('Another worker currently owns the dispatch lease.');
            }

            if ($row->dispatch_lease_token !== null) {
                $expiredAttempt = DB::table('tax_invoice_submission_attempts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('submission_id', $submissionId)
                    ->where('lease_token', $row->dispatch_lease_token)
                    ->lockForUpdate()
                    ->first();

                if ($expiredAttempt && $expiredAttempt->status === 'dispatching') {
                    DB::table('tax_invoice_submission_attempts')->where('id', $expiredAttempt->id)->update([
                        'status' => 'reconciliation_required',
                        'completed_at' => now(),
                        'error_code' => 'dispatch_outcome_unknown',
                        'error_message' => 'The worker lease expired after dispatch began; automatic resend is blocked to prevent duplicate invoices.',
                        'updated_at' => now(),
                    ]);
                    DB::table('tax_invoice_outbox')->where('id', $submissionId)->update([
                        'status' => 'reconciliation_required',
                        'dispatch_lease_token' => null,
                        'dispatch_locked_until' => null,
                        'last_error_code' => 'dispatch_outcome_unknown',
                        'last_error_message' => 'ارسال آغاز شده اما نتیجه آن نامشخص است؛ ارسال مجدد خودکار مسدود شد.',
                        'updated_at' => now(),
                    ]);
                    DB::table('tax_invoice_outbox_events')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $lockedWorkspace->getKey(),
                        'submission_id' => $submissionId,
                        'event_key' => 'dispatch_reconciliation_required',
                        'from_status' => (string) $row->status,
                        'to_status' => 'reconciliation_required',
                        'response_code' => 'dispatch_outcome_unknown',
                        'response_summary' => 'نتیجه ارسال نامشخص است؛ برای جلوگیری از صورتحساب تکراری، تلاش خودکار متوقف شد.',
                        'actor_user_id' => null,
                        'occurred_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return ['status' => 'reconciliation_required', 'submission_id' => $submissionId];
                }

                if ($expiredAttempt && $expiredAttempt->status === 'claimed') {
                    $delay = min(21600, 30 * (2 ** min(10, (int) $expiredAttempt->attempt_number - 1)));
                    $retryAt = now()->addSeconds($delay);
                    DB::table('tax_invoice_submission_attempts')->where('id', $expiredAttempt->id)->update([
                        'status' => 'lease_expired',
                        'completed_at' => now(),
                        'next_retry_at' => $retryAt,
                        'error_code' => 'lease_expired',
                        'error_message' => 'Worker lease expired before dispatch began.',
                        'updated_at' => now(),
                    ]);
                    DB::table('tax_invoice_outbox')->where('id', $submissionId)->update([
                        'status' => 'retry_scheduled',
                        'next_attempt_at' => $retryAt,
                        'dispatch_lease_token' => null,
                        'dispatch_locked_until' => null,
                        'last_error_code' => 'lease_expired',
                        'last_error_message' => 'Worker lease expired before dispatch began.',
                        'updated_at' => now(),
                    ]);
                    DB::table('tax_invoice_outbox_events')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $lockedWorkspace->getKey(),
                        'submission_id' => $submissionId,
                        'event_key' => 'dispatch_retry_scheduled',
                        'from_status' => (string) $row->status,
                        'to_status' => 'retry_scheduled',
                        'response_code' => 'lease_expired',
                        'response_summary' => 'قفل پیش از شروع ارسال منقضی شد؛ تلاش مجدد با تأخیر افزایشی زمان‌بندی شد.',
                        'actor_user_id' => null,
                        'occurred_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return ['status' => 'retry_scheduled', 'submission_id' => $submissionId, 'next_attempt_at' => $retryAt->toIso8601String()];
                }
            }

            $count = (int) DB::table('tax_invoice_submission_attempts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('submission_id', $submissionId)->count();

            if ($count >= (int) $row->max_attempts) {
                DB::table('tax_invoice_outbox')->where('id', $submissionId)->update([
                    'status' => 'dead_letter',
                    'dead_lettered_at' => now(),
                    'dispatch_lease_token' => null,
                    'dispatch_locked_until' => null,
                    'updated_at' => now(),
                ]);

                DB::table('tax_invoice_outbox_events')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'submission_id' => $submissionId,
                    'event_key' => 'dispatch_dead_lettered',
                    'from_status' => (string) $row->status,
                    'to_status' => 'dead_letter',
                    'response_code' => 'max_attempts_exceeded',
                    'response_summary' => 'حداکثر تعداد تلاش ارسال به پایان رسید.',
                    'actor_user_id' => null,
                    'occurred_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return ['status' => 'dead_letter', 'submission_id' => $submissionId];
            }

            $token = (string) Str::uuid();
            $attemptUuid = (string) Str::uuid();
            $attemptNumber = $count + 1;
            $expiresAt = now()->addSeconds($leaseSeconds);

            DB::table('tax_invoice_submission_attempts')->insert([
                'attempt_uuid' => $attemptUuid,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submissionId,
                'attempt_number' => $attemptNumber,
                'status' => 'claimed',
                'lease_token' => $token,
                'payload_hash' => (string) $row->payload_hash,
                'available_at' => now(),
                'claimed_at' => now(),
                'lease_expires_at' => $expiresAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tax_invoice_outbox')->where('id', $submissionId)->update([
                'dispatch_lease_token' => $token,
                'dispatch_locked_until' => $expiresAt,
                'attempts' => $attemptNumber,
                'updated_at' => now(),
            ]);

            return [
                'status' => 'claimed',
                'attempt_uuid' => $attemptUuid,
                'attempt_number' => $attemptNumber,
                'lease_token' => $token,
                'lease_expires_at' => $expiresAt->toIso8601String(),
                'payload_hash' => (string) $row->payload_hash,
                'submission_id' => $submissionId,
            ];
        }, 3);
    }
}
