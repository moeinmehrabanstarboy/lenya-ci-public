import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const read = (path) =>
    readFileSync(resolve(root, path), 'utf8').replace(/\s+/g, ' ');

void test('Store dashboard links to live purchase payments', () => {
    const overview = read('resources/js/pages/verticals/store/live/index.tsx');
    const financeRoutes = read('routes/business-finance.php');
    const financeController = read(
        'app/Http/Controllers/Workspaces/BusinessFinancialIntegrationController.php',
    );

    assert.ok(overview.includes("href: 'purchase-payments'"));
    assert.ok(overview.includes('پرداخت‌های خرید'));
    assert.ok(overview.includes('CreditCard'));
    assert.ok(financeRoutes.includes("Route::get('/purchase-payments'"));
    assert.ok(
        financeRoutes.includes("Route::post('/purchases/{order}/payments'"),
    );
    assert.ok(
        financeController.includes(
            'verticals/store/live/purchase-payments/index',
        ),
    );
    assert.ok(financeController.includes('recordPurchasePayment'));
});

void test('Store operations use server pagination and guarded live mutations', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');

    assert.ok(service.includes('paginate(20)->withQueryString()'));
    assert.ok(page.includes('router.get('));
    assert.ok(page.includes('aria-label="صفحه‌بندی"'));
    assert.ok(page.includes('links.map'));
    assert.ok(page.includes('preserveScroll: true'));
    assert.ok(page.includes('processingRef.current'));
    assert.ok(page.includes('onError:'));
    assert.ok(page.includes('onSuccess:'));
    assert.ok(page.includes('window.confirm'));

    for (const path of ['/purchasing/', '/sales/', '/pos/sales/']) {
        assert.ok(page.includes(path), `Missing live operation: ${path}`);
    }
});

void test('Finance managers can view operational financial data while settlement remains manage-gated', () => {
    const restaurant = read('app/Services/Restaurant/RestaurantService.php');
    const gaming = read('app/Services/Gaming/GamingCenterService.php');
    const hospitality = read('app/Services/Hospitality/HospitalityService.php');

    assert.ok(
        restaurant.includes(
            "|| $this->permissions->allows($workspaceRole, 'finance.manage'",
        ),
    );
    assert.ok(
        gaming.includes(
            "$canManageFinance = $this->permissions->allows($workspaceRole, 'finance.manage'",
        ),
    );
    assert.ok(gaming.includes('$canViewFinance = $canManageFinance'));
    assert.ok(
        gaming.includes(
            "if (! $this->permissions->allows($role, 'finance.manage'",
        ),
    );
    assert.ok(hospitality.includes("'canViewFinance' => $canViewFinance"));
    assert.ok(hospitality.includes("'canSettle' => $canManageFinance"));
    assert.ok(
        read(
            'resources/js/pages/verticals/hospitality/live/index.tsx',
        ).includes('canViewFinance: boolean;'),
    );
    assert.ok(
        hospitality.includes(
            "$this->permissions->allows($role, 'finance.view'",
        ),
    );
});

void test('POS only exposes inputs consumed by the server financial contract', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const financial = read(
        'app/Services/Financial/FinancialDocumentService.php',
    );

    assert.ok(page.includes('حساب دریافت را انتخاب کنید'));
    assert.ok(!page.includes("val('pos_category')"));
    assert.ok(!page.includes("'pos_category'"));
    assert.ok(controller.includes("'payment_amount' => ['required'"));
    assert.ok(controller.includes("'financial_account_id' => ['required'"));
    assert.ok(financial.includes("'4000'"));
});

void test('Operational reports expose finance totals to finance managers and display date validation errors', () => {
    const service = read(
        'app/Services/Workspaces/BuildVerticalOperationalReport.php',
    );
    const page = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );

    assert.ok(
        service.includes("$this->permissions->allows($role, 'finance.view'"),
    );
    assert.ok(
        service.includes("$this->permissions->allows($role, 'finance.manage'"),
    );
    assert.ok(page.includes('errors?: Record<string, string>'));
    assert.ok(page.includes('onError: (errors)'));
    assert.ok(page.includes('props.errors?.from'));
    assert.ok(page.includes('props.errors?.to'));
    assert.ok(page.includes('role="alert"'));
});

void test('Store catalog audit validates branch references for price lists and stock reservations', () => {
    const source = read(
        'app/Services/Operations/StoreCatalogExtensionService.php',
    );

    assert.ok(source.includes("array_key_exists('branch_id', $metadata)"));
    assert.ok(source.includes("->where('tenant_id', $tenantId)"));
    assert.ok(source.includes("->where('workspace_id', $workspaceId)"));
    assert.ok(
        source.includes(
            "'branch_id' => $list->branch_id === null ? null : (int) $list->branch_id",
        ),
    );
    assert.ok(
        source.includes(
            "'branch_id' => $order->branch_id === null ? null : (int) $order->branch_id",
        ),
    );
});

void test('Store variant status transitions submit revision and idempotency contracts', () => {
    const source = read(
        'resources/js/pages/verticals/store/variants/index.tsx',
    ).replace(/\\s+/g, ' ');
    const start = source.indexOf('function toggleVariant');
    const end = source.indexOf('async function changeStockReservation', start);
    const toggle = source.slice(start, end);

    assert.ok(toggle.includes('expected_revision: product.revision'));
    assert.ok(toggle.includes('idempotency_key: requestKey()'));
    assert.ok(toggle.includes("base + '/variants/' + product.id + '/status'"));
});

void test('Store returns support bounded partial quantities and require server-side reasons', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const storeController = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const returnsPage = read(
        'resources/js/pages/verticals/store/returns/index.tsx',
    );

    assert.ok(page.includes('purchase_return_quantity_${row.id}_${line.id}'));
    assert.ok(page.includes('sale_return_quantity_${row.id}_${line.id}'));
    assert.match(page, /max=\{\s*available\s*\}/);
    assert.ok(page.includes('flex min-w-[15rem] flex-col gap-2'));
    assert.ok(page.includes("compareDecimalAmounts( line.quantity, '0', )"));
    assert.ok(
        page.includes(
            'compareDecimalAmounts( line.quantity, line.available, )',
        ),
    );
    assert.ok(page.includes('quantity: line.quantity'));
    assert.ok(
        controller.includes(
            "'reason' => ['required', 'string', 'min:2', 'max:180']",
        ),
    );
    assert.ok(
        controller.includes(
            "'idempotency_key' => ['required', 'string', 'min:16', 'max:100'",
        ),
    );
    assert.ok(service.includes('private function normalizedReturnRequest'));
    assert.ok(service.includes('mb_strlen($reason) < 2'));
    assert.ok(
        storeController.includes(
            "'returns' => ['component' => 'verticals/store/live/sales/index', 'section' => 'sales']",
        ),
    );
    assert.ok(returnsPage.includes("export { default } from '../live/sales'"));
});

void test('Store party directories preserve server-side kind filters and support revision-safe edits', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const routes = read('routes/operations.php');

    assert.ok(page.includes('const partyListUrl = partyKind'));
    assert.ok(page.includes('router.get( partyListUrl'));
    assert.ok(page.includes('const filteredParties = parties;'));
    assert.ok(page.includes('ویرایش طرف تجاری'));
    assert.ok(page.includes('`/parties/${editingPartyId}`'));
    assert.match(page, /expected_revision:\s*Number\(\s*val\(/);
    assert.ok(page.includes('idempotency_key: val('));
    assert.ok(!page.includes('API ویرایش مشخصات هنوز ارائه نشده است'));
    assert.ok(
        controller.includes(
            "'expected_revision' => ['required', 'integer', 'min:1']",
        ),
    );
    assert.ok(controller.includes("'idempotency_key' => ['required'"));
    assert.ok(service.includes("->whereIn('type', [$partyKind, 'both'])"));
    assert.ok(service.includes('operations_party_events'));
    assert.ok(service.includes('$expectedRevision !== $fromRevision'));
    assert.ok(routes.includes("Route::patch('/parties/{party}'"));
});

void test('Store return financial controls are permission-gated and use the matching ledger categories', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');

    assert.ok(page.includes('canManageFinancials?: boolean'));
    assert.ok(
        page.includes(
            'const canManageFinancials = props.canManageFinancials === true;',
        ),
    );
    assert.ok(page.includes('{canManageFinancials ? ('));
    assert.match(
        page,
        /options=\{optionRows\(\s*val\('direction', 'in'\) === 'in'\s*\?\s*incomeCategories\s*:\s*expenseCategories\s*,?\s*\)\}/,
    );
    assert.ok(
        /financial_account_id:\s*Number\(\s*financialAccountId\s*,?\s*\)/.test(
            page,
        ),
    );
    assert.ok(page.includes('afterSuccess?: () => void'));
    assert.ok(
        page.includes(
            'send(path, data, method, afterSuccess === undefined, afterSuccess)',
        ),
    );
    assert.match(
        page,
        /set\( `purchase_return_reason_\$\{row\.id\}`, ''\s*,\s*\)/,
    );
    assert.match(page, /set\( `sale_return_reason_\$\{row\.id\}`, ''\s*,\s*\)/);
    assert.ok(
        service.includes(
            "'canManageFinancials' => $isWorkspaceWritable && $canManageFinancials",
        ),
    );
    assert.ok(
        service.includes(
            "$this->permissions->allows($workspaceRole, 'finance.manage'",
        ),
    );
    assert.ok(service.includes('|| $canManageFinancials;'));
});

void test('Operational report finance totals remain permission-gated and tenant scoped', () => {
    const page = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    const service = read(
        'app/Services/Workspaces/BuildVerticalOperationalReport.php',
    );

    assert.ok(page.includes('{props.canViewFinancials && ('));
    assert.ok(
        service.includes("$this->permissions->allows($role, 'finance.view'"),
    );
    assert.ok(
        service.includes("$this->permissions->allows($role, 'finance.manage'"),
    );
    assert.ok(service.includes('$financialTotals = $canViewFinance'));
    assert.ok(service.includes('$canViewFinance && $settlements !== null'));
    assert.ok(service.includes('$canViewFinance && $payments !== null'));
    assert.ok(service.includes('if ($canViewFinance) {'));
    assert.ok(service.includes("->where('tenant_id', $tenant->getKey())"));
    assert.ok(
        service.includes("->where('workspace_id', $workspace->getKey())"),
    );
    assert.ok(service.includes("->where('id', $branchId)"));
    assert.ok(service.includes("whereIn('id', $restrictedBranchIds)"));
});

void test('Gaming and Restaurant reservation forms expose visible keyboard focus', () => {
    const paths = [
        'resources/js/pages/verticals/gaming/reservations/index.tsx',
        'resources/js/pages/verticals/gaming/waitlist/index.tsx',
        'resources/js/pages/verticals/restaurant/reservations/index.tsx',
        'resources/js/pages/verticals/restaurant/orders/index.tsx',
    ];

    for (const path of paths) {
        const page = read(path);
        assert.ok(page.includes('focus-visible:outline-none'));
        assert.ok(
            page.includes('focus-visible:ring-2 focus-visible:ring-ring'),
        );
    }
});

void test('Legacy demo vertical entrypoints delegate to server-backed live pages', () => {
    const aliases = [
        [
            'resources/js/pages/verticals/restaurant/index.tsx',
            "export { default } from './live/index';",
        ],
        [
            'resources/js/pages/verticals/gaming/index.tsx',
            "export { default } from './live/index';",
        ],
        [
            'resources/js/pages/verticals/hospitality/index.tsx',
            "export { default } from './live/index';",
        ],
        [
            'resources/js/pages/verticals/gaming/services/index.tsx',
            "export { default } from '../live/index';",
        ],
    ];

    for (const [path, expected] of aliases) {
        assert.equal(read(path).trim(), expected, path);
    }

    const gaming = read('resources/js/pages/verticals/gaming/live/index.tsx');
    assert.ok(gaming.includes('catalogServices: GamingCatalogService[]'));
    assert.ok(gaming.includes('onSubmit={createCatalogService}'));
    assert.ok(gaming.includes("base + '/services'"));
});

void test('Restaurant menu, floor and billing URLs render dedicated live page modes', () => {
    const routes = read('routes/restaurant.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/RestaurantController.php',
    );
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');

    for (const [section, action] of [
        ['menu', 'menuPage'],
        ['floor', 'floorPage'],
        ['billing', 'billingPage'],
    ]) {
        assert.ok(
            routes.includes(
                `Route::get('/${section}', [RestaurantController::class, '${action}'])`,
            ),
        );
        assert.ok(controller.includes(`'pageMode' => '${section}'`));
        assert.ok(controller.includes(`verticals/restaurant/${section}/index`));
        assert.ok(
            read(
                `resources/js/pages/verticals/restaurant/${section}/index.tsx`,
            ).includes("export { default } from '../live/index'"),
        );
    }

    assert.ok(page.includes("pageMode === 'all' || pageMode === 'menu'"));
    assert.ok(page.includes("pageMode === 'all' || pageMode === 'floor'"));
    assert.ok(page.includes("pageMode === 'all' || pageMode === 'billing'"));
    assert.ok(page.includes('function toggleTableStatus('));
    assert.ok(page.includes('function createBills('));
    assert.ok(page.includes('function payBill('));
    assert.ok(routes.includes("Route::post('/orders/{order}/bills'"));
    assert.ok(
        routes.includes("Route::post('/orders/{order}/bills/{bill}/payments'"),
    );
});

void test('Gaming entry point uses persisted session, station and tariff operations', () => {
    const routes = read('routes/gaming.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');

    assert.ok(
        routes.includes(
            "Route::get('/', [GamingCenterController::class, 'show'])",
        ),
    );
    assert.ok(controller.includes('verticals/gaming/live/index'));
    for (const [section, method, mode] of [
        ['sessions', 'sessionsPage', 'sessions'],
        ['stations', 'stationsPage', 'stations'],
        ['tariffs', 'tariffsPage', 'tariffs'],
    ]) {
        assert.ok(
            routes.includes(
                `Route::get('/${section}', [GamingCenterController::class, '${method}'])`,
            ),
        );
        assert.ok(controller.includes(`'pageMode' => '${mode}'`));
        assert.ok(controller.includes(`verticals/gaming/${section}/index`));
    }
    assert.ok(page.includes("pageMode === 'sessions'"));
    assert.ok(page.includes("pageMode === 'stations'"));
    assert.ok(page.includes("pageMode === 'tariffs'"));
    for (const path of [
        'resources/js/pages/verticals/gaming/sessions/index.tsx',
        'resources/js/pages/verticals/gaming/stations/index.tsx',
        'resources/js/pages/verticals/gaming/tariffs/index.tsx',
    ])
        assert.ok(
            read(path).includes("export { default } from '../live/index'"),
            path,
        );

    for (const endpoint of [
        "Route::post('/stations/{station}/sessions'",
        "Route::patch('/sessions/{session}/end'",
        "Route::post('/sessions/{session}/services'",
        "Route::post('/sessions/{session}/bills/{bill}/payments'",
        "Route::post('/tariffs'",
        "Route::post('/time-packages'",
        "Route::post('/services'",
    ]) {
        assert.ok(
            routes.includes(endpoint),
            `Missing Gaming endpoint: ${endpoint}`,
        );
    }

    assert.ok(service.includes('function startSession'));
    assert.ok(service.includes('function endSession'));
    assert.ok(page.includes('router.post('));
    assert.ok(page.includes('router.patch('));
    assert.ok(page.includes('sessions: GamingSession[]'));
    assert.ok(page.includes('stations: GamingStation[]'));
});

void test('Hospitality legacy URLs use the live page and server operations', () => {
    const routes = read('routes/hospitality.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );

    for (const [section, method, mode] of [
        ['reservations', 'reservationsPage', 'reservations'],
        ['folio', 'folioPage', 'folio'],
        ['housekeeping', 'housekeepingPage', 'housekeeping'],
    ]) {
        assert.ok(
            routes.includes(
                `Route::get('/${section}', [HospitalityController::class, '${method}'])`,
            ),
        );
        assert.ok(controller.includes(`'pageMode' => '${mode}'`));
        assert.ok(
            controller.includes(`verticals/hospitality/${section}/index`),
        );
    }
    assert.ok(
        routes.includes(
            "foreach (['rooms', 'room-types', 'rates', 'check-in'] as $section)",
        ),
    );
    assert.ok(controller.includes('verticals/hospitality/live/index'));
    assert.ok(page.includes("pageMode === 'reservations'"));
    assert.ok(page.includes("pageMode === 'folio'"));
    assert.ok(page.includes("pageMode === 'housekeeping'"));
    for (const path of [
        'resources/js/pages/verticals/hospitality/reservations/index.tsx',
        'resources/js/pages/verticals/hospitality/folio/index.tsx',
        'resources/js/pages/verticals/hospitality/housekeeping/index.tsx',
    ])
        assert.ok(
            read(path).includes("export { default } from '../live/index'"),
            path,
        );
    assert.ok(routes.includes("Route::post('/reservations'"));
    assert.ok(
        routes.includes("Route::post('/reservations/{reservation}/check-in'"),
    );
    assert.ok(routes.includes("Route::post('/stays/{stay}/check-out'"));
    assert.ok(routes.includes("Route::post('/folios/{folio}/settlement'"));
    assert.ok(
        routes.includes("Route::patch('/housekeeping/tasks/{task}/status'"),
    );
    assert.ok(service.includes('function availability'));
    assert.ok(service.includes('function checkIn'));
    assert.ok(service.includes('function checkOut'));
    assert.ok(page.includes('props.reservations'));
    assert.ok(page.includes('props.rooms'));
    assert.ok(page.includes('props.tasks'));
});

void test('All four operational report pages use scoped database metrics', () => {
    const routes = read('routes/vertical-reports.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/VerticalOperationalReportController.php',
    );
    const service = read(
        'app/Services/Workspaces/BuildVerticalOperationalReport.php',
    );
    const page = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );

    for (const vertical of ['store', 'restaurant', 'gaming', 'hospitality']) {
        assert.ok(routes.includes(`workspaces.${vertical}.reports`));
        assert.ok(controller.includes(`'${vertical}'`));
    }

    for (const table of [
        'operations_sales_orders as orders',
        'restaurant_orders',
        'gaming_sessions',
        'hospitality_reservations',
    ]) {
        assert.ok(service.includes(`DB::table('${table}')`));
    }

    assert.ok(service.includes("->where('tenant_id', $tenantId)"));
    assert.ok(service.includes("->where('workspace_id', $workspaceId)"));
    assert.ok(page.includes('router.get('));
    assert.ok(page.includes('preserveScroll: true'));
    assert.ok(page.includes('props.metrics.map'));
    assert.ok(page.includes('props.financialTotals'));
    assert.ok(page.includes('aria-live="polite"'));
});

void test('Store catalog variants apply server-side filters and use backend pagination', () => {
    const page = read('resources/js/pages/verticals/store/variants/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/StoreCatalogExtensionController.php',
    );
    const service = read(
        'app/Services/Operations/StoreCatalogExtensionService.php',
    );

    assert.ok(page.includes('productsPagination: ProductsPagination'));
    assert.ok(page.includes('filters: CatalogFilters'));
    assert.ok(page.includes('router.get('));
    assert.ok(page.includes('applyCatalogFilters'));
    assert.ok(page.includes('visitCatalogPage'));
    assert.ok(page.includes('aria-label="صفحه‌بندی کاتالوگ"'));
    assert.ok(page.includes('props.productsPagination.hasMorePages'));
    assert.ok(
        controller.includes(
            '$store->catalogData($workspace, $request->user(), $this->catalogFilters($request))',
        ),
    );
    assert.ok(service.includes('->paginate($perPage'));
    assert.ok(service.includes('->withQueryString()'));
    assert.ok(service.includes("'productsPagination' =>"));
    assert.ok(service.includes("'filters' =>"));
    assert.ok(service.includes("->when($search !== ''"));
    assert.ok(service.includes("->when($statusFilter !== ''"));
    assert.ok(service.includes("->when($typeFilter !== ''"));
    assert.doesNotMatch(
        page,
        /props\.products\.filter\(\(product\) =>\s*!query\.trim\(\)/,
    );
});

void test('Gaming results use the persisted API contract and fail closed until enabled', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');

    assert.match(page, /matchResultsEnabled\?: boolean/);
    assert.match(page, /canCorrectMatchResults\?: boolean/);
    assert.match(page, /result\?: GamingMatchResult \| null/);
    assert.ok(page.includes('/result/corrections'));
    assert.ok(page.includes('expected_revision: result.revision'));
    assert.ok(page.includes('winner_name: winnerName'));
    assert.ok(page.includes('loser_name: loserName'));
    assert.ok(page.includes('reason: correctionReason'));
    assert.ok(page.includes('session.result.history.map'));
    assert.ok(page.includes('station?.deviceType'));
    assert.ok(page.includes("'billiard', 'playstation'"));
    assert.ok(page.includes('props.matchResultsEnabled === true'));
    assert.ok(page.includes('props.canCorrectMatchResults === true'));
    assert.ok(
        !page.includes('props.canCorrectMatchResults ?? props.canManage'),
    );
    assert.ok(
        page.includes(
            'هیچ برنده یا بازنده‌ای از وضعیت ایستگاه، نشست یا دستگاه استنتاج نمی‌شود.',
        ),
    );
    assert.ok(
        page.includes('aria-describedby="gaming-match-results-dependency"'),
    );
    assert.ok(page.includes('value="playstation"'));
    assert.ok(page.includes('value="billiard"'));
});

void test('Customer and supplier directories use server filtering and revision-safe updates', () => {
    const customerPage = read(
        'resources/js/pages/verticals/store/live/customers/index.tsx',
    );
    const supplierPage = read(
        'resources/js/pages/verticals/store/live/suppliers/index.tsx',
    );
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const routes = read('routes/operations.php');

    assert.ok(customerPage.includes('partyKind="customer"'));
    assert.ok(supplierPage.includes('partyKind="supplier"'));
    assert.ok(
        operationsPage.includes("type PartyKind = 'customer' | 'supplier'"),
    );
    assert.ok(operationsPage.includes('const partyListUrl = partyKind'));
    assert.ok(operationsPage.includes('const filteredParties = parties;'));
    assert.ok(operationsPage.includes('فهرست با فیلتر نوع'));
    assert.ok(operationsPage.includes('ویرایش طرف تجاری'));
    assert.ok(operationsPage.includes('expected_revision: Number('));
    assert.ok(operationsPage.includes('idempotency_key: val('));
    assert.ok(
        !operationsPage.includes('API ویرایش مشخصات هنوز ارائه نشده است'),
    );
    assert.ok(controller.includes("$filters['party_kind'] = 'customer'"));
    assert.ok(controller.includes("$filters['party_kind'] = 'supplier'"));
    assert.ok(service.includes("->whereIn('type', [$partyKind, 'both'])"));
    assert.ok(
        service.includes(
            "from('operations_sales_orders as scoped_sales_orders')",
        ),
    );
    assert.ok(
        service.includes(
            "from('operations_purchase_orders as scoped_purchase_orders')",
        ),
    );
    assert.ok(
        service.includes(
            "whereIn('scoped_sales_warehouses.branch_id', $allowedBranchIds)",
        ),
    );
    assert.ok(
        service.includes(
            "whereIn('scoped_purchase_warehouses.branch_id', $allowedBranchIds)",
        ),
    );
    assert.ok(service.includes("if ($partyKind === 'customer')"));
    assert.ok(service.includes("elseif ($partyKind === 'supplier')"));
    assert.ok(!service.includes("$partiesQuery->whereRaw('1 = 0')"));
    assert.ok(service.includes('paginate(20)->withQueryString()'));
    assert.ok(service.includes('operations_party_events'));
    assert.ok(routes.includes("Route::patch('/parties/{party}'"));
});

void test('Store catalog validation errors are announced to assistive technology', () => {
    const page = read('resources/js/pages/verticals/store/variants/index.tsx');

    assert.ok(
        page.includes('role="alert"'),
        'Server validation errors must use an alert region.',
    );
    assert.ok(page.includes('aria-live="assertive"'));
    assert.ok(page.includes('aria-atomic="true"'));
    assert.ok(page.includes('Object.values(props.errors ?? {}).some(Boolean)'));
});

void test('Hospitality Folio payment compares decimal amounts without floating-point rounding', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const finance = read('resources/js/lib/finance.ts');

    assert.ok(
        page.includes("import { compareDecimalAmounts } from '@/lib/finance';"),
    );
    assert.ok(!page.includes('const compareDecimalAmounts ='));
    assert.ok(finance.includes('export function compareDecimalAmounts('));
    assert.ok(page.includes("compareDecimalAmounts(amount, '0')"));
    assert.ok(page.includes("stay.folio_remaining ?? '0'"));
    assert.ok(finance.includes("padEnd(4, '0')"));
    assert.ok(
        !page.includes('Number(amount) > Number(stay.folio_remaining ?? 0)'),
    );
});

void test('Restaurant dine-in order locks the arrived reservation before its dining table', () => {
    const service = read('app/Services/Restaurant/RestaurantService.php');
    const createOrderStart = service.indexOf('public function createOrder(');
    const transitionOrderStart = service.indexOf(
        'public function transitionOrder(',
        createOrderStart,
    );
    assert.ok(createOrderStart >= 0 && transitionOrderStart > createOrderStart);

    const createOrder = service.slice(createOrderStart, transitionOrderStart);
    const reservationLookup = createOrder.indexOf(
        "DB::table('restaurant_reservations')",
    );
    const tableLookup = createOrder.indexOf(
        "DB::table('restaurant_dining_tables')",
    );

    assert.ok(reservationLookup >= 0);
    assert.ok(tableLookup > reservationLookup);
    assert.ok(
        createOrder.indexOf('->lockForUpdate()', reservationLookup) <
            tableLookup,
        'The reservation row must be locked before the dining table row.',
    );
    assert.ok(createOrder.includes("'status', 'arrived'"));
    assert.ok(createOrder.includes("'status' => 'seated'"));
});

void test('Hospitality check-out locks stay reservation room and Folio in a consistent order', () => {
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const checkOutStart = service.indexOf('public function checkOut(');
    const addFolioItemStart = service.indexOf(
        'public function addFolioItem(',
        checkOutStart,
    );
    assert.ok(checkOutStart >= 0 && addFolioItemStart > checkOutStart);

    const checkOut = service.slice(checkOutStart, addFolioItemStart);
    const stayLock = checkOut.indexOf("DB::table('hospitality_stays')");
    const reservationLock = checkOut.indexOf(
        "DB::table('hospitality_reservations')",
    );
    const roomLock = checkOut.indexOf("DB::table('hospitality_rooms')");
    const folioLock = checkOut.indexOf("DB::table('hospitality_folios')");

    assert.ok(stayLock >= 0);
    assert.ok(reservationLock > stayLock);
    assert.ok(roomLock > reservationLock);
    assert.ok(folioLock > roomLock);
    assert.ok(
        checkOut.indexOf('->lockForUpdate()', reservationLock) < roomLock,
        'The reservation row must be locked before the room row.',
    );
});

void test('Gaming session start locks reservation or waitlist entry before the station', () => {
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const startSessionAt = service.indexOf('public function startSession(');
    const createBillAt = service.indexOf(
        'private function createSessionBill(',
        startSessionAt,
    );
    assert.ok(startSessionAt >= 0 && createBillAt > startSessionAt);

    const startSession = service.slice(startSessionAt, createBillAt);
    const stationLock = startSession.indexOf("DB::table('gaming_stations')");
    const reservationLock = startSession.indexOf(
        "DB::table('gaming_reservations')",
    );
    const waitlistLock = startSession.indexOf(
        "DB::table('gaming_waitlist_entries')",
    );

    assert.ok(stationLock > 0);
    assert.ok(reservationLock > 0 && reservationLock < stationLock);
    assert.ok(waitlistLock > 0 && waitlistLock < stationLock);
    assert.ok(
        startSession.indexOf('->lockForUpdate()', reservationLock) <
            stationLock,
    );
    assert.ok(
        startSession.indexOf('->lockForUpdate()', waitlistLock) < stationLock,
    );
    assert.ok(startSession.includes("->where('station_id', $stationId)"));
    assert.ok(startSession.includes("'status' => 'busy'"));
});

void test('Shared operations omit inventory valuation and order prices without finance view permission', () => {
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );

    assert.ok(!service.includes("'operations_stock_balances.*'"));
    assert.ok(!service.includes("'operations_inventory_movements.*'"));
    assert.ok(
        service.includes(
            "...($canViewFinancials ? ['operations_purchase_orders.total_amount'] : [])",
        ),
    );
    assert.match(
        service,
        /\.\.\.\(\$canViewFinancials\s*\?\s*\[[\s\S]{0,320}'operations_sales_orders\.total_amount'[\s\S]{0,320}\]\s*:\s*\[\s*\]\)/,
    );
    assert.match(
        service,
        /\.\.\.\(\$canViewFinancials\s*\?\s*\[[\s\S]*?\$orderItemsTable\s*\.\s*'\.entered_unit_price'[\s\S]*?\$orderItemsTable\s*\.\s*'\.unit_price'/,
    );
    assert.match(
        service,
        /\.\.\.\(\$canViewFinancials\s*\?\s*\[[\s\S]*?\$orderItemsTable\s*\.\s*'\.unit_price'[\s\S]*?\]\s*:\s*\[\s*\]\)/,
    );
    assert.ok(service.includes("'canViewFinancials' => $canViewFinancials"));
    assert.ok(
        page.includes(
            'const canViewFinancials = props.canViewFinancials === true',
        ),
    );
    assert.ok(
        /\.\.\.\(canViewFinancials\s*\?\s*\[\s*\{\s*key: 'total_amount',\s*label: 'جمع سند',?\s*\}\s*,?\s*\]\s*:\s*\[\s*\]\s*\)/.test(
            page,
        ),
    );
});

void test('Store catalog and product detail only select price-list amounts for finance-authorized users', () => {
    const service = read(
        'app/Services/Operations/StoreCatalogExtensionService.php',
    );
    const page = read('resources/js/pages/verticals/store/variants/index.tsx');

    assert.ok(service.includes("...($canViewFinance ? ['unit_price'] : [])"));
    assert.ok(
        service.includes("...($canViewFinance ? ['items.unit_price'] : [])"),
    );
    assert.ok(
        service.includes(
            "...($canViewFinance ? ['unitPrice' => (string) $item->unit_price] : [])",
        ),
    );
    assert.ok(service.includes("'canViewFinancials' => $canViewFinance"));
    assert.ok(page.includes('canViewFinancials?: boolean;'));
    assert.ok(page.includes('price.unitPrice ??'));
    assert.ok(page.includes('item.unitPrice ??'));
    assert.ok(page.includes('مبلغ قیمت‌نامه نیازمند مجوز مشاهده مالی است.'));
});

void test('Store receiving, sale posting, returns and cash shift closure keep Tenant and Workspace scope', () => {
    const service = read('app/Services/Operations/SharedOperationsService.php');

    const receiveStart = service.indexOf('public function receivePurchase(');
    const postSaleStart = service.indexOf(
        'public function postSale(',
        receiveStart,
    );
    const returnPurchaseStart = service.indexOf(
        'public function returnPurchase(',
        postSaleStart,
    );
    const returnSaleStart = service.indexOf(
        'public function returnSale(',
        returnPurchaseStart,
    );
    const openShiftStart = service.indexOf(
        'public function openShift(',
        returnSaleStart,
    );
    const closeShiftStart = service.indexOf(
        'public function closeShift(',
        openShiftStart,
    );
    assert.ok(
        receiveStart >= 0 &&
            postSaleStart > receiveStart &&
            returnPurchaseStart > postSaleStart &&
            returnSaleStart > returnPurchaseStart &&
            openShiftStart > returnSaleStart &&
            closeShiftStart > openShiftStart,
    );

    const receive = service.slice(receiveStart, postSaleStart);
    const sale = service.slice(postSaleStart, returnPurchaseStart);
    const purchaseReturn = service.slice(returnPurchaseStart, returnSaleStart);
    const saleReturn = service.slice(returnSaleStart, openShiftStart);
    const closeShift = service.slice(closeShiftStart);

    assert.ok(receive.includes("->where('status', 'active')"));
    assert.ok(receive.includes("->where('tenant_id', $tenant->getKey())"));
    assert.ok(
        receive.includes("->where('workspace_id', $workspace->getKey())"),
    );
    assert.ok(sale.includes("->where('status', 'active')"));
    assert.ok(sale.includes("->where('tenant_id', $tenant->getKey())"));
    assert.ok(sale.includes("->where('workspace_id', $workspace->getKey())"));
    assert.ok(
        purchaseReturn.includes("->where('purchase_order_id', $orderId)"),
    );
    assert.ok(
        purchaseReturn.includes("->where('tenant_id', $tenant->getKey())"),
    );
    assert.ok(saleReturn.includes("->where('sale_order_id', $orderId)"));
    assert.ok(saleReturn.includes("->where('tenant_id', $tenant->getKey())"));
    assert.ok(closeShift.includes("->where('tenant_id', $tenant->getKey())"));
    assert.ok(
        closeShift.includes("->where('workspace_id', $workspace->getKey())"),
    );
});

void test('Inventory valuation updates constrain the balance by Tenant, Workspace, Warehouse and Product', () => {
    const service = read('app/Services/Operations/SharedOperationsService.php');

    const applyStockStart = service.indexOf('private function applyStock(');
    const adjustStart = service.indexOf('public function adjustInventory(');
    const transferStart = service.indexOf('public function transferInventory(');
    assert.ok(
        applyStockStart >= 0 &&
            adjustStart > applyStockStart &&
            transferStart > adjustStart,
    );

    const applyStock = service.slice(applyStockStart, adjustStart);
    const adjust = service.slice(adjustStart, transferStart);

    for (const scope of [
        "->where('tenant_id', $tenantId)",
        "->where('workspace_id', $workspaceId)",
        "->where('warehouse_id', $warehouseId)",
        "->where('product_id', $productId)",
    ]) {
        assert.ok(applyStock.includes(scope), 'applyStock missing ' + scope);
    }

    assert.ok(
        adjust.includes("->where('tenant_id', $tenant->getKey())") &&
            adjust.includes("->where('workspace_id', $workspace->getKey())") &&
            adjust.includes(
                "->where('warehouse_id', (int) $data['warehouse_id'])",
            ) &&
            adjust.includes("->where('product_id', (int) $data['product_id'])"),
    );
});

void test('Purchase receipts and returns reject duplicate order-item references at controller and service boundaries', () => {
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');

    assert.ok(
        (
            controller.match(
                /'items\.\*\.order_item_id' => \['required', 'integer', 'min:1', 'distinct'\]/g,
            ) ?? []
        ).length >= 2,
    );
    assert.ok(
        service.includes(
            'private function assertUniqueOrderItemLines(array $items): void',
        ),
    );

    for (const method of ['receivePurchase', 'returnPurchase', 'returnSale']) {
        const start = service.indexOf('public function ' + method + '(');
        const transaction = service.indexOf(
            'DB::transaction(function () use ($workspaceId, $orderId, $actor, $data) {',
            start,
        );
        assert.ok(start >= 0 && transaction > start);
        assert.ok(
            service
                .slice(transaction, transaction + 280)
                .includes(
                    "$this->assertUniqueOrderItemLines($data['items'] ?? []);",
                ),
            method + ' must validate unique item IDs before mutation.',
        );
    }

    assert.ok(service.includes('count(array_unique($ids)) !== count($ids)'));
});

void test('Restaurant and Gaming payment guards compare exact decimal strings', () => {
    const finance = read('resources/js/lib/finance.ts');
    const restaurant = read(
        'resources/js/pages/verticals/restaurant/live/index.tsx',
    );
    const gaming = read('resources/js/pages/verticals/gaming/live/index.tsx');

    assert.ok(finance.includes('export function compareDecimalAmounts('));
    assert.ok(finance.includes('BigInt(match[1]) * DECIMAL_SCALE'));
    assert.ok(
        finance.includes('if (leftUnits === null || rightUnits === null)'),
    );
    assert.ok(
        finance.includes(
            'return leftUnits === rightUnits ? 0 : leftUnits < rightUnits ? -1 : 1;',
        ),
    );

    assert.ok(
        /import \{[^}]*compareDecimalAmounts[^}]*\} from '@\/lib\/finance';/.test(
            restaurant,
        ),
    );
    assert.ok(restaurant.includes("compareDecimalAmounts(amount, '0')"));
    assert.match(
        restaurant,
        /compareDecimalAmounts\(\s*amount,\s*bill\.remainingAmount,\s*\)/,
    );
    assert.ok(
        !restaurant.includes('Number(amount) > Number(bill.remainingAmount)'),
    );

    assert.ok(
        /import \{[^}]*compareDecimalAmounts[^}]*\} from '@\/lib\/finance';/.test(
            gaming,
        ),
    );
    assert.ok(gaming.includes("compareDecimalAmounts(amount, '0')"));
    assert.ok(
        gaming.includes('compareDecimalAmounts(amount, bill.remainingAmount)'),
    );
    assert.ok(
        !gaming.includes('Number(amount) > Number(bill.remainingAmount)'),
    );
});

void test('Hospitality deposit refunds require finance permission and post immutable, scoped ledger history', () => {
    const migration = read(
        'database/migrations/2026_12_06_170000_create_hospitality_reservation_deposit_refunds.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const routes = read('routes/hospitality.php');
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );

    assert.ok(
        migration.includes(
            "Schema::create('hospitality_reservation_deposit_refunds'",
        ),
    );
    assert.ok(
        migration.includes(
            "->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key']",
        ),
    );
    assert.ok(migration.includes('hosp_deposit_refunds_immutable_update'));
    assert.ok(migration.includes('hosp_deposit_refunds_immutable_delete'));
    assert.ok(migration.includes('export and reconcile it before rollback'));

    const refundStart = service.indexOf(
        'public function refundReservationDeposit(',
    );
    const refundEnd = service.indexOf('public function checkIn(', refundStart);
    assert.ok(refundStart >= 0 && refundEnd > refundStart);
    const refund = service.slice(refundStart, refundEnd);

    assert.ok(refund.includes('$this->assertFinancePermission('));
    assert.ok(refund.includes("->where('branch_id', $branch->id)"));
    assert.ok(refund.includes("->where('id', $reservationId)"));
    assert.ok(
        refund.includes(
            "! in_array($reservation->status, ['cancelled', 'expired'], true)",
        ),
    );
    assert.ok(
        refund.includes('$reservation->deposit_ledger_entry_id === null'),
    );
    assert.ok(
        refund.includes('$reservation->deposit_financial_account_id === null'),
    );
    assert.ok(refund.includes('$reservation->deposit_refundable_amount'));
    assert.ok(
        refund.includes(
            "['chart_account_id' => $advanceChartId, 'side' => 'debit', 'amount' => $amount]",
        ),
    );
    assert.ok(
        refund.includes(
            "['chart_account_id' => $cashChartId, 'side' => 'credit', 'amount' => $amount]",
        ),
    );
    assert.ok(refund.includes('hospitality.reservation.deposit.refund:'));
    assert.ok(refund.includes("'hospitality.reservation.deposit_refunded'"));

    assert.ok(routes.includes("'/reservations/{reservation}/deposit-refunds'"));
    assert.ok(controller.includes('public function refundReservationDeposit('));
    assert.ok(page.includes('function refundReservationDeposit('));
    assert.ok(page.includes('reservation.depositRefunds.map'));
    assert.ok(page.includes("compareDecimalAmounts(amount, '0')"));
    assert.ok(page.includes('reservation.deposit_refundable_amount ??'));
    assert.ok(
        page.includes('مانده قابل‌استرداد') &&
            page.includes('سند بازپرداخت') &&
            page.includes('به‌روزرسانی شد') &&
            page.includes('مبلغ کامل از مانده'),
    );
});

void test('Gaming full-session settlement returns the original payment on an exact retry', () => {
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const feature = read('tests/Feature/Gaming/GamingSessionWorkflowTest.php');

    const settleStart = service.indexOf('public function settleSession(');
    const payStart = service.indexOf(
        'public function paySessionBill(',
        settleStart,
    );
    assert.ok(settleStart >= 0 && payStart > settleStart);
    const settle = service.slice(settleStart, payStart);

    const existingLookup = settle.indexOf(
        "DB::table('gaming_session_payments')",
    );
    const remainingCalculation = settle.indexOf(
        'Decimal::subtract((string) $bill->total_amount, (string) $bill->paid_amount)',
    );
    assert.ok(existingLookup >= 0);
    assert.ok(remainingCalculation > existingLookup);
    assert.ok(settle.includes('->lockForUpdate()'));
    assert.ok(
        settle.includes('return (int) $existingPayment->ledger_entry_id;'),
    );
    assert.ok(settle.includes('gaming.session.settlement:'));
    assert.ok(settle.includes('$this->paySessionBill('));

    assert.ok(
        feature.includes("route('workspaces.gaming.sessions.settlement'"),
    );
    assert.ok(feature.includes("'gaming-bill-settle-0001'"));
    assert.ok(
        feature.includes(
            'A retry after the bill has reached zero returns the original payment',
        ),
    );
});

void test('Restaurant order cancellation locks a linked seated reservation before its dining table', () => {
    const service = read('app/Services/Restaurant/RestaurantService.php');

    const transitionStart = service.indexOf('public function transitionOrder(');
    const reservationEventMethod = service.indexOf(
        'private function recordReservationEvent(',
        transitionStart,
    );
    assert.ok(transitionStart >= 0 && reservationEventMethod > transitionStart);

    const transition = service.slice(transitionStart, reservationEventMethod);
    const reservationLock = transition.indexOf(
        "DB::table('restaurant_reservations')",
    );
    const tableLock = transition.indexOf(
        "DB::table('restaurant_dining_tables')",
    );

    assert.ok(reservationLock >= 0 && tableLock > reservationLock);
    assert.ok(
        transition.indexOf('->lockForUpdate()', reservationLock) < tableLock,
    );
    assert.ok(
        transition.includes("$normalized['next_status'] === 'cancelled'"),
    );
    assert.ok(transition.includes("->where('status', 'seated')"));
    assert.ok(transition.includes('if ($reservation !== null)'));
});

void test('Hospitality omits reservation and Folio financial columns from queries without finance view permission', () => {
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const feature = read(
        'tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php',
    );

    const pageDataStart = service.indexOf('public function pageData(');
    const availabilityStart = service.indexOf(
        'public function availability(',
        pageDataStart,
    );
    assert.ok(pageDataStart >= 0 && availabilityStart > pageDataStart);
    const pageData = service.slice(pageDataStart, availabilityStart);

    const reservationQueryStart = pageData.indexOf(
        "$reservations = DB::table('hospitality_reservations')",
    );
    const reservationSelectStart = pageData.indexOf(
        '->get([',
        reservationQueryStart,
    );
    const reservationFinanceGuard = pageData.indexOf(
        '...($canViewFinance ? [',
        reservationSelectStart,
    );
    const reservationSelect = pageData.slice(
        reservationSelectStart,
        reservationFinanceGuard,
    );
    assert.ok(
        reservationQueryStart >= 0 &&
            reservationSelectStart > reservationQueryStart,
    );
    assert.ok(reservationFinanceGuard > reservationSelectStart);
    assert.ok(
        !reservationSelect.includes('hospitality_reservations.total_amount'),
    );
    assert.ok(
        !reservationSelect.includes('hospitality_reservations.deposit_amount'),
    );

    const stayQueryStart = pageData.indexOf(
        "$stays = DB::table('hospitality_stays')",
    );
    const staySelectStart = pageData.indexOf('->get([', stayQueryStart);
    const stayFinanceGuard = pageData.indexOf(
        '...($canViewFinance ? [',
        staySelectStart,
    );
    const staySelect = pageData.slice(staySelectStart, stayFinanceGuard);
    assert.ok(stayQueryStart >= 0 && stayFinanceGuard > staySelectStart);
    assert.ok(
        !staySelect.includes('hospitality_folios.total_amount as folio_total'),
    );
    assert.ok(
        !staySelect.includes('hospitality_folios.paid_amount as folio_paid'),
    );
    assert.ok(
        pageData.includes("'hospitality_folios.total_amount as folio_total'") &&
            pageData.includes("'hospitality_folios.paid_amount as folio_paid'"),
    );
    assert.ok(pageData.includes('$folioItems = $canViewFinance'));
    assert.ok(pageData.includes('$folioPayments = $canViewFinance'));
    assert.ok(pageData.includes("'canViewFinance' => $canViewFinance"));
    assert.ok(pageData.includes("'depositRefunds' => $canViewFinance"));
    assert.ok(pageData.includes("'amount' => $formatAmount($refund->amount)"));
    assert.ok(
        pageData.includes(
            "'folio_total' => $canViewFinance ? $formatAmount($stay->folio_total) : null",
        ),
    );
    assert.ok(
        pageData.includes(
            "'folio_paid' => $canViewFinance ? $formatAmount($effectivePaid) : null",
        ),
    );
    assert.ok(
        pageData.includes(
            "'folio_remaining' => $canViewFinance ? $formatAmount($effectiveRemaining) : null",
        ),
    );
    assert.ok(pageData.includes('$prepaymentToApply'));
    assert.ok(
        pageData.includes(
            "'folio_deposit_applied' => $canViewFinance ? $formatAmount($effectiveDepositApplied) : null",
        ),
    );
    assert.ok(
        pageData.includes(
            "['quantity', 'unit_amount', 'subtotal_amount', 'tax_rate', 'tax_amount', 'total_amount']",
        ),
    );
    assert.ok(
        pageData.includes(
            "$formatted['amount'] = $formatAmount($formatted['amount'])",
        ),
    );

    assert.ok(feature.includes("->where('canViewFinance', false)"));
    assert.ok(feature.includes("->where('reservations.0.total_amount', null)"));
    assert.ok(feature.includes("->where('stays.0.folio_total', null)"));
    assert.ok(feature.includes("->where('stays.0.folioItems', [])"));
    assert.ok(feature.includes("->where('stays.0.folioPayments', [])"));
});

void test('Shared Operations receipt and return quantities use exact four-decimal arithmetic', () => {
    const finance = read('resources/js/lib/finance.ts');
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.ok(finance.includes('export function remainingDecimalAmount('));
    assert.ok(finance.includes('parseFixedDecimalUnits(total)'));
    assert.ok(finance.includes('parseFixedDecimalUnits(consumed)'));
    assert.match(
        page,
        /import \{[^}]*compareDecimalAmounts[^}]*remainingDecimalAmount[^}]*\} from '@\/lib\/finance';/,
    );
    assert.match(
        page,
        /remainingDecimalAmount\(\s*scalarString\(\s*line\.quantity,\s*\),\s*scalarString\(\s*line\.received_quantity\s*\?\?\s*'0',\s*\),/,
    );
    assert.match(
        page,
        /scalarString\(\s*line\.received_quantity\s*\?\?\s*'0'\s*,?\s*\)/,
    );
    assert.match(
        page,
        /scalarString\(\s*line\.returned_quantity\s*\?\?\s*'0'\s*,?\s*\)/,
    );
    assert.match(
        page,
        /compareDecimalAmounts\(\s*line\.quantity,\s*line\.available,\s*\)/,
    );
});
void test('Hospitality lifecycle cards refresh current reservation and stay states safely', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const componentStart = page.indexOf(
        'export default function HospitalityLiveOperations()',
    );
    const refreshEnd = page.indexOf(
        'const pageMode = props.pageMode',
        componentStart,
    );
    assert.ok(componentStart >= 0 && refreshEnd > componentStart);

    const refresh = page.slice(componentStart, refreshEnd);
    assert.ok(refresh.includes('window.setInterval('));
    assert.ok(refresh.includes('router.reload({'));
    assert.ok(refresh.includes("only: ['reservations', 'stays']"));
    assert.ok(!refresh.includes('preserveScroll'));
    assert.ok(!refresh.includes('preserveState'));
    assert.ok(refresh.includes('60_000'));
    assert.ok(
        refresh.includes('if (!hasOpenReservations && !hasOpenStays) return;'),
    );
    assert.ok(
        refresh.includes('return () => window.clearInterval(refreshInterval)'),
    );
    assert.ok(refresh.includes('[props.reservations, props.stays]'));
    assert.ok(!refresh.includes('preserveState'));
});

void test('Gaming end-session locks the linked in-session reservation before the station', () => {
    const service = read('app/Services/Gaming/GamingCenterService.php');

    const endStart = service.indexOf('public function endSession(');
    const settleStart = service.indexOf(
        'public function settleSession(',
        endStart,
    );
    assert.ok(endStart >= 0 && settleStart > endStart);

    const endSession = service.slice(endStart, settleStart);
    const reservationLookup = endSession.indexOf(
        "DB::table('gaming_reservations')",
    );
    const stationLookup = endSession.indexOf("DB::table('gaming_stations')");

    assert.ok(reservationLookup >= 0 && stationLookup > reservationLookup);
    assert.ok(
        endSession.indexOf('->lockForUpdate()', reservationLookup) <
            stationLookup,
    );
    assert.ok(endSession.includes("$reservation->status !== 'in_session'"));
    assert.ok(
        /->where\('id', \$reservation->id\)\s*->update\(\['status' => 'completed'/.test(
            endSession,
        ),
    );
    assert.ok(
        !endSession.includes(
            "->where('id', $session->reservation_id)\n                    ->lockForUpdate()",
        ),
    );
});

void test('Restaurant omits menu, order-item and settlement prices from queries without finance view permission', () => {
    const service = read('app/Services/Restaurant/RestaurantService.php');
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    assert.ok(service.includes("'canViewFinance' => $canViewFinance"));
    assert.ok(service.includes("...($canViewFinance ? ['unit_price'] : [])"));
    assert.ok(service.includes("...($canViewFinance ? ['price_delta'] : [])"));
    assert.ok(service.includes('$settlements = $canViewFinance'));
    assert.ok(service.includes("'totalAmount' => $canViewFinance"));
    assert.ok(page.includes('canViewFinance: boolean'));
    assert.ok(page.includes('props.canViewFinance &&'));
    assert.ok(page.includes('order.totalAmount !== null'));
    assert.ok(page.includes('نیازمند مجوز مشاهده مالی'));
});
void test('Gaming omits actual session charge and currency snapshot from queries without finance view permission', () => {
    const service = read('app/Services/Gaming/GamingCenterService.php');

    const pageDataStart = service.indexOf('public function pageData(');
    const sessionPayloadStart = service.indexOf(
        'private function sessionPayload(',
        pageDataStart,
    );
    assert.ok(pageDataStart >= 0 && sessionPayloadStart > pageDataStart);

    const pageData = service.slice(pageDataStart, sessionPayloadStart);
    const sessionColumnsStart = pageData.indexOf('$sessionColumns = [');
    const sessionColumnsEnd = pageData.indexOf('];', sessionColumnsStart);
    const sessionColumns = pageData.slice(
        sessionColumnsStart,
        sessionColumnsEnd,
    );
    const financeGuardMatch =
        /\.\.\.\(\$canViewFinance \? \[([\s\S]*?)\] : \[\]\)/.exec(
            sessionColumns,
        );
    assert.ok(
        sessionColumnsStart >= 0 && sessionColumnsEnd > sessionColumnsStart,
    );
    assert.ok(
        financeGuardMatch,
        'financial snapshots must stay behind canViewFinance',
    );
    const guardedFinanceColumns = financeGuardMatch[1];
    for (const column of [
        'charge_amount',
        'currency_snapshot',
        'rate_snapshot',
        'billing_unit_minutes_snapshot',
        'minimum_units_snapshot',
        'time_package_minutes_snapshot',
        'time_package_price_snapshot',
    ]) {
        assert.ok(guardedFinanceColumns.includes("'" + column + "'"), column);
    }
    const unguardedColumns = sessionColumns.replace(financeGuardMatch[0], '');
    for (const column of [
        'charge_amount',
        'currency_snapshot',
        'rate_snapshot',
        'billing_unit_minutes_snapshot',
        'minimum_units_snapshot',
        'time_package_minutes_snapshot',
        'time_package_price_snapshot',
    ]) {
        assert.ok(!unguardedColumns.includes("'" + column + "'"), column);
    }
    const financeGuard = sessionColumnsStart + financeGuardMatch.index;
    assert.match(
        service.slice(sessionPayloadStart),
        /'billing'\s*=>\s*!\s*\$canViewFinance\s*\?\s*null\s*:/,
    );

    const recentQueryStart = pageData.indexOf(
        "$recentSessions = DB::table('gaming_sessions')",
    );
    const activeQueryStart = pageData.indexOf(
        "$activeSessions = DB::table('gaming_sessions')",
    );
    assert.ok(
        recentQueryStart > financeGuard && activeQueryStart > recentQueryStart,
    );
    assert.ok(
        pageData
            .slice(
                recentQueryStart,
                pageData.indexOf('$sessions =', activeQueryStart),
            )
            .includes('->get($sessionColumns)'),
    );
    assert.ok(
        pageData
            .slice(
                activeQueryStart,
                pageData.indexOf('$sessions =', activeQueryStart),
            )
            .includes('->get($sessionColumns)'),
    );
    assert.ok(
        service
            .slice(sessionPayloadStart)
            .includes(
                "'chargeAmount' => ! $canViewFinance || $session->charge_amount === null ? null : (string) $session->charge_amount",
            ),
    );
});

void test('Gaming omits tariff, package and catalog service prices without finance view permission', () => {
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');

    const pageDataStart = service.indexOf('public function pageData(');
    const sessionPayloadStart = service.indexOf(
        'private function sessionPayload(',
        pageDataStart,
    );
    assert.ok(pageDataStart >= 0 && sessionPayloadStart > pageDataStart);
    const pageData = service.slice(pageDataStart, sessionPayloadStart);

    const tariffStart = pageData.indexOf(
        "$tariffs = DB::table('gaming_tariffs')",
    );
    const packageStart = pageData.indexOf(
        "$timePackages = DB::table('gaming_time_packages')",
    );
    const serviceStart = pageData.indexOf(
        "$catalogServices = DB::table('gaming_catalog_services')",
    );
    assert.ok(
        tariffStart >= 0 &&
            packageStart > tariffStart &&
            serviceStart > packageStart,
    );

    const tariffQuery = pageData.slice(tariffStart, packageStart);
    const packageQuery = pageData.slice(packageStart, serviceStart);
    const serviceQuery = pageData.slice(
        serviceStart,
        pageData.indexOf('$workspaceRole =', serviceStart),
    );
    assert.ok(
        tariffQuery.includes("...($canViewFinance ? ['rate_amount'] : [])"),
    );
    assert.ok(
        packageQuery.includes("...($canViewFinance ? ['package_price'] : [])"),
    );
    assert.ok(
        serviceQuery.includes("...($canViewFinance ? ['unit_price'] : [])"),
    );
    assert.ok(
        tariffQuery.includes(
            "'rate_amount' => $canViewFinance && isset($tariff->rate_amount)",
        ),
    );
    assert.ok(
        packageQuery.includes(
            "'package_price' => $canViewFinance && isset($package->package_price)",
        ),
    );
    assert.ok(
        serviceQuery.includes(
            "'unit_price' => $canViewFinance && isset($service->unit_price)",
        ),
    );

    const managedStart = pageData.indexOf('$managedTariffs =');
    const paymentStart = pageData.indexOf('$sessionPayments =', managedStart);
    const managedQuery = pageData.slice(managedStart, paymentStart);
    assert.ok(
        managedQuery.includes("...($canViewFinance ? ['rate_amount'] : [])"),
    );

    assert.ok(page.includes('rate_amount: string | null'));
    assert.ok(page.includes('package_price: string | null'));
    assert.ok(page.includes('unit_price: string | null'));
    assert.ok(page.includes('const financialPriceLabel ='));
    assert.ok(page.includes('نیازمند مجوز مشاهده مالی'));
    assert.ok(/financialPriceLabel\(\s*tariff\.rate_amount\s*,/.test(page));
    assert.match(
        page,
        /financialPriceLabel\(\s*item\.package_price,\s*item\.currency,\s*\)/,
    );
    assert.match(
        page,
        /financialPriceLabel\(\s*item\.unit_price,\s*item\.currency,\s*\)/,
    );
});

void test('Restaurant split-bill allocation sums quantities with exact four-decimal arithmetic', () => {
    const finance = read('resources/js/lib/finance.ts');
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');

    assert.ok(
        finance.includes(
            'export function sumDecimalAmounts(values: string[]): string | null',
        ),
    );
    assert.ok(finance.includes('totalUnits += units'));
    assert.ok(
        finance.includes(
            'const maximumUnits = 9999999999999999n * DECIMAL_SCALE + 9999n',
        ),
    );

    const allocationStart = page.indexOf('function billAllocationComplete(');
    const createBillsStart = page.indexOf(
        'function createBills(',
        allocationStart,
    );
    assert.ok(allocationStart >= 0 && createBillsStart > allocationStart);
    const allocation = page.slice(allocationStart, createBillsStart);

    assert.ok(allocation.includes('sumDecimalAmounts('));
    assert.ok(
        allocation.includes(
            'compareDecimalAmounts(allocated, String(item.quantity)) === 0',
        ),
    );
    assert.ok(
        allocation.includes("compareDecimalAmounts(quantity, '0') === 1"),
    );
    assert.ok(!allocation.includes('Number('));
    assert.ok(!allocation.includes('Math.abs('));

    const payloadStart = page.indexOf('function createBills(');
    const payStart = page.indexOf('function payBill(', payloadStart);
    const createBills = page.slice(payloadStart, payStart);
    assert.ok(
        createBills.includes("compareDecimalAmounts(quantity, '0') === 1"),
    );
    assert.ok(createBills.includes('quantity,'));
    assert.ok(!createBills.includes('Number(quantity)'));

    assert.ok(page.includes('const excess = allocated === null'));
    assert.ok(page.includes('اضافه تخصیص '));
    assert.ok(page.includes('باقی‌مانده '));
});

void test('Gaming end-session locks a linked in-session waitlist entry before the station', () => {
    const service = read('app/Services/Gaming/GamingCenterService.php');

    const endStart = service.indexOf('public function endSession(');
    const settleStart = service.indexOf(
        'public function settleSession(',
        endStart,
    );
    assert.ok(endStart >= 0 && settleStart > endStart);

    const endSession = service.slice(endStart, settleStart);
    const entryLock = endSession.indexOf(
        "DB::table('gaming_waitlist_entries')",
    );
    const stationLock = endSession.indexOf("DB::table('gaming_stations')");

    assert.ok(entryLock >= 0 && stationLock > entryLock);
    assert.ok(endSession.indexOf('->lockForUpdate()', entryLock) < stationLock);
    assert.ok(endSession.includes("$waitlistEntry->status !== 'in_session'"));
    assert.ok(
        endSession.includes(
            '(int) $waitlistEntry->station_id !== (int) $session->station_id',
        ),
    );
    assert.ok(
        /->where\('id', \$waitlistEntry->id\)\s*->update\(\[\s*'status' => 'completed'/.test(
            endSession,
        ),
    );
});

void test('Cash register controls require finance management and cash movement keys are validated', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');

    assert.ok(
        page.includes(
            'برای مشاهده شیفت‌ها و گردش صندوق، مجوز مشاهده امور مالی لازم است.',
        ),
    );
    assert.match(
        page,
        /<Button\b(?=[^>]*disabled=\{\s*!canManageFinancials\s*\|\|\s*processing\s*\})[^>]*>/,
    );
    assert.ok(
        controller.includes(
            "'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/']",
        ),
    );
    assert.ok(
        service.includes(
            "preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey)",
        ),
    );
});

void test('Hospitality housekeeping inspection result input has an accessible name', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );

    assert.ok(page.includes('aria-label={`نتیجه بازرسی وظیفه ${task.title}`}'));
    assert.ok(page.includes('placeholder="نتیجه بازرسی"'));
    assert.ok(page.includes('maxLength={500}'));
    assert.ok(
        page.includes("if (nextStatus === 'completed' && !reason.trim())"),
    );
});

void test('POS finalization requires finance management permission in the client and service', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');

    assert.match(page, /section ===\s*'pos'\s*&&\s*canManageFinancials/);
    assert.match(
        page,
        /schema\['pos\.finalization\.financial_account_id'\][\s\S]*?required:\s*section === 'pos' && canManageFinancials/,
    );
    assert.match(
        page,
        /!isPos\s*\|\|\s*operationsValidation\.validateField\(\s*'pos\.finalization\.financial_account_id'/,
    );
    assert.match(page, /section ===\s*'pos'\s*&&\s*canManageFinancials/);
    assert.ok(controller.includes('public function postPosSale('));
    assert.ok(
        controller.includes(
            '$this->operations->postSale($workspace, $order, $request->user(), $data)',
        ),
    );
    const postSaleStart = service.indexOf('public function postSale(');
    const returnRequestStart = service.indexOf(
        'private function normalizedReturnRequest(',
        postSaleStart,
    );
    const postSale = service.slice(postSaleStart, returnRequestStart);
    assert.ok(
        postSale.includes(
            '$this->assertFinanceWritePermission($workspace->getKey(), $actor)',
        ),
    );
});

void test('Restaurant linked-order cancellation records a valid seated reservation audit transition', () => {
    const audit = read('app/Services/Audit/RecordAuditEvent.php');
    const service = read('app/Services/Restaurant/RestaurantService.php');

    assert.ok(
        audit.includes(
            "! in_array($from, ['confirmed', 'arrived', 'seated'], true)",
        ),
    );
    assert.ok(service.includes("'from' => 'seated'"));
    assert.ok(service.includes("'to' => 'cancelled'"));
});

void test('Restaurant recipes reserve shared branch stock and KDS consumes or releases it safely', () => {
    const service = read('app/Services/Restaurant/RestaurantService.php');
    const operations = read(
        'app/Services/Operations/SharedOperationsService.php',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/RestaurantController.php',
    );
    const routes = read('routes/restaurant.php');
    const live = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    const kitchen = read(
        'resources/js/pages/verticals/restaurant/orders/index.tsx',
    );
    const migration = read(
        'database/migrations/2026_12_06_180000_create_restaurant_inventory_recipe_tables.php',
    );
    const triggers = read(
        'database/migrations/2026_12_06_181000_enforce_restaurant_inventory_history_immutability.php',
    );

    assert.ok(
        service.includes(
            "'restaurantInventory' => $this->restaurantInventoryPageData",
        ),
    );
    assert.ok(service.includes('public function setInventoryWarehouse('));
    assert.ok(service.includes('public function saveMenuItemRecipe('));
    assert.ok(
        service.includes('public function previewMenuItemRecipeAvailability('),
    );
    const recipePreviewStart = service.indexOf(
        'public function previewMenuItemRecipeAvailability(',
    );
    const recipePreviewEnd = service.indexOf(
        'public function setInventoryWarehouse(',
        recipePreviewStart,
    );
    const recipePreview = service.slice(recipePreviewStart, recipePreviewEnd);
    assert.ok(!recipePreview.includes('DB::transaction('));
    assert.ok(!recipePreview.includes('->insert('));
    assert.ok(!recipePreview.includes('->update('));
    const warehouseAssignmentStart = service.indexOf(
        'public function setInventoryWarehouse(',
    );
    const recipeSaveStart = service.indexOf(
        'public function saveMenuItemRecipe(',
        warehouseAssignmentStart,
    );
    const warehouseAssignment = service.slice(
        warehouseAssignmentStart,
        recipeSaveStart,
    );
    const branchLock = warehouseAssignment.indexOf(
        "$lockedBranch = DB::table('branches')",
    );
    const settingLock = warehouseAssignment.indexOf(
        "$setting = DB::table('restaurant_inventory_settings')",
    );
    const warehouseLock = warehouseAssignment.indexOf(
        "$warehouse = DB::table('operations_warehouses')",
    );
    assert.ok(
        branchLock >= 0 &&
            branchLock < settingLock &&
            settingLock < warehouseLock,
    );
    assert.ok(service.includes('reserveRestaurantOrderIngredients('));
    assert.ok(
        operations.includes(
            'public function reserveRestaurantOrderIngredients(',
        ),
    );
    assert.ok(
        operations.includes(
            'public function consumeRestaurantOrderIngredients(',
        ),
    );
    assert.ok(
        operations.includes(
            'public function releaseRestaurantOrderIngredients(',
        ),
    );
    assert.ok(operations.includes("'reserved_quantity' => Decimal::add"));
    assert.ok(controller.includes('public function saveInventoryWarehouse('));
    assert.ok(controller.includes('public function saveMenuItemRecipe('));
    assert.ok(
        controller.includes(
            'public function previewMenuItemRecipeAvailability(',
        ),
    );
    assert.ok(
        routes.includes("->name('workspaces.restaurant.inventory.warehouse')"),
    );
    assert.ok(
        routes.includes("->name('workspaces.restaurant.menu-items.recipe')"),
    );
    assert.ok(
        routes.includes(
            "->name('workspaces.restaurant.menu-items.recipe.preview')",
        ),
    );
    assert.ok(live.includes('saveInventoryWarehouse'));
    assert.ok(live.includes('saveMenuItemRecipe'));
    assert.ok(live.includes('دستور مواد هر قلم منو'));
    assert.ok(live.includes('previewRecipeAvailability'));
    assert.ok(live.includes('پیش‌نمایش مواد و موجودی'));
    assert.ok(live.includes('previewOnly'));
    assert.ok(kitchen.includes('inventoryConfigured'));
    assert.ok(kitchen.includes('ingredientStatusLabel'));
    assert.ok(kitchen.includes('مواد اولیه'));
    assert.ok(
        migration.includes("Schema::create('restaurant_menu_item_recipes'"),
    );
    assert.ok(
        migration.includes(
            "Schema::create('restaurant_order_ingredient_reservations'",
        ),
    );
    assert.ok(
        migration.includes(
            "Schema::create('restaurant_order_ingredient_reservation_events'",
        ),
    );
    assert.ok(triggers.includes('Restaurant inventory history is immutable'));
});

void test('Gaming reservation and waitlist controls expose accessible names', () => {
    const reservations = read(
        'resources/js/pages/verticals/gaming/reservations/index.tsx',
    );
    const waitlist = read(
        'resources/js/pages/verticals/gaming/waitlist/index.tsx',
    );

    for (const label of ['جست‌وجوی رزروهای گیم‌نت', 'فیلتر وضعیت رزروها']) {
        assert.ok(reservations.includes(`aria-label="${label}"`));
    }
    for (const label of [
        'جست‌وجو در صف انتظار گیم‌نت',
        'فیلتر وضعیت صف انتظار',
    ]) {
        assert.ok(waitlist.includes(`aria-label="${label}"`));
    }

    assert.ok(
        reservations.includes(
            'aria-label={`انتخاب ایستگاه رزرو ${reservation.id}`}',
        ),
    );
    assert.ok(
        reservations.includes(
            'aria-label={`انتخاب تعرفه رزرو ${reservation.id}`}',
        ),
    );
    assert.ok(
        reservations.includes(
            'aria-label={`دلیل لغو یا عدم حضور رزرو ${reservation.id}`}',
        ),
    );
    assert.ok(
        waitlist.includes('aria-label={`انتخاب ایستگاه نوبت ${entry.id}`}'),
    );
    assert.ok(
        waitlist.includes('aria-label={`انتخاب تعرفه نوبت ${entry.id}`}'),
    );
    assert.ok(waitlist.includes('aria-label={`دلیل لغو نوبت ${entry.id}`}'));
});

void test('Cash register panels require finance view permission', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.equal(page.split('{canViewFinancials && panel(').length - 1, 3);
});

void test('POS account selection is shown only to finance managers', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.ok(page.includes("section === 'pos' && canManageFinancials"));
    assert.ok(
        page.includes(
            'برای نهایی‌سازی فروش POS و دریافت وجه، مجوز مدیریت مالی لازم است.',
        ),
    );
});

void test('Restaurant settlement handlers fail closed without finance permission', () => {
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    const settleStart = page.indexOf('function settleOrder(');
    const settleEnd = page.indexOf('function startBillDraft(', settleStart);
    const settleHandler = page.slice(settleStart, settleEnd);
    const payStart = page.indexOf('function payBill(');
    const payEnd = page.indexOf('\n    function ', payStart + 1);
    const payHandler = page.slice(payStart, payEnd);

    assert.ok(settleHandler.includes('if (!props.canSettle)'));
    assert.ok(payHandler.includes('if (!props.canSettle)'));
});

void test('POS finalization requires an available and selected receiving account', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.ok(page.includes("section === 'pos' && canManageFinancials"));
    assert.ok(page.includes('accounts.length > 0'));
    assert.ok(
        page.includes(
            'حساب مالی فعال و مجاز برای دریافت POS در این شعبه موجود نیست.',
        ),
    );
    assert.match(
        page,
        /operationsValidation\.validateField\(\s*'pos\.finalization\.financial_account_id'/,
    );
    assert.match(page, /options=\{optionRows\(accounts\)\}/);
});

void test('Restaurant live native controls have a visible keyboard focus treatment', () => {
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');

    for (const element of ['input', 'select']) {
        for (const rule of [
            'outline-none',
            'ring-2',
            'ring-ring',
            'ring-offset-2',
        ]) {
            assert.ok(
                page.includes(`[&_${element}:focus-visible]:${rule}`),
                `Restaurant live ${element} controls must expose ${rule}`,
            );
        }
    }

    const nativeControls = (page.match(/<(?:input|select)\b/g) ?? []).length;
    const sharedMoneyControls = (page.match(/<MoneyInput\b/g) ?? []).length;
    assert.equal(nativeControls + sharedMoneyControls, 44);
});

void test('Shared Operations product textareas expose visible keyboard focus', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const textareas = page
        .split('<textarea')
        .slice(1)
        .map((block) => block.slice(0, block.indexOf('/>')));

    assert.equal(textareas.length, 2);
    for (const textarea of textareas) {
        const className = textarea.match(/className="([^"]*)"/)?.[1] ?? '';
        assert.ok(className.includes('focus-visible:outline-none'));
        assert.ok(className.includes('focus-visible:ring-2'));
        assert.ok(className.includes('focus-visible:ring-ring'));
        assert.ok(className.includes('focus-visible:ring-offset-2'));
    }
});

void test('Lenya AI UI is registered only in its owned route fragment and React shell', () => {
    const page = read('resources/js/pages/ai/index.tsx');
    const experience = read(
        'resources/js/components/ai/lenya-ai-experience.tsx',
    );
    const uiRoutes = read('routes/ai/ui.php');
    const entry = read('resources/js/app.tsx');
    const controller = read(
        'app/Http/Controllers/Ai/Voice/AiPageController.php',
    );

    assert.ok(
        page.includes(
            "import LenyaAiExperience from '@/components/ai/lenya-ai-experience'",
        ),
    );
    assert.ok(page.includes('return <LenyaAiExperience />'));
    assert.ok(experience.includes('<strong>Lenya</strong>'));
    assert.ok(experience.includes('<small>Smart Assistant</small>'));
    assert.ok(
        !experience.includes('aria-label="L Lenya Smart Assistant"'),
        'The brand link must derive its accessible name from its visible text.',
    );
    assert.ok(
        experience.includes(
            "import AssistantChat from '@/components/ai/assistant-chat'",
        ),
    );
    assert.ok(experience.includes('<AssistantChat'));
    assert.ok(experience.includes('variant="panel"'));
    assert.ok(experience.includes('experienceMode={mode}'));
    assert.ok(uiRoutes.includes("Route::get('/ai', AiPageController::class)"));
    assert.ok(controller.includes("Inertia::render('ai/index'"));
    assert.ok(entry.includes('AssistantShell'));
    assert.ok(entry.includes('AppLayout, AssistantShell'));
    assert.ok(entry.includes('SettingsLayout, AssistantShell'));
});

void test('Chat client follows the Laravel base path in root and WAMP subdirectory installs', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const blade = read('resources/views/app.blade.php');

    assert.ok(client.includes('function resolveAiApiBasePath(): string'));
    assert.ok(client.includes('new URL(configured, window.location.href)'));
    assert.ok(client.includes('url.origin !== window.location.origin'));
    assert.ok(client.includes("return '/api/ai/v1'"));
    assert.ok(blade.includes('name="ai-api-base"'));
    assert.ok(blade.includes("url('/api/ai/v1')"));
    assert.ok(blade.includes('name="csrf-token"'));
    assert.ok(blade.includes('csrf_token()'));
});

void test('Chat client follows v1 endpoints, same-origin session and idempotent request contract', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');

    for (const endpoint of [
        "'/bootstrap'",
        "'/conversations'",
        "'/voice/transcriptions'",
        '/voice/speech',
    ]) {
        assert.ok(
            client.includes(endpoint),
            `Missing AI API route contract: ${endpoint}`,
        );
    }

    assert.ok(client.includes('function resolveAiApiBasePath(): string'));
    assert.ok(client.includes('meta[name="ai-api-base"]'));
    assert.ok(client.includes('url.origin !== window.location.origin'));
    assert.ok(client.includes("return '/api/ai/v1'"));
    assert.ok(
        read('resources/views/app.blade.php').includes(
            'name="ai-api-base" content="{{ url(\'/api/ai/v1\') }}"',
        ),
    );
    assert.ok(
        read('resources/views/app.blade.php').includes(
            'name="csrf-token" content="{{ csrf_token() }}"',
        ),
    );
    assert.ok(client.includes('/actions/'));
    assert.ok(client.includes('/form-drafts/'));
    assert.ok(client.includes("credentials: 'same-origin'"));
    assert.ok(client.includes('client_request_id: clientRequestId'));
    for (const event of [
        'message.delta',
        'extension.started',
        'action.preview_ready',
        'citation',
        'message.completed',
        'error',
    ]) {
        assert.ok(
            client.includes(event) || hook.includes(event),
            `Missing SSE event: ${event}`,
        );
    }
    assert.ok(client.includes('reader.releaseLock()'));
});

void test('Push-to-talk requires a deliberate user event and never auto-submits recognized audio', () => {
    const voiceHook = read('resources/js/hooks/ai/use-push-to-talk.ts');
    const composer = read('resources/js/components/ai/assistant-composer.tsx');

    assert.ok(voiceHook.includes('navigator.mediaDevices.getUserMedia'));
    assert.ok(composer.includes('onPointerDown'));
    assert.ok(composer.includes('onPointerUp'));
    assert.ok(composer.includes('onPointerCancel'));
    assert.ok(composer.includes('voice.startRecording()'));
    assert.ok(voiceHook.includes('track.stop()'));
    assert.ok(voiceHook.includes('onTranscriptRef.current(cleanTranscript)'));
    assert.ok(composer.includes('setDraft((current)'));
    assert.ok(composer.includes('onSubmit(content)'));
    assert.ok(!voiceHook.includes('onSubmit('));
    assert.ok(!voiceHook.includes('fetch('));
});

void test('Assistant TTS requires a click and leaves playback under native user control', () => {
    const message = read('resources/js/components/ai/assistant-message.tsx');

    assert.ok(message.includes('onClick={() => void prepareSpeech()}'));
    assert.ok(message.includes('aiClient.synthesizeSpeech(message.content)'));
    assert.ok(message.includes('<audio'));
    assert.ok(message.includes('controls'));
    assert.ok(message.includes('preload="none"'));
    assert.ok(message.includes('URL.revokeObjectURL'));
    assert.ok(!message.includes('.play()'));
});

void test('Voice backend is local-only, bounded and does not retain uploaded audio', () => {
    const provider = read('app/Ai/Voice/LocalVoiceProvider.php');
    const controller = read(
        'app/Http/Controllers/Ai/Voice/VoiceController.php',
    );
    const routes = read('routes/ai/voice.php');
    const config = read('config/ai_voice.php');

    assert.ok(provider.includes("withOptions(['allow_redirects' => false])"));
    assert.ok(
        provider.includes('Only a private local voice endpoint is allowed.'),
    );
    assert.ok(provider.includes('isLocalHost'));
    assert.ok(provider.includes("config('ai_voice.allowed_hosts'"));
    assert.ok(config.includes("'allowed_hosts'"));
    assert.ok(!provider.includes("str_ends_with($host, '.internal')"));
    assert.ok(provider.includes('in_array($host, $allowedHosts, true)'));
    assert.ok(provider.includes("str_starts_with($contentType, 'audio/wav')"));
    assert.ok(
        controller.includes(
            "'max:'.(int) config('ai_voice.max_audio_kilobytes'",
        ),
    );
    assert.ok(
        controller.includes(
            "'Cache-Control' => 'private, no-store, max-age=0'",
        ),
    );
    assert.ok(controller.includes("'audio_retained' => false"));
    assert.ok(routes.includes("'/voice/transcriptions'"));
    assert.ok(routes.includes("'/voice/speech'"));
    assert.ok(config.includes("'asr_language' => 'fa'"));
});

void test('Action preview needs explicit confirmation and form draft stays separate from execution', () => {
    const action = read('resources/js/components/ai/action-preview-card.tsx');
    const form = read('resources/js/components/ai/form-draft-card.tsx');
    const client = read('resources/js/lib/ai/client.ts');

    assert.ok(action.includes('checked={reviewed}'));
    assert.ok(
        /if \(\s*!reviewed \|\| busy \|\| !canApprove \|\| !preview\.id\s*\)/.test(
            action,
        ),
    );
    assert.ok(action.includes('await aiClient.approveAction'));
    assert.ok(action.includes('await aiClient.executeAction'));
    assert.ok(action.includes('preview.snapshot_hash'));
    assert.ok(action.includes('canApprove'));
    assert.ok(client.includes('snapshot_hash: snapshotHash'));
    assert.ok(action.includes("responseStatus(executed) !== 'completed'"));
    assert.ok(action.includes('requiresStrongerApproval'));
    assert.ok(form.includes('aiClient.updateFormDraft'));
    assert.ok(form.includes('aiClient.previewFormDraft'));
    assert.ok(form.includes("translate(locale, 'ai.saveDraft')"));
    assert.ok(form.includes("translate(locale, 'ai.previewNotExecution')"));
    assert.ok(!form.includes('aiClient.executeAction'));
});

void test('Unknown action risk is fail-closed and API identifiers accept only safe primitives', () => {
    const types = read('resources/js/lib/ai/types.ts');
    const action = read('resources/js/components/ai/action-preview-card.tsx');
    const chat = read('resources/js/hooks/ai/use-ai-chat.ts');

    assert.ok(types.includes('risk?: string;'));
    assert.ok(action.includes('const knownRisk'));
    assert.ok(action.includes('!knownRisk || risk ==='));
    assert.ok(action.includes('!hasSnapshot'));
    assert.ok(chat.includes('function asId(value: unknown): string | null'));
    assert.ok(chat.includes('Number.isSafeInteger(value)'));
    assert.ok(chat.includes('const id = asId(value.id);'));
    assert.ok(!chat.includes('id: String(value.id)'));
});

void test('Form catalog, server drafts and preview result are exposed without client-side execution', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');
    const chat = read('resources/js/components/ai/assistant-chat.tsx');
    const form = read('resources/js/components/ai/form-draft-card.tsx');

    assert.ok(client.includes("this.request<T>('/forms')"));
    assert.ok(client.includes('/forms/${encodeURIComponent(formKey)}'));
    assert.ok(
        client.includes('/form-drafts/${encodeURIComponent(id)}/preview'),
    );
    assert.ok(
        hook.includes('async function') ||
            hook.includes('const createFormDraft'),
    );
    assert.ok(hook.includes('aiClient.getFormDefinition'));
    assert.ok(hook.includes('aiClient.createFormDraft'));
    assert.ok(
        hook.indexOf('getFormDefinition<unknown>') <
            hook.indexOf('createFormDraft<unknown>'),
    );
    assert.ok(chat.includes('chat.loadForms()'));
    assert.ok(chat.includes('.createFormDraft(form.key)'));
    assert.ok(client.includes('idempotency_key: idempotencyKey'));
    assert.ok(client.includes('body: JSON.stringify({ fields })'));
    assert.ok(hook.includes('Object.entries(definition.fields)'));
    assert.ok(hook.includes('draftValues[key] ?? rawField.default'));
    assert.ok(form.includes('normalizePreview(result, locale)'));
    assert.ok(form.includes('<ActionPreviewCard'));
    assert.ok(form.includes("translate(locale, 'ai.previewResult')"));
    assert.ok(!form.includes('aiClient.executeAction'));
});

void test('Citation navigation is restricted to server-registered same-origin targets', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const navigation = read('resources/js/lib/ai/navigation.ts');
    const message = read('resources/js/components/ai/assistant-message.tsx');

    assert.ok(client.includes("this.request<T>('/navigation/targets')"));
    assert.ok(navigation.includes('function safeInternalHref(value: unknown)'));
    assert.ok(navigation.includes("value.startsWith('//')"));
    assert.ok(navigation.includes('parsed.origin !== origin'));
    assert.ok(navigation.includes('hasControlCharacter(value)'));
    assert.ok(navigation.includes('code < 0x20'));
    assert.ok(navigation.includes('value.charCodeAt(index)'));
    assert.ok(!navigation.includes('[...value]'));
    assert.ok(!navigation.includes(String.raw`/[\\u0000-\\u001f\\u007f]/`));
    assert.ok(navigation.includes('normalizeNavigationTargets'));
    assert.ok(message.includes('navigationTargets.find'));
    assert.ok(message.includes('<Link'));
    assert.ok(message.includes('href={target.href}'));
    assert.ok(!message.includes('href={citation.href}'));
});

void test('Push-to-talk preserves the captured media type while Live Voice uses the authenticated WebSocket protocol', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const pushHook = read('resources/js/hooks/ai/use-push-to-talk.ts');
    const liveHook = read('resources/js/hooks/ai/use-live-voice.ts');
    const composer = read('resources/js/components/ai/assistant-composer.tsx');
    const provider = read('app/Ai/Voice/LocalVoiceProvider.php');

    assert.ok(client.includes('signal?: AbortSignal'));
    assert.ok(client.includes('signal,'));
    assert.ok(pushHook.includes('transcriptionControllerRef.current?.abort()'));
    assert.ok(pushHook.includes('controller.signal'));
    assert.ok(composer.includes("voice.status === 'transcribing'"));
    assert.ok(composer.includes('لغو تبدیل گفتار'));
    assert.ok(provider.includes("$options['mime_type'] ?? 'audio/webm'"));
    assert.ok(provider.includes("'audio/ogg' => 'ogg'"));
    assert.ok(provider.includes("'audio/mp4' => 'm4a'"));
    assert.ok(provider.includes("'Content-Type' => $mimeType"));

    assert.ok(
        client.includes(
            'createLiveVoiceSession(): Promise<AiLiveVoiceSession>',
        ),
    );
    assert.ok(client.includes("'/voice/sessions'"));
    assert.ok(liveHook.includes('new WebSocket('));
    assert.ok(liveHook.includes("type: 'auth'"));
    assert.ok(liveHook.includes("type: 'tts.synthesize'"));
    assert.ok(liveHook.includes("type: 'tts.cancel'"));
    assert.ok(liveHook.includes("type: 'session.stop'"));
    assert.ok(liveHook.includes('new AudioWorkletNode('));
    assert.ok(liveHook.includes('audioWorklet.addModule'));
    assert.ok(liveHook.includes('bufferedAmount > SOCKET_BUFFER_LIMIT'));
    assert.ok(composer.includes('liveVoice.partialTranscript'));
});

void test('Message submission locks before async conversation creation and preserves retry for stream errors', () => {
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');

    assert.ok(hook.includes('sendInProgressRef.current = true'));
    assert.ok(hook.includes('sendInProgressRef.current = false'));
    assert.ok(hook.includes("if (event.type === 'error')"));
    assert.ok(hook.includes('throw new AiApiError('));
    assert.ok(hook.includes('retryRef.current = pending'));
});

void test('Tool timeline completes with the final assistant response and floating panel supports keyboard focus', () => {
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');
    const panel = read(
        'resources/js/components/ai/assistant-floating-panel.tsx',
    );
    const host = read('resources/js/components/ai/assistant-host.tsx');

    assert.ok(hook.includes("item.status === 'running'"));
    assert.ok(hook.includes("status: 'completed'"));
    assert.ok(panel.includes('querySelector<HTMLTextAreaElement>('));
    assert.ok(panel.includes("'#ai-message-composer, textarea'"));
    assert.ok(panel.includes('.focus({ preventScroll: true })'));
    assert.ok(panel.includes('dialog.querySelectorAll<HTMLElement>('));
    assert.ok(panel.includes('textarea:not(:disabled)'));
    assert.ok(panel.includes('[tabindex]:not([tabindex="-1"])'));
    assert.ok(panel.includes('document.activeElement === first'));
    assert.ok(panel.includes('document.activeElement === last'));
    assert.ok(panel.includes('element.offsetParent !== null'));
    assert.ok(panel.includes("event.key === 'Escape'"));
    assert.ok(
        panel.includes("window.addEventListener('keydown', handleKeyDown)"),
    );
    assert.ok(
        host.includes('triggerRef.current?.focus({ preventScroll: true })'),
    );
});

void test('Assistant 2 approval and form APIs receive server snapshot and idempotency fields', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const action = read('resources/js/components/ai/action-preview-card.tsx');
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');

    assert.ok(
        client.includes('JSON.stringify({ snapshot_hash: snapshotHash })'),
    );
    assert.ok(client.includes('idempotency_key: idempotencyKey'));
    assert.ok(client.includes('JSON.stringify({ fields })'));
    assert.ok(hook.includes('newId(),'));
    assert.ok(hook.includes('normalizeActionPreview(payload)'));
    assert.ok(action.includes("preview.status === 'pending_approval'"));
    assert.ok(action.includes("responseStatus(approved) !== 'approved'"));
    assert.ok(action.includes("responseStatus(executed) !== 'completed'"));
});

void test('Form field definitions support the server keyed object schema and preserve default values', () => {
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');

    assert.ok(hook.includes('Object.entries(definition.fields)'));
    assert.ok(hook.includes('draftValues[key] ?? rawField.default'));
    assert.ok(hook.includes("rawType === 'boolean' || rawType === 'checkbox'"));
    assert.ok(hook.includes('item.label ?? item.key'));
});

void test('Form fields lock after the server binds an action snapshot', () => {
    const form = read('resources/js/components/ai/form-draft-card.tsx');
    const lockedFields =
        form.match(
            /disabled=\{\s*(?:busy === 'preview'\s*\|\|\s*)?Boolean\(preview\?\.actionPreview\)\s*\|\|\s*field\.readOnly\s*\}/g,
        ) ?? [];

    assert.equal(lockedFields.length, 4);
    assert.ok(form.includes('Boolean(preview?.actionPreview)'));
});

void test('Memory and Knowledge API client keeps the explicit-consent contract', () => {
    const client = read('resources/js/lib/ai/client.ts');

    assert.ok(client.includes('/memory?scope='));
    assert.ok(client.includes("form.append('consent', '1')"));
    assert.ok(client.includes("this.request<T>('/knowledge/query'"));
    assert.ok(client.includes("this.request<T>('/knowledge/sources')"));
    assert.ok(client.includes('consent: true'));
});

void test('Knowledge citation provenance preserves checksum and displays chunk reference as inert text', () => {
    const types = read('resources/js/lib/ai/types.ts');
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');
    const message = read('resources/js/components/ai/assistant-message.tsx');

    assert.ok(types.includes('sourceChecksum?: string | null'));
    assert.ok(hook.includes('value.source_checksum ?? value.sourceChecksum'));
    assert.ok(message.includes('citation.chunkReference'));
    assert.ok(message.includes('مرجع بخش:'));
    assert.ok(!message.includes('dangerouslySetInnerHTML'));
});

void test('Knowledge citation payloads normalize source_title and snippet safely', () => {
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');
    const navigation = read('resources/js/lib/ai/navigation.ts');
    const message = read('resources/js/components/ai/assistant-message.tsx');

    assert.ok(hook.includes('value.source_title'));
    assert.ok(hook.includes('value.snippet'));
    assert.ok(hook.includes('normalizeCitation'));
    assert.ok(navigation.includes('parsed.origin !== origin'));
    assert.ok(message.includes('navigationTargets.find'));
    assert.ok(message.includes('citation.excerpt'));
});

void test('live voice uses explicit consent, PCM streaming, partial transcripts and chunked local TTS', () => {
    const hook = read('resources/js/hooks/ai/use-live-voice.ts');
    const composer = read('resources/js/components/ai/assistant-composer.tsx');
    const chat = read('resources/js/components/ai/assistant-chat.tsx');
    const client = read('resources/js/lib/ai/client.ts');
    const worklet = read('public/audio/voice-capture-processor.js');

    assert.ok(hook.includes('navigator.mediaDevices.getUserMedia'));
    assert.ok(hook.includes('echoCancellation: true'));
    assert.ok(hook.includes('noiseSuppression: true'));
    assert.ok(hook.includes('aiClient.createLiveVoiceSession()'));
    assert.ok(hook.includes('new WebSocket('));
    assert.ok(hook.includes('new AudioWorkletNode('));
    assert.ok(hook.includes('audioWorklet.addModule'));
    assert.ok(hook.includes("type === 'transcript.partial'"));
    assert.ok(hook.includes("type === 'transcript.final'"));
    assert.ok(hook.includes("type === 'speech.started'"));
    assert.ok(hook.includes("type: 'tts.synthesize'"));
    assert.ok(hook.includes("type: 'tts.cancel'"));
    assert.ok(hook.includes("type: 'session.stop'"));
    assert.ok(hook.includes("type: 'utterance.finish'"));
    assert.ok(!hook.includes('startTurn(payload.text)'));
    assert.ok(
        hook
            .replace(/\s+/g, '')
            .includes('onSubmitRef.current(cleanTranscript,onDelta)'),
    );
    assert.ok(hook.includes('pendingTtsTextRef.current += delta'));
    assert.ok(hook.includes('TTS_CHUNK_CHARACTERS = 1000'));
    assert.ok(hook.includes('TTS_SESSION_CHARACTERS = 12000'));
    assert.ok(hook.includes('SOCKET_BUFFER_LIMIT = 64 * 1024'));
    assert.ok(hook.includes('handledUtteranceIdsRef'));
    assert.ok(hook.includes('track.enabled = false'));
    assert.ok(hook.includes('track.enabled = true'));
    assert.ok(hook.includes('track.stop()'));
    assert.ok(hook.includes('URL.revokeObjectURL(url)'));
    assert.ok(!hook.includes('localStorage'));
    assert.ok(!hook.includes('indexedDB'));
    assert.ok(!hook.includes('aiClient.transcribeAudio('));
    assert.ok(!hook.includes('aiClient.synthesizeSpeech('));

    assert.ok(worklet.includes("registerProcessor('lenya-voice-capture'"));
    assert.ok(worklet.includes('Int16Array'));
    assert.ok(worklet.includes('frameSamples'));
    assert.ok(composer.includes('شروع گفت‌وگوی زنده'));
    assert.ok(composer.includes('پایان جلسه'));
    assert.ok(composer.includes('liveVoice.partialTranscript'));
    assert.ok(composer.includes('onClick={liveVoice.stopSession}'));
    assert.ok(composer.includes('شروع صحبت'));
    assert.ok(composer.includes('پایان صحبت'));
    assert.ok(composer.includes('ارسال به دستیار'));
    assert.ok(composer.includes('قطع پاسخ و صحبت جدید'));
    assert.ok(chat.includes('onVoiceSubmit={chat.sendVoiceMessage}'));
    assert.ok(client.includes('createLiveVoiceSession'));
    assert.ok(client.includes("'/voice/sessions'"));
});

void test('live voice bounds PCM, TTS output and WebSocket session lifetime', () => {
    const hook = read('resources/js/hooks/ai/use-live-voice.ts');
    const composer = read('resources/js/components/ai/assistant-composer.tsx');

    assert.ok(hook.includes('const TTS_CHUNK_CHARACTERS = 1000'));
    assert.ok(hook.includes('const TTS_SESSION_CHARACTERS = 12000'));
    assert.ok(hook.includes('const SOCKET_BUFFER_LIMIT = 64 * 1024'));
    assert.ok(hook.includes('socket.bufferedAmount > SOCKET_BUFFER_LIMIT'));
    assert.ok(hook.includes('sessionTtsCharactersRef.current + clean.length'));
    assert.ok(hook.includes("type: 'tts.cancel'"));
    assert.ok(hook.includes("type: 'session.stop'"));
    assert.ok(hook.includes("type: 'utterance.finish'"));
    assert.ok(hook.includes('socket?.close(1000'));
    assert.ok(hook.includes('generationRef.current += 1'));
    assert.ok(hook.includes('clearTts()'));
    assert.ok(hook.includes('releasePlayback()'));
    assert.ok(hook.includes('releaseMedia()'));
    assert.ok(
        hook.includes(
            'streamRef.current?.getTracks().forEach((track) => track.stop())',
        ),
    );
    assert.ok(hook.includes('URL.revokeObjectURL(url)'));
    assert.ok(composer.includes('onClick={liveVoice.stopSession}'));
    assert.ok(composer.includes('aria-label="پایان جلسه"'));
});

void test('Live Voice microphone capture is user-initiated and releases media on socket cleanup', () => {
    const hook = read('resources/js/hooks/ai/use-live-voice.ts');
    const composer = read('resources/js/components/ai/assistant-composer.tsx');

    const startSessionIndex = hook.indexOf(
        'const startSession = useCallback(async () =>',
    );
    const microphoneIndex = hook.indexOf('navigator.mediaDevices.getUserMedia');
    const startCallIndex = composer.indexOf(
        'onClick={() => void liveVoice.startSession()}',
    );
    const startButtonIndex = composer.lastIndexOf('<button', startCallIndex);
    const startButtonEndIndex = composer.indexOf('</button>', startCallIndex);
    const startButton = composer.slice(startButtonIndex, startButtonEndIndex);

    assert.ok(startSessionIndex >= 0);
    assert.ok(microphoneIndex > startSessionIndex);
    assert.ok(startCallIndex > 0);
    assert.ok(startButtonIndex >= 0);
    assert.ok(startButtonEndIndex > startCallIndex);
    assert.ok(startButton.includes('onClick'));
    assert.ok(startButton.includes('aria-label="شروع گفت‌وگوی زنده"'));
    assert.ok(!startButton.includes('liveVoice.stopSession()'));
    assert.ok(composer.includes('onClick={liveVoice.stopSession}'));
    assert.ok(composer.includes('aria-label="پایان جلسه"'));
    assert.ok(hook.includes('track.enabled = false'));
    assert.ok(hook.includes('track.enabled = true'));
    assert.ok(hook.includes('aiClient.createLiveVoiceSession()'));
    assert.ok(hook.includes('new WebSocket('));
    assert.ok(
        hook.includes("socket.send(JSON.stringify({ type: 'session.stop' }))"),
    );
    assert.ok(hook.includes('socket?.close(1000'));
    assert.ok(hook.includes('track.stop()'));
    assert.ok(hook.includes('releasePlayback()'));
    assert.ok(hook.includes('releaseMedia()'));
    assert.ok(hook.includes('URL.revokeObjectURL(url)'));
    assert.ok(hook.includes('void context.close().catch(() => undefined)'));
    assert.ok(!hook.includes('fetch('));
});

void test('Live Voice requires explicit turn boundaries and keeps audio drafts unsubmitted', () => {
    const hook = read('resources/js/hooks/ai/use-live-voice.ts');
    const composer = read('resources/js/components/ai/assistant-composer.tsx');
    const service = read('tests/Support/LiveSpeechService/app.py');
    const browser = read(
        'tests/Browser/Assistant4/assistant4.browser.test.mjs',
    );

    assert.ok(hook.includes("type: 'utterance.finish'"));
    assert.ok(hook.includes("type === 'utterance.finished'"));
    assert.ok(hook.includes('track.enabled = false'));
    assert.ok(hook.includes('track.enabled = true'));
    assert.ok(!hook.includes('startTurn(payload.text)'));
    assert.ok(service.includes('command == "utterance.finish"'));
    assert.ok(service.includes('"type": "utterance.finished"'));
    assert.ok(!service.includes('silence_duration_ms ='));
    assert.ok(!service.includes('silence_end_ms'));
    assert.ok(composer.includes('شروع صحبت'));
    assert.ok(composer.includes('پایان صحبت'));
    assert.ok(composer.includes('ارسال به دستیار'));
    assert.ok(composer.includes('قطع پاسخ و صحبت جدید'));
    assert.ok(browser.includes('The microphone must stay muted'));
    assert.ok(
        browser.includes(
            'The finalized Live Voice transcript must remain hidden while FAKI replies.',
        ),
    );
});

void test('Voice composer exposes push-to-talk progress and matching accessible control names', () => {
    const composer = read('resources/js/components/ai/assistant-composer.tsx');

    assert.ok(
        composer.includes('{isTextMode || isVoiceMessageMode ? ('),
        'Push-to-talk must remain available in text and voice-message modes.',
    );
    assert.ok(
        composer.includes("'برای تبدیل گفتار به متن، دکمه را نگه دارید'"),
        'Text mode must expose its speech-to-text accessible label.',
    );
    assert.ok(
        composer.includes("'برای ضبط پیام صوتی، دکمه را نگه دارید'"),
        'Voice Message mode must expose its transcript-free recording label.',
    );
    assert.ok(composer.includes('در انتظار اجازه میکروفون…'));
    assert.ok(
        composer.includes('در حال ضبط؛ برای پایان، دکمه میکروفون را رها کنید.'),
    );
    assert.ok(
        composer.includes(
            'در حال تبدیل گفتار؛ برای لغو، دکمه میکروفون را لمس کنید.',
        ),
    );
    assert.ok(composer.includes('aria-label="پایان جلسه"'));
    assert.ok(composer.includes('aria-label="شروع گفت‌وگوی زنده"'));
    assert.ok(composer.includes('isLiveVoiceMode && !liveVoice.active ? ('));
});

void test('Live ASR uses analysis-only VAD padding and separate partial/final VAD profiles', () => {
    const service = read('tests/Support/LiveSpeechService/app.py');

    assert.ok(
        service.includes(
            'def transcribe_pcm(pcm: bytes, *, partial: bool = False)',
        ),
    );
    assert.ok(
        service.includes('trailing_silence_seconds = 0.8 if partial else 1.0'),
    );
    assert.ok(
        service.includes('"min_silence_duration_ms": 400 if partial else 600'),
    );
    assert.ok(service.includes('"speech_pad_ms": 120 if partial else 400'));
    assert.ok(service.includes('vad_filter=True'));
    assert.equal(service.includes('vad_filter=partial'), false);
    assert.ok(
        service.includes(
            'samples = np.concatenate((samples, trailing_silence))',
        ),
    );
    assert.ok(service.includes('beam_size=1 if partial else 5'));
    assert.ok(service.includes('vad_filter=True'));
    assert.ok(service.includes('واژه‌های تخصصی و نام‌های مرجع:'));
    assert.ok(service.includes('transcribe_pcm, pcm, partial=True'));
    assert.ok(service.includes('await transcribe_and_send(utterance_id, pcm)'));
});

void test('Live WebSocket keeps partial ASR fast and uses the standard beam size for final transcripts', () => {
    const service = read('tests/Support/LiveSpeechService/app.py');
    const websocketTest = read(
        'tests/Support/LiveSpeechService/test_live_websocket.py',
    );

    assert.ok(service.includes('beam_size=1 if partial else 5'));
    assert.ok(websocketTest.includes('final_wer = word_error_rate('));
    assert.ok(websocketTest.includes('if final_wer > 0.55:'));
    assert.ok(websocketTest.includes('partial_chars='));
    assert.ok(websocketTest.includes('final_asr_ms='));
    assert.ok(websocketTest.includes('REFERENCE_TEXT'));
});

void test('Live ASR enables final-turn VAD with wider speech padding', () => {
    const service = read('tests/Support/LiveSpeechService/app.py');

    assert.ok(
        service.includes('trailing_silence_seconds = 0.8 if partial else 1.0'),
    );
    assert.ok(
        service.includes('"min_silence_duration_ms": 400 if partial else 600'),
    );
    assert.ok(service.includes('"speech_pad_ms": 120 if partial else 400'));
    assert.ok(service.includes('vad_filter=True'));
    assert.equal(service.includes('vad_filter=partial'), false);
    assert.ok(
        service.includes(
            'samples = np.concatenate((samples, trailing_silence))',
        ),
    );
    assert.ok(service.includes('beam_size=1 if partial else 5'));
});

void test('Live WebSocket onset VAD preserves a bounded pre-roll before declaring speech started', () => {
    const service = read('tests/Support/LiveSpeechService/app.py');

    assert.ok(service.includes('pre_roll_frame_limit = 40'));
    assert.ok(service.includes('consecutive_speech_frames_required = 6'));
    assert.ok(service.includes('candidate_frames.append(frame)'));
    assert.ok(
        service.includes('if len(candidate_frames) > pre_roll_frame_limit:'),
    );
    assert.ok(service.includes('candidate_speech_frames += 1'));
    assert.ok(
        service.includes('audio_buffer.extend(b"".join(candidate_frames))'),
    );
    assert.ok(service.includes('speech_threshold = 0.02'));
});

void test('Persian ASR uses deterministic decoding and a shared product-domain prompt for HTTP and live speech', () => {
    const service = read('tests/Support/LiveSpeechService/app.py');

    assert.ok(service.includes('ASR_INITIAL_PROMPT = ('));
    assert.ok(service.includes('"temperature": 0.0'));
    assert.ok(service.includes('"condition_on_previous_text": False'));
    assert.ok(service.includes('"initial_prompt": ASR_INITIAL_PROMPT'));
    assert.ok(service.includes('temperature=0.0'));
    assert.ok(service.includes('condition_on_previous_text=False'));
    assert.ok(service.includes('initial_prompt=ASR_INITIAL_PROMPT'));
    assert.ok(service.includes('beam_size=1 if partial else 5'));
    assert.ok(service.includes('elapsed_audio_ms >= 3500'));
    assert.ok(service.includes('partial_scheduled = False'));
    assert.ok(service.includes('not partial_scheduled'));
    assert.ok(service.includes('partial_scheduled = True'));
});

void test('Live Voice stage makes turn ownership, microphone state and the next action explicit', () => {
    const composer = read('resources/js/components/ai/assistant-composer.tsx');

    for (const required of [
        'id="lenya-live-voice-stage"',
        'FAKI / LIVE VOICE',
        'const liveStepLabels = isLiveVoiceMode',
        "? ['اتصال', 'نوبت شما', 'پردازش', 'نوبت فاکی']",
        ": ['اتصال', 'نوبت شما', 'بازبینی', 'نوبت فاکی'];",
        'میکروفون فعال',
        'میکروفون خاموش',
        'شروع صحبت',
        'پایان صحبت',
        'متن هنوز ارسال نشده؛ آن را اصلاح کنید و بعد «ارسال به دستیار» را بزنید.',
        'پیش‌نویس ارسال‌نشده',
        'توقف پاسخ',
        'قطع پاسخ و صحبت جدید',
        'مکث یا سکوت، پیام را ارسال نمی‌کند؛ ارسال فقط با تأیید شما انجام می‌شود.',
        'motion-reduce:animate-none',
        'aria-live="polite"',
    ]) {
        assert.ok(
            composer.includes(required),
            `Missing Live Voice UX contract: ${required}`,
        );
    }

    assert.ok(composer.includes('onClick={liveVoice.startSpeaking}'));
    assert.ok(composer.includes('onClick={liveVoice.finishSpeaking}'));
    assert.match(
        composer,
        /onClick=\{\s*liveVoice\.submitPendingTranscript\s*\}/,
    );
    assert.ok(composer.includes('onClick={liveVoice.stopResponse}'));
    assert.ok(composer.includes('onClick={liveVoice.stopSession}'));
});
