<?php

namespace App\Services\Tax;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

final class RecordTaxInvoiceSubmissionInquiry
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {}

    /**
     * Persist one parsed INQUIRY_RESULT item without allowing stale status regression.
     *
     * @param array{
     *   uid: string,
     *   referenceNumber: ?string,
     *   status: string,
     *   taxResult: ?string,
     *   confirmationReferenceId: ?string,
     *   packetType: ?string,
     *   fiscalId: ?string
     * } $result
     */
    /**
     * @deprecated Provider inquiry updates must be bound to a concrete attempt UUID.
     * Use RecordTaxInvoiceAttemptInquiry or ResolveTaxInvoiceAttemptReconciliation.
     */
    public function execute(Workspace $workspace, array $result): void
    {
        throw new LogicException('Uncorrelated invoice-UID inquiry persistence is disabled; use an attempt-correlated inquiry service.');
        $tenant = $this->currentTenant->require();
        $uid = $result['uid'] ?? null;
        $referenceNumber = $result['referenceNumber'] ?? null;
        $providerStatus = $result['status'] ?? null;
        $taxResult = $result['taxResult'] ?? null;
        $confirmationReferenceId = $result['confirmationReferenceId'] ?? null;

        if (! is_string($uid) || ! Str::isUuid($uid)) {
            throw new InvalidArgumentException('A valid invoice UID is required for status persistence.');
        }

        if ($referenceNumber !== null && (! is_string($referenceNumber) || ! Str::isUuid($referenceNumber))) {
            throw new InvalidArgumentException('The provider receipt reference number is invalid.');
        }

        if (! is_string($providerStatus) || ! in_array($providerStatus, ['PENDING', 'SUCCESS', 'FAILED'], true)) {
            throw new InvalidArgumentException('The provider invoice status is unsupported.');
        }

        if ($providerStatus === 'SUCCESS' && $taxResult !== 'SUCCESS') {
            throw new InvalidArgumentException('A successful invoice inquiry must contain taxResult=SUCCESS.');
        }

        if ($confirmationReferenceId !== null
            && (! is_string($confirmationReferenceId) || ! Str::isUuid($confirmationReferenceId))) {
            throw new InvalidArgumentException('The provider confirmation reference is invalid.');
        }

        if ($providerStatus === 'SUCCESS' && $confirmationReferenceId === null) {
            throw new InvalidArgumentException('A successful tax acceptance must include its confirmation reference ID.');
        }

        $targetStatus = match ($providerStatus) {
            'PENDING' => 'submitted',
            'SUCCESS' => 'accepted',
            'FAILED' => 'rejected_by_provider',
        };

        DB::transaction(function () use (
            $tenant,
            $workspace,
            $uid,
            $referenceNumber,
            $providerStatus,
            $taxResult,
            $confirmationReferenceId,
            $targetStatus,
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
                throw new RuntimeException('The inquiry UID does not match an outbox record in the active tenant.');
            }

            if (! in_array((string) $submission->provider_key, ['unconfigured', 'self-tsp-v1.1'], true)) {
                throw new RuntimeException('The inquiry provider does not own this tax invoice outbox record.');
            }

            $storedConfirmationReferenceId = $submission->provider_confirmation_reference_id ?? null;

            if ($storedConfirmationReferenceId !== null
                && $confirmationReferenceId !== null
                && ! hash_equals((string) $storedConfirmationReferenceId, $confirmationReferenceId)) {
                throw new RuntimeException('The provider returned a different confirmation reference for an already confirmed invoice.');
            }

            if ($submission->status === 'cancelled' || $submission->cancelled_at !== null) {
                throw new RuntimeException('A locally cancelled invoice cannot be updated from a provider inquiry.');
            }

            if ($referenceNumber !== null
                && $submission->provider_tracking_id !== null
                && ! hash_equals((string) $submission->provider_tracking_id, $referenceNumber)) {
                throw new RuntimeException('The inquiry receipt reference does not match the outbox tracking identifier.');
            }

            $currentStatus = (string) $submission->status;

            if (in_array($currentStatus, ['accepted', 'rejected_by_provider'], true)) {
                if ($currentStatus === $targetStatus) {
                    if ($currentStatus === 'accepted'
                        && $storedConfirmationReferenceId === null
                        && $confirmationReferenceId !== null) {
                        DB::table('tax_invoice_outbox')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $lockedWorkspace->getKey())
                            ->where('id', $submission->id)
                            ->update([
                                'provider_confirmation_reference_id' => $confirmationReferenceId,
                                'updated_at' => now(),
                            ]);
                    }

                    return;
                }

                throw new RuntimeException('A terminal tax-invoice status cannot be overwritten by a contradictory inquiry result.');
            }

            if (! in_array($currentStatus, ['awaiting_provider', 'failed', 'queued', 'submitted'], true)) {
                throw new RuntimeException('The tax invoice outbox state does not allow a provider inquiry transition.');
            }

            if ($currentStatus === $targetStatus
                && ($referenceNumber === null || $submission->provider_tracking_id === $referenceNumber)
                && ($providerStatus !== 'FAILED' || (string) ($submission->last_error_code ?? '') === (string) ($taxResult ?? ''))) {
                return;
            }

            $safeTaxResult = $this->safeText($taxResult, 500);
            $errorCode = $providerStatus === 'FAILED'
                ? $this->safeCode($taxResult)
                : null;
            $errorMessage = $providerStatus === 'FAILED'
                ? ($safeTaxResult ?? 'صورتحساب توسط سامانه مؤدیان رد شد.')
                : null;

            DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submission->id)
                ->update([
                    'status' => $targetStatus,
                    'provider_key' => 'self-tsp-v1.1',
                    'provider_tracking_id' => $referenceNumber ?? $submission->provider_tracking_id,
                    'provider_confirmation_reference_id' => $confirmationReferenceId ?? $submission->provider_confirmation_reference_id,
                    'submitted_at' => in_array($targetStatus, ['submitted', 'accepted', 'rejected_by_provider'], true)
                        ? ($submission->submitted_at ?? now())
                        : $submission->submitted_at,
                    'confirmed_at' => $targetStatus === 'accepted' ? ($submission->confirmed_at ?? now()) : null,
                    'last_error_code' => $errorCode,
                    'last_error_message' => $errorMessage,
                    'updated_at' => now(),
                ]);

            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submission->id,
                'event_key' => match ($providerStatus) {
                    'PENDING' => 'provider_status_pending',
                    'SUCCESS' => 'provider_tax_accepted',
                    'FAILED' => 'provider_tax_rejected',
                },
                'from_status' => $currentStatus,
                'to_status' => $targetStatus,
                'response_code' => $providerStatus === 'FAILED' ? $errorCode : $providerStatus,
                'response_summary' => match ($providerStatus) {
                    'PENDING' => 'سامانه مؤدیان هنوز در حال پردازش صورتحساب است.',
                    'SUCCESS' => 'سامانه مؤدیان پذیرش نهایی صورتحساب را تأیید کرد.',
                    'FAILED' => 'سامانه مؤدیان صورتحساب را رد کرد؛ علت در کد نتیجه ثبت شد.',
                },
                'actor_user_id' => null,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function safeCode(?string $value): string
    {
        if ($value === null) {
            return 'provider_rejected';
        }

        $code = preg_replace('/[^A-Za-z0-9._-]/', '_', $value) ?? '';

        return $code === '' ? 'provider_rejected' : mb_substr($code, 0, 80);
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
