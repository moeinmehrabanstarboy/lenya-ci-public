import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const read = (path) => readFile(new URL(path, import.meta.url), 'utf8');
const [
    appContent,
    skeleton,
    loadingStyles,
    routeStyles,
    authLayout,
    welcome,
    appCss,
] = await Promise.all([
    read('../../../resources/js/components/app-content.tsx'),
    read('../../../resources/js/components/ui/page-loading-skeleton.tsx'),
    read('../../../resources/css/loading-experience.css'),
    read('../../../resources/css/route-transition.css'),
    read('../../../resources/js/layouts/auth-layout.tsx'),
    read('../../../resources/js/pages/welcome.tsx'),
    read('../../../resources/css/app.css'),
]);

void test('shared app surfaces show destination-shaped skeletons on slower route changes', () => {
    assert.match(appContent, /PageLoadingSkeleton/);
    assert.match(appContent, /getPageLoadingVariant\(destination\.pathname\)/);
    assert.match(appContent, /setLoadingSkeletonVisible\(true\)/);
    assert.match(appContent, /data-visible=\{loadingSkeletonVisible\}/);
    assert.match(appContent, /aria-busy=\{navigationPending\}/);
    assert.match(appContent, /role="status"/);
    assert.match(
        appContent,
        /pendingVisit\.current !== String\(event\.detail\.visit\.url\)/,
    );
    assert.match(appContent, /destination\.pathname\.startsWith\('\/ai\/'\)/);
    assert.match(appContent, /component\.startsWith\('ai\/'\)/);
});

void test('loading layouts cover dashboards, tables, forms, details and feeds', () => {
    for (const variant of ['overview', 'table', 'form', 'detail', 'feed']) {
        assert.ok(skeleton.includes("'" + variant + "'"));
        assert.ok(skeleton.includes("variant === '" + variant + "'"));
    }
    assert.match(skeleton, /export function getPageLoadingVariant/);
    assert.match(skeleton, /data-slot="page-loading-skeleton"/);
    assert.match(skeleton, /aria-hidden="true"/);
    assert.match(skeleton, /Array\.from/);
});

void test('public landing and authentication pages share the loading layer', () => {
    assert.match(authLayout, /<AppContent variant="standalone">/);
    assert.match(welcome, /<AppContent variant="standalone">/);
    assert.match(appContent, /variant === 'standalone'/);
});

void test('loading motion is theme-aware, RTL-aware and reduced-motion safe', () => {
    assert.match(routeStyles, /lenya-route-progress__track/);
    assert.match(routeStyles, /lenya-route-progress-sweep-rtl/);
    assert.match(routeStyles, /:dir\(rtl\)/);
    assert.match(routeStyles, /prefers-reduced-motion:\s*reduce/);
    assert.match(loadingStyles, /lenya-loading-shimmer/);
    assert.match(loadingStyles, /prefers-reduced-motion:\s*no-preference/);
    assert.match(loadingStyles, /prefers-reduced-motion:\s*reduce/);
    assert.match(loadingStyles, /var\(--lenya-color-surface-secondary\)/);
    assert.match(appCss, /@import '\.\/loading-experience\.css';/);
});
