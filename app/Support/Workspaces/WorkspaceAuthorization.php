<?php

namespace App\Support\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class WorkspaceAuthorization
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly WorkspacePermission $permissions,
    ) {}

    public function assertCanAddMember(Workspace $workspace, Tenant $tenant): void
    {
        $this->entitlements->assertCanAddWorkspaceMember($tenant, $workspace);
    }

    public function assertCanManage(
        Workspace $workspace,
        Tenant $tenant,
        User $user,
        bool $forWrite = false,
        string $requiredPermission = 'workspace.manage',
    ): void {
        $accountQuery = DB::table('users')
            ->where('id', $user->getKey());

        // Keep the account row stable throughout a membership or role
        // transaction, including safe deactivations and permission downgrades.
        if (DB::transactionLevel() > 0) {
            $accountQuery->lockForUpdate();
        }

        $account = $accountQuery->first(['disabled_at']);

        if (! $account || $account->disabled_at !== null) {
            throw new AuthorizationException('Disabled accounts cannot access Workspace operations.');
        }

        if ($this->currentTenant->id() !== (int) $tenant->getKey()) {
            throw new AuthorizationException(
                'The active Tenant context does not match the authorized Workspace.'
            );
        }

        if ((int) $workspace->tenant_id !== (int) $tenant->id) {
            throw new AuthorizationException(
                'Workspace does not belong to the active tenant.'
            );
        }

        $tenantMembershipExists = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $tenantMembershipExists) {
            throw new AuthorizationException(
                'An active Tenant membership is required to manage this workspace.'
            );
        }

        $membership = $workspace->users()
            ->whereKey($user->id)
            ->wherePivot('tenant_id', $tenant->id)
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership || ! $this->permissions->allows($membership->pivot->role, $requiredPermission, (int) $workspace->getKey())) {
            throw new AuthorizationException(
                'You are not authorized to perform this workspace operation.'
            );
        }

        abort_unless(
            $workspace->isBusiness(),
            422,
            'This operation is only available for business workspaces.'
        );

        abort_unless(! $workspace->isArchived(), 404);

        if ($forWrite) {
            $this->entitlements->assertCanWriteBusinessWorkspace(
                $tenant,
                $workspace,
                DB::transactionLevel() > 0,
            );
        }
    }
}
