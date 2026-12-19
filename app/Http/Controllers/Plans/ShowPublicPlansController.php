<?php

namespace App\Http\Controllers\Plans;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Storage\TenantStorageQuotaService;
use App\Support\Plans\PlanPresentation;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class ShowPublicPlansController extends Controller
{
    public function __invoke(TenantStorageQuotaService $storageQuota): Response
    {
        $planRecords = Plan::query()
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->where('is_published', true)
                    ->orWhereIn('code', ['personal', 'enterprise']);
            })
            ->with('entitlements')
            ->orderBy('level')
            ->get();

        $quotaDefinitions = DB::table('plan_quotas')
            ->whereIn('plan_id', $planRecords->modelKeys())
            ->get()
            ->groupBy('plan_id');

        $moduleLabels = collect(WorkspaceProfileCatalog::moduleOptions())->keyBy('key');

        $plans = $planRecords
            ->map(function (Plan $plan) use ($quotaDefinitions, $moduleLabels, $storageQuota): array {
                $presentation = PlanPresentation::resolve($plan);
                $quotas = $quotaDefinitions->get($plan->getKey(), collect())->keyBy('quota_key');
                $businessEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', 'business_workspaces')?->value ?? [];
                $moduleEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', 'workspace_modules')?->value ?? [];
                $moduleIds = is_array($moduleEntitlement) && is_array($moduleEntitlement['modules'] ?? null)
                    ? array_values(array_intersect(WorkspaceProfileCatalog::moduleIds(), $moduleEntitlement['modules']))
                    : [];

                $workspaceModules = array_map(
                    static fn (string $key): array => [
                        'key' => $key,
                        'label' => $moduleLabels->get($key)['label'] ?? $key,
                    ],
                    $moduleIds,
                );

                $businessWorkspaceMode = ($businessEntitlement['mode'] ?? null) === 'multi'
                    ? 'multi'
                    : (((int) ($businessEntitlement['limit'] ?? 0)) > 0 ? 'limited' : 'none');

                return [
                    'code' => $plan->code,
                    'name' => $presentation['name'],
                    'tagline' => $presentation['tagline'],
                    'description' => $presentation['description'],
                    'level' => $plan->level,
                    'monthlyPriceAmount' => $plan->price_amount,
                    'yearlyPriceAmount' => $plan->yearly_price_amount,
                    'priceCurrency' => strtoupper((string) ($plan->price_currency ?: 'IRR')),
                    'taxInclusive' => (bool) $plan->tax_inclusive,
                    'workspaceModules' => $workspaceModules,
                    'personalFinanceEnabled' => true,
                    'businessWorkspaceMode' => $businessWorkspaceMode,
                    'businessWorkspaceLimit' => isset($businessEntitlement['limit'])
                        ? (int) $businessEntitlement['limit']
                        : null,
                    'memberLimit' => $quotas->has('workspace_members')
                        ? (int) $quotas->get('workspace_members')->quota_limit
                        : null,
                    'branchLimit' => $quotas->has('workspace_branches')
                        ? (int) $quotas->get('workspace_branches')->quota_limit
                        : null,
                    'storageLimitBytes' => $storageQuota->quotaBytesForPlan($plan),
                ];
            })
            ->values();

        return Inertia::render('plans/public', [
            'plans' => $plans,
            'canRegister' => Route::has('register'),
            'isAuthenticated' => auth()->check(),
        ]);
    }
}
