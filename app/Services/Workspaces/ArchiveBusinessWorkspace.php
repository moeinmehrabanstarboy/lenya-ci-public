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

            // Keep the account, Tenant membership and Workspace membership
            // stable for the entire archive transaction. This mirrors the
            // restore lock order and prevents stale owner sessions from
            // archiving a Workspace after account or Tenant suspension.
            $lockedActor = User::query()
                ->whereKey($actor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedActor->disabled_at !== null) {
                throw new \\Illuminate\\Auth\\Access\\AuthorizationException(
                    'Disabled accounts cannot archive a Workspace.',
                );
            }

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $lockedActor->getKey())
                ->lockForUpdate()
                ->first();

            if (! $tenantMembership || $tenantMembership->status !== 'active') {
                throw new \\Illuminate\\Auth\\Access\\AuthorizationException(
                    'An active Tenant membership is required to archive a Workspace.',
                );
            }

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $lockedActor->getKey())
                ->lockForUpdate()
                ->first();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $lockedActor);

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
                    $lockedActor,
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
                    $lockedActor,
                    'workspace.ownership_transfer.cancelled',
                    (int) $transfer->getKey(),
                );
            }

            $lockedWorkspace->forceFill(['archived_at' => now()])->save();

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $lockedActor,
                'workspace.archived',
                (int) $lockedWorkspace->getKey(),
            );
        });
    }
}
