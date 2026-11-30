import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const pages = [
    'index.tsx',
    'goals/index.tsx',
    'recurring/index.tsx',
    'calendar/index.tsx',
    'reports/index.tsx',
].map(path => resolve(root, 'resources/js/pages/verticals/personal-finance', path));

void test('remaining Personal Finance prototype pages exist and use the isolated shell', () => {
    for (const path of pages) {
        assert.ok(existsSync(path), `Missing page: ${path}`);
        const source = readFileSync(path, 'utf8');
        assert.match(source, /FinanceShell/, `Missing FinanceShell: ${path}`);
        assert.match(source, /personal-finance/, `Missing vertical reference: ${path}`);
    }
});

void test('remaining prototype pages do not make network or persistence calls', () => {
    for (const path of pages) {
        const source = readFileSync(path, 'utf8');
        assert.doesNotMatch(source, /\b(fetch|axios|localStorage|sessionStorage)\s*\(/, `Unexpected persistence/network call: ${path}`);
        assert.doesNotMatch(source, /@\/services\/|@\/api\//, `Unexpected API dependency: ${path}`);
    }
});

void test('shared kit clearly labels sample data and proposed navigation', () => {
    const kitPath = resolve(root, 'resources/js/components/verticals/personal-finance/finance-kit.tsx');
    const source = readFileSync(kitPath, 'utf8');
    assert.match(source, /نمونه نمایشی/);
    assert.match(source, /هیچ تراکنش، پرداخت، انتقال یا تغییری ذخیره نمی‌شود/);
    assert.equal((source.match(/href: '\/personal-finance/g) ?? []).length, 8);
});

void test('Personal Finance accounts page uses real Inertia account routes', () => {
    const path = resolve(root, 'resources/js/pages/verticals/personal-finance/accounts/index.tsx');
    const source = readFileSync(path, 'utf8');
    assert.ok(source.includes('/personal-finance/accounts'));
    assert.ok(source.includes('/status'));
    assert.ok(source.includes('form.post('));
    assert.ok(source.includes('form.patch('));
    assert.ok(source.includes('router.patch('));
    assert.doesNotMatch(source, /sampleAccounts|نمونه نمایشی/);
});

void test('Personal Finance transactions page uses the live ledger routes and no sample records', () => {
    const path = resolve(root, 'resources/js/pages/verticals/personal-finance/transactions/index.tsx');
    const source = readFileSync(path, 'utf8');
    assert.ok(source.includes("'/personal-finance/transactions'"));
    assert.ok(source.includes("'/personal-finance/categories'"));
    assert.ok(source.includes("'/personal-finance/transactions/' + entryId + '/reverse'"));
    assert.match(source, /live/);
    assert.doesNotMatch(source, /sampleTransactions|DisabledAction|نمونه نمایشی/);
});


void test('Personal Finance budgets page is connected to real budget and ledger endpoints', () => {
    const path = resolve(root, 'resources/js/pages/verticals/personal-finance/budgets/index.tsx');
    const source = readFileSync(path, 'utf8');
    assert.ok(source.includes('/personal-finance/budgets'));
    assert.ok(source.includes("'/personal-finance/budgets/' + budget.id + '/status'"));
    assert.match(source, /form\.post\(/);
    assert.match(source, /router\.patch\(/);
    assert.match(source, /actualAmount/);
    assert.match(source, /targetAmount/);
    assert.match(source, /toUnits/);
    assert.match(source, /live/);
    assert.doesNotMatch(source, /const budgets = \[/);
});


void test('Personal Finance saving goals are connected to real account balances', () => {
    const path = resolve(root, 'resources/js/pages/verticals/personal-finance/goals/index.tsx');
    const source = readFileSync(path, 'utf8');
    assert.ok(source.includes('/personal-finance/goals'));
    assert.ok(source.includes("'/personal-finance/goals/' + goal.id + '/status'"));
    assert.match(source, /form\.post\(/);
    assert.match(source, /router\.patch\(/);
    assert.match(source, /savedAmount/);
    assert.match(source, /targetAmount/);
    assert.match(source, /decimalFromUnits/);
    assert.match(source, /live/);
    assert.doesNotMatch(source, /const goals = \[/);
});


void test('Personal Finance navigation uses Inertia links for client-side transitions', () => {
    const source = read('resources/js/components/verticals/personal-finance/finance-kit.tsx');
    assert.match(source, /import \{ Head, Link \} from '@inertiajs\/react'/);
    assert.match(source, /<Link key=\{item\.href\} href=\{item\.href\}/);
    assert.doesNotMatch(source, /<a key=\{item\.href\} href=\{item\.href\}/);
});

void test('shared Finance components expose accessible table headers and progress names', () => {
    const source = read('resources/js/components/verticals/personal-finance/finance-kit.tsx');
    assert.match(source, /<th key=\{h\} scope="col"/);
    assert.match(source, /role="progressbar" aria-label="پیشرفت"/);
});
