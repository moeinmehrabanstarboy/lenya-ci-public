<?php

namespace App\Support\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;

class WorkspaceAuthorization
{
    public function assertCanManage(
        Workspace $workspace,
        Tenant $tenant,
        User $user
    ): void {
        abort_unless(
            (int) $workspace->tenant_id === (int) $tenant->id,
            403,
            'Workspace does not belong to the active tenant.'
        );

        $isOwner = $workspace->users()
            ->whereKey($user->id)
            ->wherePivot('tenant_id', $tenant->id)
            ->wherePivot('status', 'active')
            ->wherePivot('role', 'owner')
            ->exists();

        abort_unless(
            $isOwner,
            403,
            'You are not authorized to manage this workspace.'
        );

        abort_unless(
            $workspace->isBusiness(),
            422,
            'This operation is only available for business workspaces.'
        );
    }
}