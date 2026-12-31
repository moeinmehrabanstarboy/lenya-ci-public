<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(CurrentWorkspace::class);
        fwrite(STDERR, 'TRACE SetCurrentWorkspace '.$request->path()."\n");
        $context->set(null);

        try {
            // Platform administration is global and must not require a selected workspace.
            if ($request->is('admin', 'admin/*', 'solutions/*', 'growth/leads', 'growth/events', 'growth/experiments/*')) {
                return $next($request);
            }

            $user = $request->user();
            $tenant = app(CurrentTenant::class)->get();

            if (! $user || ! $tenant) {
                $request->session()->forget('current_workspace_id');

                return $next($request);
            }

            $memberships = $user->workspaces()
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('status', 'active')
                ->where('workspaces.tenant_id', $tenant->getKey())
                ->whereNull('workspaces.archived_at');

            $workspaceId = $request->session()->get('current_workspace_id');
            $workspace = $workspaceId
                ? (clone $memberships)->whereKey($workspaceId)->first()
                : null;

            if (! $workspace) {
                $workspace = (clone $memberships)
                    ->orderByRaw("CASE WHEN workspaces.type = 'personal' THEN 0 ELSE 1 END")
                    ->orderBy('workspaces.id')
                    ->first();
            }

            if (! $workspace) {
                $request->session()->forget('current_workspace_id');

                return $next($request);
            }

            $request->session()->put('current_workspace_id', (int) $workspace->getKey());
            $context->set($workspace);

            return $next($request);
        } finally {
            $context->set(null);
        }
    }
}
