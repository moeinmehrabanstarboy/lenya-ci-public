import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8').replace(/\s+/g, ' ');

const reportPages = [
    'resources/js/pages/verticals/store/reports/index.tsx',
    'resources/js/pages/verticals/restaurant/reports/index.tsx',
    'resources/js/pages/verticals/gaming/reports/index.tsx',
    'resources/js/pages/verticals/hospitality/reports/index.tsx',
];

void test('business reports use the shared live operational report page', () => {
    for (const path of reportPages) {
        const source = read(path);
        assert.match(source, /OperationalReportsPage/);
        assert.doesNotMatch(source, /snapshots|نمونه نمایشی|سناریوی\s+نمونه/);
    }
    const shared = read('resources/js/components/verticals/reports/operational-reports-page.tsx');
    assert.match(shared, /router.get\(props.reportUrl/);
    assert.match(shared, /filters/);
    assert.match(shared, /type="date"/);
});

void test('recurring finance rules use server-backed reviewed mutations without automatic posting', () => {
    const source = read('resources/js/pages/verticals/personal-finance/recurring/index.tsx');
    assert.match(source, /automaticPostingEnabled: false/);
    assert.match(source, /const openCreate/);
    assert.match(source, /const openEdit/);
    assert.match(source, /form\.post\('\/personal-finance\/recurring'/);
    assert.match(source, /form\.put\('\/personal-finance\/recurring\//);
    assert.match(source, /router\.patch\('\/personal-finance\/recurring\//);
    assert.match(source, /expected_revision: rule\.revision/);
    assert.match(source, /idempotency_key: crypto\.randomUUID\(\)/);
    assert.match(source, /mode: 'reminder_only'/);
    assert.match(source, /ledgerEntryCreated: false/);
    assert.match(source, /automaticPaymentEnabled: false/);
    assert.doesNotMatch(source, /localStorage|sessionStorage/);
});


void test('shared live report filters use labelled date controls', () => {
    const source = read('resources/js/components/verticals/reports/operational-reports-page.tsx');
    assert.match(source, /<form onSubmit=\{submitFilters\}/);
    assert.match(source, /<Input type="date"/);
    assert.match(source, /از تاریخ/);
    assert.match(source, /تا تاریخ/);
    assert.match(source, /router.get\(props.reportUrl/);
});


void test('supporting vertical list pages provide accessible filters, live result counts and reset actions', () => {
    const paths = [
        'resources/js/pages/verticals/store/customers/index.tsx',
        'resources/js/pages/verticals/store/suppliers/index.tsx',
        'resources/js/pages/verticals/store/variants/index.tsx',
        'resources/js/pages/verticals/gaming/services/index.tsx',
        'resources/js/pages/verticals/hospitality/rates/index.tsx',
    ];

    for (const path of paths) {
        const source = read(path);
        assert.match(source, /<div\b(?=[^>]*role="group")(?=[^>]*aria-label=)[^>]*>/s, 'Missing labelled filter group: ' + path);
        assert.match(source, /<p\b(?=[^>]*aria-live="polite")(?=[^>]*aria-atomic="true")[^>]*>/s, 'Missing result count announcement: ' + path);
        assert.match(source, /پاک‌کردن جست‌وجو و فیلتر|پاک‌کردن جست‌وجو و فیلترها/, 'Missing empty-state reset action: ' + path);
        assert.match(source, /focus-visible:ring-2/, 'Missing visible keyboard focus: ' + path);
        if (source.includes('<table')) {
            assert.match(source, /<th\b[^>]*scope="col"/s, 'Missing column header scope: ' + path);
        }
    }
});

void test('personal finance monthly chart includes year and accessible bar labels', () => {
    const source = read('resources/js/pages/verticals/personal-finance/reports/index.tsx');
    assert.ok(source.includes("year: 'numeric'"), 'Monthly labels must distinguish the same month across years.');
    assert.equal((source.match(/role="img"/g) ?? []).length, 2, 'Income and expense bars must expose image semantics.');
    assert.ok(source.includes('aria-label={'), 'Chart bars need accessible labels.');
    assert.ok(source.includes('monthLabel(row.period)'), 'Accessible chart labels must include the month.');
    assert.ok(source.includes('درآمد ') && source.includes('هزینه '), 'Both series need distinct accessible labels.');
});

void test('Personal Finance shell distinguishes live backend pages from sample prototypes', () => {
    const source = read('resources/js/components/verticals/personal-finance/finance-kit.tsx');
    assert.ok(source.includes("live ? 'اتصال به دفتر مالی' : 'محیط آزمایشی'"), 'Live pages need a truthful connection label.');
    assert.ok(source.includes('اطلاعات این بخش از دفتر مالی فضای شخصی دریافت می‌شود'), 'Live pages need a data-source explanation.');
    assert.match(source, /اعداد و رویدادهای این بخش نمونه‌اند/);
});

void test('inventory transfer UX restricts destinations to a different authorized warehouse in the same branch', () => {
    const source = read('resources/js/components/workspaces/operations/operations-live-page.tsx');
    assert.match(source, /const inventoryWriteWarehouses = warehouses\.filter\(\(warehouse\) => warehouse\.status === 'active' && canManageWarehouse\(warehouse\)\)/);
    assert.match(source, /const transferSourceWarehouse = inventoryWriteWarehouses\.find/);
    assert.match(source, /const transferDestinationOptions = optionRows\(inventoryWriteWarehouses\.filter\(\(warehouse\) =>/);
    assert.match(source, /String\(warehouse\.id\) !== val\('from_warehouse_id'\)/);
    assert.match(source, /String\(warehouse\.branch_id \?\? ''\) === String\(transferSourceWarehouse\?\.branch_id \?\? ''\)/);
    assert.match(source, /if \(v === val\('to_warehouse_id'\)\) set\('to_warehouse_id', ''\)/);
    assert.match(source, /label="به انبار"[\s\S]*?options=\{transferDestinationOptions\}/);
});

void test('quantity and unit-price inputs expose positive and non-negative numeric constraints', () => {
    const source = read('resources/js/components/workspaces/operations/operations-live-page.tsx');
    assert.match(source, /min\?: number; step\?: number \| 'any'/);
    assert.match(source, /<Input type=\{type\} required=\{required\} min=\{min\} step=\{step\}/);
    assert.match(source, /<Field label="تعداد" type="number" min=\{0\.0001\} step="any"/);
    assert.match(source, /<Field label="مقدار" type="number" min=\{0\.0001\} step="any"/);
    assert.match(source, /label=\{usesPriceList \? "قیمت واحد \(قیمت‌نامه\)" : "قیمت واحد \(ورودی\)"\} type="number" min=\{0\} step="any"/);
});

void test('shared operations search inputs have explicit accessible names', () => {
    const source = read('resources/js/components/workspaces/operations/operations-live-page.tsx');
    assert.match(source, /aria-label="جست‌وجوی طرف تجاری"/);
    assert.match(source, /aria-label="جست‌وجوی کالا یا خدمت"/);
});

void test('live operations preserve unrelated drafts after inline mutations', () => {
    const source = read('resources/js/components/workspaces/operations/operations-live-page.tsx');
    assert.match(source, /clearDrafts = false/);
    assert.match(source, /if \(clearDrafts\) \{[\s\S]*?setValues\(\{\}\);[\s\S]*?setLineItems/);
    assert.match(source, /send\(path, build\(\), 'post', true\)/);
    assert.match(source, /processingRef\.current\) return/);
});

void test('live operations announce validation failures as alerts and expose keyboard focus', () => {
    const source = read('resources/js/components/workspaces/operations/operations-live-page.tsx');
    assert.match(source, /setFeedbackType\('alert'\)/);
    assert.match(source, /role=\{\s*Object\.keys\(props\.errors\s*\?\?\s*\{\}\)\.length\s*\?\s*'alert'\s*:\s*feedbackType\s*\}/);
    assert.match(source, /aria-live=\{\s*Object\.keys\(props\.errors\s*\?\?\s*\{\}\)\.length\s*\|\|\s*feedbackType\s*===\s*'alert'\s*\?\s*'assertive'\s*:\s*'polite'\s*\}/);
    assert.match(source, /focus-visible:ring-2 focus-visible:ring-ring/);
});

void test('live operations pagination labels are rendered as text rather than raw HTML', () => {
    const source = read('resources/js/components/workspaces/operations/operations-live-page.tsx');
    assert.match(source, /function safePageLabel\(label: string\): string/);
    assert.match(source, /safePageLabel\(link\.label\)/);
    assert.doesNotMatch(source, /dangerouslySetInnerHTML/);
});

void test('live operations render readable record cards on mobile and tables on desktop', () => {
    const source = read('resources/js/components/workspaces/operations/operations-live-page.tsx');
    assert.match(source, /className="hidden overflow-x-auto rounded-xl border md:block"/);
    assert.match(source, /className="divide-y rounded-xl border md:hidden"/);
    assert.match(source, /<dl className="space-y-3">/);
    assert.match(source, /<dt className="text-xs leading-5 text-muted-foreground">\s*\{col\.label\}\s*<\/dt>/);
    assert.match(source, /<dd className="min-w-0 (?:break-words text-sm|text-sm break-words)">/);
});
