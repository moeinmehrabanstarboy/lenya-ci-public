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
const componentPath = 'resources/js/components/workspaces/operations/operations-live-page.tsx';
const servicePath = 'app/Services/Operations/SharedOperationsService.php';
const controllerPath = 'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php';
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
    for (const endpoint of ['/parties', '/catalog/products', '/inventory/adjustments', '/inventory/transfers', '/purchasing', '/sales', '/cash-register/shifts']) {
        assert.ok(content.includes(endpoint), `Missing live endpoint ${endpoint}`);
    }
});

void test('backend routes cover all operations sections and sensitive actions', () => {
    const content = source(routesPath);
    for (const section of ['parties', 'catalog', 'inventory', 'purchasing', 'sales', 'cash-register', 'pos']) {
        assert.ok(content.includes(section), `Missing route section ${section}`);
    }
    for (const action of ['receivePurchase', 'returnPurchase', 'postSale', 'returnSale', 'postPosSale', 'cashMovement', 'closeShift']) {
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
    for (const token of ['focus-visible:outline-none', 'focus-visible:ring-2', 'focus-visible:ring-ring']) {
        assert.ok(content.includes(token), 'Missing keyboard focus class ' + token);
    }
});

void test('retail vertical routes resolve to live shared operations pages', () => {
    const routes = source(routesPath);
    const controller = source(controllerPath);
    assert.match(routes, /prefix\('\/workspaces\/\{workspace\}\/store'\)/);
    for (const page of ['products', 'inventory', 'purchases', 'sales', 'orders', 'customers', 'suppliers']) {
        assert.ok(routes.includes(page), 'Missing retail route ' + page);
        assert.ok(controller.includes("'verticals/store/live/"), 'Missing live store component mapping');
    }
    for (const section of ['catalog', 'inventory', 'purchasing', 'pos', 'sales', 'parties']) {
        assert.ok(controller.includes("'section' => '" + section + "'"), 'Missing Shared Operations section ' + section);
    }
});

void test('shared operations mutations use a single-flight request guard and visible processing state', () => {
    const content = source(componentPath);
    assert.match(content, /useRef/);
    assert.match(content, /if \(!canManage \|\| processingRef\.current\) return/);
    assert.match(content, /processingRef\.current = true/);
    assert.match(content, /onFinish:/);
    assert.match(content, /setProcessing\(false\)/);
    assert.match(content, /در حال ثبت عملیات/);
    assert.match(content, /disabled=\{!canManage \|\| processing\}/);
});

void test('shared operations confirms high-impact inventory, sales and cash mutations', () => {
    const content = source(componentPath);
    assert.ok(content.includes('const confirmAndSend'));
    assert.ok(content.includes('const submitConfirmed'));
    assert.ok(content.includes('window.confirm(message)'));
    assert.ok(content.includes('گردش موجودی ثبت شود'));
    assert.ok(content.includes('انتقال موجودی ثبت شود'));
    assert.ok(content.includes('شیفت صندوق بسته شود'));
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
    const start = content.indexOf('const submitConfirmed');
    const end = content.indexOf('const confirmAndSend', start);
    assert.ok(start >= 0 && end > start, 'Confirmed form helper should exist.');
    const helper = content.slice(start, end);
    assert.ok(helper.includes("send(path, build(), 'post')"), 'Confirmed actions should preserve other form drafts.');
    assert.ok(!helper.includes("send(path, build(), 'post', true)"), 'Confirmed actions must not clear every form.');
});
