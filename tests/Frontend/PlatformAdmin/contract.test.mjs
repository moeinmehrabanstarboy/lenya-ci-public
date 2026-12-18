import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const readSource = (path) => readFile(new URL(path, import.meta.url), 'utf8');

const [dashboard, dashboardStyles, routes, navigation, controller, command, tenantMiddleware, workspaceMiddleware] =
    await Promise.all([
        readSource('../../../resources/js/pages/admin/dashboard.tsx'),
        readSource('../../../resources/css/admin-dashboard-experience.css'),
        readSource('../../../routes/growth.php'),
        readSource(
            '../../../resources/js/components/app-workspace-navigation.tsx',
        ),
        readSource(
            '../../../app/Http/Controllers/PlatformAdmin/PlatformAdminDashboardController.php',
        ),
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
    assert.ok(navigation.includes('href="/admin"'));
    assert.ok(dashboard.includes('href="/admin/growth"'));
    assert.ok(controller.includes("DB::table('workspaces as workspace')"));
    assert.ok(command.includes("['local', 'testing']"));
});

void test('platform-admin routes are independent of tenant and workspace context', () => {
    assert.ok(tenantMiddleware.includes("$request->is('admin', 'admin/*'"));
    assert.ok(workspaceMiddleware.includes("$request->is('admin', 'admin/*'"));
    assert.ok(tenantMiddleware.includes('must not require a selected tenant'));
    assert.ok(workspaceMiddleware.includes('must not require a selected workspace'));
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
