import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const read = (path) => readFileSync(resolve(root, path), 'utf8').replace(/\s+/g, ' ');

void test('Store navigation exposes the real purchase-payment workflow', () => {
    const overview = read('resources/js/pages/verticals/store/live/index.tsx');
    const operationsRoutes = read('routes/operations.php');
    const financeRoutes = read('routes/business-finance.php');
    const operationsController = read('app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php');
    const financeController = read('app/Http/Controllers/Workspaces/BusinessFinancialIntegrationController.php');

    assert.match(overview, /href: 'purchase-payments'/);
    assert.match(overview, /پرداخت‌های خرید/);
    assert.match(overview, /CreditCard/);
    assert.match(operationsRoutes, /prefix\('\/workspaces\/\{workspace\}\/store'\)/);
    assert.match(operationsController, /'purchases' => \['component' => 'verticals\/store\/live\/purchases\/index'/);
    assert.match(financeRoutes, /get\('\/purchase-payments'/);
    assert.match(financeRoutes, /post\('\/purchases\/\{order\}\/payments'/);
    assert.match(financeController, /verticals\/store\/live\/purchase-payments\/index/);
    assert.match(financeController, /recordPurchasePayment/);
});

void test('Store operations use server pagination, validation feedback and protected mutations', () => {
    const page = read('resources/js/components/workspaces/operations/operations-live-page.tsx');
    const service = read('app/Services/Operations/SharedOperationsService.php');

    assert.match(service, /paginate\(20\)->withQueryString\(\)/);
    assert.match(page, /router\.get\(/);
    assert.match(page, /aria-label="صفحه‌بندی"/);
    assert.match(page, /links\.map/);
    assert.match(page, /preserveScroll: true/);
    assert.match(page, /processingRef\.current/);
    assert.match(page, /onError:/);
    assert.match(page, /onSuccess:/);
    assert.match(page, /window\.confirm/);
    assert.match(page, /\/purchasing\//);
    assert.match(page, /\/sales\//);
    assert.match(page, /\/pos\/sales\//);
});

void test('Restaurant legacy menu, floor and billing URLs render the live branch contract', () => {
    const routes = read('routes/restaurant.php');
    const controller = read('app/Http/Controllers/Workspaces/RestaurantController.php');

    for (const section of ['menu', 'floor', 'billing']) {
        assert.ok(routes.includes("Route::get('/" + section + "', [RestaurantController::class, 'show'])"));
    }
    assert.match(controller, /verticals\/restaurant\/live\/index/);
    assert.match(controller, /restaurant->pageData\(\$workspace, \$branch, \$request->user\(\)\)/);
    assert.match(routes, /post\('\/orders\/\{order\}\/bills'/);
    assert.match(routes, /post\('\/orders\/\{order\}\/bills\/\{bill\}\/payments'/);
    assert.match(routes, /post\('\/orders',/);
});

void test('Gaming entry point uses persisted operations and keeps session controls server-backed', () => {
    const routes = read('routes/gaming.php');
    const controller = read('app/Http/Controllers/Workspaces/GamingCenterController.php');
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');

    assert.ok(routes.includes("Route::get('/', [GamingCenterController::class, 'show'])"));
    assert.match(controller, /verticals\/gaming\/live\/index/);
    assert.match(controller, /gaming->pageData\(\$workspace, \$branch, \$request->user\(\)\)/);
    for (const contract of [
        /post\('\/stations\/\{station\}\/sessions'/,
        /patch\('\/sessions\/\{session\}\/end'/,
        /post\('\/sessions\/\{session\}\/services'/,
        /post\('\/sessions\/\{session\}\/bills\/\{bill\}\/payments'/,
        /post\('\/tariffs'/,
        /post\('\/time-packages'/,
        /post\('\/services'/,
    ]) {
        assert.match(routes, contract);
    }
    assert.match(service, /function startSession/);
    assert.match(service, /function endSession/);
    assert.match(page, /router\.post/);
    assert.match(page, /router\.patch/);
    assert.match(page, /sessions: GamingSession\[\]/);
    assert.match(page, /stations: GamingStation\[\]/);
});

void test('Hospitality legacy entry points resolve to the live server-backed page and guarded operations', () => {
    const routes = read('routes/hospitality.php');
    const controller = read('app/Http/Controllers/Workspaces/HospitalityController.php');
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const page = read('resources/js/pages/verticals/hospitality/live/index.tsx');

    assert.match(routes, /foreach \(\['reservations', 'rooms', 'room-types', 'rates', 'check-in', 'housekeeping', 'folio'\] as \$section\)/);
    assert.match(controller, /verticals\/hospitality\/live\/index/);
    assert.match(controller, /hospitality->pageData\(\$workspace, \$branch, \$request->user\(\)\)/);
    assert.match(controller, /after:arrival_date/);
    assert.match(routes, /post\('\/reservations'/);
    assert.match(routes, /post\('\/reservations\/\{reservation\}\/check-in'/);
    assert.match(routes, /post\('\/stays\/\{stay\}\/check-out'/);
    assert.match(routes, /post\('\/folios\/\{folio\}\/settlement'/);
    assert.match(routes, /patch\('\/housekeeping\/tasks\/\{task\}\/status'/);
    assert.match(service, /function availability/);
    assert.match(service, /function checkIn/);
    assert.match(service, /function checkOut/);
    assert.match(page, /props\.reservations/);
    assert.match(page, /props\.rooms/);
    assert.match(page, /props\.tasks/);
});

void test('All four operational report routes share database-backed reporting and date filters', () => {
    const routes = read('routes/vertical-reports.php');
    const controller = read('app/Http/Controllers/Workspaces/VerticalOperationalReportController.php');
    const service = read('app/Services/Workspaces/BuildVerticalOperationalReport.php');
    const page = read('resources/js/components/verticals/reports/operational-reports-page.tsx');

    for (const vertical of ['store', 'restaurant', 'gaming', 'hospitality']) {
        assert.match(routes, new RegExp('workspaces\\.' + vertical + '\\.reports'));
        assert.match(controller, new RegExp("'" + vertical + "'"));
    }
    assert.match(service, /match \(\$vertical\)/);
    assert.match(service, /DB::table\('operations_sales_orders as orders'\)/);
    assert.match(service, /DB::table\('restaurant_orders'\)/);
    assert.match(service, /DB::table\('gaming_sessions'\)/);
    assert.match(service, /DB::table\('hospitality_reservations'\)/);
    assert.match(service, /where\('tenant_id', \$tenantId\)/);
    assert.match(service, /where\('workspace_id', \$workspaceId\)/);
    assert.match(page, /router\.get\(/);
    assert.match(page, /preserveScroll: true/);
    assert.match(page, /props\.metrics\.map/);
    assert.match(page, /props\.financialTotals/);
    assert.match(page, /aria-live="polite"/);
});
