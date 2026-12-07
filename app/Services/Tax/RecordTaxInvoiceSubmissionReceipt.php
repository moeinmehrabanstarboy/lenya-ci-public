<?php

namespace App\Services\Tax;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class RecordTaxInvoiceSubmissionReceipt
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {}

    /**
     * Persist one validated asynchronous receipt in the matching tenant/workspace outbox.
     *
     * @param  array{uid: string, referenceNumber: ?string, errorCode: ?string, errorDetail: ?string}  $receipt
     */
    public function execute(Workspace $workspace, array $receipt): void
    {
        $tenant = $this->currentTenant->require();
        $uid = $receipt['uid'] ?? null;
        $referenceNumber = $receipt['referenceNumber'] ?? null;
        $errorCode = $receipt['errorCode'] ?? null;
        $errorDetail = $receipt['errorDetail'] ?? null;

        if (! is_string($uid) || ! Str::isUuid($uid)) {
            throw new InvalidArgumentException('A valid invoice UID is required for receipt persistence.');
        }

        if ($referenceNumber !== null && (! is_string($referenceNumber) || ! Str::isUuid($referenceNumber))) {
            throw new InvalidArgumentException('The provider receipt reference number is invalid.');
        }

        if ($errorCode !== null && (! is_string($errorCode) || $errorCode === '' || strlen($errorCode) > 80)) {
            throw new InvalidArgumentException('The provider error code is invalid.');
        }

        if ($errorDetail !== null && ! is_string($errorDetail)) {
            throw new InvalidArgumentException('The provider error details are invalid.');
        }

        $failed = $errorCode !== null;

        if (! $failed && $referenceNumber === null) {
            throw new InvalidArgumentException('A successful provider receipt must include a reference number.');
        }

        DB::transaction(function () use (
            $tenant,
            $workspace,
            $uid,
            $referenceNumber,
            $errorCode,
            $errorDetail,
            $failed,
        ): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $submission = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('invoice_uid', $uid)
                ->lockForUpdate()
                ->first();

            if (! $submission) {
                throw new RuntimeException('The Self-TSP receipt UID does not match an outbox record in the active tenant.');
            }

            if (! in_array((string) $submission->provider_key, ['unconfigured', 'self-tsp-v1.1'], true)) {
                throw new RuntimeException('The receipt provider does not own this tax invoice outbox record.');
            }

            if ($submission->status === 'cancelled'
                || $submission->cancelled_at !== null
                || $submission->confirmed_at !== null) {
                throw new RuntimeException('A cancelled or finalized tax invoice cannot accept a new enqueue receipt.');
            }

            if ($submission->provider_tracking_id !== null) {
                if ($referenceNumber !== null && ! hash_equals((string) $submission->provider_tracking_id, $referenceNumber)) {
                    throw new RuntimeException('The provider returned a different receipt reference for an already tracked invoice UID.');
                }

                if ($failed) {
                    throw new RuntimeException('A failed enqueue response cannot replace an already persisted successful provider receipt.');
                }

                if (in_array((string) $submission->status, ['queued', 'submitted', 'accepted'], true)) {
                    return;
                }
            }

            if (! in_array((string) $submission->status, ['awaiting_provider', 'failed', 'queued', 'submitted'], true)) {
                throw new RuntimeException('The tax invoice outbox state does not allow an enqueue receipt transition.');
            }

            $fromStatus = (string) $submission->status;
            $toStatus = $failed ? 'failed' : 'queued';
            $safeDetail = $this->safeText($errorDetail, 500);

            if ($fromStatus === $toStatus
                && ($failed
                    ? (string) ($submission->last_error_code ?? '') === (string) $errorCode
                    : $submission->provider_tracking_id !== null)) {
                return;
            }

            DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submission->id)
                ->update([
                    'status' => $toStatus,
                    'provider_key' => 'self-tsp-v1.1',
                    'provider_tracking_id' => $referenceNumber ?? $submission->provider_tracking_id,
                    'attempts' => DB::raw('attempts + 1'),
                    'submitted_at' => $failed ? $submission->submitted_at : ($submission->submitted_at ?? now()),
                    'last_error_code' => $failed ? $errorCode : null,
                    'last_error_message' => $failed ? $safeDetail : null,
                    'updated_at' => now(),
                ]);

            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submission->id,
                'event_key' => $failed ? 'provider_enqueue_failed' : 'provider_queued',
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'response_code' => $failed ? $errorCode : 'receipt_received',
                'response_summary' => $failed
                    ? 'پذیرش بسته در لایه دریافت سامانه مؤدیان ناموفق بود.'
                    : 'بسته توسط درگاه دریافت شد و در صف پردازش سامانه مؤدیان قرار گرفت.',
                'actor_user_id' => null,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function safeText(?string $value, int $limit): ?string
    {
        if ($value === null) {
            return null;
        }

        $safe = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';

        return mb_substr(trim($safe), 0, $limit);
    }
}
