<?php

namespace App\Ai\Knowledge;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class AiWorkspaceAccess
{
    public function __construct(
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspacePermission $permissions,
    ) {}

    public function assertCanView(User $user): Workspace
    {
        $tenantId = $this->tenantContext->id();
        $workspaceId = $this->workspaceContext->id();

        if (! $tenantId || ! $workspaceId) {
            throw new AuthorizationException('An active Tenant and Workspace are required.');
        }

        $accountQuery = DB::table('users')
            ->where('id', $user->getKey());

        // Keep the account row stable during knowledge writes so a concurrent
        // account suspension cannot race a document or memory mutation.
        if (DB::transactionLevel() > 0) {
            $accountQuery->lockForUpdate();
        }

        $account = $accountQuery->first(['disabled_at']);
        $accountIsEnabled = $account !== null && $account->disabled_at === null;

        if (! $accountIsEnabled) {
            throw new AuthorizationException('Disabled accounts cannot access AI Workspace knowledge.');
        }

        $workspace = Workspace::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($workspaceId)
            ->first();

        if (! $workspace || $workspace->isArchived()) {
            throw new AuthorizationException('The active Workspace is unavailable.');
        }

        $tenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $tenantMember) {
            throw new AuthorizationException('An active Tenant membership is required.');
        }

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->first();

        if (
            ! $membership
            || ! $this->permissions->allows(
                (string) $membership->role,
                'workspace.view',
                (int) $workspace->getKey(),
            )
        ) {
            throw new AuthorizationException('You cannot access AI data in this Workspace.');
        }

        return $workspace;
    }

    public function assertCanManage(User $user): Workspace
    {
        $workspace = $this->assertCanView($user);

        if (! $this->permissions->allows(
            $this->roleFor($user),
            'workspace.manage',
            (int) $workspace->getKey(),
        )) {
            throw new AuthorizationException('Workspace management permission is required for this operation.');
        }

        return $workspace;
    }

    public function roleFor(User $user): ?string
    {
        $tenantId = $this->tenantContext->id();
        $workspaceId = $this->workspaceContext->id();

        if (! $tenantId || ! $workspaceId) {
            return null;
        }

        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->value('role');

        return is_string($role) ? $role : null;
    }

    public function canView(User $user): bool
    {
        try {
            $this->assertCanView($user);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    public function canManage(User $user): bool
    {
        try {
            $this->assertCanManage($user);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }
}
