import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const appCss = readFileSync(fromRoot('../../../resources/css/app.css'), 'utf8');
const appEntry = readFileSync(fromRoot('../../../resources/js/app.tsx'), 'utf8');
const unifiedGlass = readFileSync(fromRoot('../../../resources/css/liquid-glass-unified-surfaces.css'), 'utf8');

await test('the standalone page-glass layer is loaded after the design foundations', () => {
    const calendarImport = appCss.indexOf("@import './calendar-liquid-glass.css';");
    const unifiedImport = appCss.indexOf("@import './liquid-glass-unified-surfaces.css';");
    assert.ok(calendarImport >= 0);
    assert.ok(unifiedImport > calendarImport);
});

await test('the sample SVG distortion filter is mounted exactly once at the app root', () => {
    assert.equal((appEntry.match(/id="lenya-page-glass-distortion"/g) || []).length, 1);
    assert.match(appEntry, /baseFrequency="0\.006 0\.006"/);
    assert.match(appEntry, /numOctaves="2"/);
    assert.match(appEntry, /seed="92"/);
    assert.match(appEntry, /stdDeviation="2"/);
    assert.match(appEntry, /scale="45"/);
    assert.match(appEntry, /xChannelSelector="R"/);
    assert.match(appEntry, /yChannelSelector="G"/);
    assert.match(appEntry, /className="lenya-page-glass-filter-defs"/);
});

await test('outer cards use the supplied independent Liquid Glass shell layers', () => {
    assert.match(unifiedGlass, /--lenya-liquid-glass-card-radius:\s*28px/);
    assert.match(unifiedGlass, /--lenya-liquid-glass-card-blur:\s*18px/);
    assert.match(unifiedGlass, /inset 0 0 6px -3px rgba\(255, 255, 255, 0\.7\)/);
    assert.match(unifiedGlass, /0 0 21px -8px rgba\(255, 255, 255, 0\.3\)/);
    assert.match(unifiedGlass, /::before\s*\{[\s\S]*?box-shadow:\s*var\(--lenya-liquid-glass-card-inner-shadow\)/);
    assert.match(unifiedGlass, /::after\s*\{[\s\S]*?backdrop-filter:\s*blur\(var\(--lenya-liquid-glass-card-blur\)\)/);
    assert.match(unifiedGlass, /filter:\s*url\(#lenya-page-glass-distortion\)/);
    assert.match(unifiedGlass, /z-index:\s*10/);
    assert.match(unifiedGlass, /section\\[class\\*='-section'\\]:not\\(\\[class\\*='-heading'\\]\\)/);
});

await test('the card text hierarchy starts white and fades by semantic priority', () => {
    assert.match(unifiedGlass, /--lenya-liquid-glass-text-primary:\s*rgba\(255, 255, 255, 1\)/);
    assert.match(unifiedGlass, /--lenya-liquid-glass-text-secondary:\s*rgba\(255, 255, 255, 0\.86\)/);
    assert.match(unifiedGlass, /--lenya-liquid-glass-text-tertiary:\s*rgba\(255, 255, 255, 0\.68\)/);
    assert.match(unifiedGlass, /--lenya-liquid-glass-text-muted:\s*rgba\(255, 255, 255, 0\.48\)/);
    assert.match(unifiedGlass, /Priority 1[\s\S]*?text-primary/);
    assert.match(unifiedGlass, /Priority 2[\s\S]*?text-secondary/);
    assert.match(unifiedGlass, /Priority 3[\s\S]*?text-tertiary/);
    assert.match(unifiedGlass, /Priority 4[\s\S]*?text-muted/);
});

await test('nested metrics and quick links use the supplied translucent control treatment', () => {
    assert.match(unifiedGlass, /--lenya-liquid-glass-control-background:\s*rgba\(255, 255, 255, 0\.1\)/);
    assert.match(unifiedGlass, /--lenya-liquid-glass-control-border:\s*rgba\(255, 255, 255, 0\.2\)/);
    assert.match(unifiedGlass, /--lenya-liquid-glass-control-hover:\s*rgba\(255, 255, 255, 0\.2\)/);
    assert.match(unifiedGlass, /backdrop-filter:\s*blur\(8px\)/);
    assert.match(unifiedGlass, /\.uac-stat/);
    assert.match(unifiedGlass, /\.dashboard-quick-link/);
});

await test('the new page-card system is independent from the sidebar', () => {
    assert.doesNotMatch(unifiedGlass, /lenya-workspace-sidebar/);
    assert.doesNotMatch(unifiedGlass, /lenya-collapsed-sidebar/);
    assert.doesNotMatch(unifiedGlass, /\.lenya-workspace-nav-item/);
});

await test('existing table scrolling and UAC intensity colors are preserved', () => {
    assert.doesNotMatch(unifiedGlass, /overflow(?:-x)?:\s*hidden/);
    assert.doesNotMatch(unifiedGlass, /overflow-x:\s*auto/);
    assert.match(unifiedGlass, /\.uac-day\s*\{\s*text-shadow:\s*none;/);
});

await test('mobile, reduced-motion, reduced-transparency and browser fallbacks exist', () => {
    assert.match(unifiedGlass, /@media \(max-width:\s*48rem\)/);
    assert.match(unifiedGlass, /@media \(prefers-reduced-motion:\s*reduce\)/);
    assert.match(unifiedGlass, /@media \(prefers-reduced-transparency:\s*reduce\)/);
    assert.match(unifiedGlass, /@supports not/);
});



await test('page cards follow the supplied three-layer sample and clear legacy paints', () => {
    const finalLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Final sample parity'));
    for (const declaration of [
        'border-radius: 28px;',
        'background: transparent;',
        'background-image: none;',
        'box-shadow: 0 0 21px -8px rgba(255, 255, 255, 0.3);',
        'z-index: 0;',
        'inset 0 0 6px -3px rgba(255, 255, 255, 0.7)',
        'z-index: -1;',
        'backdrop-filter: blur(18px);',
        'filter: url(#lenya-page-glass-distortion);',
        'prefers-reduced-transparency',
        '@supports not',
    ]) {
        assert.ok(finalLayer.includes(declaration), 'missing glass declaration: ' + declaration);
    }
});

await test('white text priorities cover ordinary copy, controls and metadata', () => {
    const finalLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Final sample parity'));
    for (const value of [
        'Priority 1',
        'Priority 2',
        'Priority 3',
        'Priority 4',
        'var(--lenya-liquid-glass-text-primary)',
        'var(--lenya-liquid-glass-text-secondary)',
        'var(--lenya-liquid-glass-text-tertiary)',
        'var(--lenya-liquid-glass-text-muted)',
        'h1,',
        'p,',
        'label,',
        'small,',
        'input, select, textarea',
    ]) {
        assert.ok(finalLayer.includes(value), 'missing text priority: ' + value);
    }
});

await test('dashboard workspace action surfaces use translucent glass instead of theme-white fills', () => {
    const actionLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Nested dashboard actions'));
    for (const value of [
        '.dashboard-active-workspace-link',
        '.dashboard-profile-edit',
        '.dashboard-achievements-empty',
        'border: 1px solid rgba(255, 255, 255, 0.2);',
        'background: rgba(255, 255, 255, 0.1);',
        'background-image: none;',
        'backdrop-filter: blur(8px);',
        'background: rgba(255, 255, 255, 0.2);',
        'outline: 2px solid rgba(255, 255, 255, 0.9);',
    ]) {
        assert.ok(actionLayer.includes(value), 'missing nested dashboard glass value: ' + value);
    }
});

await test('filter forms and grouped form surfaces use a translucent glass panel', () => {
    const formLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Full glass treatment for form surfaces'));
    for (const value of [
        'form:not([class*=\'-card\']):not([class*=\'-panel\'])',
        '[class*=\'rounded-\']',
        'background-color: rgba(255, 255, 255, 0.06);',
        'backdrop-filter: blur(14px) saturate(1.08);',
        'fieldset',
    ]) {
        assert.ok(formLayer.includes(value), 'missing form panel value: ' + value);
    }
});

await test('text, date, select and textarea fields use consistent translucent controls', () => {
    const formLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Full glass treatment for form surfaces'));
    for (const value of [
        'input:not([type=\'checkbox\'])',
        'textarea',
        'select',
        'background-color: rgba(255, 255, 255, 0.08);',
        'var(--lenya-liquid-glass-text-primary)',
        '::placeholder',
        '[aria-invalid=\'true\']',
        ':focus-visible',
    ]) {
        assert.ok(formLayer.includes(value), 'missing glass field value: ' + value);
    }
});

await test('nested white utility surfaces and floating pickers are converted to glass', () => {
    const formLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Full glass treatment for form surfaces'));
    for (const value of [
        'bg-white',
        'bg-background',
        'bg-card',
        'bg-popover',
        'data-slot=\'popover-content\'',
        'data-slot=\'calendar\'',
        'data-slot=\'dialog-content\'',
        'backdrop-filter: blur(22px) saturate(1.16);',
    ]) {
        assert.ok(formLayer.includes(value), 'missing nested glass value: ' + value);
    }
});

await test('neutral calendar and tab controls are glass without replacing semantic variants', () => {
    const formLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Full glass treatment for form surfaces'));
    assert.ok(formLayer.includes('button[aria-haspopup=\'dialog\']'));
    assert.ok(formLayer.includes('button[aria-label*=\'تقویم\']'));
    assert.ok(formLayer.includes('[role=\'tab\']'));
    assert.ok(formLayer.includes('[data-slot=\'button\'][class*=\'bg-background\']'));
    assert.ok(!formLayer.includes('[data-slot=\'button\'][class*=\'bg-primary\']'));
    assert.ok(!formLayer.includes('[data-slot=\'button\'][class*=\'bg-destructive\']'));
    assert.ok(formLayer.includes('[aria-invalid=\'true\']'));
});

await test('outline buttons rendered as anchors use the explicit glass treatment on workspace pages', () => {
    const actionLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Explicit outline/neutral Button variants rendered as anchors or buttons.'));
    for (const selector of [
        "a[data-slot='button'].bg-background",
        "a[data-slot='button'].border-input",
        "button[data-slot='button'].bg-background",
        "button[data-slot='button'].border-input",
        "a[data-slot='button'].bg-secondary",
    ]) {
        assert.ok(actionLayer.includes(selector), 'missing neutral button selector: ' + selector);
    }
    for (const declaration of [
        'background: rgba(255, 255, 255, 0.1);',
        'background-image: none;',
        'border-color: rgba(255, 255, 255, 0.24);',
        'backdrop-filter: blur(10px) saturate(1.08);',
        'color: var(--lenya-liquid-glass-text-primary);',
        'text-decoration: none;',
        'background: rgba(255, 255, 255, 0.2);',
        'outline: 2px solid rgba(255, 255, 255, 0.76);',
    ]) {
        assert.ok(actionLayer.includes(declaration), 'missing outline glass declaration: ' + declaration);
    }
    assert.ok(actionLayer.includes(':not(.bg-primary):not(.bg-destructive)'));
});

await test('workspace group sections stay transparent while their cards retain individual glass', () => {
    const shellStart = unifiedGlass.indexOf('/* Card shell: transparent tint');
    const shellEnd = unifiedGlass.indexOf('/* Independent tint/inner-highlight layer', shellStart);
    assert.ok(shellStart >= 0);
    assert.ok(shellEnd > shellStart);

    const cardShell = unifiedGlass.slice(shellStart, shellEnd);
    assert.ok(cardShell.includes("section[class*='-section']:not([class*='-heading']):not(.dashboard-workspace-section)"));
    assert.ok(!cardShell.includes("section[class*='-section']:not([class*='-heading']),"));
});

await test('data-slot cards use one glass material instead of stacked legacy paints', () => {
    const layerStart = unifiedGlass.indexOf('/* One material owner for card shells.');
    const layerEnd = unifiedGlass.indexOf('/* Accessibility fallbacks:', layerStart);
    assert.ok(layerStart >= 0);
    assert.ok(layerEnd > layerStart);

    const singleMaterialLayer = unifiedGlass.slice(layerStart, layerEnd);
    for (const declaration of [
        "[data-slot='card']",
        'border: 0;',
        'background: transparent;',
        'background-image: none;',
        '-webkit-backdrop-filter: none;',
        'backdrop-filter: none;',
        ".dashboard-workspace-item:is(",
        ":has(a:hover, button:hover)",
        "box-shadow: var(--lenya-liquid-glass-card-shadow);",
    ]) {
        assert.ok(singleMaterialLayer.includes(declaration), 'missing single-surface reset: ' + declaration);
    }
});

await test('workspace grid wrappers are transparent and only the inner card keeps glass', () => {
    const wrapperLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* The grid wrapper is layout-only'));
    for (const declaration of [
        '.dashboard-workspace-grid > .dashboard-workspace-card',
        'border-radius: 0;',
        'background: transparent;',
        'background-image: none;',
        'box-shadow: none;',
        '-webkit-backdrop-filter: none;',
        'backdrop-filter: none;',
        '.dashboard-workspace-card::before',
        '.dashboard-workspace-card::after',
        'content: none;',
        '.dashboard-workspace-item::before',
        '.dashboard-workspace-item::after',
        'border-radius: inherit;',
    ]) {
        assert.ok(wrapperLayer.includes(declaration), 'missing workspace wrapper reset: ' + declaration);
    }
});

await test('all workspace category group sections stay unframed at every group position', () => {
    const groupLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Workspace category sections are structural group wrappers'));
    for (const declaration of [
        '.lenya-app-content .dashboard-workspace-section',
        'border: 0;',
        'border-radius: 0;',
        'background: transparent;',
        'background-image: none;',
        'box-shadow: none;',
        'text-shadow: none;',
        '-webkit-backdrop-filter: none;',
        'backdrop-filter: none;',
        'filter: none;',
        '.dashboard-workspace-section::before',
        '.dashboard-workspace-section::after',
        'content: none;',
        'display: none;',
    ]) {
        assert.ok(groupLayer.includes(declaration), 'missing workspace group reset: ' + declaration);
    }
    assert.ok(!groupLayer.includes(':nth-child('), 'group styling must not depend on its current position');
    assert.ok(unifiedGlass.includes('.dashboard-workspace-grid > .dashboard-workspace-card'));
    assert.ok(unifiedGlass.includes('.dashboard-workspace-item'));
});

await test('dashboard workspace grid wrappers are excluded from every generic glass-card selector', () => {
    const selector = "div[class*='-card']";
    const excludedSelector = "div[class*='-card']:not(.dashboard-workspace-card)";
    const genericCardSelectors = unifiedGlass.split(selector).length - 1;
    const excludedWrapperSelectors = unifiedGlass.split(excludedSelector).length - 1;
    assert.equal(genericCardSelectors, 40, 'review the full set if generic card selectors change');
    assert.equal(excludedWrapperSelectors, genericCardSelectors, 'every generic glass-card selector must exclude the grid wrapper');
});

await test('the workspace wrapper is neutral and the sole inner Card keeps one compact glass shell', () => {
    const wrapperLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* The grid wrapper is layout-only'));
    for (const declaration of [
        '.dashboard-experience .dashboard-workspace-grid > .dashboard-workspace-card',
        'border: 0;',
        'border-radius: 0;',
        'background: transparent;',
        'background-image: none;',
        'box-shadow: none;',
        '-webkit-backdrop-filter: none;',
        'backdrop-filter: none;',
        '.dashboard-workspace-card::before',
        '.dashboard-workspace-card::after',
        'content: none !important;',
        'display: none !important;',
        '> [data-slot=\'card\'].dashboard-workspace-item',
        'border-radius: 12px;',
        '.dashboard-workspace-item::before',
        '.dashboard-workspace-item::after',
        'border-radius: inherit;',
    ]) {
        assert.ok(wrapperLayer.includes(declaration), 'missing single-inner-card declaration: ' + declaration);
    }
});

await test('workspace toolbar and all nested controls are free of page-level glass', () => {
    const toolbarGlassSelectors = unifiedGlass.match(/^\s*\.dashboard-workspace-toolbar,\s*$/gm) || [];
    assert.equal(toolbarGlassSelectors.length, 0, 'the toolbar must not be a glass shell candidate');

    const toolbarLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Workspace filters and group wrappers are utility/layout regions'));
    for (const declaration of [
        '.dashboard-experience #workspaces > .dashboard-workspace-toolbar',
        'border: 1px solid var(--lenya-color-border) !important;',
        'background: var(--lenya-color-surface) !important;',
        'background-image: none !important;',
        'box-shadow: none !important;',
        'backdrop-filter: none !important;',
        '.dashboard-workspace-toolbar::before',
        '.dashboard-workspace-toolbar::after',
        ':where(*)',
        'background-color: transparent !important;',
        'content: none !important;',
        'display: none !important;',
        '.dashboard-search-field, .dashboard-sort-field',
        '.dashboard-filter-button',
        '.dashboard-filter-button > span',
        '.dashboard-reset-filters',
        'background-color: var(--lenya-color-surface-secondary) !important;',
        'button[data-slot=\'button\']',
        'background-color: var(--lenya-color-surface-secondary) !important;',
        'background-color: var(--lenya-color-interactive-soft) !important;',
    ]) {
        assert.ok(toolbarLayer.includes(declaration), 'missing toolbar glass reset: ' + declaration);
    }
    assert.ok(!toolbarLayer.includes('lenya-workspace-sidebar'));
});

await test('generic glass section layers exclude every workspace group wrapper', () => {
    const unexcludedGroupSections = unifiedGlass.match(
        /section\[class\*='-section'\]:not\(\[class\*='-heading'\]\)(?!:not\(\.dashboard-workspace-section\))/g,
    ) || [];
    assert.equal(unexcludedGroupSections.length, 0, 'workspace group sections must be excluded at selector source');

    const groupLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* The first and every following workspace group remain structural sections.'));
    for (const declaration of [
        '.dashboard-workspace-section',
        'border: 0 !important;',
        'background: transparent !important;',
        'box-shadow: none !important;',
        'backdrop-filter: none !important;',
        '.dashboard-workspace-section::before',
        '.dashboard-workspace-section::after',
        'content: none !important;',
        'display: none !important;',
    ]) {
        assert.ok(groupLayer.includes(declaration), 'missing workspace group reset: ' + declaration);
    }
});

