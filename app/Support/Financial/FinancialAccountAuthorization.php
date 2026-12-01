<?php

namespace App\Support\Financial;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;

class FinancialAccountAuthorization
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly WorkspacePermission $permissions,
    ) {
    }

    public function assertCanManage(
        Workspace $workspace,
        Tenant $tenant,
        User $user,
        bool $forWrite = false,
    ): void {
        if ((int) $workspace->tenant_id !== (int) $tenant->id) {
            throw new AuthorizationException(
                'Workspace does not belong to the active tenant.'
            );
        }

        abort_unless(! $workspace->isArchived(), 404);

        $membership = $workspace->users()
            ->whereKey($user->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership || ! $this->permissions->allows($membership->pivot->role, 'finance.manage')) {
            throw new AuthorizationException(
                'You are not authorized to manage financial accounts in this workspace.'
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
}
