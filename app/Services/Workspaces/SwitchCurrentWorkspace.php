<?php

namespace App\Services\Workspaces;

use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

class SwitchCurrentWorkspace
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {
    }

    public function execute(User $user, int $workspaceId, Request $request): void
    {
        $tenant = $this->currentTenant->require();

        $workspace = $user->workspaces()
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->whereNull('workspaces.archived_at')
            ->whereKey($workspaceId)
            ->first();

        if (! $workspace || (int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('The selected workspace is not available in the active tenant.');
        }

        $request->session()->put('current_workspace_id', (int) $workspace->getKey());
    }
}
