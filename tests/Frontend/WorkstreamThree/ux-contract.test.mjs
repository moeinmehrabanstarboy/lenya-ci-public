import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');

const reportPages = [
    'resources/js/pages/verticals/store/reports/index.tsx',
    'resources/js/pages/verticals/restaurant/reports/index.tsx',
    'resources/js/pages/verticals/gaming/reports/index.tsx',
    'resources/js/pages/verticals/hospitality/reports/index.tsx',
];

void test('business report period selectors drive their own sample datasets', () => {
    for (const path of reportPages) {
        const source = read(path);
        assert.match(source, /const snapshots: Record<Period, Snapshot>/, 'Missing typed snapshots: ' + path);
        assert.match(source, /const report = snapshots\[period\]/, 'Selected period must drive report data: ' + path);
        assert.match(source, /aria-pressed/, 'Period selector must expose its pressed state: ' + path);
        assert.match(source, /aria-live="polite"/, 'Changed report values should be announced: ' + path);
        assert.match(source, /نمونه نمایشی/, 'Missing sample disclosure: ' + path);
        assert.match(source, /سناریوی\s+نمونه/, 'Period selection must remain sample-only: ' + path);
        assert.doesNotMatch(source, /\b(fetch|axios)\s*\(|localStorage|sessionStorage/, 'Report prototype must not imply live data: ' + path);
    }
});

void test('recurring finance rules use reviewed local state only', () => {
    const source = read('resources/js/pages/verticals/personal-finance/recurring/index.tsx');
    assert.match(source, /const prepareCreate/);
    assert.match(source, /const confirmCreate/);
    assert.match(source, /const confirmAction/);
    assert.match(source, /pendingAction/);
    assert.match(source, /statusFilter/);
    assert.match(source, /const resetDemo/);
    assert.match(source, /aria-live="polite"/);
    assert.match(source, /هیچ زمان‌بند/);
    assert.match(source, /هیچ پرداختی را اجرا نمی‌کند/);
    assert.doesNotMatch(source, /\b(fetch|axios|localStorage|sessionStorage)\s*\(/);
});


void test('business report period selectors are labelled control groups', () => {
    for (const path of reportPages) {
        const source = read(path);
        assert.match(source, /<div\b(?=[^>]*role="group")(?=[^>]*aria-label="انتخاب بازه گزارش")[^>]*>/s);
    }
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
    assert.match(source, /month:\s*'short',\s*year:\s*'numeric'/, 'Monthly labels must distinguish the same month across years.');
    const bars = source.match(/<div\\b[^>]*role="img"[^>]*\\/>/gs) ?? [];
    assert.ok(bars.some((bar) => bar.includes('درآمد') && bar.includes('monthLabel(row.period)') && bar.includes('incomeTotal')), 'Income bars need an accessible month and value label.');
    assert.ok(bars.some((bar) => bar.includes('هزینه') && bar.includes('monthLabel(row.period)') && bar.includes('expenseTotal')), 'Expense bars need an accessible month and value label.');
});

void test('Personal Finance shell distinguishes live backend pages from sample prototypes', () => {
    const source = read('resources/js/components/verticals/personal-finance/finance-kit.tsx');
    assert.match(source, /{live \\? 'اتصال به دفتر مالی' : 'محیط آزمایشی'}/);
    assert.match(source, /{live[\\s\\S]*?اطلاعات این بخش از دفتر مالی فضای شخصی دریافت می‌شود/);
    assert.match(source, /اعداد و رویدادهای این بخش نمونه‌اند/);
});
