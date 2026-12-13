<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsurePersonalFinanceEntitlement
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly EntitlementService $entitlements,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        // Resolve only the authenticated user's explicitly-owned personal
        // Tenant. Never derive this from whichever organization is selected.
        $tenant = $user->personalTenant()->first();

        abort_unless(
            $tenant && (int) $tenant->personal_owner_id === (int) $user->getKey(),
            403,
            'فضای شخصی متعلق به کاربر پیدا نشد.',
        );

        $previousTenant = $this->currentTenant->get();
        $previousWorkspace = $this->currentWorkspace->get();
        $isWrite = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);

        // Personal Finance controllers and tenant-scoped models must execute
        // inside the owner's personal Tenant context even when the user has
        // currently selected a different organization's workspace.
        $this->currentTenant->set($tenant);

        try {
            $workspace = $tenant->personalWorkspace()->firstOrFail();
            $this->currentWorkspace->set($workspace);

            if ($isWrite) {
                // Keep the ownership row locks through the protected mutation.
                return DB::transaction(function () use ($tenant, $workspace, $user, $request, $next): Response {
                    $this->entitlements->assertCanUsePersonalFinance(
                        $tenant,
                        $workspace,
                        $user,
                        forWrite: true,
                    );

                    return $next($request);
                });
            }

            $this->entitlements->assertCanUsePersonalFinance(
                $tenant,
                $workspace,
                $user,
            );

            return $next($request);
        } finally {
            $this->currentWorkspace->set($previousWorkspace);
            $this->currentTenant->set($previousTenant);
        }
    }
}
