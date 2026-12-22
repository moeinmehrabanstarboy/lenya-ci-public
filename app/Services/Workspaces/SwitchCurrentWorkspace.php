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
     * including one in a different Tenant. Both membership edges are re-read
     * under transaction locks before either session scope is changed.
     *
     * @return bool Whether the active Tenant changed.
     */
    public function execute(User $user, int $workspaceId, Request $request): bool
    {
        [$nextTenantId, $authorizedWorkspaceId] = DB::transaction(function () use ($user, $workspaceId): array {
            $account = DB::table('users')
                ->where('id', $user->getKey())
                ->lockForUpdate()
                ->first(['id', 'disabled_at']);

            if ($account === null || $account->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot switch Workspace context.');
            }

            // Lock the account first, then its Tenant membership and Workspace
            // membership so stale session requests cannot outlive revocation.
            $candidate = DB::table('workspaces')
                ->where('id', $workspaceId)
                ->first(['id', 'tenant_id']);

            if (! $candidate) {
                throw new AuthorizationException('The selected workspace is not available to this user.');
            }

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['id']);

            if (! $tenantMembership) {
                throw new AuthorizationException('The selected workspace is not available to this user.');
            }

            // Workspace state is rechecked by SetCurrentWorkspace on every
            // request; avoid taking the Workspace write lock here so switching
            // context cannot deadlock with archive/ownership transactions.
            $workspace = DB::table('workspaces')
                ->where('id', $workspaceId)
                ->where('tenant_id', $candidate->tenant_id)
                ->whereNull('archived_at')
                ->first(['id', 'tenant_id']);

            if (! $workspace) {
                throw new AuthorizationException('The selected workspace is not available to this user.');
            }

            $workspaceMembership = DB::table('workspace_user')
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->id)
                ->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['id']);

            if (! $workspaceMembership) {
                throw new AuthorizationException('The selected workspace is not available to this user.');
            }

            return [(int) $workspace->tenant_id, (int) $workspace->id];
        }, 3);

        $previousTenantId = (int) $request->session()->get('current_tenant_id', 0);
        $tenantChanged = $previousTenantId !== $nextTenantId;

        $request->session()->put('current_tenant_id', $nextTenantId);
        $request->session()->put('current_workspace_id', $authorizedWorkspaceId);

        if ($tenantChanged) {
            $request->session()->regenerate();
        }

        return $tenantChanged;
    }
}
