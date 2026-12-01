<?php

namespace App\Support\Financial;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use Illuminate\Auth\Access\AuthorizationException;

class FinancialAccountAuthorization
{
    public function __construct(
        private readonly EntitlementService $entitlements,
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

        $canManage = $workspace->users()
            ->whereKey($user->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->wherePivotIn('role', ['owner', 'manager'])
            ->exists();

        if (! $canManage) {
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
