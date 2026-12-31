<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve the owning Workspace from either a Workspace or Branch route
 * parameter and enforce the server-side enabled-module allow-list.
 *
 * This protects branch URLs that do not carry a {workspace} segment as well
 * as Workspace-scoped branch listings and reports.
 */
final class EnsureWorkspaceModuleAccess
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceProfileAccess $profileAccess,
    ) {}

    public function handle(Request $request, Closure $next, string $requiredModules): Response
    {
        fwrite(STDERR, "MODULE 01 entered modules={$requiredModules}\n");
        $user = $request->user();
        $tenant = $this->currentTenant->require();
        fwrite(STDERR, "MODULE 02 tenant resolved\n");

        abort_unless($user !== null, 401);

        if ($user->disabled_at !== null) {
            throw new AuthorizationException('An active account is required to access Workspace modules.');
        }

        $tenantMembershipExists = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $tenantMembershipExists) {
            throw new AuthorizationException('An active Tenant membership is required to access Workspace modules.');
        }

        fwrite(STDERR, "MODULE 03 tenant membership ok\n");
        $workspaceParameter = $request->route('workspace');
        $branchParameter = $request->route('branch');

        if ($workspaceParameter instanceof Workspace) {
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspaceParameter->getKey())
                ->firstOrFail();
        } elseif (is_scalar($workspaceParameter) && is_numeric($workspaceParameter)) {
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey((int) $workspaceParameter)
                ->firstOrFail();
        } elseif ($branchParameter instanceof Branch) {
            abort_unless(
                (int) $branchParameter->tenant_id === (int) $tenant->getKey(),
                404,
            );

            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($branchParameter->workspace_id)
                ->firstOrFail();
        } elseif (is_scalar($branchParameter) && is_numeric($branchParameter)) {
            $branch = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey((int) $branchParameter)
                ->firstOrFail();

            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($branch->workspace_id)
                ->firstOrFail();
        } else {
            throw new AuthorizationException('A Workspace or Branch route parameter is required.');
        }

        fwrite(STDERR, "MODULE 04 workspace resolved\n");
        if ($workspace->isArchived()) {
            abort(404);
        }

        $membership = $user->workspaces()
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->where('workspaces.tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->exists();

        if (! $membership) {
            throw new AuthorizationException('An active Workspace membership is required.');
        }

        fwrite(STDERR, "MODULE 05 workspace membership ok\n");
        // Shared finance controllers retain their established Personal Workspace
        // fallback (unavailable-page and validation responses). Business finance
        // entitlements apply only to Business Workspaces; Personal Finance has
        // its own entitlement middleware and must not be re-routed through packs.
        if ($workspace->isPersonal() && $requiredModules === 'finance') {
            fwrite(STDERR, "MODULE 07 before next\n");
        return $next($request);
        }

        if (! $workspace->isBusiness()) {
            throw new AuthorizationException('This module requires an active business Workspace.');
        }

        $modules = array_values(array_filter(
            explode('|', $requiredModules),
            static fn (string $module): bool => $module !== '',
        ));

        if ($modules === []) {
            throw new AuthorizationException('At least one Workspace module is required.');
        }

        fwrite(STDERR, "MODULE 06 business workspace modules valid\n");
        if (count($modules) > 1) {
            $this->profileAccess->assertSupportsAnyModule($workspace, $modules);
        } else {
            $this->profileAccess->assertSupportsModule($workspace, $modules[0]);
        }

        return $next($request);
    }
}
