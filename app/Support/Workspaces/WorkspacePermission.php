<?php

namespace App\Support\Workspaces;

use Illuminate\Auth\Access\AuthorizationException;

final class WorkspacePermission
{
    private const ROLE_PERMISSIONS = [
        'owner' => [
            'workspace.view',
            'workspace.manage',
            'members.view',
            'members.manage',
            'branches.view',
            'branches.manage',
            'finance.view',
            'finance.manage',
            'operations.view',
            'operations.manage',
            'restaurant.view',
            'restaurant.manage',
            'gaming.view',
            'gaming.manage',
            'reports.view',
            'subscription.manage',
        ],
        'admin' => [
            'workspace.view',
            'workspace.manage',
            'members.view',
            'members.manage',
            'branches.view',
            'branches.manage',
            'finance.view',
            'finance.manage',
            'operations.view',
            'operations.manage',
            'restaurant.view',
            'restaurant.manage',
            'gaming.view',
            'gaming.manage',
            'reports.view',
        ],
        'manager' => [
            'workspace.view',
            'branches.view',
            'finance.view',
            'finance.manage',
            'operations.view',
            'operations.manage',
            'restaurant.view',
            'restaurant.manage',
            'gaming.view',
            'gaming.manage',
            'reports.view',
        ],
        'member' => [
            'workspace.view',
            'branches.view',
            'operations.view',
            'restaurant.view',
            'gaming.view',
        ],
    ];

    public function allows(?string $role, string $permission): bool
    {
        return in_array($permission, self::ROLE_PERMISSIONS[$role] ?? [], true);
    }

    public function isAssignableRole(Workspace $workspace, Tenant $tenant, string $role): bool
    {
        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            return false;
        }

        if (in_array($role, ['member', 'manager', 'admin'], true)) {
            return true;
        }

        return DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role_key', $role)
            ->exists();
    }

    public function assert(string $role, string $permission): void
    {
        if (! $this->allows($role, $permission)) {
            throw new AuthorizationException('مجوز لازم برای این عملیات را ندارید.');
        }
    }

    /** @return list<string> */
    public function permissionsFor(string $role): array
    {
        return self::ROLE_PERMISSIONS[$role] ?? [];
    }
}
