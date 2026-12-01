<?php

namespace App\Support\Workspaces;

use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkspaceCapabilities
{
    public function __construct(
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
    ) {
    }

    /**
     * Resolve navigation capabilities from the active server-side membership
     * and current subscription. These flags are presentation hints only;
     * every mutation remains protected by its application service.
     *
     * @return array<string, bool>
     */
    public function for(
        Workspace $workspace,
        Tenant $tenant,
        ?string $role,
        bool $isReadOnly,
    ): array {
        $business = $workspace->isBusiness();
        $businessType = $workspace->organization?->business_type;
        $canManageWorkspace = $this->permissions->allows($role, 'workspace.manage');
        $canManageBranches = $business
            && ! $isReadOnly
            && $this->permissions->allows($role, 'branches.manage');
        $canManageMembers = $business
            && ! $isReadOnly
            && $this->permissions->allows($role, 'members.manage');
        $canReadFinance = $this->permissions->allows($role, 'finance.manage');
        $canManageFinance = $canReadFinance && ! $isReadOnly;

        if ($workspace->isPersonal()) {
            try {
                $this->entitlements->assertCanUsePersonalFinance($tenant, $workspace);
            } catch (AuthorizationException) {
                $canReadFinance = false;
                $canManageFinance = false;
            }
        }

        $canReadOperations = $business
            && $this->permissions->allows($role, 'operations.view');
        $canWriteOperations = $canReadOperations
            && ! $isReadOnly
            && $this->permissions->allows($role, 'operations.manage');

        $restaurant = $business && in_array($businessType, ['restaurant', 'cafe'], true);
        $store = $business && in_array($businessType, ['retail', 'store', 'shop'], true);

        return [
            'canManageWorkspaceSettings' => $canManageWorkspace && ! $isReadOnly,
            'canManageBranches' => $canManageBranches,
            'canManageMembers' => $canManageMembers,
            'canReadFinancialAccounts' => $canReadFinance,
            'canManageFinancialAccounts' => $canManageFinance,
            'canReadOperations' => $canReadOperations,
            'canWriteOperations' => $canWriteOperations,
            'canReadRestaurant' => $restaurant && $this->permissions->allows($role, 'restaurant.view'),
            'canWriteRestaurant' => $restaurant
                && ! $isReadOnly
                && $this->permissions->allows($role, 'restaurant.manage'),
            'canReadStore' => $store && $this->permissions->allows($role, 'operations.view'),
            'canWriteStore' => $store
                && ! $isReadOnly
                && $this->permissions->allows($role, 'operations.manage'),
            'canViewReports' => $this->permissions->allows($role, 'reports.view'),
        ];
    }
}
