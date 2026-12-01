<?php

namespace App\Http\Controllers\Plans;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Support\Tenancy\CurrentTenant;
use Inertia\Inertia;
use Inertia\Response;

class ShowPlansController extends Controller
{
    public function __invoke(CurrentTenant $currentTenant): Response
    {
        $tenant = $currentTenant->require();
        $subscription = $tenant->subscription()
            ->with('plan')
            ->first();

        $plans = Plan::query()
            ->where('is_active', true)
            ->with('entitlements')
            ->orderBy('level')
            ->get()
            ->map(function (Plan $plan): array {
                $businessEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', 'business_workspaces')?->value ?? [];

                $personalFinanceEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', 'personal_finance')?->value ?? [];
                $memberEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', 'workspace_members')?->value ?? [];

                return [
                    'code' => $plan->code,
                    'name' => $plan->name,
                    'tagline' => $plan->tagline,
                    'description' => $plan->description,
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
                    'workspaceMemberLimit' => ($memberEntitlement['mode'] ?? null) === 'multi'
                        ? null
                        : (isset($memberEntitlement['limit']) ? (int) $memberEntitlement['limit'] : null),
                    'workspaceMemberMode' => ($memberEntitlement['mode'] ?? null) === 'multi' ? 'multi' : 'limited',
                ];
            })
            ->values();

        return Inertia::render('plans/index', [
            'plans' => $plans,
            'currentPlanCode' => $subscription?->plan?->code,
        ]);
    }
}
