<?php

namespace App\Services\Tax;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Support\Facades\DB;

final class TaxWorkspaceAccess
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @return array{tenant: Tenant, workspace: Workspace, role: string, branch_scope: ?list<int>}
     */
    public function requireManage(
        Workspace $workspace,
        User $actor,
        ?int $branchId = null,
        bool $ownerOrAdminOnly = false,
    ): array {
        $tenant = $this->currentTenant->require();

        $lockedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
        $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        abort_unless($membership, 403);

        $isTenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists();
        abort_unless($isTenantMember, 403);

        $role = (string) $membership->role;
        $this->permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());

        if ($ownerOrAdminOnly) {
            abort_unless(in_array($role, ['owner', 'admin'], true), 403);
        }

        $branchScope = in_array($role, ['owner', 'admin'], true)
            ? null
            : DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

        if ($branchScope !== null && ($branchId === null || ! in_array($branchId, $branchScope, true))) {
            abort(403, 'برای مدیریت اطلاعات مالیاتی باید شعبه مجاز انتخاب شود.');
        }

        if ($branchId !== null && ! DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active')
            ->exists()) {
            abort(404);
        }

        return [
            'tenant' => $tenant,
            'workspace' => $lockedWorkspace,
            'role' => $role,
            'branch_scope' => $branchScope,
        ];
    }
}
