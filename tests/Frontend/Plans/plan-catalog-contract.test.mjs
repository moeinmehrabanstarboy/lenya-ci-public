import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('published plan cards use server entitlements and the final subscription offer', () => {
    const controller = read(
        'app/Http/Controllers/Plans/ShowPlansController.php',
    );
    const page = read('resources/js/pages/plans/index.tsx');

    assert.ok(
        controller.includes("firstWhere('feature_key', 'workspace_modules')"),
    );
    assert.ok(controller.includes("'workspaceModules' => $workspaceModules"));
    assert.ok(
        controller.includes("'taxInclusive' => (bool) $plan->tax_inclusive"),
    );
    assert.ok(
        page.includes('workspaceModules: { key: string; label: string }[]'),
    );
    assert.ok(page.includes('plan.workspaceModules.map'));
    assert.ok(page.includes('امکانات همراه پلن'));
    assert.match(page, /plan\.memberLimit\s*===\s*null/);
    assert.match(page, /plan\.branchLimit\s*===\s*null/);
    assert.ok(page.includes('plan.taxInclusive'));
    assert.ok(page.includes('annualSavings'));
    assert.match(page, /صرفه‌جویی\s*نسبت به ۱۲\s*پرداخت\s*ماهانه/);
    assert.ok(page.includes('annualDiscountPercent'));
    assert.ok(page.includes('معادل ماهانه'));
    assert.ok(page.includes('قیمت توافقی'));
    assert.ok(page.includes('۳۰ درخواست Flame'));
    assert.ok(page.includes('۱۳ ماژول پایه'));
    assert.ok(controller.includes("->orWhere('code', 'enterprise')"));
    assert.ok(controller.includes("$plan->code !== 'enterprise'"));
    assert.ok(
        !page.includes('مبلغ سالانه معادل ۱۲ ماه است و تخفیف جداگانه ندارد.'),
    );
    assert.ok(controller.includes('&& (int) $plan->price_amount > 0'));
    const presentation = read('app/Support/Plans/PlanPresentation.php');
    for (const code of ['start', 'growth_3', 'professional', 'enterprise']) {
        assert.ok(presentation.includes("'" + code + "' => ["), code);
    }
});

void test('platform administrators can safely configure commercial fields without activating live payment providers', () => {
    const routes = read('routes/growth.php');
    const controller = read(
        'app/Http/Controllers/Growth/GrowthPlanCatalogController.php',
    );
    const editor = read('resources/js/pages/admin/growth/plans/index.tsx');

    assert.ok(
        routes.includes(
            "Route::patch('/plans/{plan}/commercial', [GrowthPlanCatalogController::class, 'updateCommercial'])",
        ),
    );
    assert.ok(
        routes.includes(
            "->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])",
        ),
    );
    for (const field of [
        'monthly_price_amount',
        'yearly_price_amount',
        'price_currency',
        'stripe_monthly_price_id',
        'stripe_yearly_price_id',
        'tax_inclusive',
        'is_active',
        'is_published',
    ]) {
        assert.ok(controller.includes("'" + field + "'"), field);
        assert.ok(editor.includes(field), field);
    }
    assert.ok(controller.includes("Rule::unique('plans', 'stripe_price_id')"));
    assert.ok(
        controller.includes("Rule::unique('plans', 'stripe_yearly_price_id')"),
    );
    assert.ok(editor.includes('انتشار به‌تنهایی به‌معنای'));
    assert.match(editor, /فعال بودن\s*پرداخت نیست/);
    assert.ok(editor.includes('commercialForm.data.is_published'));
    assert.ok(!controller.includes('VANDAR_CHECKOUT_ENABLED'));
    assert.ok(!controller.includes('STRIPE_CHECKOUT_ENABLED'));
});

void test('billing terms are protected by both application and database guards', () => {
    const model = read('app/Models/Plan.php');
    const controller = read(
        'app/Http/Controllers/Growth/GrowthPlanCatalogController.php',
    );
    const migration = read(
        'database/migrations/2026_12_18_235200_protect_plan_billing_terms.php',
    );
    const featureTests = read(
        'tests/Feature/Growth/GrowthPlanCatalogAdminTest.php',
    );

    for (const field of [
        'price_amount',
        'yearly_price_amount',
        'price_currency',
        'billing_interval',
        'stripe_price_id',
        'stripe_yearly_price_id',
        'tax_inclusive',
    ]) {
        assert.ok(model.includes("'" + field + "'"), field);
        assert.ok(migration.includes('OLD.' + field), field);
    }
    assert.ok(model.includes('hasUnresolvedPayments'));
    assert.ok(controller.includes('assertPlanBillingTermsCanChange'));
    assert.ok(migration.includes('plans_protect_billing_terms_update'));
    assert.ok(
        migration.includes("'pending', 'gateway_unknown', 'refund_pending'"),
    );
    assert.ok(
        featureTests.includes(
            'test_database_rejects_direct_price_changes_for_plans_with_active_subscribers',
        ),
    );
    assert.ok(
        featureTests.includes(
            'test_admin_can_unpublish_a_plan_with_active_subscribers_without_changing_their_billing_terms',
        ),
    );
});

void test('plan catalog tests cover customer-facing disclosures and commercial administration', () => {
    const publicTests = read('tests/Feature/Plans/PlansPageTest.php');
    const adminTests = read(
        'tests/Feature/Growth/GrowthPlanCatalogAdminTest.php',
    );

    assert.ok(publicTests.includes("->has('plans', 5)"));
    assert.ok(
        publicTests.includes(
            "->has('plans.1.workspaceModules', count(WorkspaceProfileCatalog::moduleOptions()))",
        ),
    );
    assert.ok(
        publicTests.includes(
            'use App\\Support\\Workspaces\\WorkspaceProfileCatalog;',
        ),
    );
    assert.ok(
        publicTests.includes("->where('plans.3.businessWorkspaceLimit', 5)"),
    );
    assert.ok(
        publicTests.includes(
            "->where('plans.1.workspaceModules.0.label', 'عملیات مشترک')",
        ),
    );
    const catalogMigration = read(
        'database/migrations/2026_12_19_000100_finalize_public_subscription_catalog.php',
    );
    assert.ok(catalogMigration.includes("'monthly' => 3_190_000"));
    assert.ok(catalogMigration.includes("'yearly' => 33_000_000"));
    assert.ok(catalogMigration.includes("'yearly' => 54_000_000"));
    assert.ok(catalogMigration.includes("'yearly' => 78_000_000"));
    assert.ok(catalogMigration.includes("'branches' => 3"));
    assert.ok(catalogMigration.includes("'members' => 30"));
    assert.ok(
        adminTests.includes(
            'test_platform_admin_can_configure_plan_prices_provider_prices_and_publication_without_enabling_a_gateway',
        ),
    );
    assert.ok(
        adminTests.includes(
            'test_plan_prices_cannot_be_changed_while_an_active_subscription_exists',
        ),
    );
    assert.ok(
        adminTests.includes(
            'test_commercial_configuration_rejects_inactive_published_plans_and_invalid_rial_prices',
        ),
    );
    assert.ok(
        adminTests.includes(
            'test_enterprise_cannot_be_published_until_price_capacity_and_modules_are_configured',
        ),
    );
});

void test('approved Iranian pricing and upgrade economics remain mathematically accurate', () => {
    const tiers = [
        { monthly: 3_190_000, yearly: 33_000_000, workspaces: 1 },
        { monthly: 5_900_000, yearly: 54_000_000, workspaces: 3 },
        { monthly: 7_800_000, yearly: 78_000_000, workspaces: 5 },
    ];
    const annualDiscounts = tiers.map(({ monthly, yearly }) =>
        Math.round(((monthly * 12 - yearly) / (monthly * 12)) * 100),
    );
    assert.deepEqual(annualDiscounts, [14, 24, 17]);

    const workspaceCosts = tiers.map(({ monthly, workspaces }) =>
        Math.round(monthly / workspaces),
    );
    assert.deepEqual(workspaceCosts, [3_190_000, 1_966_667, 1_560_000]);

    const lowerCostByTier = [
        Math.round((1 - workspaceCosts[1] / workspaceCosts[0]) * 100),
        Math.round((1 - workspaceCosts[2] / workspaceCosts[1]) * 100),
    ];
    assert.deepEqual(lowerCostByTier, [38, 21]);

    const incrementalMonthlyPrices = [
        tiers[1].monthly - tiers[0].monthly,
        tiers[2].monthly - tiers[1].monthly,
    ];
    assert.deepEqual(incrementalMonthlyPrices, [2_710_000, 1_900_000]);
});

void test('the public pricing journey exposes all five tiers before registration', () => {
    const publicController = read(
        'app/Http/Controllers/Plans/ShowPublicPlansController.php',
    );
    const publicPage = read('resources/js/pages/plans/public.tsx');
    const routes = read('routes/web.php');
    const header = read('resources/js/components/landing/header.tsx');
    const hero = read('resources/js/components/landing/hero.tsx');

    assert.ok(
        routes.includes(
            "Route::get('/pricing', ShowPublicPlansController::class)->name('pricing.index')",
        ),
    );
    assert.ok(
        routes.indexOf("name('pricing.index')") <
            routes.indexOf('Route::middleware($dashboardMiddleware)'),
    );
    assert.ok(
        publicController.includes(
            "->orWhereIn('code', ['personal', 'enterprise'])",
        ),
    );
    assert.ok(publicController.includes("Inertia::render('plans/public'"));
    assert.ok(publicPage.includes('getAnnualDiscount'));
    assert.ok(publicPage.includes('maxAnnualDiscount'));
    assert.ok(publicPage.includes('٪ صرفه‌جویی با'));
    assert.ok(publicPage.includes('پرداخت سالانه'));
    assert.ok(publicPage.includes('incrementalMonthlyPrice'));
    assert.ok(publicPage.includes('فضای کاری بیشتر از'));
    assert.ok(publicPage.includes("پلن{' '}"));
    assert.ok(publicPage.includes('workspaceAdvantageFromPrevious'));
    assert.ok(
        publicPage.includes('getMonthlyEquivalent(startPlan, billingInterval)'),
    );
    assert.ok(publicPage.includes('comparisonRows'));
    assert.ok(publicPage.includes('plan-comparison-title'));
    assert.ok(publicPage.includes('plan-faq-title'));
    assert.ok(publicPage.includes('سؤالات پرتکرار پیش از خرید'));
    assert.ok(publicPage.includes('۳۰ درخواست Flame'));
    assert.ok(publicPage.includes('monthlySavings'));
    assert.ok(publicPage.includes('هزینه میانگین ماهانه هر'));
    assert.ok(publicPage.includes('فضای کاری:'));
    assert.ok(publicPage.includes('بدون سقف پلنی برای'));
    assert.ok(publicPage.includes('اسناد، رسیدها، چک‌ها'));
    assert.ok(publicPage.includes('و تراکنش‌ها'));
    assert.ok(publicPage.includes('برای سازمان‌ها و گروه‌های حسابداری'));
    assert.ok(publicPage.includes('سهمیه اولیه حساب'));
    assert.ok(publicPage.includes('دوره‌ای بازنشانی نمی‌شود'));
    assert.ok(
        read('app/Services/Ai/PersonalFlameQuota.php').includes(
            'PERSONAL_REQUEST_LIMIT = 30',
        ),
    );
    assert.ok(
        read('app/Ai/Core/Gateway/ChatGateway.php').includes(
            'personal_flame_quota_exceeded',
        ),
    );
    assert.ok(
        read(
            'database/migrations/2026_12_19_000200_create_ai_usage_counters_table.php',
        ).includes('ai_usage_counters'),
    );
    assert.ok(!publicPage.includes('۱۰ GB'));
    assert.ok(!publicPage.includes('۲۵ GB'));
    assert.ok(!publicPage.includes('۵۰ GB'));
    assert.ok(header.includes("href: '/pricing'"));
    assert.ok(hero.includes('مشاهده تعرفه‌ها'));
});
