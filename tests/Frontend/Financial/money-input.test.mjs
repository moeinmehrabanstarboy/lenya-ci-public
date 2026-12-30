import assert from 'node:assert/strict';
import test from 'node:test';
import {
    caretAfterMoneyTokens,
    countMoneyTokens,
    formatMoneyInput,
    formatRialAsToman,
    normalizeMoneyInput,
} from '../../../resources/js/lib/money-format.js';

void test('normalizes Persian, Arabic and Latin digits into a clean numeric payload', () => {
    assert.equal(normalizeMoneyInput('۱٬۰۰۰٬۰۰۰'), '1000000');
    assert.equal(normalizeMoneyInput('١٬٢٣٤٬٥٦٧٫٥٠'), '1234567.50');
    assert.equal(normalizeMoneyInput('1,234,567.25'), '1234567.25');
    assert.equal(normalizeMoneyInput('1,234.56', 0), '1234');
});

void test('formats large values with Persian three-digit grouping while typing', () => {
    assert.equal(formatMoneyInput('1000000'), '۱٬۰۰۰٬۰۰۰');
    assert.equal(formatMoneyInput('1234567.50'), '۱٬۲۳۴٬۵۶۷٫۵۰');
    assert.equal(formatMoneyInput('1000.'), '۱٬۰۰۰٫');
});

void test('converts rial to toman exactly without floating-point precision loss', () => {
    assert.equal(formatRialAsToman('1000000'), '۱۰۰٬۰۰۰');
    assert.equal(formatRialAsToman('1000005'), '۱۰۰٬۰۰۰٫۵');
    assert.equal(formatRialAsToman('10000000.25'), '۱٬۰۰۰٬۰۰۰٫۰۳');
    assert.equal(
        formatRialAsToman('9007199254740993000'),
        '۹۰۰٬۷۱۹٬۹۲۵٬۴۷۴٬۰۹۹٬۳۰۰',
    );
});

void test('keeps the cursor anchored to entered digits when grouping marks are inserted', () => {
    assert.equal(countMoneyTokens('۱۲٬۳'), 3);
    assert.equal(caretAfterMoneyTokens('۱۲۳٬۴۵۶', 3), 4);
    assert.equal(caretAfterMoneyTokens('۱۲۳٬۴۵۶', 0), 0);
});

void test('limits fractional digits and ignores unsupported characters', () => {
    assert.equal(normalizeMoneyInput('ریال ۱۲۳۴٫۵۶۷۸۹ تومان', 4), '1234.5678');
    assert.equal(normalizeMoneyInput('abc'), '');
});

void test('money input component exposes translated live toman preview and reduced-motion styling', async () => {
    const { readFile } = await import('node:fs/promises');
    const path = await import('node:path');
    const component = await readFile(
        path.resolve(
            process.cwd(),
            'resources/js/components/ui/money-input.tsx',
        ),
        'utf8',
    );
    const styles = await readFile(
        path.resolve(process.cwd(), 'resources/css/money-input.css'),
        'utf8',
    );

    assert.match(component, /normalizeLocale\(usePage/);
    assert.match(component, /translate\(locale, 'moneyInput\.' \+ key/);
    assert.match(component, /translate\\(locale,\\s*'moneyInput\\.error\\.'\\s*\\+\\s*key/);
    assert.match(component, /translate\(locale, 'moneyInput\.error\.' \+ key/);
    assert.match(component, /aria-live="polite"/);
    assert.match(component, /setCustomValidity/);
    assert.match(component, /dir=\{locale === 'fa' \? 'rtl' : 'ltr'\}/);
    assert.doesNotMatch(component, /[\u0600-\u06FF]/);
    assert.match(styles, /prefers-reduced-motion/);
    assert.match(styles, /min-height: 2\.5rem/);
});

void test('integrates the shared money field into real business and finance payment forms', async () => {
    const { readFile } = await import('node:fs/promises');
    const pathModule = await import('node:path');
    const readSource = (path) =>
        readFile(pathModule.resolve(process.cwd(), path), 'utf8');
    const paths = [
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
        'resources/js/pages/verticals/gaming/live/index.tsx',
        'resources/js/pages/verticals/hospitality/live/index.tsx',
        'resources/js/pages/verticals/restaurant/live/index.tsx',
        'resources/js/pages/verticals/personal-finance/transactions/index.tsx',
        'resources/js/pages/verticals/personal-finance/budgets/index.tsx',
        'resources/js/pages/verticals/personal-finance/goals/index.tsx',
        'resources/js/pages/verticals/personal-finance/recurring/index.tsx',
        'resources/js/pages/workspaces/financial-payables/index.tsx',
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
        'resources/js/pages/verticals/store/live/purchase-payments/index.tsx',
        'resources/js/pages/workspaces/financial-balances/index.tsx',
    ];
    const sources = await Promise.all(paths.map(readSource));
    for (const [index, source] of sources.entries()) {
        assert.match(
            source,
            /MoneyInput/,
            'MoneyInput is not integrated in ' + paths[index],
        );
    }
    const recurring = await readSource(
        'resources/js/pages/verticals/personal-finance/recurring/index.tsx',
    );
    assert.match(recurring, /maxLength=\{26\}/);
    const hospitality = await readSource(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const hospitalityMoneyInputs = hospitality
        .split('<MoneyInput')
        .slice(1)
        .map((field) => field.split('/>')[0] ?? '');
    assert.ok(
        hospitalityMoneyInputs.every((field) => !/className="h-9/.test(field)),
        'MoneyInput must not receive native-input sizing through its wrapper className',
    );
    const growth = await readSource(
        'resources/js/pages/admin/growth/campaigns/index.tsx',
    );
    assert.match(growth, /showTomanEquivalent=\{false\}/);
    assert.match(growth, /maximumFractionDigits=\{0\}/);
});

void test('hospitality reservation deposit is deduplicated and can resume after account creation', async () => {
    const { readFile } = await import('node:fs/promises');
    const path = await import('node:path');
    const hospitality = await readFile(
        path.resolve(
            process.cwd(),
            'resources/js/pages/verticals/hospitality/live/index.tsx',
        ),
        'utf8',
    );
    const accountPage = await readFile(
        path.resolve(
            process.cwd(),
            'resources/js/pages/workspaces/financial-accounts/index.tsx',
        ),
        'utf8',
    );
    const controller = await readFile(
        path.resolve(
            process.cwd(),
            'app/Http/Controllers/Workspaces/WorkspaceFinancialAccountController.php',
        ),
        'utf8',
    );

    const depositInputs = hospitality
        .split('<MoneyInput')
        .slice(1)
        .map((field) => field.split('/>')[0] ?? '')
        .filter((field) => field.includes('value={reservationDepositAmount}'));
    assert.equal(
        depositInputs.length,
        1,
        'exactly one deposit MoneyInput is required',
    );
    assert.ok(depositInputs[0].includes('currency={workspace.currency}'));
    assert.ok(depositInputs[0].includes('showTomanEquivalent'));
    const previewStart = hospitality.indexOf('پیش‌نمایش پایه:');
    const previewEnd = hospitality.indexOf('</p>', previewStart);
    assert.ok(previewStart >= 0 && previewEnd > previewStart);
    assert.ok(
        !hospitality
            .slice(previewStart, previewEnd)
            .includes('reservationDepositAmount'),
        'the reservation deposit must not be repeated in the base preview',
    );
    assert.ok(
        hospitality.includes("deposit_amount: reservationDepositAmount || '0'"),
        'the entered amount must remain the raw workspace-currency payload',
    );
    assert.ok(hospitality.includes('reservationDepositAccounts = useMemo'));
    assert.ok(hospitality.includes('<DialogContent'));
    assert.ok(hospitality.includes('navigateToFinancialAccountCreation'));
    assert.ok(hospitality.includes('sessionStorage.setItem'));
    assert.ok(hospitality.includes('sessionStorage.getItem'));
    assert.ok(hospitality.includes('resume_draft'));
    assert.ok(hospitality.includes('created_account_id'));
    assert.ok(hospitality.includes('setAvailabilityRooms(rooms)'));

    assert.ok(accountPage.includes('reservationReturnUrl: string | null'));
    assert.ok(accountPage.includes('بازگشت به فرم رزرو'));
    assert.ok(accountPage.includes('return_to'));
    assert.ok(controller.includes('reservationReturnUrl'));
    assert.ok(controller.includes('branchIsActiveInWorkspace'));
});

void test('formats the money field with the active locale while preserving a canonical decimal payload', () => {
    assert.equal(normalizeMoneyInput('1,234.50', 4, 'en'), '1234.50');
    assert.equal(formatMoneyInput('1234.50', 4, 'en'), '1,234.50');
    assert.equal(normalizeMoneyInput('1\u202f234,50', 4, 'fr'), '1234.50');
    assert.equal(formatMoneyInput('1234.50', 4, 'fr'), '1\u202f234,50');
    assert.equal(normalizeMoneyInput('1\u00a0234,50', 4, 'ru'), '1234.50');
    assert.equal(formatMoneyInput('1234.50', 4, 'ru'), '1\u00a0234,50');
    assert.equal(normalizeMoneyInput('1,234.50', 4, 'zh'), '1234.50');
    assert.equal(formatMoneyInput('1234.50', 4, 'zh'), '1,234.50');
    assert.equal(normalizeMoneyInput('۱٬۲۳۴٫۵۰', 4, 'fa'), '1234.50');
    assert.equal(formatMoneyInput('1234.50', 4, 'fa'), '۱٬۲۳۴٫۵۰');

    // The last separator is the decimal mark; earlier marks are grouping.
    assert.equal(normalizeMoneyInput('1.234,56', 4, 'fr'), '1234.56');
    assert.equal(normalizeMoneyInput('1,234.56', 4, 'fr'), '1234.56');
    assert.equal(normalizeMoneyInput('1234.56', 4, 'fr'), '1234.56');
    assert.equal(normalizeMoneyInput('1.234,56', 0, 'fr'), '1234');
});

void test('localizes exact toman previews and preserves caret placement in decimal-comma locales', () => {
    assert.equal(formatRialAsToman('1000000', 'en'), '100,000');
    assert.equal(formatRialAsToman('1000005', 'fr'), '100\u202f000,5');
    assert.equal(formatRialAsToman('1000000', 'fa'), '۱۰۰٬۰۰۰');
    assert.equal(countMoneyTokens('1\u202f234,5', 'fr'), 6);
    assert.equal(caretAfterMoneyTokens('1\u202f234,56', 1, 'fr'), 2);
    assert.equal(caretAfterMoneyTokens('۱٬۲۳۴٫۵۶', 0, 'fa'), 0);
});

void test('money input component uses the active language for copy and validation', async () => {
    const { readFile } = await import('node:fs/promises');
    const path = await import('node:path');
    const component = await readFile(
        path.resolve(
            process.cwd(),
            'resources/js/components/ui/money-input.tsx',
        ),
        'utf8',
    );
    const styles = await readFile(
        path.resolve(process.cwd(), 'resources/css/money-input.css'),
        'utf8',
    );
    assert.match(component, /normalizeLocale\(usePage/);
    assert.match(component, /translate\(locale, 'moneyInput\.' \+ key/);
    assert.match(component, /t\('toman\.title'\)/);
    assert.match(component, /return t\('minimum', \{/);
    const locale = await readFile(
        path.resolve(process.cwd(), 'resources/js/lib/locale.ts'),
        'utf8',
    );
    assert.equal(
        (locale.match(/'moneyInput\.error\.minimum'\s*:/g) ?? []).length,
        5,
        'Minimum-amount validation must be translated in all five locales.',
    );
    assert.match(component, /aria-live="polite"/);
    assert.match(component, /setCustomValidity/);
    assert.match(component, /dir=\{locale === 'fa' \? 'rtl' : 'ltr'\}/);
    assert.match(styles, /prefers-reduced-motion/);
    assert.match(styles, /min-height: 2\.5rem/);
});
