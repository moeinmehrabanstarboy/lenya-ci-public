import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) =>
    readFileSync(resolve(root, path), 'utf8').replace(/\s+/g, ' ');
const pages = [
    'index.tsx',
    'goals/index.tsx',
    'recurring/index.tsx',
    'calendar/index.tsx',
    'reports/index.tsx',
].map((path) =>
    resolve(root, 'resources/js/pages/verticals/personal-finance', path),
);

void test('secondary Personal Finance pages exist and use the shared shell', () => {
    for (const path of pages) {
        assert.ok(existsSync(path), `Missing page: ${path}`);
        const source = readFileSync(path, 'utf8');
        assert.match(source, /FinanceShell/, `Missing FinanceShell: ${path}`);
        assert.match(
            source,
            /personal-finance/,
            `Missing vertical reference: ${path}`,
        );
    }
});

void test('Personal Finance pages avoid raw HTTP and browser persistence APIs outside the preview endpoint', () => {
    for (const path of pages.filter(
        (path) =>
            path !==
            resolve(
                root,
                'resources/js/pages/verticals/personal-finance/recurring/index.tsx',
            ),
    )) {
        const source = readFileSync(path, 'utf8');
        assert.doesNotMatch(
            source,
            /\b(fetch|axios|localStorage|sessionStorage)\s*\(/,
            `Unexpected persistence/network call: ${path}`,
        );
        assert.doesNotMatch(
            source,
            /@\/services\/|@\/api\//,
            `Unexpected API dependency: ${path}`,
        );
    }
});

void test('shared Finance kit separates prototype messaging from route navigation', () => {
    const kitPath = resolve(
        root,
        'resources/js/components/verticals/personal-finance/finance-kit.tsx',
    );
    const source = readFileSync(kitPath, 'utf8');
    assert.match(source, /personalFinance\.shell\.statusDemo/);
    assert.match(source, /personalFinance\.shell\.demoNotice/);
    assert.equal((source.match(/href: '\/personal-finance/g) ?? []).length, 8);
});

void test('Personal Finance accounts page uses real Inertia account routes', () => {
    const path = resolve(
        root,
        'resources/js/pages/verticals/personal-finance/accounts/index.tsx',
    );
    const source = readFileSync(path, 'utf8');
    assert.ok(source.includes('/personal-finance/accounts'));
    assert.ok(source.includes('/status'));
    assert.ok(source.includes('form.post('));
    assert.ok(source.includes('form.patch('));
    // Check endpoint method and path separately; source whitespace is normalized.
    assert.ok(source.includes('router.patch('));
    assert.doesNotMatch(source, /sampleAccounts|نمونه نمایشی/);
});

void test('Personal Finance transactions page uses the live ledger routes and no sample records', () => {
    const path = resolve(
        root,
        'resources/js/pages/verticals/personal-finance/transactions/index.tsx',
    );
    const source = readFileSync(path, 'utf8');
    assert.ok(source.includes("'/personal-finance/transactions'"));
    assert.ok(source.includes("'/personal-finance/categories'"));
    assert.ok(
        source.includes(
            "'/personal-finance/transactions/' + entryId + '/reverse'",
        ),
    );
    assert.match(source, /live/);
    assert.doesNotMatch(
        source,
        /sampleTransactions|DisabledAction|نمونه نمایشی/,
    );
});

void test('Personal Finance budgets page is connected to real budget and ledger endpoints', () => {
    const path = resolve(
        root,
        'resources/js/pages/verticals/personal-finance/budgets/index.tsx',
    );
    const source = readFileSync(path, 'utf8');
    assert.ok(source.includes('/personal-finance/budgets'));
    assert.ok(
        source.includes("'/personal-finance/budgets/' + budget.id + '/status'"),
    );
    assert.match(source, /form\.post\(/);
    assert.match(source, /router\.patch\(/);
    assert.match(source, /actualAmount/);
    assert.match(source, /targetAmount/);
    assert.match(source, /toUnits/);
    assert.match(source, /live/);
    assert.doesNotMatch(source, /const budgets = \[/);
});

void test('Personal Finance saving goals are connected to real account balances', () => {
    const path = resolve(
        root,
        'resources/js/pages/verticals/personal-finance/goals/index.tsx',
    );
    const source = readFileSync(path, 'utf8');
    assert.ok(source.includes('/personal-finance/goals'));
    assert.ok(
        source.includes("'/personal-finance/goals/' + goal.id + '/status'"),
    );
    assert.match(source, /form\.post\(/);
    assert.match(source, /router\.patch\(/);
    assert.match(source, /savedAmount/);
    assert.match(source, /targetAmount/);
    assert.match(source, /decimalFromUnits/);
    assert.match(source, /live/);
    assert.doesNotMatch(source, /const goals = \[/);
});

void test('Personal Finance navigation uses Inertia links for client-side transitions', () => {
    const source = read(
        'resources/js/components/verticals/personal-finance/finance-kit.tsx',
    );
    assert.match(
        source,
        /import \{ Head, Link, usePage \} from '@inertiajs\/react'/,
    );
    const navigationLink = source.match(/<Link\b[^>]*>/s)?.[0] ?? '';
    assert.match(navigationLink, /key\s*=\s*\{item\.href\}/);
    assert.match(navigationLink, /href\s*=\s*\{item\.href\}/);
    assert.doesNotMatch(source, /<a key=\{item\.href\} href=\{item\.href\}/);
});

void test('shared Finance components expose accessible table headers and progress names', () => {
    const source = read(
        'resources/js/components/verticals/personal-finance/finance-kit.tsx',
    );
    assert.match(source, /<th\b[^>]*scope="col"/s);
    assert.match(
        source,
        /role="progressbar"[\s\S]{0,160}aria-label=\{accessibleLabel\}/,
    );
    assert.match(source, /personalFinance\.shell\.progressDefault/);
});

void test('Personal Finance calendar is marked live and opens on its first event day', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/calendar/index.tsx',
    );
    assert.ok(source.includes('active="/personal-finance/calendar"'));
    assert.ok(source.includes('className="personal-finance-calendar-glass"'));
    assert.ok(source.includes('personal-finance-calendar-grid'));
    assert.ok(source.includes('personal-finance-calendar-day'));
    const financeKit = read(
        'resources/js/components/verticals/personal-finance/finance-kit.tsx',
    );
    assert.ok(financeKit.includes('className?: string;'));
    assert.ok(
        financeKit.includes("className ? `min-w-0 ${className}` : 'min-w-0'"),
    );
    assert.match(source, /live/);
    assert.match(
        source,
        /router\s*\.\s*get\(\s*['"]\/personal-finance\/calendar['"]/,
    );
    assert.match(
        source,
        /function initialSelectedDate\(\s*month: string,\s*events: CalendarEvent\[\],\s*locale: Locale,\s*\)/,
    );
    assert.match(
        source,
        /useState\(\s*\(\)\s*=>\s*initialSelectedDate\(month,\s*events,\s*locale\)\s*,?\s*\)/,
    );
    assert.match(
        source,
        /setSelectedDate\(\s*initialSelectedDate\(month,\s*events,\s*locale\)\s*\)/,
    );
    assert.match(
        source,
        /<div\b(?=[^>]*aria-live="polite")(?=[^>]*aria-atomic="true")[^>]*>/s,
    );
    assert.doesNotMatch(source, /نمونه نمایشی/);
});

void test('Personal Finance progress indicators have context-specific accessible names', () => {
    assert.match(
        read('resources/js/pages/verticals/personal-finance/budgets/index.tsx'),
        /label=\{\s*t\(\s*'personalFinance\.budgets\.usage\.progress',\s*\{\s*name:\s*budget\.name,?\s*\},?\s*\)\s*\}/,
    );
    assert.match(
        read('resources/js/pages/verticals/personal-finance/goals/index.tsx'),
        /label=\{\s*translate\(\s*locale,\s*'personalFinance\.goals\.progress',\s*\{\s*name:\s*goal\.name,?\s*\},?\s*\)\s*\}/,
    );
    assert.match(
        read('resources/js/pages/verticals/personal-finance/reports/index.tsx'),
        /label=\{translate\(\s*locale,\s*'personalFinance\.reports\.expenseShare',[\s\S]*?name:\s*item\.name,[\s\S]*?currency:\s*item\.currency,[\s\S]*?\)\}/,
    );
});

void test('Personal Finance empty-state cross-links use Inertia navigation', () => {
    const budgets = read(
        'resources/js/pages/verticals/personal-finance/budgets/index.tsx',
    );
    const goals = read(
        'resources/js/pages/verticals/personal-finance/goals/index.tsx',
    );
    assert.match(budgets, /import\s+\{\s*Link,\s*router,\s*useForm,/);
    assert.match(budgets, /<Link[^>]*href="\/personal-finance\/transactions"/);
    assert.doesNotMatch(
        budgets,
        /<a[^>]*href="\/personal-finance\/transactions"/,
    );
    assert.match(
        goals,
        /import\s*\{\s*Link,\s*router,\s*useForm,\s*usePage,?\s*\}\s*from '@inertiajs\/react'/,
    );
    assert.match(goals, /<Link[^>]*href="\/personal-finance\/accounts"/);
    assert.doesNotMatch(goals, /<a[^>]*href="\/personal-finance\/accounts"/);
});

void test('Personal Finance recurring rules use persisted API and manual reminder reviews', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/recurring/index.tsx',
    );
    assert.match(source, /useForm/);
    assert.match(source, /form\.post\('\/personal-finance\/recurring'/);
    assert.match(
        source,
        /form\.put\('\/personal-finance\/recurring\/' \+ editing\.id/,
    );
    assert.match(
        source,
        /fetch\(\s*'\/personal-finance\/recurring\/' \+ rule\.id \+ '\/preview'/,
    );
    assert.ok(source.includes('router.patch('));
    assert.ok(
        source.includes("'/personal-finance/recurring/' + rule.id + '/status'"),
    );
    assert.ok(source.includes('router.post('));
    assert.ok(
        source.includes(
            "'/personal-finance/recurring/' + rule.id + '/occurrences'",
        ),
    );
    assert.match(source, /expected_revision/);
    assert.match(source, /idempotency_key/);
    assert.match(source, /nextDuePreview/);
    assert.match(source, /props\.occurrences/);
    assert.match(source, /active="\/personal-finance\/recurring"/);
    assert.match(source, /live/);
    assert.match(
        source,
        /هیچ پرداخت، انتقال، ثبت دفترکل یا اجرای خودکاری انجام نمی‌شود/,
    );
    assert.doesNotMatch(
        source,
        /initialRules|resetDemo|confirmCreate|RR-001|localStorage|sessionStorage/,
    );
});

void test('Personal Finance transaction validation summaries are announced accessibly', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/transactions/index.tsx',
    );
    assert.match(
        source,
        /Object\.values\(categoryForm\.errors\)[\s\S]{0,240}role="alert"/,
    );
    assert.match(source, /const transactionErrorMessages = \[/);
    assert.match(
        source,
        /Object\.values\(transactionValidation\.errors\)[\s\S]{0,180}Object\.values\(form\.errors\)/,
    );
    assert.match(
        source,
        /transactionErrorMessages\.length > 0[\s\S]{0,180}role="alert"/,
    );
    assert.match(
        source,
        /Object\.values\(reverseForm\.errors\)[\s\S]{0,320}role="alert"/,
    );
});

void test('Personal Finance live form errors are announced accessibly', () => {
    const accounts = read(
        'resources/js/pages/verticals/personal-finance/accounts/index.tsx',
    );
    const budgets = read(
        'resources/js/pages/verticals/personal-finance/budgets/index.tsx',
    );
    const goals = read(
        'resources/js/pages/verticals/personal-finance/goals/index.tsx',
    );
    for (const [page, source] of [
        ['accounts', accounts],
        ['budgets', budgets],
        ['goals', goals],
    ]) {
        assert.match(
            source,
            /Object\.values\(form\.errors\)[\s\S]{0,200}role="alert"/,
            'Missing accessible form errors in ' + page,
        );
    }
});

void test('Personal Finance dropdowns share one accessible and consistently styled menu system', () => {
    const paths = [
        'resources/js/pages/verticals/personal-finance/transactions/index.tsx',
        'resources/js/pages/verticals/personal-finance/accounts/index.tsx',
        'resources/js/pages/verticals/personal-finance/goals/index.tsx',
        'resources/js/pages/verticals/personal-finance/recurring/index.tsx',
    ];
    const financeSelect = read(
        'resources/js/components/verticals/personal-finance/finance-select.tsx',
    );
    for (const path of paths) {
        const source = read(path);
        assert.match(source, /<FinanceSelect/);
        assert.doesNotMatch(source, /<select\b/);
    }
    assert.match(financeSelect, /SelectContent/);
    assert.match(financeSelect, /<SelectGroup>[\s\S]*?<SelectLabel/);
    assert.match(financeSelect, /h-\[84px\]/);
    assert.match(financeSelect, /aria-describedby=\{ariaDescribedBy\}/);
    assert.match(financeSelect, /option\.description/);
    assert.match(financeSelect, /option\.metadata/);
    assert.match(financeSelect, /sideOffset=\{8\}/);
    const transactionSource = read(paths[0]);
    assert.match(transactionSource, /\bt\('category\.typeMenu'\)/);
    assert.match(transactionSource, /\bt\('category\.iconSelect'\)/);
    assert.match(transactionSource, /\bt\('category\.colorSelect'\)/);
    assert.match(transactionSource, /\bt\('actions\.addCategory'\)/);
    assert.match(transactionSource, /FinancialCategoryPicker/);
    assert.match(transactionSource, /toast\.success/);
    assert.match(transactionSource, /only: \['categories'\]/);

    const categoryPicker = read(
        'resources/js/components/verticals/personal-finance/financial-category-picker.tsx',
    );
    assert.match(categoryPicker, /createUrl\?: string/);
    assert.match(categoryPicker, /canCreate\?: boolean/);
    assert.match(categoryPicker, /router\.post\(\s*createUrl/);
    assert.match(categoryPicker, /financialCategoryIconChoices\.map/);
    assert.match(categoryPicker, /financialCategoryColors\.map/);
    assert.match(categoryPicker, /aria-expanded=\{showCreate\}/);
    assert.match(categoryPicker, /categories\.filter/);
    assert.match(transactionSource, /financialCategoryIconChoices/);
    assert.match(transactionSource, /financialCategoryColors/);
    assert.match(
        transactionSource,
        /categoryForm\.post\('\/personal-finance\/categories'/,
    );
    assert.match(
        transactionSource,
        /form\.setData\('category_id', String\(created\.id\)\)/,
    );
    assert.match(transactionSource, /\bt\('category\.iconSelect'\)/);
    assert.match(transactionSource, /\bt\('category\.colorSelect'\)/);
    assert.match(transactionSource, /toast\.success/);
    assert.match(transactionSource, /only: \['categories'\]/);
    assert.match(transactionSource, /\bt\('actions\.addCategory'\)/);
});

void test('Personal Finance transactions are fully localized in all supported languages', () => {
    const transactionSource = read(
        'resources/js/pages/verticals/personal-finance/transactions/index.tsx',
    );
    const localeSource = read('resources/js/lib/locale.ts');
    const keys = [
        ...new Set(
            [...transactionSource.matchAll(/\bt\('([^']+)'/g)].map(
                ([, key]) => key,
            ),
        ),
    ];

    assert.ok(
        keys.length >= 70,
        'Transaction UI should use the central locale dictionary.',
    );
    for (const key of keys) {
        const occurrences =
            localeSource.split("'personalFinance.transactions." + key + "':")
                .length - 1;
        assert.equal(
            occurrences,
            5,
            'Every transaction key must exist in fa, en, zh, fr and ru: ' + key,
        );
    }

    assert.doesNotMatch(transactionSource, /[\u0600-\u06FF]/);
    assert.match(transactionSource, /formatCurrencyAmountInLocale/);
    assert.match(transactionSource, /formatLocaleDateTime/);
    assert.match(
        transactionSource,
        /type=\{\s*translate\(\s*locale,\s*typeLabelKeys\[entry\.type\],?\s*\)\s*\}/,
    );
    assert.match(
        transactionSource,
        /formatDate\(\s*entry\.occurredAt,\s*workspace\.timezone,\s*locale,?\s*\)/,
    );
    assert.match(
        transactionSource,
        /formatAmount\(\s*entry\.amount,\s*entry\.currency,\s*locale,?\s*\)/,
    );
    assert.match(
        transactionSource,
        /return formatLocaleDateTime\(value, locale, timezone\)/,
    );
    assert.match(
        transactionSource,
        /return formatCurrencyAmountInLocale\(amount, currency, locale\)/,
    );
    assert.doesNotMatch(
        transactionSource,
        /formatPersianDateTime|formatCurrencyAmount\(/,
    );
});

void test('Personal Finance form abstractions expose visible keyboard focus', () => {
    const paths = [
        'resources/js/pages/verticals/personal-finance/accounts/index.tsx',
        'resources/js/pages/verticals/personal-finance/budgets/index.tsx',
        'resources/js/pages/verticals/personal-finance/goals/index.tsx',
        'resources/js/pages/verticals/personal-finance/recurring/index.tsx',
    ];
    const input = read('resources/js/components/ui/input.tsx');
    const moneyInput = read('resources/css/money-input.css');
    const datePicker = read(
        'resources/js/components/ui/persian-date-picker.tsx',
    );
    const categoryPicker = read(
        'resources/js/components/verticals/personal-finance/financial-category-picker.tsx',
    );

    assert.match(input, /focus-visible:ring-ring/);
    assert.match(moneyInput, /\.money-input-shell\[data-focused='true'\]/);
    assert.match(datePicker, /focus-visible:ring/);
    assert.match(categoryPicker, /focus-visible:ring-2/);

    for (const path of paths) {
        const source = read(path);
        assert.match(
            source,
            /<(?:Input|MoneyInput|PersianDateInput|FinancialCategoryPicker)\b/,
            'Expected accessible shared form controls in ' + path,
        );
    }
});

void test('Personal Finance dashboard uses exact locale-aware currency formatting', () => {
    const dashboard = read(
        'resources/js/pages/verticals/personal-finance/index.tsx',
    );
    const finance = read('resources/js/lib/finance.ts');
    assert.match(finance, /const DECIMAL_SCALE = 10000n/);
    assert.match(finance, /function formatDecimalAmountInLocale\(/);
    assert.match(finance, /function formatCurrencyAmountInLocale\(/);
    assert.match(
        dashboard,
        /formatCurrencyAmountInLocale\(\s*row\.incomeTotal,\s*row\.currency,\s*locale,?\s*\)/,
    );
    assert.match(
        dashboard,
        /formatCurrencyAmountInLocale\(\s*row\.expenseTotal,\s*row\.currency,\s*locale,?\s*\)/,
    );
    assert.match(
        dashboard,
        /formatCurrencyAmountInLocale\(\s*row\.netTotal,\s*row\.currency,\s*locale,?\s*\)/,
    );
    assert.doesNotMatch(finance, /parseFloat|toFixed\(/);
});

void test('Personal Finance dashboard formats date ranges using the active locale', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/index.tsx',
    );
    assert.match(
        source,
        /function dateLabel\(value: string, locale: LenyaLocale\): string/,
    );
    assert.match(source, /return formatLocaleDate\(value, locale\)/);
    assert.match(
        source,
        /formatLocaleDateTime\(\s*transaction\.occurredAt,\s*locale,?\s*\)/,
    );
    assert.match(source, /personalFinance\.overview\.period/);
    assert.doesNotMatch(source, /formatPersianDate/);
});

void test('Personal Finance account status changes require confirmation and expose single-flight state', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/accounts/index.tsx',
    );
    assert.match(source, /const toggleStatus = \(account: Account\) =>/);
    assert.match(source, /window\.confirm\(message\)/);
    assert.match(source, /setUpdatingAccountId\(account\.id\)/);
    assert.match(source, /onError:\s*\(\)\s*=>\s*setStatusFeedback\(/);
    assert.match(source, /disabled=\{updatingAccountId !== null\}/);
    assert.match(
        source,
        /aria-live=\{\s*statusFeedback\.type === 'alert' \? 'assertive' : 'polite'\s*\}/,
    );
    assert.match(source, /aria-atomic="true"/);
});

void test('Personal Finance budget archive and activation are confirmed and single-flight', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/budgets/index.tsx',
    );
    assert.match(source, /statusMutationRef\.current/);
    assert.match(source, /window\.confirm\(message\)/);
    assert.match(source, /disabled=\{updatingBudgetId !== null\}/);
    assert.match(source, /onError:\s*\(\)\s*=>\s*setStatusFeedback\(/);
    assert.match(
        source,
        /aria-live=\{\s*statusFeedback\.type === 'alert' \? 'assertive' : 'polite'\s*\}/,
    );
    assert.match(source, /aria-atomic="true"/);
});

void test('Personal Finance goal archive and activation are confirmed and single-flight', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/goals/index.tsx',
    );
    assert.match(source, /statusMutationRef\.current/);
    assert.match(source, /window\.confirm\(message\)/);
    assert.match(source, /disabled=\{updatingId !== null\}/);
    assert.match(source, /onError:\s*\(\)\s*=>\s*setStatusFeedback\(/);
    assert.match(
        source,
        /aria-live=\{\s*statusFeedback\.type === 'alert' \? 'assertive' : 'polite'\s*\}/,
    );
    assert.match(source, /aria-atomic="true"/);
});

void test('Personal Finance account type and currency are locked after ledger activity', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/accounts/index.tsx',
    );
    assert.match(source, /disabled=\{Boolean\(editing\?\.hasTransactions\)\}/);
    assert.match(source, /account-locked-fields-help/);
    assert.match(source, /personalFinance\.accounts\.form\.lockedHelp/);
    assert.match(source, /editing\?\.hasTransactions/);
});

void test('Personal Finance mutation failures use assertive live announcements', () => {
    for (const path of [
        'resources/js/pages/verticals/personal-finance/accounts/index.tsx',
        'resources/js/pages/verticals/personal-finance/budgets/index.tsx',
        'resources/js/pages/verticals/personal-finance/goals/index.tsx',
    ]) {
        const source = read(path);
        assert.match(source, /role=\{statusFeedback\.type\}/);
        assert.match(
            source,
            /aria-live=\{\s*statusFeedback\.type === 'alert' \? 'assertive' : 'polite'\s*\}/,
        );
        assert.match(source, /aria-atomic="true"/);
    }
});
