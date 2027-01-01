<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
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
        $user = $request->user();
        $tenant = $this->currentTenant->require();

        abort_unless($user !== null, 401);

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

        $routeName = $request->route()?->getName();
        $isPersonalFinanceAvailabilityRoute = $requiredModules === 'finance'
            && $workspace->isPersonal()
            && ! $workspace->isArchived()
            && (
                ($request->isMethod('GET') && in_array($routeName, [
                    'workspaces.financial-receivables.index',
                    'workspaces.financial-payables.index',
                    'workspaces.bank-reconciliation.index',
                    'workspaces.financial-balances.index',
                    'workspaces.financial-analytics.index',
                    'workspaces.tax-invoices.index',
                ], true))
                || ($request->isMethod('POST') && $routeName === 'workspaces.financial-balances.store')
            );

        if ((! $workspace->isBusiness() || $workspace->isArchived())
            && ! $isPersonalFinanceAvailabilityRoute) {
            throw new AuthorizationException('This module requires an active business Workspace.');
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

        $modules = array_values(array_filter(
            explode('|', $requiredModules),
            static fn (string $module): bool => $module !== '',
        ));

        if ($modules === []) {
            throw new AuthorizationException('At least one Workspace module is required.');
        }

        if ($isPersonalFinanceAvailabilityRoute) {
            // Fixed read-only availability pages intentionally render a safe
            // unavailable explanation; the one allowed POST is rejected by
            // the target controller before any financial mutation.
            return $next($request);
        }

        if (count($modules) > 1) {
            $this->profileAccess->assertSupportsAnyModule($workspace, $modules);
        } else {
            $this->profileAccess->assertSupportsModule($workspace, $modules[0]);
        }

        return $next($request);
    }
}
