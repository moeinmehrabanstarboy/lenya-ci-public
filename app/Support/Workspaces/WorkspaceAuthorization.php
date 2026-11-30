<?php

namespace App\Support\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;

class WorkspaceAuthorization
{
    public function assertCanManage(
        Workspace $workspace,
        Tenant $tenant,
        User $user
    ): void {
        if ((int) $workspace->tenant_id !== (int) $tenant->id) {
            throw new AuthorizationException(
                'Workspace does not belong to the active tenant.'
            );
        }

        $isOwner = $workspace->users()
            ->whereKey($user->id)
            ->wherePivot('tenant_id', $tenant->id)
            ->wherePivot('status', 'active')
            ->wherePivot('role', 'owner')
            ->exists();

        if (! $isOwner) {
            throw new AuthorizationException(
                'You are not authorized to manage this workspace.'
            );
        }

        abort_unless(
            $workspace->isBusiness(),
            422,
            'This operation is only available for business workspaces.'
        );
    }
}