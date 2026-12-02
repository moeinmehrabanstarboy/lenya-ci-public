<?php

namespace App\Support\Workspaces;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;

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
        return in_array($permission, $this->permissionsFor($role), true);
    }

    public function assert(string $role, string $permission): void
    {
        if (! $this->allows($role, $permission)) {
            throw new AuthorizationException('مجوز لازم برای این عملیات را ندارید.');
        }
    }

    /** @return list<string> */
    public function permissionsFor(?string $role): array
    {
        if ($role === null) {
            return [];
        }

        if (array_key_exists($role, self::ROLE_PERMISSIONS)) {
            return self::ROLE_PERMISSIONS[$role];
        }

        $container = Container::getInstance();

        if (! $container->bound(CurrentTenant::class)) {
            return [];
        }

        $tenantId = $container->make(CurrentTenant::class)->id();

        if (! $tenantId) {
            return [];
        }

        $stored = DB::table('workspace_roles')
            ->where('tenant_id', $tenantId)
            ->where('role_key', $role)
            ->value('permissions');

        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;

        if (! is_array($decoded)) {
            return [];
        }

        $assignable = app(WorkspacePermissionCatalog::class)->assignableKeys();

        return array_values(array_filter(
            $decoded,
            static fn (mixed $permission): bool => is_string($permission)
                && in_array($permission, $assignable, true),
        ));
    }
}
