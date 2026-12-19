import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('subscription owners can schedule end-of-period cancellation and resume renewal', () => {
    const page = read('resources/js/pages/plans/index.tsx');
    const routes = read('routes/web.php');
    const controller = read(
        'app/Http/Controllers/Subscriptions/SubscriptionCancellationController.php',
    );
    const service = read(
        'app/Services/Subscriptions/ManageSubscriptionCancellation.php',
    );

    assert.ok(
        routes.includes(
            "Route::post('/subscription/cancellation', [SubscriptionCancellationController::class, 'schedule'])",
        ),
    );
    assert.ok(
        routes.includes(
            "Route::post('/subscription/cancellation/resume', [SubscriptionCancellationController::class, 'resume'])",
        ),
    );
    assert.ok(page.includes('canManageSubscription'));
    assert.ok(page.includes('currentSubscription.isEffective'));
    assert.ok(page.includes('currentSubscription.endsAt !== null'));
    assert.ok(
        page.includes("cancelSubscription.post('/subscription/cancellation'"),
    );
    assert.ok(
        page.includes(
            "resumeSubscription.post('/subscription/cancellation/resume'",
        ),
    );
    assert.ok(page.includes('role="alertdialog"'));
    assert.ok(page.includes('لغو اشتراک در پایان دوره'));
    assert.ok(page.includes('دسترسی شما تا پایان دوره فعلی'));
    assert.ok(page.includes('ادامه اشتراک و تمدید بعدی'));
    assert.ok(controller.includes('$cancellations->schedule('));
    assert.ok(controller.includes('$cancellations->resume('));
    assert.ok(service.includes('cancellation_scheduled'));
    assert.ok(service.includes('cancellation_resumed'));
});

void test('customer plan comparison exposes licensed modules, quotas and tax presentation', () => {
    const controller = read(
        'app/Http/Controllers/Plans/ShowPlansController.php',
    );
    const page = read('resources/js/pages/plans/index.tsx');
    const publicController = read(
        'app/Http/Controllers/Plans/ShowPublicPlansController.php',
    );
    const publicPage = read('resources/js/pages/plans/public.tsx');

    assert.ok(controller.includes("'workspaceModules' => $workspaceModules"));
    assert.ok(controller.includes("'storage' => $storageSnapshot"));
    assert.ok(
        controller.includes(
            "'storageLimitBytes' => $storageQuota->quotaBytesForPlan($plan)",
        ),
    );
    assert.ok(
        publicController.includes(
            "'storageLimitBytes' => $storageQuota->quotaBytesForPlan($plan)",
        ),
    );
    assert.ok(page.includes('currentSubscription.storage.limitBytes'));
    assert.ok(page.includes('فضای ذخیره‌سازی فایل‌ها'));
    assert.ok(publicPage.includes('plan.storageLimitBytes'));
    assert.ok(publicPage.includes('فضای ذخیره‌سازی مشترک حساب'));
    assert.ok(
        controller.includes("'taxInclusive' => (bool) $plan->tax_inclusive"),
    );
    assert.ok(page.includes('plan.workspaceModules.map'));
    assert.ok(page.includes('plan.taxInclusive'));
    assert.ok(page.includes('plan.memberLimit === null'));
    assert.ok(page.includes('plan.branchLimit === null'));
    assert.ok(page.includes('annualDiscountPercent'));
    assert.ok(page.includes('معادل ماهانه'));
    assert.ok(page.includes('قیمت توافقی'));
    assert.ok(page.includes('۳۰ درخواست Flame'));
    assert.ok(page.includes('پشتیبانی برخط'));
    assert.ok(page.includes('تمام نقش‌ها و سطح‌های دسترسی فعال'));
    assert.ok(controller.includes("->orWhere('code', 'enterprise')"));
});

void test('platform administrators can safely configure commercial plan terms separately from payment activation', () => {
    const routes = read('routes/growth.php');
    const controller = read(
        'app/Http/Controllers/Growth/GrowthPlanCatalogController.php',
    );
    const page = read('resources/js/pages/admin/growth/plans/index.tsx');
    const model = read('app/Models/Plan.php');
    const migration = read(
        'database/migrations/2026_12_18_235200_protect_plan_billing_terms.php',
    );

    assert.ok(
        routes.includes(
            "Route::patch('/plans/{plan}/commercial', [GrowthPlanCatalogController::class, 'updateCommercial'])",
        ),
    );
    assert.ok(
        controller.includes(
            "'monthly_price_amount' => ['nullable', 'integer', 'min:1'",
        ),
    );
    assert.ok(controller.includes("'stripe_monthly_price_id'"));
    assert.ok(controller.includes("Rule::unique('plans', 'stripe_price_id')"));
    assert.ok(
        controller.includes(
            '$this->assertPlanBillingTermsCanChange($lockedPlan)',
        ),
    );
    assert.ok(
        controller.includes("'billing.plan_commercial_configuration_updated'"),
    );
    assert.ok(
        page.includes(
            "commercialForm.patch('/admin/growth/plans/' + plan.id + '/commercial'",
        ),
    );
    assert.ok(page.includes('price_currency'));
    assert.ok(page.includes('is_published'));
    assert.ok(
        page.includes('این فرم هیچ درگاه یا پرداخت زنده‌ای را فعال نمی‌کند'),
    );
    assert.ok(model.includes('hasUnresolvedPayments'));
    assert.ok(migration.includes('plans_protect_billing_terms_update'));
});

void test('tenant storage uploads are enforced separately from the shared server-wide quota', () => {
    const storage = read('app/Services/Storage/TenantStorageQuotaService.php');
    const migration = read(
        'database/migrations/2026_12_19_000400_add_tenant_storage_quotas.php',
    );
    const knowledge = read('app/Ai/Knowledge/KnowledgeSourceManager.php');
    const imports = read('app/Services/DataExchange/DataImportService.php');
    const projects = read('app/Services/Projects/ProjectAccountingService.php');
    const plansController = read(
        'app/Http/Controllers/Growth/GrowthPlanCatalogController.php',
    );
    const plansRoutes = read('routes/growth.php');
    const adminPage = read('resources/js/pages/admin/growth/plans/index.tsx');
    const adminController = read(
        'app/Http/Controllers/Growth/GrowthPlanCatalogController.php',
    );
    const serverQuota = read('app/Services/Storage/ServerUploadQuota.php');

    assert.ok(storage.includes('lockForUpdate()'));
    assert.ok(storage.includes('reservation_expires_at'));
    assert.ok(storage.includes('effectivePlan'));
    assert.ok(storage.includes("'project_accounting_document'"));
    assert.ok(migration.includes("'personal' => 200 * 1024 * 1024"));
    assert.ok(migration.includes("'start' => 300 * 1024 * 1024"));
    assert.ok(migration.includes("'growth_3' => 500 * 1024 * 1024"));
    assert.ok(migration.includes("'professional' => 1024 * 1024 * 1024"));
    assert.ok(migration.includes('backfillProjectDocuments'));
    assert.ok(knowledge.includes('commitReservation'));
    assert.ok(imports.includes('commitReservation'));
    assert.ok(projects.includes('commitReservation'));
    assert.ok(
        projects.includes('$this->uploadQuota->assertCanStore($fileSize)'),
    );
    assert.ok(plansController.includes('public function updateStorageQuota'));
    assert.ok(
        plansController.includes('public function updateTenantStorageQuota'),
    );
    assert.ok(
        plansController.includes(
            "'enterpriseTenants' => $presentedEnterpriseTenants",
        ),
    );
    assert.ok(plansRoutes.includes("'/plans/{plan}/storage'"));
    assert.ok(plansRoutes.includes("'/plans/tenants/{tenant}/storage'"));
    assert.ok(adminPage.includes('storage_quota_mb'));
    assert.ok(adminPage.includes('enterpriseTenants.map'));
    assert.ok(adminController.includes('tenant_storage_quotas'));
    assert.ok(storage.includes('quotaBytesForTenant'));
    assert.ok(serverQuota.includes('server_quota_bytes'));
});
