import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const read = (path) =>
    readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8');
const kit = read(
    '../../../resources/js/components/verticals/personal-finance/finance-kit.tsx',
);
const accountsPage = read(
    '../../../resources/js/pages/verticals/personal-finance/accounts/index.tsx',
);
const dashboard = read(
    '../../../resources/js/pages/verticals/personal-finance/index.tsx',
);
const transactionsPage = read(
    '../../../resources/js/pages/verticals/personal-finance/transactions/index.tsx',
);
const finance = read('../../../resources/js/lib/finance.ts');
const locale = read('../../../resources/js/lib/locale.ts');

const keys = [
    'personalFinance.navigation.overview',
    'personalFinance.navigation.accounts',
    'personalFinance.navigation.transactions',
    'personalFinance.navigation.budgets',
    'personalFinance.navigation.goals',
    'personalFinance.navigation.recurring',
    'personalFinance.navigation.calendar',
    'personalFinance.navigation.reports',
    'personalFinance.shell.titleSuffix',
    'personalFinance.shell.brandSubtitle',
    'personalFinance.shell.navigationLabel',
    'personalFinance.shell.connectedTitle',
    'personalFinance.shell.demoTitle',
    'personalFinance.shell.connectedDescription',
    'personalFinance.shell.demoDescription',
    'personalFinance.shell.statusConnected',
    'personalFinance.shell.statusDemo',
    'personalFinance.shell.demoNotice',
    'personalFinance.shell.footerLive',
    'personalFinance.shell.footerDemo',
    'personalFinance.shell.tableEmpty',
    'personalFinance.shell.progressDefault',
    'personalFinance.shell.cashflowIncome',
    'personalFinance.shell.cashflowExpense',
    'personalFinance.shell.cashflowAria',
    'personalFinance.shell.cashflowStart',
    'personalFinance.shell.cashflowMiddle',
    'personalFinance.shell.cashflowEnd',
    'personalFinance.shell.disabledAction',
];

void test('Personal Finance shared shell is localized and supports RTL and LTR', () => {
    assert.match(kit, /localeDirection\(locale\)/);
    assert.match(kit, /dir=\{direction\}/);
    assert.match(kit, /lang=\{locale\}/);
    assert.match(kit, /translate\(locale, item\.labelKey\)/);
    assert.match(kit, /personalFinance\.shell\.demoNotice/);
    assert.match(kit, /personalFinance\.shell\.cashflowAria/);
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`    ${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of keys) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('Personal Finance overview is fully localized and keeps exact financial arithmetic', () => {
    assert.match(dashboard, /normalizeLocale\(usePage/);
    assert.match(dashboard, /formatLocaleDate\(value, locale\)/);
    assert.match(
        dashboard,
        /formatLocaleDateTime\(\s*transaction\.occurredAt,\s*locale,?\s*\)/,
    );
    assert.match(dashboard, /formatCurrencyAmountInLocale/);
    assert.doesNotMatch(dashboard, /[\u0600-\u06FF]/);
    assert.match(finance, /BigInt/);
    assert.match(finance, /formatDecimalAmountInLocale/);
    assert.match(finance, /formatCurrencyAmountInLocale/);
});

void test('Personal Finance accounts page uses localized controls and preserves ledger locks', () => {
    assert.match(accountsPage, /normalizeLocale\(usePage/);
    assert.match(
        accountsPage,
        /personalFinance\.accounts\.status\.confirmDeactivate/,
    );
    assert.match(accountsPage, /personalFinance\.accounts\.form\.lockedHelp/);
    assert.match(accountsPage, /editing\?\.hasTransactions/);
    assert.match(accountsPage, /formatDecimalAmountInLocale/);
    assert.match(accountsPage, /new Intl\.ListFormat\(\s*locale,?\s*\)/);
    assert.doesNotMatch(accountsPage, /[\u0600-\u06FF]/);
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`    ${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of [
            'personalFinance.accounts.title',
            'personalFinance.accounts.subtitle',
            'personalFinance.accounts.action.create',
            'personalFinance.accounts.metric.total',
            'personalFinance.accounts.metric.totalHint',
            'personalFinance.accounts.metric.active',
            'personalFinance.accounts.metric.activeHint',
            'personalFinance.accounts.metric.currencies',
            'personalFinance.accounts.metric.currenciesHint',
            'personalFinance.accounts.status.confirmDeactivate',
            'personalFinance.accounts.status.confirmActivate',
            'personalFinance.accounts.status.pending',
            'personalFinance.accounts.status.deactivated',
            'personalFinance.accounts.status.activated',
            'personalFinance.accounts.status.error',
            'personalFinance.accounts.form.editTitle',
            'personalFinance.accounts.form.createTitle',
            'personalFinance.accounts.form.description',
            'personalFinance.accounts.field.name',
            'personalFinance.accounts.field.type',
            'personalFinance.accounts.field.currency',
            'personalFinance.accounts.field.institution',
            'personalFinance.accounts.field.reference',
            'personalFinance.accounts.field.typeAria',
            'personalFinance.accounts.field.typePlaceholder',
            'personalFinance.accounts.field.typeMenu',
            'personalFinance.accounts.option.bankDescription',
            'personalFinance.accounts.option.cashDescription',
            'personalFinance.accounts.option.walletDescription',
            'personalFinance.accounts.option.otherDescription',
            'personalFinance.accounts.form.saving',
            'personalFinance.accounts.form.save',
            'personalFinance.accounts.form.cancel',
            'personalFinance.accounts.form.lockedHelp',
            'personalFinance.accounts.list.title',
            'personalFinance.accounts.list.description',
            'personalFinance.accounts.search.placeholder',
            'personalFinance.accounts.search.aria',
            'personalFinance.accounts.filter.all',
            'personalFinance.accounts.status.active',
            'personalFinance.accounts.status.inactive',
            'personalFinance.accounts.institution.unknown',
            'personalFinance.accounts.sharedWorkspaces',
            'personalFinance.accounts.action.edit',
            'personalFinance.accounts.action.deactivate',
            'personalFinance.accounts.action.activate',
            'personalFinance.accounts.state.saving',
            'personalFinance.accounts.empty',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('Personal Finance budgets page is localized and retains exact ledger-based calculations', () => {
    const budgetsPage = read(
        '../../../resources/js/pages/verticals/personal-finance/budgets/index.tsx',
    );
    assert.match(budgetsPage, /normalizeLocale\(usePage/);
    assert.match(budgetsPage, /formatLocaleDate\(value, locale\)/);
    assert.match(budgetsPage, /formatCurrencyAmountInLocale/);
    assert.match(budgetsPage, /toUnits\(budget\.actualAmount\)/);
    assert.match(budgetsPage, /percentOfAmount\(actual, target\)/);
    assert.match(budgetsPage, /router\.patch\(/);
    assert.match(
        budgetsPage,
        /personalFinance\.budgets\.status\.confirmArchive/,
    );
    assert.doesNotMatch(budgetsPage, /[\u0600-\u06FF]/);

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`    ${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of [
            'personalFinance.budgets.title',
            'personalFinance.budgets.subtitle',
            'personalFinance.budgets.action.create',
            'personalFinance.budgets.metric.total',
            'personalFinance.budgets.metric.totalHint',
            'personalFinance.budgets.metric.active',
            'personalFinance.budgets.metric.activeHint',
            'personalFinance.budgets.metric.exceeded',
            'personalFinance.budgets.metric.exceededHint',
            'personalFinance.budgets.status.confirmArchive',
            'personalFinance.budgets.status.confirmReactivate',
            'personalFinance.budgets.status.pending',
            'personalFinance.budgets.status.archived',
            'personalFinance.budgets.status.reactivated',
            'personalFinance.budgets.status.error',
            'personalFinance.budgets.form.createTitle',
            'personalFinance.budgets.form.description',
            'personalFinance.budgets.form.noExpenseCategories',
            'personalFinance.budgets.form.noExpenseCategoriesLink',
            'personalFinance.budgets.form.noExpenseCategoriesHint',
            'personalFinance.budgets.field.name',
            'personalFinance.budgets.field.namePlaceholder',
            'personalFinance.budgets.field.target',
            'personalFinance.budgets.field.currency',
            'personalFinance.budgets.field.startDate',
            'personalFinance.budgets.field.endDate',
            'personalFinance.budgets.form.saving',
            'personalFinance.budgets.form.save',
            'personalFinance.budgets.form.cancel',
            'personalFinance.budgets.list.title',
            'personalFinance.budgets.list.description',
            'personalFinance.budgets.status.active',
            'personalFinance.budgets.status.inactive',
            'personalFinance.budgets.period',
            'personalFinance.budgets.usage.active',
            'personalFinance.budgets.usage.archived',
            'personalFinance.budgets.usage.progress',
            'personalFinance.budgets.amount.actual',
            'personalFinance.budgets.amount.target',
            'personalFinance.budgets.amount.exceeded',
            'personalFinance.budgets.amount.remaining',
            'personalFinance.budgets.action.saving',
            'personalFinance.budgets.action.archive',
            'personalFinance.budgets.action.reactivate',
            'personalFinance.budgets.empty.title',
            'personalFinance.budgets.empty.description',
            'personalFinance.budgets.empty.action',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('Personal Finance goals and reports pages are localized in all five locales', () => {
    const goalsPage = read(
        '../../../resources/js/pages/verticals/personal-finance/goals/index.tsx',
    );
    const reportsPage = read(
        '../../../resources/js/pages/verticals/personal-finance/reports/index.tsx',
    );
    assert.doesNotMatch(goalsPage, /[\u0600-\u06FF]/);
    assert.doesNotMatch(reportsPage, /[\u0600-\u06FF]/);
    assert.match(goalsPage, /formatCurrencyAmountInLocale/);
    assert.match(goalsPage, /formatLocaleDate\(value, locale\)/);
    assert.match(reportsPage, /formatCurrencyAmountInLocale/);
    assert.match(reportsPage, /calendar: 'gregory'/);
    assert.match(reportsPage, /locale === 'fa'/);

    const requiredKeys = [
        'personalFinance.goals.title',
        'personalFinance.goals.subtitle',
        'personalFinance.goals.form.title',
        'personalFinance.goals.form.description',
        'personalFinance.goals.card.percentComplete',
        'personalFinance.goals.empty.title',
        'personalFinance.reports.title',
        'personalFinance.reports.subtitle',
        'personalFinance.reports.summary.income',
        'personalFinance.reports.trend.title',
        'personalFinance.reports.chart.incomeAria',
        'personalFinance.reports.categories.title',
        'moneyInput.placeholder',
        'moneyInput.helper',
        'moneyInput.toman.title',
        'moneyInput.error.invalid',
        'moneyInput.error.minimum',
        'moneyInput.error.maximum',
    ];

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of requiredKeys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});

void test('Personal Finance calendar supports localized Gregorian and Solar Hijri presentation', () => {
    const calendar = read(
        '../../../resources/js/pages/verticals/personal-finance/calendar/index.tsx',
    );
    const controller = read(
        '../../../app/Http/Controllers/PersonalFinance/PersonalFinanceCalendarController.php',
    );

    assert.match(calendar, /normalizeLocale\(usePage/);
    assert.match(calendar, /locale === 'fa'/);
    assert.match(
        calendar,
        /calendar: locale === 'fa' \? 'persian' : 'gregory'/,
    );
    assert.match(calendar, /formatLocaleDate\(event\.date, locale\)/);
    assert.match(calendar, /formatCurrencyAmountInLocale/);
    assert.match(controller, /LocaleCalendar \$localeCalendar/);
    assert.match(controller, /monthBoundsForKey\(/);
    assert.match(controller, /personalFinance\.calendar\.event\.goalDeadline/);
    assert.doesNotMatch(calendar, /[\u0600-\u06FF]/);

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf(`    ${language}: {`);
        const end = locale.indexOf('\n    },', start);
        const dictionary = locale.slice(start, end);
        for (const key of [
            'personalFinance.calendar.title',
            'personalFinance.calendar.month.description',
            'personalFinance.calendar.previousMonth',
            'personalFinance.calendar.eventsFor',
            'personalFinance.calendar.eventType.transaction',
            'personalFinance.calendar.empty.title',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

function buttonOpeningTag(source, markerIndex) {
    const start = source.lastIndexOf('<Button', markerIndex);
    assert.ok(start >= 0, 'small action must belong to a Button');

    let braces = 0;
    let quote = null;
    let escaped = false;
    for (let index = start; index < source.length; index += 1) {
        const character = source[index];
        if (quote !== null) {
            if (escaped) {
                escaped = false;
                continue;
            }
            if (character === '\\') {
                escaped = true;
                continue;
            }
            if (character === quote) {
                quote = null;
            }
            continue;
        }
        if (character === '"' || character === "'" || character === '\`') {
            quote = character;
            continue;
        }
        if (character === '{') {
            braces += 1;
            continue;
        }
        if (character === '}') {
            braces -= 1;
            continue;
        }
        if (character === '>' && braces === 0) {
            return source.slice(start, index + 1);
        }
    }

    assert.fail('Button opening tag must terminate');
}
function assertSmallButtonsHave44pxTargets(source, expectedCount, label) {
    const markers = [...source.matchAll(/size="sm"/g)];
    assert.equal(markers.length, expectedCount, label + ' small action count');
    for (const marker of markers) {
        const openingTag = buttonOpeningTag(source, marker.index ?? 0);
        assert.match(openingTag, /className="[^"]*\bmin-h-11\b[^"]*"/);
    }
}

void test('Personal Finance transaction actions meet the 44px touch target', () => {
    assertSmallButtonsHave44pxTargets(
        transactionsPage,
        6,
        'Personal Finance transactions',
    );
});

function buttonOpeningTag(source, markerIndex) {
    const start = source.lastIndexOf('<Button', markerIndex);
    assert.ok(start >= 0, 'small action must belong to a Button');

    let braces = 0;
    let quote = null;
    let escaped = false;
    for (let index = start; index < source.length; index += 1) {
        const character = source[index];
        if (quote !== null) {
            if (escaped) {
                escaped = false;
                continue;
            }
            if (character === '\\') {
                escaped = true;
                continue;
            }
            if (character === quote) {
                quote = null;
            }
            continue;
        }
        if (character === '"' || character === "'" || character === '\`') {
            quote = character;
            continue;
        }
        if (character === '{') {
            braces += 1;
            continue;
        }
        if (character === '}') {
            braces -= 1;
            continue;
        }
        if (character === '>' && braces === 0) {
            return source.slice(start, index + 1);
        }
    }

    assert.fail('Button opening tag must terminate');
}
function assertSmallButtonsHave44pxTargets(source, expectedCount, label) {
    const markers = [...source.matchAll(/size="sm"/g)];
    assert.equal(markers.length, expectedCount, label + ' small action count');
    for (const marker of markers) {
        const openingTag = buttonOpeningTag(source, marker.index ?? 0);
        assert.match(openingTag, /className="[^"]*\bmin-h-11\b[^"]*"/);
    }
}

void test('personal finance account actions meet 44px touch targets', () => {
    assertSmallButtonsHave44pxTargets(
        accountsPage,
        3,
        'personal finance accounts',
    );
});
