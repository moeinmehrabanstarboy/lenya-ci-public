<?php

namespace App\Http\Middleware;

use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsurePersonalFinanceEntitlement
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->currentTenant->require();
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $isWrite = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);

        if (! $isWrite) {
            $this->entitlements->assertCanUsePersonalFinance($tenant, $workspace);

            return $next($request);
        }

        // Hold the subscription lock until the protected mutation completes.
        // Nested service transactions use the same connection/savepoint, so a
        // concurrent plan downgrade cannot revoke the entitlement mid-write.
        return DB::transaction(function () use ($tenant, $workspace, $request, $next): Response {
            $this->entitlements->assertCanUsePersonalFinance(
                $tenant,
                $workspace,
                forWrite: true,
            );

            return $next($request);
        });
    }
}
