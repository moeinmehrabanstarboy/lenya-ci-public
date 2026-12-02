<?php

namespace App\Http\Controllers\Plans;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Subscriptions\EntitlementService;
use Illuminate\Support\Facades\DB;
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

        $planRecords = Plan::query()
            ->where('is_active', true)
            ->with('entitlements')
            ->orderBy('level')
            ->get();

        $quotaDefinitions = DB::table('plan_quotas')
            ->whereIn('plan_id', $planRecords->modelKeys())
            ->get()
            ->groupBy('plan_id');

        $plans = $planRecords
            ->map(function (Plan $plan) use ($quotaDefinitions): array {
                $quotas = $quotaDefinitions->get($plan->getKey(), collect())->keyBy('quota_key');
                $businessEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', EntitlementService::QUOTA_BUSINESS_WORKSPACES)?->value ?? [];

                $personalFinanceEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', EntitlementService::FEATURE_PERSONAL_FINANCE)?->value ?? [];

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
                    'memberLimit' => (int) ($quotas->get('workspace_members')?->quota_limit ?? 0),
                    'branchLimit' => (int) ($quotas->get('workspace_branches')?->quota_limit ?? 0),
                ];
            })
            ->values();

        return Inertia::render('plans/index', [
            'plans' => $plans,
            'currentPlanCode' => $currentPlanCode,
        ]);
    }
}
