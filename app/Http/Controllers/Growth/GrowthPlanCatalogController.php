<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Platform-admin controls for safe, centrally managed workspace plan entitlements. */
final class GrowthPlanCatalogController extends Controller
{
    private const MANAGED_PLAN_CODES = [
        'start',
        'growth_3',
        'professional',
        'enterprise',
    ];

    public function index(): Response
    {
        $plans = Plan::query()
            ->whereIn('code', self::MANAGED_PLAN_CODES)
            ->with('entitlements')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $quotaRows = DB::table('plan_quotas')
            ->whereIn('plan_id', $plans->pluck('id'))
            ->get()
            ->groupBy('plan_id');

        $now = now();

        $presentedPlans = $plans->map(function (Plan $plan) use ($quotaRows, $now): array {
            $entitlements = $plan->entitlements->keyBy('feature_key');
            $businessWorkspaceValue = $entitlements->get('business_workspaces')?->value ?? [];
            $moduleValue = $entitlements->get('workspace_modules')?->value ?? [];
            $quotas = $quotaRows->get($plan->getKey(), collect())->keyBy('quota_key');

            $activeSubscriptions = DB::table('subscriptions')
                ->where('plan_id', $plan->getKey())
                ->where('status', 'active')
                ->where('starts_at', '<=', $now)
                ->where(function (Builder $query) use ($now): void {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                })
                ->count();

            $pendingPayments = DB::table('payments')
                ->where('plan_id', $plan->getKey())
                ->whereIn('status', ['pending', 'gateway_unknown', 'refund_pending'])
                ->count();

            return [
                'id' => (int) $plan->getKey(),
                'code' => $plan->code,
                'name' => $plan->name,
                'isActive' => (bool) $plan->is_active,
                'isPublished' => (bool) $plan->is_published,
                'monthlyPriceAmount' => $plan->price_amount,
                'yearlyPriceAmount' => $plan->yearly_price_amount,
                'priceCurrency' => strtoupper((string) ($plan->price_currency ?: 'IRR')),
                'stripeMonthlyPriceId' => $plan->stripe_price_id,
                'stripeYearlyPriceId' => $plan->stripe_yearly_price_id,
                'taxInclusive' => (bool) $plan->tax_inclusive,
                'businessWorkspaceLimit' => is_array($businessWorkspaceValue)
                    && is_int($businessWorkspaceValue['limit'] ?? null)
                    ? $businessWorkspaceValue['limit']
                    : null,
                'memberLimit' => $quotas->has('workspace_members')
                    ? (int) $quotas->get('workspace_members')->quota_limit
                    : null,
                'branchLimit' => $quotas->has('workspace_branches')
                    ? (int) $quotas->get('workspace_branches')->quota_limit
                    : null,
                'modules' => is_array($moduleValue) && is_array($moduleValue['modules'] ?? null)
                    ? array_values(array_intersect(WorkspaceProfileCatalog::moduleIds(), $moduleValue['modules']))
                    : [],
                'activeSubscriptions' => (int) $activeSubscriptions,
                'pendingPayments' => (int) $pendingPayments,
                'isProtected' => $activeSubscriptions > 0 || $pendingPayments > 0,
            ];
        })->values()->all();

        return Inertia::render('admin/growth/plans/index', [
            'plans' => $presentedPlans,
            'availableModules' => self::availableModules(),
        ]);
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        abort_unless(in_array($plan->code, self::MANAGED_PLAN_CODES, true), 404);

        $validated = $request->validate([
            'business_workspace_limit' => ['required', 'integer', 'min:1', 'max:10000'],
            'workspace_members_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'workspace_branches_limit' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['required', 'string', 'distinct', Rule::in(WorkspaceProfileCatalog::moduleIds())],
        ]);

        $change = DB::transaction(function () use ($validated, $plan): array {
            $lockedPlan = Plan::query()
                ->whereKey($plan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                in_array($lockedPlan->code, self::MANAGED_PLAN_CODES, true),
                404,
            );

            $this->assertPlanDefinitionCanChange($lockedPlan);

            $before = $this->currentConfiguration($lockedPlan);

            $businessWorkspaceEntitlement = PlanEntitlement::query()->firstOrNew([
                'plan_id' => $lockedPlan->getKey(),
                'feature_key' => 'business_workspaces',
            ]);
            $businessWorkspaceEntitlement->value = [
                'limit' => (int) $validated['business_workspace_limit'],
            ];
            $businessWorkspaceEntitlement->save();

            $moduleEntitlement = PlanEntitlement::query()->firstOrNew([
                'plan_id' => $lockedPlan->getKey(),
                'feature_key' => 'workspace_modules',
            ]);
            $moduleEntitlement->value = [
                'modules' => array_values($validated['modules']),
            ];
            $moduleEntitlement->save();

            $this->writeOptionalQuota(
                (int) $lockedPlan->getKey(),
                'workspace_members',
                $validated['workspace_members_limit'] ?? null,
            );
            $this->writeOptionalQuota(
                (int) $lockedPlan->getKey(),
                'workspace_branches',
                $validated['workspace_branches_limit'] ?? null,
            );

            return [
                'before' => $before,
                'after' => $this->currentConfiguration($lockedPlan->fresh('entitlements')),
            ];
        });

        Log::notice('billing.plan_entitlements_configured', [
            'admin_user_id' => $request->user()?->getAuthIdentifier(),
            'plan_id' => $plan->getKey(),
            'plan_code' => $plan->code,
            'before' => $change['before'],
            'after' => $change['after'],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('status', 'plan-quotas-updated');
    }

    public function updateCommercial(Request $request, Plan $plan): RedirectResponse
    {
        abort_unless(in_array($plan->code, self::MANAGED_PLAN_CODES, true), 404);

        $validated = $request->validate([
            'monthly_price_amount' => ['nullable', 'integer', 'min:1', 'max:999999999999'],
            'yearly_price_amount' => ['nullable', 'integer', 'min:1', 'max:999999999999'],
            'price_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'stripe_monthly_price_id' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^price_[A-Za-z0-9_]+$/',
                Rule::unique('plans', 'stripe_price_id')->ignore($plan->getKey()),
            ],
            'stripe_yearly_price_id' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^price_[A-Za-z0-9_]+$/',
                Rule::unique('plans', 'stripe_yearly_price_id')->ignore($plan->getKey()),
            ],
            'tax_inclusive' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'is_published' => ['required', 'boolean'],
        ]);

        if ($validated['price_currency'] === 'IRR') {
            foreach (['monthly_price_amount', 'yearly_price_amount'] as $field) {
                if (($validated[$field] ?? null) !== null && (int) $validated[$field] < 1000) {
                    throw ValidationException::withMessages([
                        $field => 'مبلغ ریالی باید دست‌کم ۱٬۰۰۰ ریال باشد.',
                    ]);
                }
            }
        }

        if ($validated['is_published'] && ! $validated['is_active']) {
            throw ValidationException::withMessages([
                'is_published' => 'برای انتشار عمومی، پلن باید فعال باشد.',
            ]);
        }

        if ($validated['is_published'] && ! $plan->is_published) {
            $entitlements = $plan->entitlements()
                ->get()
                ->keyBy('feature_key');
            $workspaceValue = $entitlements->get('business_workspaces')?->value ?? [];
            $moduleValue = $entitlements->get('workspace_modules')?->value ?? [];
            $workspaceLimit = is_array($workspaceValue)
                ? (int) ($workspaceValue['limit'] ?? 0)
                : 0;
            $modules = is_array($moduleValue)
                && is_array($moduleValue['modules'] ?? null)
                ? $moduleValue['modules']
                : [];

            if (($validated['monthly_price_amount'] ?? null) === null
                || ($validated['yearly_price_amount'] ?? null) === null
                || $workspaceLimit < 1
                || $modules === []) {
                throw ValidationException::withMessages([
                    'is_published' => 'برای انتشار پلن جدید، قیمت ماهانه و سالانه، ظرفیت محدود فضای کسب‌وکار و دست‌کم یک ماژول مجاز را کامل کنید.',
                ]);
            }
        }

        $change = DB::transaction(function () use ($validated, $plan): array {
            $lockedPlan = Plan::query()
                ->whereKey($plan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(in_array($lockedPlan->code, self::MANAGED_PLAN_CODES, true), 404);

            $before = $this->currentCommercialConfiguration($lockedPlan);
            $monthlyPrice = isset($validated['monthly_price_amount'])
                ? (int) $validated['monthly_price_amount']
                : null;
            $yearlyPrice = isset($validated['yearly_price_amount'])
                ? (int) $validated['yearly_price_amount']
                : null;
            $monthlyStripePriceId = $validated['stripe_monthly_price_id'] ?? null;
            $yearlyStripePriceId = $validated['stripe_yearly_price_id'] ?? null;
            $taxInclusive = (bool) $validated['tax_inclusive'];

            $billingTermsChanged = $lockedPlan->price_amount !== $monthlyPrice
                || $lockedPlan->yearly_price_amount !== $yearlyPrice
                || strtoupper((string) ($lockedPlan->price_currency ?: 'IRR')) !== $validated['price_currency']
                || $lockedPlan->stripe_price_id !== $monthlyStripePriceId
                || $lockedPlan->stripe_yearly_price_id !== $yearlyStripePriceId
                || (bool) $lockedPlan->tax_inclusive !== $taxInclusive;

            if ($billingTermsChanged) {
                $this->assertPlanBillingTermsCanChange($lockedPlan);
            }

            $lockedPlan->forceFill([
                'price_amount' => $monthlyPrice,
                'yearly_price_amount' => $yearlyPrice,
                'price_currency' => $validated['price_currency'],
                'stripe_price_id' => $monthlyStripePriceId,
                'stripe_yearly_price_id' => $yearlyStripePriceId,
                'tax_inclusive' => $taxInclusive,
                'is_active' => (bool) $validated['is_active'],
                'is_published' => (bool) $validated['is_published'],
            ])->save();

            return [
                'before' => $before,
                'after' => $this->currentCommercialConfiguration($lockedPlan->fresh()),
            ];
        });

        Log::notice('billing.plan_commercial_configuration_updated', [
            'admin_user_id' => $request->user()?->getAuthIdentifier(),
            'plan_id' => $plan->getKey(),
            'plan_code' => $plan->code,
            'before' => $change['before'],
            'after' => $change['after'],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('status', 'plan-commercial-updated');
    }

    private function assertPlanBillingTermsCanChange(Plan $plan): void
    {
        $now = now();

        $activeSubscription = DB::table('subscriptions')
            ->where('plan_id', $plan->getKey())
            ->where('status', 'active')
            ->where('starts_at', '<=', $now)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->lockForUpdate()
            ->first();

        $pendingPayment = DB::table('payments')
            ->where('plan_id', $plan->getKey())
            ->whereIn('status', ['pending', 'gateway_unknown', 'refund_pending'])
            ->lockForUpdate()
            ->first();

        if ($activeSubscription !== null || $pendingPayment !== null) {
            throw ValidationException::withMessages([
                'commercial' => 'تا پایان اشتراک‌های فعال و تعیین تکلیف پرداخت‌های در جریان، قیمت و تنظیمات صورتحساب این پلن قابل تغییر نیست.',
            ]);
        }
    }

    /**
     * @return array<string, int|string|bool|null>
     */
    private function currentCommercialConfiguration(Plan $plan): array
    {
        return [
            'monthly_price_amount' => $plan->price_amount,
            'yearly_price_amount' => $plan->yearly_price_amount,
            'price_currency' => strtoupper((string) ($plan->price_currency ?: 'IRR')),
            'stripe_monthly_price_id' => $plan->stripe_price_id,
            'stripe_yearly_price_id' => $plan->stripe_yearly_price_id,
            'tax_inclusive' => (bool) $plan->tax_inclusive,
            'is_active' => (bool) $plan->is_active,
            'is_published' => (bool) $plan->is_published,
        ];
    }

    private function assertPlanDefinitionCanChange(Plan $plan): void
    {
        $now = now();

        $activeSubscription = DB::table('subscriptions')
            ->where('plan_id', $plan->getKey())
            ->where('status', 'active')
            ->where('starts_at', '<=', $now)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->lockForUpdate()
            ->first();

        if ($activeSubscription !== null) {
            throw ValidationException::withMessages([
                'plan' => 'تعریف پلنی که مشترک فعال دارد قفل است تا شرایط قرارداد کاربران تغییر نکند.',
            ]);
        }

        $pendingPayment = DB::table('payments')
            ->where('plan_id', $plan->getKey())
            ->whereIn('status', ['pending', 'gateway_unknown', 'refund_pending'])
            ->lockForUpdate()
            ->first();

        if ($pendingPayment !== null) {
            throw ValidationException::withMessages([
                'plan' => 'تا تعیین تکلیف پرداخت‌های در حال انجام، تغییر سهمیه و ماژول‌های این پلن مجاز نیست.',
            ]);
        }
    }

    private function writeOptionalQuota(int $planId, string $quotaKey, mixed $limit): void
    {
        $query = DB::table('plan_quotas')
            ->where('plan_id', $planId)
            ->where('quota_key', $quotaKey);

        if ($limit === null || $limit === '') {
            $query->delete();

            return;
        }

        $existing = $query->first();

        if ($existing !== null) {
            $query->update([
                'quota_limit' => (int) $limit,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('plan_quotas')->insert([
            'plan_id' => $planId,
            'quota_key' => $quotaKey,
            'quota_limit' => (int) $limit,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array{business_workspace_limit: int|null, workspace_members_limit: int|null, workspace_branches_limit: int|null, modules: list<string>}
     */
    private function currentConfiguration(Plan $plan): array
    {
        $entitlements = $plan->entitlements->keyBy('feature_key');
        $workspaceValue = $entitlements->get('business_workspaces')?->value ?? [];
        $moduleValue = $entitlements->get('workspace_modules')?->value ?? [];
        $quotas = DB::table('plan_quotas')
            ->where('plan_id', $plan->getKey())
            ->whereIn('quota_key', ['workspace_members', 'workspace_branches'])
            ->pluck('quota_limit', 'quota_key');

        return [
            'business_workspace_limit' => is_array($workspaceValue)
                && is_int($workspaceValue['limit'] ?? null)
                ? $workspaceValue['limit']
                : null,
            'workspace_members_limit' => $quotas->has('workspace_members')
                ? (int) $quotas->get('workspace_members')
                : null,
            'workspace_branches_limit' => $quotas->has('workspace_branches')
                ? (int) $quotas->get('workspace_branches')
                : null,
            'modules' => is_array($moduleValue) && is_array($moduleValue['modules'] ?? null)
                ? array_values(array_intersect(WorkspaceProfileCatalog::moduleIds(), $moduleValue['modules']))
                : [],
        ];
    }

    private static function availableModules(): array
    {
        return WorkspaceProfileCatalog::moduleOptions();
    }
}
