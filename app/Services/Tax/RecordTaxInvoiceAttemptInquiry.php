<?php

namespace App\Services\Tax;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class RecordTaxInvoiceAttemptInquiry
{
    public function __construct(private readonly CurrentTenant $currentTenant) {}

    /** Persist a final provider inquiry against the attempt that produced its receipt reference. */
    public function execute(
        Workspace $workspace,
        string $attemptUuid,
        string $providerReference,
        string $status,
        ?string $confirmationReferenceId,
        ?string $errorCode = null,
    ): void {
        if (! Str::isUuid($attemptUuid) || ! Str::isUuid($providerReference)) {
            throw new InvalidArgumentException('The dispatch attempt and provider references must be UUIDs.');
        }
        if (! in_array($status, ['SUCCESS', 'FAILED'], true)) {
            throw new InvalidArgumentException('Only a final provider inquiry result can be persisted here.');
        }
        if ($status === 'SUCCESS' && (! is_string($confirmationReferenceId) || ! Str::isUuid($confirmationReferenceId))) {
            throw new InvalidArgumentException('A successful tax acceptance requires a confirmation reference UUID.');
        }
        if ($confirmationReferenceId !== null && ! Str::isUuid($confirmationReferenceId)) {
            throw new InvalidArgumentException('The confirmation reference is invalid.');
        }

        $tenant = $this->currentTenant->require();
        DB::transaction(function () use ($tenant, $workspace, $attemptUuid, $providerReference, $status, $confirmationReferenceId, $errorCode): void {
            $lockedWorkspace = Workspace::query()->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            $attempt = DB::table('tax_invoice_submission_attempts')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())->where('attempt_uuid', $attemptUuid)
                ->lockForUpdate()->first();

            if (! $attempt || ! in_array((string) $attempt->status, ['succeeded', 'provider_accepted', 'provider_rejected'], true)
                || $attempt->provider_tracking_id === null
                || ! hash_equals((string) $attempt->provider_tracking_id, $providerReference)) {
                throw new RuntimeException('The inquiry result does not match a receipt from this dispatch attempt.');
            }

            $submission = DB::table('tax_invoice_outbox')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())->where('id', $attempt->submission_id)
                ->lockForUpdate()->first();
            if (! $submission || ! hash_equals((string) $submission->provider_tracking_id, $providerReference)) {
                throw new RuntimeException('The inquiry provider reference no longer matches the outbox record.');
            }

            $target = $status === 'SUCCESS' ? 'accepted' : 'rejected_by_provider';
            $attemptTarget = $status === 'SUCCESS' ? 'provider_accepted' : 'provider_rejected';
            if (in_array((string) $submission->status, ['accepted', 'rejected_by_provider'], true)) {
                if ((string) $submission->status === $target
                    && ($status !== 'SUCCESS' || hash_equals((string) $submission->provider_confirmation_reference_id, (string) $confirmationReferenceId))) {
                    return;
                }
                throw new RuntimeException('A terminal tax decision cannot be overwritten by another attempt result.');
            }
            if (! in_array((string) $submission->status, ['queued', 'submitted'], true)) {
                throw new RuntimeException('The invoice is not awaiting a final provider inquiry.');
            }

            DB::table('tax_invoice_submission_attempts')->where('id', $attempt->id)->update([
                'status' => $attemptTarget,
                'provider_confirmation_reference_id' => $confirmationReferenceId,
                'response_code' => $status,
                'completed_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tax_invoice_outbox')->where('id', $submission->id)->update([
                'status' => $target,
                'provider_confirmation_reference_id' => $confirmationReferenceId ?? $submission->provider_confirmation_reference_id,
                'confirmed_at' => $status === 'SUCCESS' ? ($submission->confirmed_at ?? now()) : null,
                'last_error_code' => $status === 'FAILED' ? mb_substr((string) ($errorCode ?? 'provider_rejected'), 0, 80) : null,
                'last_error_message' => $status === 'FAILED' ? 'صورتحساب توسط سامانه مؤدیان رد شد.' : null,
                'updated_at' => now(),
            ]);
            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submission->id,
                'event_key' => $status === 'SUCCESS' ? 'provider_tax_accepted' : 'provider_tax_rejected',
                'from_status' => (string) $submission->status,
                'to_status' => $target,
                'response_code' => $status === 'FAILED' ? ($errorCode ?? 'provider_rejected') : $status,
                'response_summary' => $status === 'SUCCESS' ? 'پذیرش نهایی به تلاش ارسال مشخص متصل شد.' : 'رد نهایی به تلاش ارسال مشخص متصل شد.',
                'actor_user_id' => null,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }
}
