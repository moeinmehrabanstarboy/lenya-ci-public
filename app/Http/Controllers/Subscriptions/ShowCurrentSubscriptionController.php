<?php

namespace App\Http\Controllers\Subscriptions;

use App\Http\Controllers\Controller;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;

class ShowCurrentSubscriptionController extends Controller
{
    public function __invoke(
        CurrentTenant $currentTenant,
        EntitlementService $entitlements,
    ): JsonResponse {
        $snapshot = $entitlements->snapshotForTenant($currentTenant->require());

        // Do not expose the internal list of every writable Workspace ID:
        // clients receive Tenant-level subscription data only.
        return response()->json([
            'subscription' => $snapshot['subscription'],
            'features' => $snapshot['features'],
            'quotas' => $snapshot['quotas'],
        ]);
    }
}
