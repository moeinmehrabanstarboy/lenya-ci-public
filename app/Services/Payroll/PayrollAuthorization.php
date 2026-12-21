<?php

namespace App\Services\Payroll;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class PayrollAuthorization
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * Return null for workspace-wide access, or the branch IDs explicitly
     * assigned to this member. Null means the permission is workspace-wide.
     *
     * @return list<int>|null
     */
    public function branchScope(
        Workspace $workspace,
        User $actor,
        string $permission,
        bool $forWrite = false,
    ): ?array {
        [$tenant, $lockedWorkspace, $role] = $this->authorizeWorkspace(
            $workspace,
            $actor,
            $permission,
            $forWrite,
        );

        if (in_array($role, ['owner', 'admin'], true)) {
            return null;
        }

        $branchMemberships = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');

        if ($forWrite && DB::transactionLevel() > 0) {
            $branchMemberships->lockForUpdate();
        }

        $branchIds = $branchMemberships
            ->orderBy('branch_id')
            ->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $branchIds;
    }

    public function assertBranchAccess(
        Workspace $workspace,
        User $actor,
        string $permission,
        ?int $branchId,
        bool $forWrite = false,
    ): void {
        [$tenant, $lockedWorkspace, $role] = $this->authorizeWorkspace(
            $workspace,
            $actor,
            $permission,
            $forWrite,
        );

        if ($branchId !== null) {
            $branchQuery = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($branchId)
                ->where('status', 'active');

            if ($forWrite && DB::transactionLevel() > 0) {
                $branchQuery->lockForUpdate();
            }

            $branchQuery->firstOrFail();
        }

        if (in_array($role, ['owner', 'admin'], true)) {
            return;
        }

        $branchMemberships = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');

        if ($forWrite && DB::transactionLevel() > 0) {
            $branchMemberships->lockForUpdate();
        }

        $allowedBranchIds = $branchMemberships->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($allowedBranchIds === [] || $branchId === null || ! in_array($branchId, $allowedBranchIds, true)) {
            throw new AuthorizationException('برای دسترسی به اطلاعات حقوق، انتخاب شعبه مجاز الزامی است.');
        }
    }

    /**
     * @return array{Tenant, Workspace, string}
     */
    private function authorizeWorkspace(
        Workspace $workspace,
        User $actor,
        string $permission,
        bool $forWrite,
    ): array {
        $tenant = $this->currentTenant->require();

        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey());

        if ($forWrite) {
            $workspaceQuery->lockForUpdate();
        }

        $lockedWorkspace = $workspaceQuery->firstOrFail();

        abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);

        $accountQuery = DB::table('users')->where('id', $actor->getKey());

        if ($forWrite && DB::transactionLevel() > 0) {
            $accountQuery->lockForUpdate();
        }

        $account = $accountQuery->first(['disabled_at']);
        $accountIsEnabled = $account !== null && $account->disabled_at === null;

        $tenantMembershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');

        if ($forWrite && DB::transactionLevel() > 0) {
            $tenantMembershipQuery->lockForUpdate();
        }

        $tenantMembershipExists = $accountIsEnabled && $tenantMembershipQuery->first(['user_id']) !== null;

        if (! $tenantMembershipExists) {
            throw new AuthorizationException('عضویت فعال در مستأجر برای این عملیات لازم است.');
        }

        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');

        if ($forWrite && DB::transactionLevel() > 0) {
            $membershipQuery->lockForUpdate();
        }

        $membership = $membershipQuery->first(['role']);

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در فضای کاری لازم است.');
        }

        $role = (string) $membership->role;
        $this->permissions->assert($role, $permission, (int) $lockedWorkspace->getKey());

        if ($forWrite) {
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);
        }

        return [$tenant, $lockedWorkspace, $role];
    }
}
