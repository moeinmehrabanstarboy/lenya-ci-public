<?php

namespace App\Services\Invitations;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeWorkspaceInvitation
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        WorkspaceInvitation $invitation,
    ): void {
        DB::transaction(function () use (
            $workspace,
            $tenant,
            $actor,
            $invitation,
        ): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, false, 'members.manage');

            $lockedInvitation = WorkspaceInvitation::query()
                ->whereKey($invitation->getKey())
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedInvitation->isPending()) {
                throw ValidationException::withMessages([
                    'invitation' => 'این دعوت دیگر قابل لغو نیست.',
                ]);
            }

            $lockedInvitation->forceFill([
                'revoked_at' => now(),
            ])->save();

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.invitation.revoked',
                (int) $lockedInvitation->getKey(),
                [
                    'email' => $lockedInvitation->email,
                    'role' => $lockedInvitation->role,
                ],
            );
        });
    }
}