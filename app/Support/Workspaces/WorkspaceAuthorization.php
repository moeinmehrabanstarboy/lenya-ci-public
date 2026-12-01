<?php

namespace App\Support\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use Illuminate\Auth\Access\AuthorizationException;

class WorkspaceAuthorization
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

        $membership = $workspace->users()
            ->whereKey($user->id)
            ->wherePivot('tenant_id', $tenant->id)
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership || ! $this->permissions->allows($membership->pivot->role, 'workspace.manage')) {
            throw new AuthorizationException(
                'You are not authorized to manage this workspace.'
            );
        }

        abort_unless(
            $workspace->isBusiness(),
            422,
            'This operation is only available for business workspaces.'
        );

        abort_unless(! $workspace->isArchived(), 404);

        if ($forWrite) {
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        }
    }
}