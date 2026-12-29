import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const readSource = (path) => readFile(new URL(path, import.meta.url), 'utf8');

const [
    dashboard,
    dashboardStyles,
    routes,
    navigation,
    controller,
    capacityMetrics,
    command,
    tenantMiddleware,
    workspaceMiddleware,
] = await Promise.all([
    readSource('../../../resources/js/pages/admin/dashboard.tsx'),
    readSource('../../../resources/css/admin-dashboard-experience.css'),
    readSource('../../../routes/growth.php'),
    readSource('../../../resources/js/components/app-workspace-navigation.tsx'),
    readSource(
        '../../../app/Http/Controllers/PlatformAdmin/PlatformAdminDashboardController.php',
    ),
    readSource('../../../app/Services/PlatformAdmin/PlatformAdminCapacityMetrics.php'),
    readSource('../../../app/Console/Commands/SetupLocalPlatformAdmin.php'),
    readSource('../../../app/Http/Middleware/SetCurrentTenant.php'),
    readSource('../../../app/Http/Middleware/SetCurrentWorkspace.php'),
]);

void test('the platform dashboard and entry point use the platform-admin access gate', () => {
    assert.ok(
        routes.includes(
            "Route::get('/admin', PlatformAdminDashboardController::class)",
        ),
    );
    assert.ok(routes.includes('EnsureGrowthPlatformAdmin::class'));
    assert.ok(navigation.includes('growth.isPlatformAdmin'));
    assert.ok(navigation.includes("href: '/admin'"));
    assert.ok(dashboard.includes('href="/admin/growth"'));
    assert.ok(controller.includes("DB::table('workspaces as workspace')"));
    assert.ok(command.includes("['local', 'testing']"));
});

void test('platform-admin routes are independent of tenant and workspace context', () => {
    assert.ok(tenantMiddleware.includes("$request->is('admin', 'admin/*'"));
    assert.ok(workspaceMiddleware.includes("$request->is('admin', 'admin/*'"));
    assert.ok(tenantMiddleware.includes('must not require a selected tenant'));
    assert.ok(
        workspaceMiddleware.includes('must not require a selected workspace'),
    );
});

void test('the main admin surface is RTL, responsive, and respects reduced motion', () => {
    assert.ok(
        dashboard.includes('../../../css/admin-dashboard-experience.css'),
    );
    assert.ok(dashboard.includes('dir="rtl"'));
    assert.ok(dashboard.includes('مرکز مدیریت کل لنیا'));
    assert.ok(dashboardStyles.includes('@media (max-width: 640px)'));
    assert.ok(dashboardStyles.includes('prefers-reduced-motion: reduce'));
    assert.ok(!dashboard.includes('<AppLayout'));
});

void test('platform growth pages reuse the persistent shell without mounting a second sidebar', async () => {
    const growthPages = [
        '../../../resources/js/pages/admin/growth/dashboard.tsx',
        '../../../resources/js/pages/admin/growth/content/index.tsx',
        '../../../resources/js/pages/admin/growth/media/index.tsx',
        '../../../resources/js/pages/admin/growth/plans/index.tsx',
        '../../../resources/js/pages/admin/growth/leads/index.tsx',
        '../../../resources/js/pages/admin/growth/campaigns/index.tsx',
        '../../../resources/js/pages/admin/growth/experiments/index.tsx',
        '../../../resources/js/pages/admin/growth/demos/index.tsx',
        '../../../resources/js/pages/admin/growth/industries/index.tsx',
        '../../../resources/js/pages/admin/growth/agent/index.tsx',
    ];
    const [pageSources, bootstrap, appLayout] = await Promise.all([
        Promise.all(growthPages.map((path) => readSource(path))),
        readSource('../../../resources/js/app.tsx'),
        readSource('../../../resources/js/layouts/app-layout.tsx'),
    ]);

    for (const [index, source] of pageSources.entries()) {
        assert.ok(
            !source.includes('AppLayout'),
            growthPages[index] + ' must not mount a nested app layout.',
        );
    }

    assert.ok(
        bootstrap.includes('return [AppLayout, AssistantShell]'),
        'The authenticated app must provide the persistent shared shell.',
    );
    assert.ok(
        appLayout.includes(
            '<AppLayoutTemplate breadcrumbs={resolvedBreadcrumbs}>',
        ),
    );

    for (const path of [
        '/admin/growth',
        '/admin/growth/content',
        '/admin/growth/media',
        '/admin/growth/plans',
        '/admin/growth/leads',
        '/admin/growth/campaigns',
        '/admin/growth/experiments',
        '/admin/growth/demos',
        '/admin/growth/industries',
        '/admin/growth/agent',
    ]) {
        assert.ok(appLayout.includes(path), path);
    }
});

void test('payment health maps ambiguous and terminal provider states to Persian labels', () => {
    assert.ok(dashboard.includes("'gateway_unknown'"));
    assert.ok(dashboard.includes("'canceled'"));
    assert.ok(dashboard.includes("'refunded'"));
    assert.ok(dashboard.includes("'expired'"));
    assert.ok(dashboard.includes('نتیجه نامشخص درگاه'));
    assert.ok(dashboard.includes('بازپرداخت نیازمند بررسی'));
    assert.ok(dashboard.includes('درخواست لغو حل‌نشده'));
});

void test('platform dashboard surfaces stale retention runs and unavailable queue telemetry explicitly', () => {
    assert.ok(dashboard.includes('is_stale: boolean'));
    assert.ok(dashboard.includes('overview.retention_runs.tracking.is_stale'));
    assert.ok(dashboard.includes('overview.retention_runs.media.is_stale'));
    assert.ok(dashboard.includes('overview.retention_runs.intelligence.is_stale'));
    assert.ok(dashboard.includes('رویدادهای Intelligence پاک‌سازی‌شده'));
    assert.ok(capacityMetrics.includes("'intelligence' => 'platform_intelligence_events'"));
    assert.ok(dashboard.includes('وضعیت صف اجرا'));
    assert.ok(dashboard.includes('مقدار صفر فرض نشده است'));
});
