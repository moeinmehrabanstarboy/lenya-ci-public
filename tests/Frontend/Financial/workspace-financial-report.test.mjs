import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const report = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/financial-reports/index.tsx',
    ),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const datePicker = readFileSync(
    fromRoot('../../../resources/js/components/ui/persian-date-picker.tsx'),
    'utf8',
);

void test('workspace financial reports use account locale, localized currency and accessible table scrolling', () => {
    assert.ok(report.includes('normalizeLocale(usePage'));
    assert.ok(report.includes('localeDirection(locale)'));
    assert.ok(report.includes('formatCurrencyAmountInLocale'));
    assert.ok(report.includes('dir={direction}'));
    assert.ok(
        report.includes(
            "form.get('/workspaces/' + workspace.id + '/financial-reports'",
        ),
    );
    assert.ok(report.includes('/financial-reports/export?'));
    assert.ok(
        report.includes(
            'aria-labelledby="financial-report-categories-heading"',
        ),
    );
    assert.ok(report.includes('max-h-[34rem] overflow-auto'));
    assert.ok(report.includes('w-full min-w-[520px] text-center text-sm'));
    assert.ok(!report.includes('w-full min-w-[520px] text-start text-sm'));
    assert.ok(report.includes('sticky top-0 z-10 bg-muted/50'));
    assert.ok(report.includes('md:hidden'));
    assert.ok(!/[\u0600-\u06FF]/.test(report));

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        assert.notEqual(start, -1, language + ' locale must exist');
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of [
            'workspace.financialReport.page.title',
            'workspace.financialReport.backToLedger',
            'workspace.financialReport.heading',
            'workspace.financialReport.description',
            'workspace.financialReport.manageBudgets',
            'workspace.financialReport.manageFixedAssets',
            'workspace.financialReport.filters.title',
            'workspace.financialReport.filters.description',
            'workspace.financialReport.filters.apply',
            'workspace.financialReport.filters.applying',
            'workspace.financialReport.filters.clear',
            'workspace.financialReport.date.from',
            'workspace.financialReport.date.to',
            'workspace.financialReport.branch.label',
            'workspace.financialReport.branch.all',
            'workspace.financialReport.exportCsv',
            'workspace.financialReport.summary.title',
            'workspace.financialReport.summary.incomeNet',
            'workspace.financialReport.summary.expenseNet',
            'workspace.financialReport.summary.net',
            'workspace.financialReport.summary.empty.title',
            'workspace.financialReport.summary.empty.description',
            'workspace.financialReport.categories.title',
            'workspace.financialReport.categories.empty',
            'workspace.financialReport.item.type',
            'workspace.financialReport.item.income',
            'workspace.financialReport.item.expense',
            'workspace.financialReport.item.currency',
            'workspace.financialReport.item.netAmount',
            'workspace.financialReport.table.category',
            'workspace.financialReport.note',
        ]) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});

void test('the shared date field keeps the Solar Hijri picker in Persian and native ISO controls elsewhere', () => {
    assert.ok(datePicker.includes("if (locale !== 'fa')"));
    assert.ok(datePicker.includes('lang={locale}'));
    assert.ok(datePicker.includes('dir="ltr"'));
    assert.ok(datePicker.includes('type={type}'));
    assert.ok(datePicker.includes("type === 'date'"));
});
