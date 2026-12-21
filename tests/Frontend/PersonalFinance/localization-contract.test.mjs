import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const read = (path) => readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8');
const kit = read('../../../resources/js/components/verticals/personal-finance/finance-kit.tsx');
const dashboard = read('../../../resources/js/pages/verticals/personal-finance/index.tsx');
const finance = read('../../../resources/js/lib/finance.ts');
const locale = read('../../../resources/js/lib/locale.ts');

const keys = ["personalFinance.navigation.overview","personalFinance.navigation.accounts","personalFinance.navigation.transactions","personalFinance.navigation.budgets","personalFinance.navigation.goals","personalFinance.navigation.recurring","personalFinance.navigation.calendar","personalFinance.navigation.reports","personalFinance.shell.titleSuffix","personalFinance.shell.brandSubtitle","personalFinance.shell.navigationLabel","personalFinance.shell.connectedTitle","personalFinance.shell.demoTitle","personalFinance.shell.connectedDescription","personalFinance.shell.demoDescription","personalFinance.shell.statusConnected","personalFinance.shell.statusDemo","personalFinance.shell.demoNotice","personalFinance.shell.footerLive","personalFinance.shell.footerDemo","personalFinance.shell.tableEmpty","personalFinance.shell.progressDefault","personalFinance.shell.cashflowIncome","personalFinance.shell.cashflowExpense","personalFinance.shell.cashflowAria","personalFinance.shell.cashflowStart","personalFinance.shell.cashflowMiddle","personalFinance.shell.cashflowEnd","personalFinance.shell.disabledAction"];

void test('Personal Finance shared shell is localized and supports RTL and LTR', () => {
    assert.match(kit, /localeDirection\(locale\)/);
    assert.match(kit, /dir=\{direction\}/);
    assert.match(kit, /lang=\{locale\}/);
    assert.match(kit, /translate\(locale, item\.labelKey\)/);
    assert.match(kit, /personalFinance\.shell\.demoNotice/);
    assert.match(kit, /personalFinance\.shell\.cashflowAria/);
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf(`    ${language}: {`);
        const nextLocale = ['fa', 'en', 'zh', 'fr', 'ru']
            .map((candidate) => locale.indexOf(`    ${candidate}: {`, start + 1))
            .filter((index) => index > start)
            .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of keys) {
            assert.ok(dictionary.includes(`'${key}':`), `${language} is missing ${key}`);
        }
    }
});

void test('Personal Finance overview is fully localized and keeps exact financial arithmetic', () => {
    assert.match(dashboard, /normalizeLocale\(usePage/);
    assert.match(dashboard, /formatLocaleDate\(value, locale\)/);
    assert.match(dashboard, /formatLocaleDateTime\(transaction\.occurredAt, locale\)/);
    assert.match(dashboard, /formatCurrencyAmountInLocale/);
    assert.doesNotMatch(dashboard, /[\u0600-\u06FF]/);
    assert.match(finance, /BigInt/);
    assert.match(finance, /formatDecimalAmountInLocale/);
    assert.match(finance, /formatCurrencyAmountInLocale/);
});
