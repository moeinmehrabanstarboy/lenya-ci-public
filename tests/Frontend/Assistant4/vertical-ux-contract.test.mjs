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
            "|| $this->permissions->allows($workspaceRole, 'finance.manage'",
        ),
    );
    assert.ok(
        gaming.includes(
            "|| $this->permissions->allows((string) $workspaceRole, 'finance.manage'",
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
    assert.ok(page.includes('send( `/parties/${editingPartyId}`'));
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
    assert.ok(page.includes('incomeCategories.map'));
    assert.ok(page.includes('expenseCategories.map'));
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
    assert.ok(
        service.includes(
            "...($canViewFinancials ? ['operations_sales_orders.total_amount'] : [])",
        ),
    );
    assert.ok(
        service.includes(
            "...($canViewFinancials ? [$orderItemsTable.'.unit_price'] : [])",
        ),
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
        gaming.includes(
            "import { compareDecimalAmounts } from '@/lib/finance';",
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
    assert.ok(refund.includes("$reservation->status !== 'cancelled'"));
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
            page.includes('پس از پاسخ موفق سرور و ثبت سند دفترکل کاهش می‌یابد.'),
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
            "'folio_paid' => $canViewFinance ? $formatAmount($stay->folio_paid) : null",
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
    const financeGuard = pageData.indexOf(
        "...($canViewFinance ? ['charge_amount', 'currency_snapshot'] : [])",
        sessionColumnsStart,
    );
    const sessionColumns = pageData.slice(sessionColumnsStart, financeGuard);
    assert.ok(sessionColumnsStart >= 0 && financeGuard > sessionColumnsStart);
    assert.ok(!sessionColumns.includes("'charge_amount'"));
    assert.ok(!sessionColumns.includes("'currency_snapshot'"));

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
        /!canManageFinancials\s*\|\|\s*!val\(\s*'pos_account'\s*,?\s*\)/,
    );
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
    assert.match(page, /!val\(\s*'pos_account'\s*,?\s*\)/);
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

    assert.equal((page.match(/<(?:input|select)\b/g) ?? []).length, 43);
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
