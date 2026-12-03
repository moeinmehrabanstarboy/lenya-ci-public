<?php

namespace App\Http\Controllers\Plans;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Plans\PlanPresentation;
use App\Support\Tenancy\CurrentTenant;
use Inertia\Inertia;
use Inertia\Response;

class ShowPlansController extends Controller
{
    public function __invoke(
        CurrentTenant $currentTenant,
        EntitlementService $entitlements,
    ): Response {
        $tenant = $currentTenant->require();
        $snapshot = $entitlements->snapshotForTenant($tenant);
        $currentPlanCode = ($snapshot['subscription']['is_effective'] ?? false)
            ? ($snapshot['subscription']['plan']['code'] ?? null)
            : null;

        $plans = Plan::query()
            ->where('is_active', true)
            ->with('entitlements')
            ->orderBy('level')
            ->get()
            ->map(function (Plan $plan): array {
                $presentation = PlanPresentation::resolve($plan);
                $businessEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', EntitlementService::QUOTA_BUSINESS_WORKSPACES)?->value ?? [];

                $personalFinanceEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', EntitlementService::FEATURE_PERSONAL_FINANCE)?->value ?? [];

                return [
                    'code' => $plan->code,
                    'name' => $presentation['name'],
                    'tagline' => $presentation['tagline'],
                    'description' => $presentation['description'],
                    'level' => $plan->level,
                    'personalFinanceEnabled' => (bool) ($personalFinanceEntitlement['enabled'] ?? false),
                    'businessWorkspaceMode' => ($businessEntitlement['mode'] ?? null) === 'multi'
                        ? 'multi'
                        : (((int) ($businessEntitlement['limit'] ?? 0)) > 0
                            ? 'limited'
                            : 'none'),
                    'businessWorkspaceLimit' => isset($businessEntitlement['limit'])
                        ? (int) $businessEntitlement['limit']
                        : null,
                ];
            })
            ->values();

        return Inertia::render('plans/index', [
            'plans' => $plans,
            'currentPlanCode' => $currentPlanCode,
        ]);
    }
}
