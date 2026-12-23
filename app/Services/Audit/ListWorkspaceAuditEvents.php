<?php

namespace App\Services\Audit;

use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Database\Eloquent\Collection;

class ListWorkspaceAuditEvents
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
    ) {}

    /**
     * @return Collection<int, AuditEvent>
     */
    public function execute(Workspace $workspace, Tenant $tenant, User $actor): Collection
    {
        $this->authorization->assertCanManage($workspace, $tenant, $actor, false, 'members.view');

        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->firstOrFail();
        $canViewAllEvents = $this->permissions->allows(
            (string) $membership->pivot->role,
            'audit.view',
            (int) $workspace->getKey(),
            (int) $tenant->getKey(),
        );

        $query = AuditEvent::query()
            ->with('actor:id,name')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        if (! $canViewAllEvents) {
            // members.view is limited to the member/invitation/role audit trail.
            // Financial, subscription, branch and ownership events require the
            // reserved audit.view capability held by built-in Workspace admins.
            $query->whereIn('event_key', [
                'workspace.member.added',
                'workspace.member.reactivated',
                'workspace.member.updated',
                'workspace.member.removed',
                'workspace.invitation.created',
                'workspace.invitation.accepted',
                'workspace.invitation.revoked',
                'workspace.invitation.declined',
                'workspace.invitation.delivery_failed',
                'workspace.role.created',
                'workspace.role.deleted',
            ]);
        }

        return $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();
    }
}
