<?php

namespace App\Http\Controllers\Plans;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\SubscriptionEvent;
use App\Models\Workspace;
use App\Services\Payments\VandarDirectDebitService;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Services\Storage\TenantStorageQuotaService;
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
        TenantStorageQuotaService $storageQuota,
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
        if ($user !== null) {
            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'plan.comparison.viewed',
                userId: (int) $user->getAuthIdentifier(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: null,
                module: 'subscriptions',
            );
        }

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

        $subscriptionSnapshot = $snapshot['subscription'] ?? null;
        $businessWorkspaceQuota = $snapshot['quotas'][EntitlementService::QUOTA_BUSINESS_WORKSPACES] ?? [
            'mode' => 'none',
            'limit' => 0,
            'used' => 0,
            'remaining' => 0,
            'exceeded' => false,
        ];

        $storageSnapshot = $storageQuota->snapshot((int) $tenant->getKey());

        $currentSubscription = [
            'status' => $subscriptionSnapshot['status'] ?? null,
            'isEffective' => (bool) ($subscriptionSnapshot['is_effective'] ?? false),
            'startsAt' => $subscriptionSnapshot['starts_at'] ?? null,
            'endsAt' => $subscriptionSnapshot['ends_at'] ?? null,
            'cancelAtPeriodEnd' => (bool) ($subscriptionSnapshot['cancel_at_period_end'] ?? false),
            'plan' => ($subscriptionSnapshot['plan'] ?? null) ? [
                'code' => $subscriptionSnapshot['plan']['code'],
                'name' => $subscriptionSnapshot['plan']['name'],
                'tagline' => $subscriptionSnapshot['plan']['tagline'] ?? null,
            ] : null,
            'businessWorkspaceQuota' => [
                'mode' => $businessWorkspaceQuota['mode'],
                'limit' => $businessWorkspaceQuota['limit'],
                'used' => (int) $businessWorkspaceQuota['used'],
                'remaining' => $businessWorkspaceQuota['remaining'],
                'exceeded' => (bool) $businessWorkspaceQuota['exceeded'],
            ],
            'storage' => $storageSnapshot,
        ];

        $subscriptionRecord = $tenant->subscription()->first();
        $subscriptionHistory = [];
        $paymentHistory = [];

        if ($canManageSubscription && $subscriptionRecord !== null) {
            $subscriptionHistory = $subscriptionRecord->events()
                ->with(['fromPlan', 'toPlan'])
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(static function (SubscriptionEvent $event): array {
                    $fromPlan = $event->fromPlan
                        ? PlanPresentation::resolve($event->fromPlan)['name']
                        : null;
                    $toPlan = $event->toPlan
                        ? PlanPresentation::resolve($event->toPlan)['name']
                        : null;

                    $label = match ($event->event_type) {
                        'provisioned' => 'اشتراک اولیه ایجاد شد',
                        'plan_changed' => 'پلن اشتراک تغییر کرد',
                        'cancellation_scheduled' => 'لغو اشتراک برای پایان دوره زمان‌بندی شد',
                        'cancellation_resumed' => 'درخواست لغو اشتراک لغو شد',
                        default => 'رویداد اشتراک',
                    };

                    return [
                        'id' => (int) $event->getKey(),
                        'eventType' => $event->event_type,
                        'label' => $label,
                        'fromPlanName' => $fromPlan,
                        'toPlanName' => $toPlan,
                        'occurredAt' => $event->occurred_at?->toIso8601String(),
                    ];
                })
                ->values()
                ->all();

            $paymentHistory = $tenant->payments()
                ->with('plan')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(20)
                ->get([
                    'id',
                    'plan_id',
                    'provider',
                    'status',
                    'amount',
                    'currency',
                    'billing_interval',
                    'invoice_number',
                    'provider_invoice_number',
                    'paid_at',
                    'refunded_at',
                    'created_at',
                ])
                ->map(static function ($payment): array {
                    $planName = $payment->plan
                        ? PlanPresentation::resolve($payment->plan)['name']
                        : null;

                    return [
                        'id' => (int) $payment->getKey(),
                        'planName' => $planName,
                        'providerName' => match ($payment->provider) {
                            'vandar' => 'ونداد',
                            'stripe' => 'Stripe',
                            'vandar_direct_debit' => 'برداشت مستقیم وندار',
                            default => 'درگاه پرداخت',
                        },
                        'status' => $payment->status,
                        'statusLabel' => match ($payment->status) {
                            'paid' => 'پرداخت موفق',
                            'pending' => 'در انتظار پرداخت',
                            'processing' => 'در حال پردازش',
                            'failed' => 'ناموفق',
                            'cancelled', 'canceled' => 'لغوشده',
                            'refund_pending' => 'بازپرداخت در انتظار تأیید',
                            'refund_failed' => 'بازپرداخت نیازمند بررسی',
                            'refunded' => 'بازپرداخت‌شده',
                            default => 'وضعیت نامشخص',
                        },
                        'amount' => (int) $payment->amount,
                        'currency' => strtoupper((string) $payment->currency),
                        'billingInterval' => $payment->billing_interval === 'year'
                            ? 'سالانه'
                            : 'ماهانه',
                        'invoiceNumber' => $payment->invoice_number
                            ?: $payment->provider_invoice_number,
                        'paidAt' => $payment->paid_at?->toIso8601String(),
                        'refundedAt' => $payment->refunded_at?->toIso8601String(),
                        'createdAt' => $payment->created_at?->toIso8601String(),
                    ];
                })
                ->values()
                ->all();
        }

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
                $query->where('is_published', true)
                    ->orWhere('code', 'enterprise');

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

        $moduleLabels = collect(WorkspaceProfileCatalog::moduleOptions())->keyBy('key');

        $plans = $planRecords
            ->map(function (Plan $plan) use (
                $quotaDefinitions,
                $moduleLabels,
                $vandarCheckoutEnabled,
                $directDebitEnabled,
                $currentPlan,
                $entitlements,
                $storageQuota,
            ): array {
                $presentation = PlanPresentation::resolve($plan);
                $quotas = $quotaDefinitions->get($plan->getKey(), collect())->keyBy('quota_key');
                $businessEntitlement = $plan->entitlements
                    ->firstWhere('feature_key', EntitlementService::QUOTA_BUSINESS_WORKSPACES)?->value ?? [];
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
                    'isDowngrade' => $plan->code !== 'enterprise'
                        && $currentPlan !== null
                        && $entitlements->isPlanDowngrade($currentPlan, $plan),
                    'name' => $presentation['name'],
                    'tagline' => $presentation['tagline'],
                    'description' => $presentation['description'],
                    'level' => $plan->level,
                    'monthlyPriceAmount' => $plan->price_amount,
                    'yearlyPriceAmount' => $plan->yearly_price_amount,
                    'priceCurrency' => strtoupper((string) ($plan->price_currency ?: 'IRR')),
                    'taxInclusive' => (bool) $plan->tax_inclusive,
                    'workspaceModules' => $workspaceModules,
                    'purchasable' => $vandarMonthlyPurchasable,
                    'yearlyPurchasable' => $vandarYearlyPurchasable,
                    'directDebitPurchasable' => $directDebitPurchasable,
                    'stripeMonthlyPurchasable' => $plan->is_published && config('services.stripe.checkout_enabled') === true
                        && filled(config('services.stripe.secret'))
                        && filled($plan->stripe_price_id)
                        && (int) $plan->price_amount > 0,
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
                    'storageLimitBytes' => $storageQuota->quotaBytesForPlan($plan),
                ];
            })
            ->values();

        return Inertia::render('plans/index', [
            'plans' => $plans,
            'currentPlanCode' => $currentPlanCode,
            'currentSubscription' => $currentSubscription,
            'subscriptionHistory' => $subscriptionHistory,
            'paymentHistory' => $paymentHistory,
            'canManageSubscription' => $canManageSubscription,
            'downgradeWorkspaces' => $downgradeWorkspaces,
            'vandarCheckoutEnabled' => $vandarCheckoutEnabled,
            'directDebitEnabled' => $directDebitEnabled,
            'directDebitBanks' => $directDebitBanks,
        ]);
    }
}
