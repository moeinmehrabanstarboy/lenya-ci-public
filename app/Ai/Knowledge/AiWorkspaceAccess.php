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

        $inTransaction = DB::transactionLevel() > 0;

        // Workspace lifecycle mutations lock the Workspace before actor and
        // membership rows. Use the same order so access checks cannot deadlock
        // with archive/restore and can hold authority stable through a write.
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($workspaceId);

        if ($inTransaction) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->first();

        if (! $workspace || $workspace->isArchived()) {
            throw new AuthorizationException('The active Workspace is unavailable.');
        }

        $accountQuery = DB::table('users')
            ->where('id', $user->getKey());

        if ($inTransaction) {
            $accountQuery->lockForUpdate();
        }

        $account = $accountQuery->first(['disabled_at']);

        if ($account === null || $account->disabled_at !== null) {
            throw new AuthorizationException('Disabled accounts cannot access AI Workspace knowledge.');
        }

        $tenantMembershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->getKey())
            ->where('status', 'active');

        if ($inTransaction) {
            $tenantMembershipQuery->lockForUpdate();
        }

        if (! $tenantMembershipQuery->first(['user_id'])) {
            throw new AuthorizationException('An active Tenant membership is required.');
        }

        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->getKey())
            ->where('status', 'active');

        if ($inTransaction) {
            $membershipQuery->lockForUpdate();
        }

        $membership = $membershipQuery->first(['role']);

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

    /**
     * Require both the Workspace management capability and its current write entitlement.
     * Read-only Workspaces can still expose the management catalog without permitting mutations.
     */
    public function assertCanWrite(User $user): Workspace
    {
        $workspace = $this->assertCanManage($user);

        $this->permissions->assert(
            $this->roleFor($user),
            'workspace.manage',
            (int) $workspace->getKey(),
        );

        return $workspace;
    }

    public function roleFor(User $user): ?string
    {
        $tenantId = $this->tenantContext->id();
        $workspaceId = $this->workspaceContext->id();

        if (! $tenantId || ! $workspaceId) {
            return null;
        }

        $roleQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->getKey())
            ->where('status', 'active');

        if (DB::transactionLevel() > 0) {
            $roleQuery->lockForUpdate();
        }

        $role = $roleQuery->value('role');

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
