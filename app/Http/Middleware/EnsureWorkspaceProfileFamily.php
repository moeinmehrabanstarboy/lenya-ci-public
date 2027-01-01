<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureWorkspaceProfileFamily
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceProfileAccess $profileAccess,
    ) {}

    public function handle(Request $request, Closure $next, string $requiredFamily, ?string $requiredModule = null): Response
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

        // Archived workspaces must remain indistinguishable from missing
        // workspaces on module routes; do not expose them via a 403 response.
        if ($workspace->isArchived()) {
            abort(404);
        }

        if (! $workspace->isBusiness()) {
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

        if ($requiredFamily !== '*' && $requiredFamily !== '') {
            $this->profileAccess->assertFamily($workspace, $requiredFamily);
        }

        if ($requiredModule !== null && $requiredModule !== '') {
            $modules = array_values(array_filter(
                explode('|', $requiredModule),
                static fn (string $module): bool => $module !== '',
            ));

            if (count($modules) > 1) {
                $this->profileAccess->assertSupportsAnyModule($workspace, $modules);
            } else {
                $this->profileAccess->assertSupportsModule($workspace, $modules[0] ?? $requiredModule);
            }
        }

        return $next($request);
    }
}
