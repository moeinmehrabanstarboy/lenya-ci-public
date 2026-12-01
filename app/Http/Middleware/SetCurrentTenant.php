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
        $user = $request->user();
        $currentTenant = app(CurrentTenant::class);

        if (! $user) {
            $currentTenant->set(null);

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
            $currentTenant->set(null);

            return $next($request);
        }

        $tenant = $user->tenants()
            ->whereKey($tenantId)
            ->first();

        if (! $tenant) {
            $request->session()->forget('current_tenant_id');
            $currentTenant->set(null);

            return $next($request);
        }

        $request->session()->put('current_tenant_id', $tenant->id);
        $currentTenant->set($tenant);

        return $next($request);
    }
}
