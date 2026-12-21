<?php

namespace App\Services\Workspaces;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SwitchCurrentWorkspace
{
    /**
     * Switch to any active workspace the user is legitimately attached to,
     * including one in a different Tenant. Both membership edges are checked
     * in the same query before either session scope is changed.
     *
     * @return bool Whether the active Tenant changed.
     */
    public function execute(User $user, int $workspaceId, Request $request): bool
    {
        $accountIsEnabled = DB::table('users')
            ->where('id', $user->getKey())
            ->whereNull('disabled_at')
            ->exists();

        if (! $accountIsEnabled) {
            throw new AuthorizationException('Disabled accounts cannot switch Workspace context.');
        }

        $workspace = DB::table('workspaces')
            ->join('workspace_user as workspace_membership', function ($join) use ($user): void {
                $join->on('workspace_membership.workspace_id', '=', 'workspaces.id')
                    ->on('workspace_membership.tenant_id', '=', 'workspaces.tenant_id')
                    ->where('workspace_membership.user_id', '=', $user->getKey())
                    ->where('workspace_membership.status', '=', 'active');
            })
            ->join('tenant_user as tenant_membership', function ($join) use ($user): void {
                $join->on('tenant_membership.tenant_id', '=', 'workspaces.tenant_id')
                    ->where('tenant_membership.user_id', '=', $user->getKey())
                    ->where('tenant_membership.status', '=', 'active');
            })
            ->where('workspaces.id', $workspaceId)
            ->whereNull('workspaces.archived_at')
            ->select(['workspaces.id', 'workspaces.tenant_id'])
            ->first();

        if (! $workspace) {
            throw new AuthorizationException('The selected workspace is not available to this user.');
        }

        $previousTenantId = (int) $request->session()->get('current_tenant_id', 0);
        $nextTenantId = (int) $workspace->tenant_id;
        $tenantChanged = $previousTenantId !== $nextTenantId;

        $request->session()->put('current_tenant_id', $nextTenantId);
        $request->session()->put('current_workspace_id', (int) $workspace->id);

        return $tenantChanged;
    }
}
