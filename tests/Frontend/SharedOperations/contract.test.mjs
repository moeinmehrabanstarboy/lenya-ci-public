import test from 'node:test';
import '../BusinessVerticals/vertical-contract.test.mjs';
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const pages = [
    'resources/js/pages/workspaces/operations/index.tsx',
    'resources/js/pages/workspaces/operations/parties/index.tsx',
    'resources/js/pages/workspaces/operations/catalog/index.tsx',
    'resources/js/pages/workspaces/operations/inventory/index.tsx',
    'resources/js/pages/workspaces/operations/purchasing/index.tsx',
    'resources/js/pages/workspaces/operations/sales/index.tsx',
    'resources/js/pages/workspaces/operations/pos/index.tsx',
    'resources/js/pages/workspaces/operations/cash-register/index.tsx',
];
const kitPath = 'resources/js/components/workspaces/operations/operations-kit.tsx';
const sourcePaths = [...pages, kitPath];
const source = (path) => readFileSync(resolve(root, path), 'utf8');

void test('all eight shared operations prototype pages exist', () => {
    for (const path of pages) {
        assert.ok(existsSync(resolve(root, path)), `Missing page: ${path}`);
        const content = source(path);
        assert.match(content, /<Head\b/, `Missing page title in ${path}`);
        assert.match(content, /OperationsShell/, `Missing operations shell in ${path}`);
    }
});

void test('the dedicated operations kit exports every required building block', () => {
    assert.ok(existsSync(resolve(root, kitPath)));
    const content = source(kitPath);
    for (const component of [
        'OperationsShell', 'StatusBadge', 'MetricCard', 'FilterBar', 'DataTable',
        'EmptyState', 'ConfirmDialog', 'DetailPanel', 'FormSection', 'Timeline', 'SummaryPanel',
    ]) {
        assert.match(content, new RegExp(`export function ${component}\\b`), `Missing ${component}`);
    }
    assert.match(content, /نمونه نمایشی/);
    assert.match(content, /بدون اتصال عملیاتی/);
});

void test('prototype sources do not perform network or browser persistence operations', () => {
    const forbidden = [
        /\bfetch\s*\(/i,
        /\baxios\b/i,
        /\blocalStorage\b/i,
        /\bsessionStorage\b/i,
        /\bindexedDB\b/i,
        /\bXMLHttpRequest\b/i,
        /\bsendBeacon\b/i,
    ];
    for (const path of sourcePaths) {
        const content = source(path);
        for (const pattern of forbidden) {
            assert.doesNotMatch(content, pattern, `Forbidden operation in ${path}: ${pattern}`);
        }
    }
});

void test('interactive pages expose local state and user controls', () => {
    for (const path of pages.slice(1)) {
        const content = source(path);
        assert.match(content, /useState/);
        assert.match(content, /onChange|onClick|onSelect/);
    }
    assert.match(source(pages[6]), /مرحله پرداخت نمایشی/);
    assert.match(source(pages[6]), /هیچ درگاه/);
    assert.match(source(pages[7]), /وجه مورد انتظار/);
    assert.match(source(pages[7]), /کسری|اضافه/);
});

void test('docs explicitly describe prototype limitations and acceptance coverage', () => {
    const docPaths = [
        'docs/product/operations/shared-operations-ux.md',
        'docs/product/operations/parties-catalog.md',
        'docs/product/operations/inventory-purchasing.md',
        'docs/product/operations/sales-pos-cash-register.md',
        'docs/product/operations/qa-handoff.md',
    ];
    for (const path of docPaths) {
        assert.ok(existsSync(resolve(root, path)), `Missing document: ${path}`);
        const content = source(path);
        assert.match(content, /Prototype|نمونه|نمایشی/);
    }
    const main = source(docPaths[0]);
    assert.match(main, /معیارهای پذیرش/);
    assert.match(main, /حالت خالی و خطا|حالت خالی|خطا/);
});

void test('inventory movements require validation and an explicit local confirmation step', () => {
    const content = source('resources/js/pages/workspaces/operations/inventory/index.tsx');
    assert.match(content, /function addMovement/);
    assert.match(content, /function confirmMovement/);
    assert.match(content, /function cancelPendingMovement/);
    assert.match(content, /sourceWarehouse/);
    assert.match(content, /destinationWarehouse/);
    assert.match(content, /sourceWarehouse === destinationWarehouse/);
    assert.match(content, /adjustmentDirection/);
    assert.match(content, /پیش‌نویس گردش آماده بازبینی است/);
    assert.match(content, /موجودی واقعی تغییر نکرد/);
    assert.match(content, /تأیید و افزودن گردش نمونه/);
    assert.match(content, /aria-live|role="status"/);
});

void test('party creation and status changes use an explicit local review step', () => {
    const content = source('resources/js/pages/workspaces/operations/parties/index.tsx');
    assert.match(content, /function saveParty/);
    assert.match(content, /function confirmNewParty/);
    assert.match(content, /function requestStatusChange/);
    assert.match(content, /function confirmStatusChange/);
    assert.match(content, /pendingParty/);
    assert.match(content, /pendingStatus/);
    assert.match(content, /بازبینی طرف حساب/);
    assert.match(content, /تأیید و افزودن محلی/);
    assert.match(content, /تأیید تغییر وضعیت/);
});

void test('catalog creation and status changes use an explicit local review step', () => {
    const content = source('resources/js/pages/workspaces/operations/catalog/index.tsx');
    assert.match(content, /function saveProduct/);
    assert.match(content, /function confirmNewProduct/);
    assert.match(content, /function requestStatusChange/);
    assert.match(content, /function confirmStatusChange/);
    assert.match(content, /pendingProduct/);
    assert.match(content, /pendingStatus/);
    assert.match(content, /بازبینی قلم/);
    assert.match(content, /تأیید و افزودن محلی/);
    assert.match(content, /تأیید تغییر وضعیت/);
    assert.match(content, /واحد نامشخص/);
});

void test('purchasing receipt and supplier return require review and confirmation', () => {
    const content = source('resources/js/pages/workspaces/operations/purchasing/index.tsx');
    assert.match(content, /pendingAction/);
    assert.match(content, /confirmPendingAction/);
    assert.match(content, /receive-full/);
    assert.match(content, /receive-partial/);
    assert.match(content, /مرجوعی نمونه/);
    assert.match(content, /دلیل مرجوعی نمونه/);
    assert.match(content, /ConfirmDialog/);
    assert.doesNotMatch(content, /updateOrder\\(selected, 'لغوشده', 'returnReason'/);
    assert.match(content, /موجودی واقعی تغییر نکرد/);
});

void test('sales delivery and returns require a valid local transition and confirmation', () => {
    const content = source('resources/js/pages/workspaces/operations/sales/index.tsx');
    assert.match(content, /pendingAction/);
    assert.match(content, /confirmPendingAction/);
    assert.match(content, /selected\\.status !== 'ثبت‌شده'/);
    assert.match(content, /selected\\.status !== 'تکمیل‌شده'/);
    assert.match(content, /علت مرجوعی را بنویسید|دلیل معتبر لازم است/);
    assert.match(content, /ConfirmDialog/);
    assert.match(content, /هیچ برگشت وجه یا موجودی واقعی انجام نشد/);
});

void test('POS supports split payment allocation without performing a transaction', () => {
    const content = source('resources/js/pages/workspaces/operations/pos/index.tsx');
    assert.match(content, /type PaymentPart/);
    assert.match(content, /type PaymentMethod/);
    assert.match(content, /function addPaymentPart/);
    assert.match(content, /paymentParts/);
    assert.match(content, /allocated/);
    assert.match(content, /remaining/);
    assert.match(content, /paymentBalanced/);
    assert.match(content, /نقدی نمونه/);
    assert.match(content, /کارت‌خوان نمایشی/);
    assert.match(content, /انتقال نمایشی/);
    assert.match(content, /هیچ درگاه، کارت‌خوان، بانک یا وجهی فراخوانی نمی‌شود/);
    assert.match(content, /هیچ فروش، تراکنش یا پرداختی ثبت نشد/);
});

void test('cash register opening, movements and closing require explicit confirmation', () => {
    const content = source('resources/js/pages/workspaces/operations/cash-register/index.tsx');
    assert.match(content, /type PendingCashAction/);
    assert.match(content, /setPendingAction\\(\\{ type: 'open'/);
    assert.match(content, /setPendingAction\\(\\{ type: 'movement'/);
    assert.match(content, /setPendingAction\\(\\{ type: 'close'/);
    assert.match(content, /function confirmPendingAction/);
    assert.match(content, /current\\.status !== 'باز'/);
    assert.match(content, /expectedNow/);
    assert.match(content, /ConfirmDialog/);
    assert.match(content, /هیچ صندوق واقعی تغییری نکرد/);
});
