<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        fwrite(STDERR, "TENANT 01 middleware entered\n");
        $user = $request->user();
        $currentTenant = app(CurrentTenant::class);

        // A long-running worker must never inherit the previous request's context,
        // even if resolving this request's membership later throws an exception.
        $currentTenant->set(null);

        try {
            // Platform administration is global and must not require a selected tenant.
            if ($request->is('admin', 'admin/*', 'solutions/*', 'growth/leads', 'growth/events', 'growth/experiments/*')) {
                fwrite(STDERR, "TENANT 03 before next\n");
            return $next($request);
            }

            if (! $user) {
                return $next($request);
            }

            $tenantId = $request->session()->get('current_tenant_id');

            if (! $tenantId) {
                $tenantId = $user->tenants()
                    ->orderBy('tenants.id')
                    ->value('tenants.id');
            }

            if (! $tenantId) {
                $request->session()->forget('current_tenant_id');

                return $next($request);
            }

            $tenant = $user->tenants()
                ->whereKey($tenantId)
                ->first();

            if (! $tenant) {
                $request->session()->forget('current_tenant_id');

                return $next($request);
            }

            fwrite(STDERR, "TENANT 02 selected tenant\n");
            $request->session()->put('current_tenant_id', $tenant->id);
            $currentTenant->set($tenant);

            return $next($request);
        } finally {
            // Inertia sharing and all downstream request work have completed.
            // Clear state before the worker can begin handling another request.
            fwrite(STDERR, "TENANT 04 finally clear\n");
            $currentTenant->set(null);
        }
    }
}
