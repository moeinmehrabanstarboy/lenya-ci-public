<?php

namespace App\Services\Tax;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class RecordTaxInvoiceDispatchFailure
{
    public function __construct(private readonly CurrentTenant $currentTenant) {}

    public function execute(
        Workspace $workspace,
        string $attemptUuid,
        string $leaseToken,
        string $errorCode,
        string $errorMessage,
        bool $retryable,
    ): array {
        if ($errorCode === '' || strlen($errorCode) > 80 || strlen($errorMessage) > 2000) {
            throw new InvalidArgumentException('Dispatch failure details are invalid.');
        }

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $attemptUuid, $leaseToken, $errorCode, $errorMessage, $retryable): array {
            $lockedWorkspace = Workspace::query()->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            $attempt = DB::table('tax_invoice_submission_attempts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('attempt_uuid', $attemptUuid)->lockForUpdate()->first();

            if (! $attempt || ! hash_equals((string) $attempt->lease_token, $leaseToken)) {
                throw new RuntimeException('The dispatch attempt lease is invalid or no longer owned by this worker.');
            }
            if ($attempt->lease_expires_at === null || now()->greaterThanOrEqualTo($attempt->lease_expires_at)) {
                throw new RuntimeException('The dispatch attempt lease has expired.');
            }
            if (! in_array((string) $attempt->status, ['claimed', 'dispatching'], true)) {
                throw new RuntimeException('A completed dispatch attempt cannot be changed.');
            }

            $submission = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $attempt->submission_id)->lockForUpdate()->first();
            if (! $submission || ! hash_equals((string) $submission->dispatch_lease_token, $leaseToken)) {
                throw new RuntimeException('The outbox dispatch lease has expired or been replaced.');
            }

            $maxAttempts = (int) $submission->max_attempts;
            $normalizedErrorCode = strtolower(trim($errorCode));
            $ambiguousOutcome = in_array($normalizedErrorCode, [
                'network_timeout',
                'read_timeout',
                'connection_reset',
                'connection_lost',
                'empty_response',
                'provider_response_ambiguous',
                'provider_response_unparseable',
            ], true)
                || str_starts_with($normalizedErrorCode, 'provider_response_ambiguous_')
                || str_starts_with($normalizedErrorCode, 'provider_response_unparseable_');
            $reconciliationRequired = $attempt->status === 'dispatching' && $ambiguousOutcome;
            $dead = ! $reconciliationRequired
                && (! $retryable || (int) $attempt->attempt_number >= $maxAttempts);
            $delay = min(21600, 30 * (2 ** min(10, (int) $attempt->attempt_number - 1)));
            $retryAt = ($dead || $reconciliationRequired) ? null : now()->addSeconds($delay);
            $safeMessage = mb_substr(trim(preg_replace('/[\\x00-\\x1F\\x7F]/u', ' ', $errorMessage) ?? ''), 0, 500);

            DB::table('tax_invoice_submission_attempts')->where('id', $attempt->id)->update([
                'status' => $reconciliationRequired ? 'reconciliation_required' : ($dead ? 'dead_letter' : 'failed'),
                'error_code' => $errorCode,
                'error_message' => $safeMessage,
                'completed_at' => now(),
                'next_retry_at' => $retryAt,
                'updated_at' => now(),
            ]);
            DB::table('tax_invoice_outbox')->where('id', $submission->id)->update([
                'status' => $reconciliationRequired ? 'reconciliation_required' : ($dead ? 'dead_letter' : 'retry_scheduled'),
                'next_attempt_at' => $retryAt,
                'dead_lettered_at' => $dead ? now() : null,
                'dispatch_lease_token' => null,
                'dispatch_locked_until' => null,
                'last_error_code' => $errorCode,
                'last_error_message' => $safeMessage,
                'updated_at' => now(),
            ]);
            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submission->id,
                'event_key' => $reconciliationRequired ? 'dispatch_reconciliation_required' : ($dead ? 'dispatch_dead_lettered' : 'dispatch_retry_scheduled'),
                'from_status' => (string) $submission->status,
                'to_status' => $reconciliationRequired ? 'reconciliation_required' : ($dead ? 'dead_letter' : 'retry_scheduled'),
                'response_code' => $errorCode,
                'response_summary' => $reconciliationRequired
                    ? 'نتیجه ارسال نامشخص است؛ برای جلوگیری از صورتحساب تکراری، ارسال مجدد خودکار مسدود شد.'
                    : ($dead ? 'ارسال در صف خطاهای نهایی قرار گرفت.' : 'ارسال برای تلاش مجدد زمان‌بندی شد.'),
                'actor_user_id' => null,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'status' => $reconciliationRequired ? 'reconciliation_required' : ($dead ? 'dead_letter' : 'retry_scheduled'),
                'next_attempt_at' => $retryAt?->toIso8601String(),
            ];
        }, 3);
    }
}
