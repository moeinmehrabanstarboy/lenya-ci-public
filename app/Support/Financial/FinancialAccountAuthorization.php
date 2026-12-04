<?php

namespace App\Support\Financial;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;

class FinancialAccountAuthorization
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly WorkspacePermission $permissions,
    ) {
    }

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
            $this->entitlements->assertCanUsePersonalFinance($tenant, $workspace);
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

    public function assertCanManage(
        Workspace $workspace,
        Tenant $tenant,
        User $user,
        bool $forWrite = false,
    ): void {
        $role = $this->membershipRole($workspace, $tenant, $user);

        if (! $this->permissions->allows($role, 'finance.manage', (int) $workspace->getKey())) {
            throw new AuthorizationException(
                'You are not authorized to manage financial information in this workspace.'
            );
        }

        if ($workspace->isPersonal()) {
            $this->entitlements->assertCanUsePersonalFinance(
                $tenant,
                $workspace,
                $forWrite,
            );

            return;
        }

        if ($forWrite) {
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        }
    }

    private function membershipRole(Workspace $workspace, Tenant $tenant, User $user): string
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

        $membership = $workspace->users()
            ->whereKey($user->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership) {
            throw new AuthorizationException(
                'An active Workspace membership is required to access financial information.'
            );
        }

        return (string) $membership->pivot->role;
    }
}
