import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const appCss = readFileSync(fromRoot('../../../resources/css/app.css'), 'utf8');
const unifiedGlass = readFileSync(
    fromRoot('../../../resources/css/liquid-glass-unified-surfaces.css'),
    'utf8',
);
const sidebarGlass = readFileSync(
    fromRoot('../../../resources/css/app-workspace-sidebar-glass.css'),
    'utf8',
);

await test('the unified glass layer is loaded after the existing glass foundations', () => {
    const calendarImport = appCss.indexOf("@import './calendar-liquid-glass.css';");
    const unifiedImport = appCss.indexOf("@import './liquid-glass-unified-surfaces.css';");

    assert.ok(calendarImport >= 0);
    assert.ok(unifiedImport > calendarImport);
});

await test('page cards directly reuse the collapsed sidebar rail material', () => {
    assert.match(sidebarGlass, /\.lenya-workspace-sidebar\s*\{[\s\S]*?border-radius:\s*12px;[\s\S]*?background:\s*transparent;[\s\S]*?box-shadow:\s*0 0 21px -8px rgba\(255, 255, 255, 0\.3\)/);
    assert.match(sidebarGlass, /\.lenya-workspace-sidebar::before\s*\{[\s\S]*?inset 0 0 12px -2px rgba\(255, 255, 255, 0\.7\)/);
    assert.match(sidebarGlass, /\.lenya-workspace-sidebar::after\s*\{[\s\S]*?backdrop-filter:\s*blur\(6px\)/);

    assert.match(unifiedGlass, /border-radius:\s*12px/);
    assert.match(unifiedGlass, /background:\s*rgba\(255, 255, 255, 0\)/);
    assert.match(unifiedGlass, /backdrop-filter:\s*blur\(6px\)/);
    assert.match(unifiedGlass, /inset 0 0 12px -2px rgba\(255, 255, 255, 0\.7\)/);
    assert.match(unifiedGlass, /0 0 21px -8px rgba\(255, 255, 255, 0\.3\)/);
});

await test('nested cards and metrics reuse the collapsed sidebar navigation-item glass', () => {
    assert.match(sidebarGlass, /border-color:\s*rgba\(255, 255, 255, 0\.14\)/);
    assert.match(sidebarGlass, /rgba\(255, 255, 255, 0\.12\)[\s\S]*?rgba\(255, 255, 255, 0\.025\) 58%[\s\S]*?rgba\(255, 255, 255, 0\.065\)/);
    assert.match(sidebarGlass, /backdrop-filter:\s*blur\(8px\) saturate\(1\.12\)/);

    assert.match(unifiedGlass, /border:\s*1px solid rgba\(255, 255, 255, 0\.14\)/);
    assert.match(unifiedGlass, /rgba\(255, 255, 255, 0\.025\) 58%/);
    assert.match(unifiedGlass, /backdrop-filter:\s*blur\(8px\) saturate\(1\.12\)/);
});

await test('shared page glass selectors outrank earlier dashboard and specialist card skins', () => {
    assert.match(
        unifiedGlass,
        /:is\(\.lenya-app-content, \.lenya-docs, \.lenya-public-article-shell, \.landing-page\)\s*:is\(/,
    );
    assert.doesNotMatch(
        unifiedGlass,
        /:where\(\.lenya-app-content, \.lenya-docs, \.lenya-public-article-shell, \.landing-page\)\s*:is\(/,
    );
});

await test('page cards do not overwrite global glass variables used by the sidebar', () => {
    assert.doesNotMatch(unifiedGlass, /--lenya-glass-(?:saturation|border|control|surface|panel|floating)\s*:/);
});

await test('card titles, descriptions and labels keep readable semantic colors', () => {
    assert.match(unifiedGlass, /\[data-slot='card-title'\]/);
    assert.match(unifiedGlass, /\[data-slot='card-description'\]/);
    assert.match(unifiedGlass, /color:\s*var\(--lenya-color-content\)/);
    assert.match(unifiedGlass, /var\(--lenya-color-content-secondary\)/);
    assert.match(unifiedGlass, /opacity:\s*1/);
});

await test('the activity journey uses the sidebar material and preserves its day-level activity palette', () => {
    assert.match(unifiedGlass, /\.lenya-app-content \.uac-card/);
    assert.match(unifiedGlass, /\.uac-heading h2/);
    assert.match(unifiedGlass, /\.uac-heading p/);
    assert.match(unifiedGlass, /\.uac-stat strong/);
    assert.match(unifiedGlass, /\.uac-calendar-scroll/);
    assert.match(unifiedGlass, /\.uac-range-picker button\[aria-pressed='true'\]/);
    assert.match(unifiedGlass, /\.uac-day/);
});

await test('responsive, reduced-motion, reduced-transparency and no-backdrop-filter fallbacks exist', () => {
    assert.match(unifiedGlass, /@media \(max-width:\s*48rem\)/);
    assert.match(unifiedGlass, /@media \(prefers-reduced-motion:\s*reduce\)/);
    assert.match(unifiedGlass, /@media \(prefers-reduced-transparency:\s*reduce\)/);
    assert.match(unifiedGlass, /@supports not/);
});
