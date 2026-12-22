<?php

namespace App\Support\Financial;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class FinancialAccountAuthorization
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly WorkspacePermission $permissions,
    ) {}

    /**
     * Read access is separate from finance mutations. An optional module
     * permission can further restrict a report or specialist financial view.
     */
    public function assertCanView(
        Workspace $workspace,
        Tenant $tenant,
        User $user,
        ?string $additionalPermission = null,
    ): void {
        $role = $this->membershipRole($workspace, $tenant, $user);

        if (! $this->permissions->allows($role, 'finance.view', (int) $workspace->getKey())) {
            throw new AuthorizationException(
                'You are not authorized to view financial information in this workspace.'
            );
        }

        if (
            $additionalPermission !== null
            && ! $this->permissions->allows($role, $additionalPermission, (int) $workspace->getKey())
        ) {
            throw new AuthorizationException(
                'You are not authorized to view this financial resource.'
            );
        }

        if ($workspace->isPersonal()) {
            $this->entitlements->assertCanUsePersonalFinance($tenant, $workspace, $user);
        }
    }

    /**
     * A null scope is reserved for workspace owners/admins. An empty scope
     * means a member has no assigned branches and must see no branch-owned data.
     *
     * @return list<int>|null
     */
    public function branchScope(Workspace $workspace, Tenant $tenant, User $user): ?array
    {
        $role = $this->membershipRole($workspace, $tenant, $user);

        if (in_array($role, ['owner', 'admin'], true)) {
            return null;
        }

        $branchMemberships = DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenant->getKey())
            ->where('memberships.workspace_id', $workspace->getKey())
            ->where('memberships.user_id', $user->getKey())
            ->where('memberships.status', 'active')
            ->where('branches.status', 'active');

        if (DB::transactionLevel() > 0) {
            $branchMemberships->lockForUpdate();
        }

        return $branchMemberships
            ->orderBy('memberships.branch_id')
            ->pluck('memberships.branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Branch members may only access an account explicitly assigned to one
     * of their active branches. Workspace-wide accounts remain owner/admin only.
     */
    public function assertCanAccessBranch(
        Workspace $workspace,
        Tenant $tenant,
        User $user,
        ?int $branchId,
    ): void {
        $branchScope = $this->branchScope($workspace, $tenant, $user);

        if ($branchScope !== null
            && ($branchId === null || ! in_array($branchId, $branchScope, true))) {
            throw new AuthorizationException(
                'You are not authorized to access financial accounts outside your assigned branches.'
            );
        }
    }

    /**
     * Categories and other workspace-wide financial references affect every
     * branch, so branch-scoped users cannot mutate them.
     */
    public function assertCanManageWorkspaceWide(
        Workspace $workspace,
        Tenant $tenant,
        User $user,
    ): void {
        if ($this->branchScope($workspace, $tenant, $user) !== null) {
            throw new AuthorizationException(
                'Workspace-wide financial references can only be managed by workspace owners or administrators.'
            );
        }
    }

    public function canManage(Workspace $workspace, Tenant $tenant, User $user): bool
    {
        $role = $this->membershipRole($workspace, $tenant, $user);

        if (! $this->permissions->allows($role, 'finance.manage', (int) $workspace->getKey())) {
            return false;
        }

        if ($workspace->isPersonal()) {
            return true;
        }

        return $this->entitlements
            ->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());
    }

    public function assertCanReceiveGamingPayment(
        Workspace $workspace,
        Tenant $tenant,
        User $user,
        int $branchId,
    ): void {
        $role = $this->membershipRole($workspace, $tenant, $user, true);

        if (! $workspace->isBusiness()
            || ! $this->permissions->allows($role, 'gaming.manage', (int) $workspace->getKey())
            || ! $this->permissions->allows($role, 'gaming.payments.receive', (int) $workspace->getKey())) {
            throw new AuthorizationException(
                'You are not authorized to receive Gaming customer payments in this workspace.'
            );
        }

        $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        $this->assertCanAccessBranch($workspace, $tenant, $user, $branchId);
    }

    public function assertCanManage(
        Workspace $workspace,
        Tenant $tenant,
        User $user,
        bool $forWrite = false,
    ): void {
        $role = $this->membershipRole($workspace, $tenant, $user, $forWrite);

        if (! $this->permissions->allows($role, 'finance.manage', (int) $workspace->getKey())) {
            throw new AuthorizationException(
                'You are not authorized to manage financial information in this workspace.'
            );
        }

        if ($workspace->isPersonal()) {
            $this->entitlements->assertCanUsePersonalFinance(
                $tenant,
                $workspace,
                $user,
                $forWrite,
            );

            return;
        }

        if ($forWrite) {
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        }
    }

    private function membershipRole(
        Workspace $workspace,
        Tenant $tenant,
        User $user,
        bool $forWrite = false,
    ): string
    {
        if ($this->currentTenant->id() !== (int) $tenant->getKey()) {
            throw new AuthorizationException(
                'The active Tenant context does not match the authorized Workspace.'
            );
        }

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('Workspace does not belong to the active Tenant.');
        }

        abort_unless(! $workspace->isArchived(), 404);

        $shouldLock = DB::transactionLevel() > 0;

        // Keep account and membership authorization stable for the whole
        // financial transaction. Query concrete rows instead of locking an
        // EXISTS subquery, because only a row SELECT can hold the membership lock.
        $accountQuery = DB::table('users')
            ->where('id', $user->getKey());
        if ($shouldLock) {
            $accountQuery->lockForUpdate();
        }
        $account = $accountQuery->first(['disabled_at']);
        if (! $account || $account->disabled_at !== null) {
            throw new AuthorizationException(
                'An enabled account with an active Tenant membership is required to access financial information.',
            );
        }

        $tenantMembershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $tenantMembershipQuery->lockForUpdate();
        }
        $tenantMembership = $tenantMembershipQuery->first(['user_id']);
        if (! $tenantMembership) {
            throw new AuthorizationException(
                'An active Tenant membership is required to access financial information.',
            );
        }

        $workspaceMembershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $workspaceMembershipQuery->lockForUpdate();
        }
        $membership = $workspaceMembershipQuery->first(['role']);
        if (! $membership) {
            throw new AuthorizationException(
                'An active Workspace membership is required to access financial information.'
            );
        }

        return (string) $membership->role;
    }
}
