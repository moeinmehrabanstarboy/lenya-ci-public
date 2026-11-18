<?php
namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return $next($request);
        }

        $tenantId = $request->session()->get('current_tenant_id');

        if (!$tenantId) {
            $tenantId = $user->tenants()
                ->orderBy('tenants.id')
                ->value('tenants.id');
        }

        if (!$tenantId) {
            $request->session()->forget('current_tenant_id');
            app(CurrentTenant::class)->set(null);

            return $next($request);
        }

        $tenant = $user->tenants()
            ->whereKey($tenantId)
            ->first();

        if (!$tenant) {
            $request->session()->forget('current_tenant_id');

            abort(403, 'You are not a member of the selected tenant.');
        }

        $request->session()->put('current_tenant_id', $tenant->id);

        app(CurrentTenant::class)->set($tenant);

        return $next($request);
    }
}