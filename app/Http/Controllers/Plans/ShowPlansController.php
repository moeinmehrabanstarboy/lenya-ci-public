<?php

namespace App\Http\Controllers\Plans;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Workspace;
use App\Services\Payments\VandarDirectDebitService;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Plans\PlanPresentation;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ShowPlansController extends Controller
{
    public function __invoke(
        CurrentTenant $currentTenant,
        EntitlementService $entitlements,
        VandarDirectDebitService $vandarDirectDebit,
    ): Response {
        $tenant = $currentTenant->require();
        $snapshot = $entitlements->snapshotForTenant($tenant);
        $currentPlanCode = ($snapshot['subscription']['is_effective'] ?? false)
            ? ($snapshot['subscription']['plan']['code'] ?? null)
            : null;
        $currentPlanId = ($snapshot['subscription']['is_effective'] ?? false)
            ? ($snapshot['subscription']['plan']['id'] ?? null)
            : null;
        $currentPlan = $currentPlanId !== null
            ? Plan::query()->with('entitlements')->find($currentPlanId)
            : null;
        $user = request()->user();
        $canManageSubscription = $user !== null
            && $tenant->users()
                ->whereKey($user->getKey())
                ->wherePivot('role', 'owner')
                ->exists();

        $downgradeWorkspaces = $canManageSubscription
            ? Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('type', 'business')
                ->with(['organization:id,workspace_id,name,business_type'])
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['id', 'tenant_id', 'type', 'name', 'workspace_profile', 'archived_at'])
                ->map(function (Workspace $workspace): array {
                    $profile = WorkspaceProfileCatalog::find((string) $workspace->workspace_profile)
                        ?? WorkspaceProfileCatalog::find(
                            WorkspaceProfileCatalog::profileForBusinessType(
                                $workspace->organization?->business_type,
                            ),
                        );

                    return [
                        'id' => (int) $workspace->getKey(),
                        'name' => $workspace->name,
                        'profileName' => $profile['name'] ?? 'فضای کسب‌وکاری قدیمی',
                        'family' => $profile['family'] ?? 'commercial',
                        'isArchived' => $workspace->archived_at !== null,
                        'organizationName' => $workspace->organization?->name,
                    ];
                })
                ->values()
                ->all()
            : [];

        $directDebitEnabled = config('services.vandar.direct_debit_enabled') === true
            && config('services.vandar.tax_policy_confirmed') === true;
        $vandarCheckoutEnabled = config('services.vandar.checkout_enabled') === true
            && filled(config('services.vandar.api_key'))
            && config('services.vandar.tax_policy_confirmed') === true;
        $directDebitBanks = [];

        if ($directDebitEnabled) {
            try {
                $directDebitBanks = $vandarDirectDebit->activeBanks();
                $directDebitEnabled = $directDebitBanks !== [];
            } catch (Throwable $exception) {
                report($exception);
                $directDebitEnabled = false;
            }
        }

        $planRecords = Plan::query()
            ->where('is_active', true)
            ->where(function ($query) use ($currentPlanId): void {
                $query->where('is_published', true);

                if ($currentPlanId !== null) {
                    $query->orWhereKey($currentPlanId);
                }
            })
            ->with('entitlements')
            ->orderBy('level')
            ->get();

        $quotaDefinitions = DB::table('plan_quotas')
            ->whereIn('plan_id', $planRecords->modelKeys())
            ->get()
            ->groupBy('plan_id');

        $plans = $planRecords
            ->map(function (Plan $plan) use (
                $quotaDefinitions,
                $vandarCheckoutEnabled,
                $directDebitEnabled,
                $currentPlan,
                $entitlements,
            ): array {
                $presentation = PlanPresentation::resolve($plan);
                $quotas = $quotaDefinitions->get($plan->getKey(), collect())->keyBy('quota_key');
                $businessEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', EntitlementService::QUOTA_BUSINESS_WORKSPACES)?->value ?? [];
                $businessWorkspaceMode = ($businessEntitlement['mode'] ?? null) === 'multi'
                    ? 'multi'
                    : (((int) ($businessEntitlement['limit'] ?? 0)) > 0 ? 'limited' : 'none');
                $isRialPlan = strtoupper((string) $plan->price_currency) === 'IRR';
                $vandarMonthlyPurchasable = $plan->is_published && $vandarCheckoutEnabled
                    && $isRialPlan
                    && (int) $plan->price_amount >= 1000;
                $vandarYearlyPurchasable = $plan->is_published && $vandarCheckoutEnabled
                    && $isRialPlan
                    && (int) $plan->yearly_price_amount >= 1000;
                $directDebitPurchasable = $plan->is_published && $directDebitEnabled
                    && $isRialPlan
                    && (int) $plan->price_amount >= 1;

                return [
                    'code' => $plan->code,
                    'isDowngrade' => $currentPlan !== null
                        && $entitlements->isPlanDowngrade($currentPlan, $plan),
                    'name' => $presentation['name'],
                    'tagline' => $presentation['tagline'],
                    'description' => $presentation['description'],
                    'level' => $plan->level,
                    'monthlyPriceAmount' => $plan->price_amount,
                    'yearlyPriceAmount' => $plan->yearly_price_amount,
                    'priceCurrency' => strtoupper((string) ($plan->price_currency ?: 'IRR')),
                    'purchasable' => $vandarMonthlyPurchasable,
                    'yearlyPurchasable' => $vandarYearlyPurchasable,
                    'directDebitPurchasable' => $directDebitPurchasable,
                    'stripeMonthlyPurchasable' => $plan->is_published && config('services.stripe.checkout_enabled') === true
                        && filled(config('services.stripe.secret')) && filled($plan->stripe_price_id),
                    'stripeYearlyPurchasable' => $plan->is_published && config('services.stripe.checkout_enabled') === true
                        && filled(config('services.stripe.secret'))
                        && filled($plan->stripe_yearly_price_id)
                        && (int) $plan->yearly_price_amount > 0,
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
                ];
            })
            ->values();

        return Inertia::render('plans/index', [
            'plans' => $plans,
            'currentPlanCode' => $currentPlanCode,
            'canManageSubscription' => $canManageSubscription,
            'downgradeWorkspaces' => $downgradeWorkspaces,
            'vandarCheckoutEnabled' => $vandarCheckoutEnabled,
            'directDebitEnabled' => $directDebitEnabled,
            'directDebitBanks' => $directDebitBanks,
        ]);
    }
}
