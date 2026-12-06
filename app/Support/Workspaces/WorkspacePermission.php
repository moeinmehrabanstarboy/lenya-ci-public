<?php

namespace App\Support\Workspaces;

use App\Models\Tenant;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class WorkspacePermission
{
    private const ROLE_PERMISSIONS = [
        'owner' => [
            'workspace.view', 'workspace.manage', 'members.view', 'members.manage',
            'branches.view', 'branches.manage', 'finance.view', 'finance.manage',
            'payroll.view', 'payroll.compensation.view', 'payroll.manage', 'tax_invoices.view', 'tax_invoices.manage',
            'cheques.view', 'cheques.manage',
            'operations.view', 'operations.manage', 'manufacturing.view', 'manufacturing.manage', 'projects.view', 'projects.manage', 'restaurant.view', 'restaurant.manage',
            'gaming.view', 'gaming.manage', 'store.view', 'store.manage',
            'hospitality.view', 'hospitality.manage', 'reports.view', 'audit.view', 'subscription.manage',
        ],
        'admin' => [
            'workspace.view', 'workspace.manage', 'members.view', 'members.manage',
            'branches.view', 'branches.manage', 'finance.view', 'finance.manage',
            'payroll.view', 'payroll.compensation.view', 'payroll.manage', 'tax_invoices.view', 'tax_invoices.manage',
            'cheques.view', 'cheques.manage',
            'operations.view', 'operations.manage', 'manufacturing.view', 'manufacturing.manage', 'projects.view', 'projects.manage', 'restaurant.view', 'restaurant.manage',
            'gaming.view', 'gaming.manage', 'store.view', 'store.manage',
            'hospitality.view', 'hospitality.manage', 'reports.view', 'audit.view',
        ],
        'manager' => [
            'workspace.view', 'branches.view', 'finance.view', 'finance.manage',
            'tax_invoices.view', 'tax_invoices.manage', 'cheques.view', 'cheques.manage',
            'operations.view', 'operations.manage', 'manufacturing.view', 'projects.view', 'restaurant.view', 'restaurant.manage',
            'gaming.view', 'gaming.manage', 'store.view', 'store.manage',
            'hospitality.view', 'hospitality.manage', 'reports.view',
        ],
        'member' => [
            'workspace.view', 'branches.view', 'operations.view', 'manufacturing.view', 'projects.view', 'restaurant.view', 'gaming.view',
            'store.view', 'hospitality.view',
        ],
    ];

    public function allows(?string $role, string $permission, ?int $workspaceId = null): bool
    {
        return in_array($permission, $this->permissionsFor($role, $workspaceId), true);
    }

    /**
     * Resolve built-in permissions globally, but resolve custom permissions
     * only inside the exact active Tenant and Workspace.
     *
     * @return list<string>
     */
    public function permissionsFor(?string $role, ?int $workspaceId = null): array
    {
        if ($role === null) {
            return [];
        }

        if (array_key_exists($role, self::ROLE_PERMISSIONS)) {
            return self::ROLE_PERMISSIONS[$role];
        }

        if ($workspaceId === null || $workspaceId < 1) {
            return [];
        }

        $tenantId = app(CurrentTenant::class)->id();

        if (! $tenantId) {
            return [];
        }

        $stored = DB::table('workspace_roles')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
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

    public function assert(string $role, string $permission, ?int $workspaceId = null): void
    {
        if (! $this->allows($role, $permission, $workspaceId)) {
            throw new AuthorizationException('مجوز لازم برای این عملیات را ندارید.');
        }
    }
}
