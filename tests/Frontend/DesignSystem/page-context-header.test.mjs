import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');

const pageContext = read('resources/js/components/page-context-header.tsx');
const topNavigation = read('resources/js/components/app-top-navigation.tsx');
const sidebarLayout = read('resources/js/layouts/app/app-sidebar-layout.tsx');
const navigationCss = read('resources/css/app-navigation.css');
const financialBalances = read(
    'resources/js/pages/workspaces/financial-balances/index.tsx',
);
const fixedAssets = read('resources/js/pages/workspaces/fixed-assets/index.tsx');
const financialAccounts = read('resources/js/pages/workspaces/financial-accounts/index.tsx');
const financialAnalytics = read('resources/js/pages/workspaces/financial-analytics/index.tsx');
const financialReceivables = read('resources/js/pages/workspaces/financial-receivables/index.tsx');
const financialReports = read('resources/js/pages/workspaces/financial-reports/index.tsx');
const financialPayables = read('resources/js/pages/workspaces/financial-payables/index.tsx');

void test('page context header registration is scoped to its mounted page and cleans up safely', () => {
    assert.match(pageContext, /createContext<PageContextHeaderContextValue \| null>\(null\)/);
    assert.match(pageContext, /const owner = useId\(\)/);
    assert.match(pageContext, /return \(\) => register\(owner, null\)/);
    assert.match(pageContext, /current\?\.owner === owner \? null : current/);
    assert.match(pageContext, /export function usePageContextHeader/);
    assert.match(pageContext, /dataTourTarget/);
});

void test('the shared navbar reserves balanced start, centered title and end action zones', () => {
    assert.match(sidebarLayout, /<PageContextHeaderProvider>/);
    assert.match(topNavigation, /usePageContextHeader\(\)/);
    assert.match(topNavigation, /lenya-app-nav-context-inner--page/);
    assert.match(topNavigation, /lenya-nav-page-heading-title/);
    assert.match(topNavigation, /lenya-nav-page-back/);
    assert.match(topNavigation, /pageContextHeader\.actions/);
    assert.match(topNavigation, /breadcrumbs\.slice\(/);
    assert.match(topNavigation, /WorkspaceSwitcher/);
});

void test('compact context layout adapts to mobile and respects reduced-motion preferences', () => {
    assert.match(navigationCss, /\.lenya-app-nav-context-inner--page\s*\{[\s\S]*?grid-template-columns:\s*minmax\(0,\s*1fr\)\s+minmax\(0,\s*auto\)\s+minmax\(0,\s*1fr\)/);
    assert.match(navigationCss, /@media\s*\(max-width:\s*767px\)/);
    assert.match(navigationCss, /@media\s*\(prefers-reduced-motion:\s*reduce\)[\s\S]*?\.lenya-nav-page-back/);
});

void test('financial balance header moves to shared navigation without changing its back destination', () => {
    assert.match(financialBalances, /<PageContextHeader/);
    assert.match(financialBalances, /title="دارایی‌های غیرنقدی و بدهی‌ها"/);
    assert.match(financialBalances, /backLabel="بازگشت به دفترکل"/);
    assert.match(financialBalances, /'\/workspaces\/' \+ props\.workspace\.id \+ '\/ledger'/);
    assert.doesNotMatch(financialBalances, /<header className="space-y-2">/);
});

void test('fixed asset actions move into the context row while the accounting policy notice stays in page content', () => {
    assert.match(fixedAssets, /<PageContextHeader/);
    assert.match(fixedAssets, /actions=\{/);
    assert.match(fixedAssets, /openAssetScanner\('lookup'\)/);
    assert.match(fixedAssets, /بازگشت به گزارش مالی/);
    assert.match(fixedAssets, /این نسخه دفتر ثبت و کنترل عملیاتی دارایی است/);
    assert.doesNotMatch(fixedAssets, /<header className="relative isolate overflow-hidden rounded-3xl/);
});

void test('financial overview headers use the shared navigation while preserving tour anchors and primary links', () => {
    assert.match(financialAccounts, /<PageContextHeader/);
    assert.match(financialAccounts, /dataTourTarget="financial-accounts-overview"/);
    assert.match(financialAccounts, /href={'\/workspaces\/' \+ workspace\.id \+ '\/ledger'}/);
    assert.match(financialAnalytics, /<PageContextHeader/);
    assert.match(financialAnalytics, /مدیریت نرخ‌های تبدیل ارز/);
    assert.match(financialReceivables, /<PageContextHeader/);
    assert.match(financialReceivables, /dataTourTarget="financial-receivables-overview"/);
    assert.match(financialReports, /<PageContextHeader/);
    assert.match(financialReports, /dataTourTarget="financial-reports-overview"/);
    assert.match(financialReports, /workspace\.financialReport\.manageBudgets/);
});

void test('payables navigation and refresh action are relocated without losing the page tour anchor', () => {
    assert.match(financialPayables, /<PageContextHeader/);
    assert.match(financialPayables, /dataTourTarget="financial-payables-overview"/);
    assert.match(financialPayables, /router\.reload\(\)/);
    assert.match(financialPayables, /financial-receivables/);
    assert.match(financialPayables, /bank-reconciliation/);
    assert.match(financialPayables, /financial-analytics/);
    assert.match(financialPayables, /financial-balances/);
    assert.doesNotMatch(financialPayables, /data-lenya-tour-target="financial-payables-overview"/);
});

void test('shared header supports preserved back actions, eyebrow metadata and remaining page content', () => {
    assert.match(pageContext, /backAction\?: ReactNode/);
    assert.match(pageContext, /eyebrow\?: ReactNode/);
    assert.match(pageContext, /children\?: ReactNode/);
    assert.match(pageContext, /\{children\}/);
    assert.match(topNavigation, /pageContextHeader\.backAction/);
    assert.match(topNavigation, /pageContextHeader\.eyebrow/);
});
