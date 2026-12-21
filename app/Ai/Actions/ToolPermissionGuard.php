<?php

namespace App\Ai\Actions;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class ToolPermissionGuard
{
    public function __construct(
        private readonly WorkspacePermission $permissions,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $definition
     * @param  array<string, mixed>  $trustedContext
     */
    public function assertCanUse(array $definition, array $trustedContext): void
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            throw new AuthorizationException('A trusted user, tenant and workspace context is required.');
        }

        $tenantId = (int) $tenant->getKey();
        $workspaceId = (int) $workspace->getKey();

        if ($tenantId < 1
            || $workspaceId < 1
            || (int) $workspace->tenant_id !== $tenantId
            || $this->currentTenant->id() !== $tenantId
            || $this->currentWorkspace->id() !== $workspaceId) {
            throw new AuthorizationException('The active tenant or workspace context is invalid.');
        }

        $accountQuery = DB::table('users')
            ->where('id', $actor->getKey());

        // Serialize approvals/execution with account suspension. The account
        // update must wait until an in-flight authorized action transaction ends.
        if (DB::transactionLevel() > 0) {
            $accountQuery->lockForUpdate();
        }

        $account = $accountQuery->first(['disabled_at']);
        $accountIsEnabled = $account !== null && $account->disabled_at === null;
        $workspaceIsAvailable = DB::table('workspaces')
            ->where('id', $workspaceId)
            ->where('tenant_id', $tenantId)
            ->whereNull('archived_at')
            ->exists();

        $tenantMembershipExists = DB::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $accountIsEnabled || ! $workspaceIsAvailable || ! $tenantMembershipExists) {
            throw new AuthorizationException('An enabled account with active Tenant and Workspace access is required.');
        }

        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenantId)
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership) {
            throw new AuthorizationException('An active workspace membership is required.');
        }

        $role = (string) $membership->pivot->role;
        $allowedRoles = $definition['allowed_roles'] ?? null;

        if (is_array($allowedRoles) && ! in_array($role, $allowedRoles, true)) {
            throw new AuthorizationException('This tool is not available for the current workspace role.');
        }

        $requiredPermissions = $definition['permissions'] ?? [];

        if (! is_array($requiredPermissions) || $requiredPermissions === []) {
            throw new AuthorizationException('The tool has no valid permission declaration.');
        }

        foreach ($requiredPermissions as $permission) {
            if (! is_string($permission)
                || ! $this->permissions->allows($role, $permission, $workspaceId)) {
                throw new AuthorizationException('The user does not have the required permission for this tool.');
            }
        }
    }

    /**
     * Filter model-visible definitions using one verified tenant/workspace membership.
     * Actual previews and executions still run assertCanUse() independently.
     *
     * @param  list<array<string, mixed>>  $definitions
     * @param  array<string, mixed>  $trustedContext
     * @return list<array<string, mixed>>
     */
    public function filterAllowed(array $definitions, array $trustedContext): array
    {
        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace') {
            return [];
        }

        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            return [];
        }

        $tenantId = (int) $tenant->getKey();
        $workspaceId = (int) $workspace->getKey();

        if ($tenantId < 1
            || $workspaceId < 1
            || (int) $workspace->tenant_id !== $tenantId
            || $this->currentTenant->id() !== $tenantId
            || $this->currentWorkspace->id() !== $workspaceId) {
            return [];
        }

        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();
        $workspaceIsAvailable = DB::table('workspaces')
            ->where('id', $workspaceId)
            ->where('tenant_id', $tenantId)
            ->whereNull('archived_at')
            ->exists();

        $tenantMembershipIsActive = DB::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $accountIsEnabled || ! $workspaceIsAvailable || ! $tenantMembershipIsActive) {
            return [];
        }

        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenantId)
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership) {
            return [];
        }

        $role = (string) $membership->pivot->role;
        $rolePermissions = $this->permissions->permissionsFor($role, $workspaceId);
        $allowed = [];

        foreach ($definitions as $definition) {
            $allowedRoles = $definition['allowed_roles'] ?? null;

            if (is_array($allowedRoles) && ! in_array($role, $allowedRoles, true)) {
                continue;
            }

            $requiredPermissions = $definition['permissions'] ?? [];

            if (! is_array($requiredPermissions) || $requiredPermissions === []) {
                continue;
            }

            $validPermissions = array_filter(
                $requiredPermissions,
                static fn (mixed $permission): bool => is_string($permission) && $permission !== '',
            );

            if (count($validPermissions) !== count($requiredPermissions)) {
                continue;
            }

            if (count(array_intersect($requiredPermissions, $rolePermissions)) !== count($requiredPermissions)) {
                continue;
            }

            $allowed[] = $definition;
        }

        return $allowed;
    }

    /** @param array<string, mixed> $definition
     * @param  array<string, mixed>  $trustedContext
     */
    public function allows(array $definition, array $trustedContext): bool
    {
        try {
            $this->assertCanUse($definition, $trustedContext);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }
}
