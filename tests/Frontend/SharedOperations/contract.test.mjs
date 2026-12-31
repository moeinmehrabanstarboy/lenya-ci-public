import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const pages = [
    ['parties', 'parties'],
    ['catalog', 'catalog'],
    ['inventory', 'inventory'],
    ['purchasing', 'purchasing'],
    ['sales', 'sales'],
    ['cash-register', 'cash-register'],
    ['pos', 'pos'],
];
const componentPath =
    'resources/js/components/workspaces/operations/operations-live-page.tsx';
const servicePath = 'app/Services/Operations/SharedOperationsService.php';
const extensionPath =
    'app/Services/Operations/StoreCatalogExtensionService.php';
const controllerPath =
    'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php';
const routesPath = 'routes/operations.php';
const source = (path) => readFileSync(resolve(root, path), 'utf8');

void test('all required operations pages use the live Inertia component', () => {
    for (const [path, section] of pages) {
        const file = `resources/js/pages/workspaces/operations/${path}/index.tsx`;
        assert.ok(existsSync(resolve(root, file)), `Missing page: ${file}`);
        const content = source(file);
        assert.match(content, /OperationsLivePage/);
        assert.match(content, new RegExp(`section="${section}"`));
        assert.doesNotMatch(content, /sampleParties|sampleProducts|useState/);
    }
});

void test('the live operations UI posts real actions and consumes server state', () => {
    const content = source(componentPath);
    assert.match(content, /usePage\(\)/);
    assert.match(content, /router\.post\(/);
    assert.match(content, /props\.records/);
    assert.match(content, /props\.canManage/);
    assert.match(content, /onError:/);
    assert.match(content, /idempotency_key/);
    for (const endpoint of [
        '/parties',
        '/catalog/products',
        '/inventory/adjustments',
        '/inventory/transfers',
        '/purchasing',
        '/sales',
        '/cash-register/shifts',
    ]) {
        assert.ok(
            content.includes(endpoint),
            `Missing live endpoint ${endpoint}`,
        );
    }
});

void test('backend routes cover all operations sections and sensitive actions', () => {
    const content = source(routesPath);
    for (const section of [
        'parties',
        'catalog',
        'inventory',
        'purchasing',
        'sales',
        'cash-register',
        'pos',
    ]) {
        assert.ok(
            content.includes(section),
            `Missing route section ${section}`,
        );
    }
    for (const action of [
        'receivePurchase',
        'returnPurchase',
        'postSale',
        'returnSale',
        'postPosSale',
        'cashMovement',
        'closeShift',
    ]) {
        assert.match(content, new RegExp(action));
    }
});

void test('service scopes every write, locks stock, uses transactions and records audit', () => {
    const content = source(servicePath);
    assert.match(content, /tenant_id/);
    assert.match(content, /workspace_id/);
    assert.match(content, /lockForUpdate\(\)/);
    assert.match(content, /DB::transaction\(/);
    assert.match(content, /operations_inventory_movements/);
    assert.match(content, /AuditEvent::query\(\)->create/);
    assert.match(content, /RecordFinancialTransaction/);
    assert.match(content, /Decimal::/);
});

void test('controller validates request data and delegates to the domain service', () => {
    const content = source(controllerPath);
    assert.match(content, /\$request->validate/);
    assert.match(content, /Rule::in/);
    assert.match(content, /SharedOperationsService/);
    assert.match(content, /returnPurchase/);
    assert.match(content, /returnSale/);
});

void test('shared operations select controls expose visible keyboard focus', () => {
    const content = source(componentPath);
    for (const token of [
        'focus-visible:outline-none',
        'focus-visible:ring-2',
        'focus-visible:ring-ring',
    ]) {
        assert.ok(
            content.includes(token),
            'Missing keyboard focus class ' + token,
        );
    }
});

void test('retail vertical routes resolve to live shared operations pages', () => {
    const routes = source(routesPath);
    const controller = source(controllerPath);
    assert.match(routes, /prefix\('\/workspaces\/\{workspace\}\/store'\)/);
    for (const page of [
        'products',
        'inventory',
        'purchases',
        'sales',
        'orders',
        'customers',
        'suppliers',
    ]) {
        assert.ok(routes.includes(page), 'Missing retail route ' + page);
        assert.ok(
            controller.includes("'verticals/store/live/"),
            'Missing live store component mapping',
        );
    }
    for (const section of [
        'catalog',
        'inventory',
        'purchasing',
        'pos',
        'sales',
        'parties',
    ]) {
        assert.ok(
            controller.includes("'section' => '" + section + "'"),
            'Missing Shared Operations section ' + section,
        );
    }
});

void test('shared operations mutations use a single-flight request guard and visible processing state', () => {
    const content = source(componentPath);
    const locale = source('resources/js/lib/locale.ts');
    assert.match(content, /useRef/);
    assert.match(content, /if \(!allowed \|\| processingRef\.current\) return/);
    assert.match(
        content,
        /const allowed =\s*canManage \|\|\s*\(inventoryWrite && canManageInventory\) \|\|\s*cashRegisterWrite/,
    );
    assert.match(content, /financePolicyWrite && canManageFinancials/);
    assert.match(content, /processingRef\.current = true/);
    assert.match(content, /onFinish:/);
    assert.match(content, /setProcessing\(false\)/);
    assert.match(
        content,
        /translate\(locale, 'operations\.result\.processing'\)/,
    );
    assert.equal(
        (locale.match(/'operations\.result\.processing'\s*:/g) ?? []).length,
        5,
        'Processing feedback must be translated in all five locales.',
    );
    assert.match(content, /disabled=\{!canManageInventory \|\| processing\}/);
    assert.match(content, /disabled=\{!canManageFinancials \|\| processing\}/);
});

void test('shared operations confirms high-impact inventory, sales and cash mutations', () => {
    const content = source(componentPath);
    const locale = source('resources/js/lib/locale.ts');
    assert.ok(content.includes('const confirmAndSend'));
    assert.ok(content.includes('const confirmAndSend'));
    assert.ok(content.includes('window.confirm(message)'));
    assert.ok(content.includes('گردش موجودی ثبت شود'));
    assert.ok(content.includes('انتقال موجودی ثبت شود'));
    assert.ok(
        content.includes(
            "translate(locale, 'operations.cash.confirm.closeShift'",
        ),
    );
    assert.equal(
        (locale.match(/'operations\.cash\.confirm\.closeShift'\s*:/g) ?? [])
            .length,
        5,
        'Cash-shift closure confirmation must be translated in all five locales.',
    );
});

void test('purchase and sales returns require a user-entered reason', () => {
    const content = source(componentPath);
    assert.ok(content.includes('دلیل مرجوعی خرید'));
    assert.ok(content.includes('دلیل مرجوعی فروش'));
    assert.ok(content.includes('purchase_return_reason_'));
    assert.ok(content.includes('sale_return_reason_'));
    assert.ok(content.includes('reason: val('));
    assert.ok(!content.includes('برگشت ثبت‌شده از پنل عملیات'));
});

void test('confirmed shared operations preserve unrelated form drafts', () => {
    const content = source(componentPath);
    const sendStart = content.indexOf('const send =');
    const confirmStart = content.indexOf('const confirmAndSend');
    assert.ok(sendStart >= 0 && confirmStart > sendStart);
    const sendHelper = content.slice(sendStart, confirmStart);
    const confirmHelper = content.slice(confirmStart, confirmStart + 360);
    assert.match(sendHelper, /clearDrafts = false/);
    assert.match(sendHelper, /if \(clearDrafts\) \{[\s\S]*?setValues\(\{\}\)/);
    assert.match(
        confirmHelper,
        /send\(path, data, method, afterSuccess === undefined, afterSuccess\)/,
    );
});

void test('catalog and inventory workflows are wired through immutable backend records', () => {
    const component = source(componentPath);
    const service = source(servicePath);
    const controller = source(controllerPath);
    const routes = source(routesPath);
    for (const endpoint of [
        '/catalog/units',
        '/catalog/categories/',
        '/catalog/products/',
        '/inventory/warehouses/',
        '/inventory/transfers',
        '/inventory/stocktakes',
    ]) {
        assert.ok(
            routes.includes(endpoint),
            'Missing catalog or inventory route ' + endpoint,
        );
    }
    for (const method of [
        'storeUnit',
        'updateUnit',
        'storeProductUnitConversion',
        'setUnitStatus',
        'updateProduct',
        'updateCategory',
        'setCategoryStatus',
        'updateWarehouse',
        'setWarehouseStatus',
        'recordStocktake',
    ]) {
        assert.match(controller, new RegExp(method));
        assert.match(service, new RegExp('function ' + method));
    }
    for (const token of [
        'مدیریت واحدهای اندازه‌گیری',
        'ضرایب تبدیل اختصاصی کالا',
        'کد UCUM (اختیاری)',
        'واحد پایه موجودی',
        'واحد ورود سند',
        'واحد شمارش',
        'موجودی‌گیری',
        'اسناد انتقال انبار',
        'تاریخچه گردش موجودی',
        'idempotency_key',
    ]) {
        assert.ok(
            component.includes(token),
            'Missing inventory UI capability: ' + token,
        );
    }
    assert.match(service, /payload_hash/);
    assert.match(service, /MeasurementUnitCatalog::defaults/);
    assert.match(service, /operations_product_unit_conversions/);
    assert.match(service, /MeasurementUnitConversionService/);
    assert.match(service, /entered_unit_id/);
    assert.match(service, /reserved_quantity/);
    assert.match(service, /operations_stocktake_items/);
    assert.match(service, /واحدهای استاندارد سیستم همیشه فعال می‌مانند/);
    assert.match(service, /canonicalNameForLegacyName/);
    assert.match(component, /Boolean\(row\.is_system\)/);
    assert.match(service, /'canManageInventory'\s*=>\s*\$canManageInventory/);
    assert.match(
        service,
        /'inventoryManageBranchIds'\s*=>\s*\$inventoryManageBranchIds->all\(\)/,
    );
    assert.match(component, /canManageInventory/);
    assert.match(component, /disabled=\{stocktakeLines\.length >= 100\}/);
    assert.match(component, /path\.startsWith\('\/inventory\/'\)/);
    assert.match(
        component,
        /const allowed =\s*canManage \|\|\s*\(inventoryWrite && canManageInventory\) \|\|\s*cashRegisterWrite/,
    );
    assert.match(
        component,
        /disabled=\{\s*editingWarehouseId !== null && !canManage\s*\}/,
    );
    assert.match(component, /required=\{!canManage\}/);
    assert.match(
        component,
        /inventoryWriteWarehouses = warehouses\.filter\(\s*\(warehouse\)\s*=>\s*warehouse\.status === 'active' && canManageWarehouse\(warehouse\)\s*,?\s*\)/,
    );
    assert.match(
        component,
        /inventoryWriteBranches = branches\.filter\(\s*\(branch\)\s*=>\s*canManage \|\| inventoryManageBranchIds\.includes\(Number\(branch\.id\)\)\s*,?\s*\)/,
    );
});

void test('POS loads active price lists and enforces branch, currency and date compatibility', () => {
    const component = source(componentPath);
    const service = source(servicePath);
    const extension = source(extensionPath);

    assert.match(component, /type StorePriceList = \{/);
    assert.match(component, /branchId: number \| null/);
    assert.match(component, /validFrom: string \| null/);
    assert.match(component, /validUntil: string \| null/);
    assert.match(
        component,
        /fetch\(`\/workspaces\/\$\{workspaceId\}\/store-catalog\/data`/,
    );
    assert.match(
        component,
        /setStorePriceLists\(\s*Array\.isArray\(payload\.priceLists\)\s*\?\s*payload\.priceLists\s*:\s*\[\]\s*,?\s*\)/,
    );
    assert.match(component, /list\.status === 'active'/);
    assert.match(
        component,
        /list\.currency ===\s*val\('currency', props\.workspace\.currency\)\.toUpperCase\(\)/,
    );
    assert.match(
        component,
        /list\.branchId\s*===\s*null\s*\|\|\s*list\.branchId\s*===\s*Number\(\s*selectedPosWarehouse\?\.branch_id/,
    );
    assert.match(component, /list\.validFrom <= today/);
    assert.match(component, /list\.validUntil >= today/);
    assert.match(component, /selectedPosPriceMap/);
    assert.match(component, /readOnly=\{usesPriceList\}/);
    assert.match(component, /price_list_id:\s*Number\(selectedPosPriceList\)/);
    assert.match(
        component,
        /products\.filter\(\s*\(product\)\s*=>\s*priceMap\?\.\[Number\(product\.id\)\]\s*!==\s*undefined\s*,?\s*\)/,
    );
    assert.match(component, /setSelectedPosPriceList\(''\)/);
    assert.match(component, /set\('warehouse_id', v\)/);
    assert.match(component, /set\('currency', v\.toUpperCase\(\)\)/);
    assert.match(component, /unit_price: ''/);

    // Price-list visibility is scoped to the active Tenant/Workspace and
    // branch visibility by the catalog endpoint; order creation remains the
    // authoritative enforcement point for current validity and selected stock.
    assert.match(extension, /'priceLists' => \$priceLists->map/);
    assert.match(
        service,
        /->where\('currency', strtoupper\(\(string\) \$data\['currency'\]\)\)/,
    );
    assert.match(service, /->orWhere\('branch_id', \$warehouse->branch_id\)/);
    assert.match(
        service,
        /orWhereDate\('valid_from', '<=', now\(\)->toDateString\(\)\)/,
    );
    assert.match(
        service,
        /orWhereDate\('valid_until', '>=', now\(\)->toDateString\(\)\)/,
    );
    assert.match(
        service,
        /برای یکی از کالاهای سفارش در قیمت‌نامه انتخاب‌شده قیمت ثبت نشده است/,
    );
});

void test('all seven operations sections share the simplified responsive workspace UI', () => {
    const component = source(componentPath);
    const stylesheet = source('resources/css/operations-workspace.css');
    const appStyles = source('resources/css/app.css');

    for (const token of [
        'sectionMeta',
        'operations-page-header',
        'operations-section-nav',
        'operations-panel',
        'operations-field-label',
        'operations-required',
        'operations-table-summary',
        'operations-record-card',
        'operations-empty-state',
    ]) {
        assert.ok(
            component.includes(token),
            'Missing shared operations UI element: ' + token,
        );
    }

    assert.match(appStyles, /@import '\.\/operations-workspace\.css';/);
    for (const token of [
        '.operations-page-header',
        '.operations-page-description',
        '.operations-section-link.is-active',
        '.operations-panel-content',
        '.operations-field-input',
        '.operations-field-select',
        '.operations-data-table-mobile',
        '.operations-empty-state',
        '@media (max-width: 640px)',
        '@media (prefers-reduced-motion: reduce)',
    ]) {
        assert.ok(
            stylesheet.includes(token),
            'Missing responsive operations style: ' + token,
        );
    }

    for (const [page, section] of pages) {
        const content = source(
            `resources/js/pages/workspaces/operations/${page}/index.tsx`,
        );
        assert.match(content, new RegExp(`section="${section}"`));
        assert.match(content, /OperationsLivePage/);
    }
});

void test('operations result feedback is localized in all supported locales', () => {
    const component = source(componentPath);
    const locale = source('resources/js/lib/locale.ts');
    const keys = [
        'operations.result.processing',
        'operations.result.saved',
        'operations.result.validationFailed',
        'operations.result.receiptMissingAmount',
        'operations.result.posInvalidAmount',
        'operations.result.purchaseReturnInvalidQuantity',
        'operations.result.purchaseReturnFinancialRequired',
        'operations.result.purchaseReturnNoItems',
        'operations.result.saleReturnInvalidQuantity',
        'operations.result.saleReturnFinancialRequired',
        'operations.result.saleReturnNoItems',
    ];
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];

    for (const key of keys) {
        const translationPattern = new RegExp(
            'translate\\(\\s*locale,\\s*[\'"]' + key + '[\'"]',
        );
        assert.match(
            component,
            translationPattern,
            'Operations UI does not consume ' + key,
        );
    }

    assert.doesNotMatch(
        component,
        /در حال ثبت عملیات\.\.\.|عملیات با موفقیت ثبت شد\.|اعتبارسنجی انجام نشد\./,
    );

    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale = languages
            .map((candidate) =>
                locale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start)
            .sort((left, right) => left - right)[0];
        const dictionary = locale.slice(
            start,
            nextLocale === undefined ? locale.length : nextLocale,
        );

        assert.notEqual(start, -1, language + ' dictionary must exist');
        for (const key of keys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});
