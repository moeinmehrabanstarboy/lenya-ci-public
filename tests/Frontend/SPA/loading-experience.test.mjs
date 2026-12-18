import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const read = (path) => readFile(new URL(path, import.meta.url), 'utf8');
const [
    appContent,
    pageMotion,
    loadingStyles,
    routeStyles,
    authLayout,
    welcome,
    appCss,
    dashboard,
    dashboardStyles,
] = await Promise.all([
    read('../../../resources/js/components/app-content.tsx'),
    read('../../../resources/js/lib/page-motion.ts'),
    read('../../../resources/css/loading-experience.css'),
    read('../../../resources/css/route-transition.css'),
    read('../../../resources/js/layouts/auth-layout.tsx'),
    read('../../../resources/js/pages/welcome.tsx'),
    read('../../../resources/css/app.css'),
    read('../../../resources/js/pages/dashboard.tsx'),
    read('../../../resources/css/dashboard-experience.css'),
]);

void test('route shimmer preserves the exact live DOM layout instead of using fixed page templates', () => {
    assert.match(appContent, /is-route-skeletonizing/);
    assert.match(appContent, /setLoadingSkeletonVisible\(true\)/);
    assert.match(appContent, /ROUTE_PROGRESS_MIN_DURATION_MS = 620/);\n    assert.match(appContent, /ROUTE_SKELETON_DELAY_MS = 180/);\n    assert.match(appContent, /ROUTE_SKELETON_MIN_VISIBLE_MS = 680/);\n    assert.match(appContent, /completeNavigationFeedback/);\n    assert.match(appContent, /window\\.performance\\.now\\(\\)/);
    assert.match(appContent, /aria-busy=\{navigationPending\}/);
    assert.match(
        appContent,
        /pendingVisit\.current !== String\(event\.detail\.visit\.url\)/,
    );
    assert.doesNotMatch(appContent, /PageLoadingSkeleton/);
    assert.doesNotMatch(appContent, /getPageLoadingVariant/);
    assert.match(loadingStyles, /\.lenya-app-content\.is-route-skeletonizing/);
    assert.match(loadingStyles, /background-clip:\s*text/);
    assert.match(loadingStyles, /\[data-slot='card'\]/);
    assert.match(loadingStyles, /img, svg, video, canvas/);
    assert.match(loadingStyles, /lenya-route-snapshot-shimmer 2\.4s/);
    assert.match(loadingStyles, /prefers-reduced-motion:\s*reduce/);
});

void test('incoming page elements animate from their actual count and visual RTL/LTR positions', () => {
    assert.match(appContent, /animatePageElements\(mainContent\)/);
    assert.match(
        pageMotion,
        /querySelectorAll<HTMLElement>\(PAGE_MOTION_SELECTOR\)/,
    );
    assert.match(pageMotion, /getBoundingClientRect\(\)/);
    assert.match(pageMotion, /window\.scrollY/);
    assert.match(pageMotion, /createVisualRows/);
    assert.match(pageMotion, /ROW_STAGGER_MS/);
    assert.match(pageMotion, /COLUMN_STAGGER_MS/);
    assert.match(pageMotion, /MAX_STAGGER_MS/);
    assert.match(pageMotion, /direction === 'rtl'/);
    assert.match(pageMotion, /element\.animate\(/);
    assert.match(pageMotion, /ROW_STAGGER_MS = 112/);\n    assert.match(pageMotion, /COLUMN_STAGGER_MS = 60/);\n    assert.match(pageMotion, /MAX_STAGGER_MS = 900/);\n    assert.match(pageMotion, /MOTION_DURATION_MS = 980/);\n    assert.match(pageMotion, /duration: MOTION_DURATION_MS/);
    assert.match(pageMotion, /opacity: 1/);
    assert.doesNotMatch(pageMotion, /opacity: 0/);
    assert.match(
        dashboardStyles,
        /dashboard-motion-ready \[data-dashboard-reveal\]:not\(.is-dashboard-visible\) \{\s*opacity: 1/s,
    );
    assert.match(pageMotion, /prefers-reduced-motion/);
});

void test('dashboard reveals the actual visible cards and tracks dynamically added content', () => {
    assert.match(dashboard, /new MutationObserver\(scheduleObserveNewItems\)/);
    assert.match(dashboard, /rootMargin: '0px 0px 420px 0px'/);
    assert.match(dashboard, /new IntersectionObserver/);
    assert.match(dashboard, /getBoundingClientRect\(\)/);
    assert.match(dashboard, /rowIndex \* 96 \+ columnIndex \* 52/);
    assert.match(dashboard, /data-dashboard-reveal/);
    assert.doesNotMatch(
        dashboard,
        /dashboard-workspace-section is-dashboard-visible/,
    );
    assert.match(dashboardStyles, /opacity 720ms/);
    assert.match(dashboardStyles, /translate3d\(0, 1\.1rem, 0\)/);
    assert.match(dashboardStyles, /opacity 720ms/);
    assert.match(dashboardStyles, /transform 760ms/);
    assert.match(dashboardStyles, /prefers-reduced-motion:\s*reduce/);
});

void test('public landing and authentication pages share the route loading surface', () => {
    assert.match(authLayout, /<AppContent variant="standalone">/);
    assert.match(welcome, /<AppContent variant="standalone">/);
    assert.match(appContent, /variant === 'standalone'/);
});

void test('route progress has a slower direction-aware sweep and remains accessible', () => {
    assert.match(routeStyles, /lenya-route-progress__track/);
    assert.match(routeStyles, /lenya-route-progress-sweep-rtl/);
    assert.match(routeStyles, /:dir\(rtl\)/);
    assert.match(routeStyles, /2\.2s/);
    assert.match(routeStyles, /prefers-reduced-motion:\s*reduce/);
    assert.match(appContent, /data-active=\{navigationPending\}/);
    assert.match(appContent, /aria-busy=\{navigationPending\}/);
    assert.match(appCss, /@import '\.\/loading-experience\.css';/);
});
