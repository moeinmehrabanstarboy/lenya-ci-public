import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const pages = [
    'index.tsx',
    'accounts/index.tsx',
    'transactions/index.tsx',
    'budgets/index.tsx',
    'goals/index.tsx',
    'recurring/index.tsx',
    'calendar/index.tsx',
    'reports/index.tsx',
].map(path => resolve(root, 'resources/js/pages/verticals/personal-finance', path));

void test('all eight Personal Finance entry pages exist and use the isolated shell', () => {
    for (const path of pages) {
        assert.ok(existsSync(path), `Missing page: ${path}`);
        const source = readFileSync(path, 'utf8');
        assert.match(source, /FinanceShell/, `Missing FinanceShell: ${path}`);
        assert.match(source, /personal-finance/, `Missing vertical reference: ${path}`);
    }
});

void test('prototype pages do not make network or persistence calls', () => {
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

await test('Core Personal Finance experience is available in its assigned frontend scope', () => {
    const pagePath = resolve(root, 'resources/js/pages/personal-finance/index.tsx');
    const componentPath = resolve(root, 'resources/js/components/personal-finance/PersonalFinanceDemo.tsx');
    assert.ok(existsSync(pagePath), 'Core Personal Finance Inertia page must exist');
    assert.ok(existsSync(componentPath), 'Core Personal Finance experience component must exist');
    const page = readFileSync(pagePath, 'utf8');
    const component = readFileSync(componentPath, 'utf8');
    assert.match(page, /PersonalFinanceDemo/);
    for (const section of ['overview', 'accounts', 'transactions', 'budgets', 'goals', 'recurring', 'calendar', 'reports']) {
        assert.ok(component.includes("'" + section + "'"), 'Missing finance section: ' + section);
    }
    const normalizedComponent = component.replace(/\s+/g, ' ');
    assert.match(normalizedComponent, /محیط نمونه/);
    assert.match(normalizedComponent, /هیچ تراکنش، پرداخت، انتقال یا تغییری ذخیره نمی‌شود/);
});

await test('Core Personal Finance demo has no network or durable browser persistence', () => {
    const component = readFileSync(resolve(root, 'resources/js/components/personal-finance/PersonalFinanceDemo.tsx'), 'utf8');
    const normalizedComponent = component.replace(/\s+/g, ' ');
    assert.doesNotMatch(normalizedComponent, /\bfetch\s*\(|\baxios\s*\.|localStorage|sessionStorage/);
    assert.match(normalizedComponent, /disabled title="تا اتصال Backend فعال نمی‌شود"/);
    assert.match(normalizedComponent, /مبالغ بدون تعیین ارز/);
});
