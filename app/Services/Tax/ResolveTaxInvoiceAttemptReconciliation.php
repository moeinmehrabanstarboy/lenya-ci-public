<?php

namespace App\Services\Tax;

use App\Models\TaxFiscalMemory;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class ResolveTaxInvoiceAttemptReconciliation
{
    public function __construct(private readonly CurrentTenant $currentTenant) {}

    public function execute(Workspace $workspace, string $attemptUuid, array $result): string
    {
        if (! Str::isUuid($attemptUuid)
            || ! is_string($result['uid'] ?? null)
            || ! Str::isUuid($result['uid'])
            || ! in_array($result['status'] ?? null, ['PENDING', 'SUCCESS', 'FAILED'], true)) {
            throw new InvalidArgumentException('The reconciliation attempt or provider result is invalid.');
        }

        if (($result['referenceNumber'] ?? null) !== null
            && (! is_string($result['referenceNumber']) || ! Str::isUuid($result['referenceNumber']))) {
            throw new InvalidArgumentException('The reconciliation provider reference is invalid.');
        }

        if (($result['confirmationReferenceId'] ?? null) !== null
            && (! is_string($result['confirmationReferenceId']) || ! Str::isUuid($result['confirmationReferenceId']))) {
            throw new InvalidArgumentException('The reconciliation confirmation reference is invalid.');
        }

        if ($result['status'] === 'SUCCESS'
            && (($result['taxResult'] ?? null) !== 'SUCCESS'
                || ! is_string($result['confirmationReferenceId'] ?? null))) {
            throw new InvalidArgumentException('A successful reconciliation requires taxResult=SUCCESS and a confirmation reference.');
        }

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $attemptUuid, $result): string {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $attempt = DB::table('tax_invoice_submission_attempts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('attempt_uuid', $attemptUuid)
                ->lockForUpdate()
                ->first();

            if (! $attempt
                || ! in_array((string) $attempt->status, ['reconciliation_required', 'succeeded'], true)
                || $attempt->dispatched_at === null
                || ! is_string($attempt->request_trace_id)
                || trim($attempt->request_trace_id) === '') {
                throw new RuntimeException('The selected attempt is not eligible for an attempt-correlated provider inquiry.');
            }

            $submission = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $attempt->submission_id)
                ->lockForUpdate()
                ->first();

            $ambiguous = $attempt->status === 'reconciliation_required';
            $allowedOutboxStates = $ambiguous ? ['reconciliation_required'] : ['queued', 'submitted'];

            if (! $submission
                || ! in_array((string) $submission->status, $allowedOutboxStates, true)
                || ! hash_equals((string) $submission->invoice_uid, $result['uid'])) {
                throw new RuntimeException('The provider inquiry does not match the outbox state and UID belonging to this attempt.');
            }

            $assignment = DB::table('tax_invoice_outbox_fiscal_assignments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('submission_id', $submission->id)
                ->first();

            if (! $assignment) {
                throw new RuntimeException('The attempt has no immutable fiscal-memory assignment.');
            }

            $memory = TaxFiscalMemory::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($assignment->tax_fiscal_memory_id)
                ->first();

            if (! $memory || ! is_string($result['fiscalId'] ?? null)
                || ! hash_equals(trim((string) $memory->fiscal_memory_identifier), trim($result['fiscalId']))) {
                throw new RuntimeException('The provider inquiry fiscal ID does not match the fiscal memory assigned to this submission.');
            }

            $reference = $result['referenceNumber'] ?? null;
            $storedReference = $attempt->provider_tracking_id;

            if ($storedReference !== null && $reference !== null
                && ! hash_equals((string) $storedReference, $reference)) {
                throw new RuntimeException('The provider inquiry reference conflicts with the receipt reference stored on this attempt.');
            }

            $resolvedReference = $reference ?? $storedReference;

            if ($submission->provider_tracking_id !== null
                && $resolvedReference !== null
                && ! hash_equals((string) $submission->provider_tracking_id, $resolvedReference)) {
                throw new RuntimeException('The provider inquiry reference conflicts with the outbox-level receipt reference.');
            }

            if ($result['status'] !== 'PENDING' && $resolvedReference === null) {
                throw new RuntimeException('A final provider decision cannot be reconciled without a matching provider reference.');
            }

            if (($result['packetType'] ?? null) !== null && $result['packetType'] !== 'INVOICE.V01') {
                throw new RuntimeException('The provider inquiry result belongs to a different packet type.');
            }

            if ($result['status'] === 'PENDING') {
                $nextInquiryAt = now()->addMinutes(5);

                DB::table('tax_invoice_submission_attempts')->where('id', $attempt->id)->update([
                    'provider_tracking_id' => $resolvedReference,
                    'response_code' => 'PENDING',
                    'next_inquiry_at' => $nextInquiryAt,
                    'updated_at' => now(),
                ]);

                DB::table('tax_invoice_outbox')->where('id', $submission->id)->update([
                    'provider_tracking_id' => $resolvedReference ?? $submission->provider_tracking_id,
                    'last_error_code' => $ambiguous ? 'provider_processing_pending' : null,
                    'last_error_message' => $ambiguous ? 'سامانه هنوز نتیجه نهایی این تلاش را اعلام نکرده است.' : null,
                    'updated_at' => now(),
                ]);

                $this->appendEvent(
                    $tenant->getKey(),
                    $lockedWorkspace->getKey(),
                    $submission,
                    $ambiguous ? 'reconciliation_pending' : 'provider_inquiry_pending',
                    (string) $submission->status,
                    'PENDING',
                );

                return 'pending';
            }

            $accepted = $result['status'] === 'SUCCESS';
            $submissionStatus = $accepted ? 'accepted' : 'rejected_by_provider';
            $attemptStatus = $accepted ? 'provider_accepted' : 'provider_rejected';
            $errorCode = $accepted
                ? null
                : mb_substr(preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($result['taxResult'] ?? 'provider_rejected')) ?: 'provider_rejected', 0, 80);
            $confirmationReference = $accepted ? (string) $result['confirmationReferenceId'] : null;

            if ($submission->provider_confirmation_reference_id !== null
                && $accepted
                && ! hash_equals((string) $submission->provider_confirmation_reference_id, $confirmationReference)) {
                throw new RuntimeException('The provider acceptance confirmation conflicts with the already recorded confirmation.');
            }

            DB::table('tax_invoice_submission_attempts')->where('id', $attempt->id)->update([
                'status' => $attemptStatus,
                'provider_tracking_id' => $resolvedReference,
                'provider_confirmation_reference_id' => $confirmationReference,
                'response_code' => $result['status'],
                'error_code' => $errorCode,
                'error_message' => $accepted ? null : 'صورتحساب طبق پاسخ نهایی سامانه مؤدیان رد شده است.',
                'next_inquiry_at' => null,
                'completed_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tax_invoice_outbox')->where('id', $submission->id)->update([
                'status' => $submissionStatus,
                'provider_key' => 'self-tsp-v1.1',
                'provider_tracking_id' => $resolvedReference,
                'provider_confirmation_reference_id' => $confirmationReference ?? $submission->provider_confirmation_reference_id,
                'confirmed_at' => $accepted ? ($submission->confirmed_at ?? now()) : null,
                'last_error_code' => $errorCode,
                'last_error_message' => $accepted ? null : 'صورتحساب توسط سامانه مؤدیان رد شد.',
                'dispatch_lease_token' => null,
                'dispatch_locked_until' => null,
                'next_attempt_at' => null,
                'updated_at' => now(),
            ]);

            $this->appendEvent(
                $tenant->getKey(),
                $lockedWorkspace->getKey(),
                $submission,
                $accepted ? ($ambiguous ? 'reconciliation_accepted' : 'provider_tax_accepted') : ($ambiguous ? 'reconciliation_rejected' : 'provider_tax_rejected'),
                $submissionStatus,
                $result['status'],
            );

            return $submissionStatus;
        }, 3);
    }

    private function appendEvent(int $tenantId, int $workspaceId, object $submission, string $eventKey, string $toStatus, string $code): void
    {
        DB::table('tax_invoice_outbox_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'submission_id' => $submission->id,
            'event_key' => $eventKey,
            'from_status' => (string) $submission->status,
            'to_status' => $toStatus,
            'response_code' => $code,
            'response_summary' => $toStatus === (string) $submission->status
                ? 'استعلام سامانه هنوز نتیجه نهایی نداده است؛ وضعیت و محافظت از ارسال تکراری حفظ شد.'
                : 'وضعیت نهایی پاسخ سامانه به تلاش مشخص و شناسه پیگیری آن متصل شد.',
            'actor_user_id' => null,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
