<?php

namespace App\Services\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ArchiveBusinessWorkspace
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(Workspace $workspace, User $actor): void
    {
        $tenant = $this->currentTenant->require();

        DB::transaction(function () use ($workspace, $tenant, $actor): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $actor->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless(
                $membership
                && $membership->role === 'owner'
                && $membership->status === 'active',
                403,
            );

            if ($lockedWorkspace->isArchived()) {
                throw ValidationException::withMessages([
                    'workspace' => 'این فضای کاری از قبل بایگانی شده است.',
                ]);
            }

            // Lock pending invitations only after the workspace row. Invitation
            // creation, resend, acceptance, and revoke must use this lock order.
            $pendingInvitations = WorkspaceInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->whereNull('declined_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->get();

            foreach ($pendingInvitations as $invitation) {
                $invitation->forceFill(['revoked_at' => now()])->save();

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'workspace.invitation.revoked',
                    (int) $invitation->getKey(),
                    [
                        'email' => $invitation->email,
                        'role' => $invitation->role,
                    ],
                );
            }

            $pendingOwnershipTransfers = WorkspaceOwnershipTransfer::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();

            foreach ($pendingOwnershipTransfers as $transfer) {
                $transfer->forceFill([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                ])->save();

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'workspace.ownership_transfer.cancelled',
                    (int) $transfer->getKey(),
                );
            }

            // Queued/retrying deliveries must not leave an archived Workspace.
            // Lock them after the Workspace row, matching the webhook worker's
            // workspace -> delivery lock order.
            DB::table('api_webhook_deliveries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('status', ['queued', 'retrying', 'sending'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id'])
                ->each(function (object $delivery): void {
                    DB::table('api_webhook_deliveries')
                        ->where('id', $delivery->id)
                        ->whereIn('status', ['queued', 'retrying', 'sending'])
                        ->update([
                            'status' => 'failed',
                            'sending_at' => null,
                            'next_attempt_at' => null,
                            'last_error' => 'Workspace بایگانی شده است؛ تحویل معلق لغو شد.',
                            'updated_at' => now(),
                        ]);
                });

            $lockedWorkspace->forceFill(['archived_at' => now()])->save();

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.archived',
                (int) $lockedWorkspace->getKey(),
            );
        });
    }
}
