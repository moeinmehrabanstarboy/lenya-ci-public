import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const appCss = readFileSync(fromRoot('../../../resources/css/app.css'), 'utf8');
const unifiedGlass = readFileSync(fromRoot('../../../resources/css/liquid-glass-unified-surfaces.css'), 'utf8');
const sidebarGlass = readFileSync(fromRoot('../../../resources/css/app-workspace-sidebar-glass.css'), 'utf8');

await test('the unified glass layer loads after the glass foundations', () => {
    const calendarImport = appCss.indexOf("@import './calendar-liquid-glass.css';");
    const unifiedImport = appCss.indexOf("@import './liquid-glass-unified-surfaces.css';");
    assert.ok(calendarImport >= 0);
    assert.ok(unifiedImport > calendarImport);
});

await test('the collapsed sidebar owns one shared rail and tile material', () => {
    assert.match(sidebarGlass, /--lenya-collapsed-sidebar-glass-radius:\s*12px/);
    assert.match(sidebarGlass, /--lenya-collapsed-sidebar-glass-blur:\s*6px/);
    assert.match(sidebarGlass, /--lenya-collapsed-sidebar-glass-shadow:\s*0 0 21px -8px rgba\(255, 255, 255, 0\.3\)/);
    assert.match(sidebarGlass, /--lenya-collapsed-sidebar-glass-rim:\s*inset 0 0 0 1px rgba\(255, 255, 255, 0\.52\)/);
    assert.match(sidebarGlass, /--lenya-collapsed-sidebar-tile-border:\s*rgba\(255, 255, 255, 0\.14\)/);
    assert.match(sidebarGlass, /--lenya-collapsed-sidebar-tile-blur:\s*8px/);
    assert.match(sidebarGlass, /--lenya-collapsed-sidebar-tile-saturation:\s*1\.12/);
    assert.match(sidebarGlass, /--lenya-collapsed-sidebar-tile-hover-border:\s*rgba\(255, 255, 255, 0\.28\)/);
});

await test('the real sidebar consumes its shared rail tokens', () => {
    assert.match(sidebarGlass, /\.lenya-workspace-sidebar\s*\{[\s\S]*?border-radius:\s*var\(--lenya-collapsed-sidebar-glass-radius\)[\s\S]*?background:\s*var\(--lenya-collapsed-sidebar-glass-background\)[\s\S]*?box-shadow:\s*var\(--lenya-collapsed-sidebar-glass-shadow\)/);
    assert.match(sidebarGlass, /\.lenya-workspace-sidebar::before\s*\{[\s\S]*?box-shadow:\s*var\(--lenya-collapsed-sidebar-glass-rim\)/);
    assert.match(sidebarGlass, /\.lenya-workspace-sidebar::after\s*\{[\s\S]*?backdrop-filter:\s*blur\(var\(--lenya-collapsed-sidebar-glass-blur\)\)/);
});

await test('page cards use the same separate pseudo-layers as the sidebar', () => {
    assert.match(unifiedGlass, /border-radius:\s*var\(--lenya-collapsed-sidebar-glass-radius\)/);
    assert.match(unifiedGlass, /background:\s*var\(--lenya-collapsed-sidebar-glass-background\)/);
    assert.match(unifiedGlass, /box-shadow:\s*var\(--lenya-collapsed-sidebar-glass-shadow\)/);
    assert.match(unifiedGlass, /::before\s*\{[\s\S]*?box-shadow:\s*var\(--lenya-collapsed-sidebar-glass-rim\)/);
    assert.match(unifiedGlass, /::after\s*\{[\s\S]*?z-index:\s*-1[\s\S]*?backdrop-filter:\s*blur\(var\(--lenya-collapsed-sidebar-glass-blur\)\)/);
    assert.match(unifiedGlass, / > \*\s*\{\s*position:\s*relative;\s*z-index:\s*1;/);
    assert.doesNotMatch(unifiedGlass, /inset 0 0 12px -2px rgba\(255, 255, 255, 0\.7\)/);
});

await test('dashboard and specialist panels omitted by the previous selector are now covered', () => {
    for (const selector of [
        '.dashboard-most-active', '.dashboard-quick-access',
        '.dashboard-account-switcher', '.dashboard-plan-summary',
        '.dashboard-workspace-toolbar', '.operations-empty-state',
        '.operations-data-table-desktop', '.operations-data-table-mobile',
        '.admin-console-metric', '.intelligence-empty-state',
        '.personal-finance-brand', '.personal-finance-page-header',
    ]) {
        assert.ok(unifiedGlass.includes(selector), `missing surface selector: ${selector}`);
    }
    assert.match(unifiedGlass, /\.lenya-app-content \.dashboard-experience/);
    assert.doesNotMatch(unifiedGlass, /:where\(\.lenya-app-content/);
});

await test('nested cards reuse the exact sidebar nav-tile tokens', () => {
    assert.match(sidebarGlass, /\.lenya-workspace-nav-item:not\(\.is-active\)[\s\S]*?background:\s*var\(--lenya-collapsed-sidebar-tile-background\)/);
    assert.match(sidebarGlass, /\.lenya-workspace-nav-item:not\(\.is-active\)[\s\S]*?box-shadow:\s*var\(--lenya-collapsed-sidebar-tile-shadow\)/);
    assert.match(unifiedGlass, /border:\s*1px solid var\(--lenya-collapsed-sidebar-tile-border\)/);
    assert.match(unifiedGlass, /background:\s*var\(--lenya-collapsed-sidebar-tile-background\)/);
    assert.match(unifiedGlass, /box-shadow:\s*var\(--lenya-collapsed-sidebar-tile-shadow\)/);
    assert.match(unifiedGlass, /var\(--lenya-collapsed-sidebar-tile-hover-background\)/);
});

await test('shared styling does not redefine global glass variables', () => {
    assert.doesNotMatch(unifiedGlass, /--lenya-glass-(?:saturation|border|control|surface|panel|floating)\s*:/);
});

await test('titles, descriptions and UAC activity colors stay readable', () => {
    assert.match(unifiedGlass, /\[data-slot='card-title'\]/);
    assert.match(unifiedGlass, /\[data-slot='card-description'\]/);
    assert.match(unifiedGlass, /var\(--lenya-color-content-secondary\)/);
    assert.match(unifiedGlass, /opacity:\s*1/);
    assert.match(unifiedGlass, /\.uac-heading h2/);
    assert.match(unifiedGlass, /\.uac-stat strong/);
    assert.match(unifiedGlass, /\.uac-day/);
});

await test('responsive, reduced-motion, reduced-transparency and fallback rules remain', () => {
    assert.match(unifiedGlass, /@media \(max-width:\s*48rem\)/);
    assert.match(unifiedGlass, /@media \(prefers-reduced-motion:\s*reduce\)/);
    assert.match(unifiedGlass, /@media \(prefers-reduced-transparency:\s*reduce\)/);
    assert.match(unifiedGlass, /@supports not/);
    assert.match(unifiedGlass, /background:\s*rgba\(255, 255, 255, 0\.1\)/);
    assert.match(unifiedGlass, /background:\s*rgba\(255, 255, 255, 0\.12\)/);
});
