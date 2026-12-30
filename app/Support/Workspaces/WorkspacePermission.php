<?php

namespace App\Support\Workspaces;

use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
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
            'procurement.view', 'procurement.request', 'procurement.approve', 'procurement.evaluate', 'procurement.manage',
            'operations.view', 'operations.manage', 'manufacturing.view', 'manufacturing.manage', 'projects.view', 'projects.manage', 'restaurant.view', 'restaurant.manage',
            'gaming.view', 'gaming.manage', 'gaming.configuration.manage', 'gaming.payments.receive', 'store.view', 'store.manage',
            'hospitality.view', 'hospitality.manage', 'rental.view', 'rental.manage', 'industry_workflows.view', 'industry_workflows.manage', 'reports.view', 'audit.view', 'integrations.view', 'integrations.manage', 'subscription.manage',
        ],
        'admin' => [
            'workspace.view', 'workspace.manage', 'members.view', 'members.manage',
            'branches.view', 'branches.manage', 'finance.view', 'finance.manage',
            'payroll.view', 'payroll.compensation.view', 'payroll.manage', 'tax_invoices.view', 'tax_invoices.manage',
            'cheques.view', 'cheques.manage',
            'procurement.view', 'procurement.request', 'procurement.approve', 'procurement.evaluate', 'procurement.manage',
            'operations.view', 'operations.manage', 'manufacturing.view', 'manufacturing.manage', 'projects.view', 'projects.manage', 'restaurant.view', 'restaurant.manage',
            'gaming.view', 'gaming.manage', 'gaming.configuration.manage', 'gaming.payments.receive', 'store.view', 'store.manage',
            'hospitality.view', 'hospitality.manage', 'rental.view', 'rental.manage', 'industry_workflows.view', 'industry_workflows.manage', 'reports.view', 'audit.view', 'integrations.view', 'integrations.manage',
        ],
        'manager' => [
            'workspace.view', 'branches.view', 'finance.view', 'finance.manage',
            'tax_invoices.view', 'tax_invoices.manage', 'cheques.view', 'cheques.manage',
            'procurement.view', 'procurement.request', 'procurement.approve', 'procurement.evaluate', 'procurement.manage',
            'operations.view', 'operations.manage', 'manufacturing.view', 'projects.view', 'restaurant.view', 'restaurant.manage',
            'gaming.view', 'gaming.manage', 'gaming.configuration.manage', 'gaming.payments.receive', 'store.view', 'store.manage',
            'hospitality.view', 'hospitality.manage', 'rental.view', 'rental.manage', 'industry_workflows.view', 'industry_workflows.manage', 'reports.view', 'integrations.view',
        ],
        'member' => [
            'workspace.view', 'branches.view', 'procurement.view', 'procurement.request', 'operations.view', 'manufacturing.view', 'projects.view', 'restaurant.view', 'gaming.view',
            'store.view', 'hospitality.view', 'rental.view', 'industry_workflows.view',
        ],
    ];

    /**
     * Expose the existing built-in role grants to declarative product metadata.
     *
     * @return array<string, list<string>>
     */
    public function builtinRolePermissions(): array
    {
        return self::ROLE_PERMISSIONS;
    }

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

        $tenantId = app(CurrentTenant::class)->id();
        $workspaceIsInContext = $workspaceId !== null
            && $workspaceId > 0
            && $tenantId !== null
            && DB::table('workspaces')
                ->where('id', $workspaceId)
                ->where('tenant_id', $tenantId)
                ->exists();

        if (array_key_exists($role, self::ROLE_PERMISSIONS)) {
            $grants = self::ROLE_PERMISSIONS[$role];

            // Workspace administrators may delegate the definitions created
            // inside their active Workspace. Other built-in roles do not
            // implicitly receive Workspace-specific grants.
            if ($workspaceIsInContext && in_array($role, ['owner', 'admin'], true)) {
                $grants = array_merge(
                    $grants,
                    DB::table('workspace_permission_definitions')
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->orderBy('permission_key')
                        ->pluck('permission_key')
                        ->all(),
                );
            }

            return array_values(array_unique($grants));
        }

        if (! $workspaceIsInContext) {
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

        $assignable = app(WorkspacePermissionCatalog::class)
            ->assignableKeysForWorkspace((int) $tenantId, (int) $workspaceId);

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

        // Ownership is a transfer-only capability, never an assignable role.
        if ($role === 'owner') {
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

        $this->assertBusinessWorkspaceWritable($permission, $workspaceId);
    }

    /**
     * Keep all module-specific permission checks behind the same business
     * workspace quota gate. Subscription management is deliberately exempt so
     * an owner can upgrade and regain write access after a downgrade.
     */
    private function assertBusinessWorkspaceWritable(string $permission, ?int $workspaceId): void
    {
        if ($workspaceId === null
            || ! str_ends_with($permission, '.manage')
            || $permission === 'subscription.manage') {
            return;
        }

        $tenantId = app(CurrentTenant::class)->id();
        if (! $tenantId) {
            throw new AuthorizationException('برای تغییر فضای کاری، Tenant فعال لازم است.');
        }

        $tenant = Tenant::query()->find((int) $tenantId);
        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', (int) $tenantId)
            ->whereKey($workspaceId)
            ->first();

        if (! $tenant || ! $workspace) {
            throw new AuthorizationException('فضای کاری در Tenant فعال پیدا نشد.');
        }

        if (! $workspace->isBusiness()) {
            return;
        }

        app(EntitlementService::class)->assertCanWriteBusinessWorkspace(
            $tenant,
            $workspace,
            DB::transactionLevel() > 0,
        );
    }
}
