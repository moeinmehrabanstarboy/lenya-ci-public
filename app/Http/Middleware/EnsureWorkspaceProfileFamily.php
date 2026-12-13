<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureWorkspaceProfileFamily
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {
    }

    public function handle(Request $request, Closure $next, string $requiredFamily): Response
    {
        $user = $request->user();
        $tenant = $this->currentTenant->require();

        abort_unless($user !== null, 401);

        $workspaceParameter = $request->route('workspace');
        $workspaceId = $workspaceParameter instanceof Workspace
            ? (int) $workspaceParameter->getKey()
            : (int) $workspaceParameter;

        if ($workspaceId < 1) {
            throw new AuthorizationException('A valid workspace is required.');
        }

        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw new AuthorizationException('This module requires an active business workspace.');
        }

        $membership = $user->workspaces()
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->where('workspaces.tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->first();

        if (! $membership) {
            throw new AuthorizationException('An active workspace membership is required.');
        }

        $businessType = $workspace->organization()->value('business_type');
        $profileId = $workspace->workspace_profile
            ?? WorkspaceProfileCatalog::profileForBusinessType($businessType);
        $family = WorkspaceProfileCatalog::familyOf($profileId);

        if ($family !== $requiredFamily) {
            throw new AuthorizationException('The selected workspace profile does not support this module.');
        }

        return $next($request);
    }
}
