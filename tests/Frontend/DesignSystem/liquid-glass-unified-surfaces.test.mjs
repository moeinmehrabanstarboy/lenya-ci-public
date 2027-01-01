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
    assert.match(finalLayer, /border-radius:\\s*28px/);
    assert.match(finalLayer, /background:\\s*transparent/);
    assert.match(finalLayer, /background-image:\\s*none/);
    assert.match(finalLayer, /box-shadow:\\s*0 0 21px -8px rgba\\(255, 255, 255, 0\\.3\\)/);
    assert.match(finalLayer, /::before\\s*\\{[\\s\\S]*?z-index:\\s*0[\\s\\S]*?inset 0 0 6px -3px rgba\\(255, 255, 255, 0\\.7\\)/);
    assert.match(finalLayer, /::after\\s*\\{[\\s\\S]*?z-index:\\s*-1[\\s\\S]*?backdrop-filter:\\s*blur\\(18px\\)[\\s\\S]*?filter:\\s*url\\(#lenya-page-glass-distortion\\)/);
    assert.match(finalLayer, /prefers-reduced-transparency/);
    assert.match(finalLayer, /@supports not/);
    assert.match(finalLayer, /section\\[class\\*='-section'\\]:not\\(\\[class\\*='-heading'\\]\\)/);
});

await test('white text priorities cover ordinary copy, controls and metadata', () => {
    const finalLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Final sample parity'));
    assert.match(finalLayer, /Priority 1[\\s\\S]*?text-primary/);
    assert.match(finalLayer, /Priority 2[\\s\\S]*?text-secondary/);
    assert.match(finalLayer, /Priority 3[\\s\\S]*?text-tertiary/);
    assert.match(finalLayer, /Priority 4[\\s\\S]*?text-muted/);
    assert.match(finalLayer, /h1,[\\s\\S]*?h6,[\\s\\S]*?strong,[\\s\\S]*?button/);
    assert.match(finalLayer, /p,[\\s\\S]*?a,[\\s\\S]*?td/);
    assert.match(finalLayer, /label,[\\s\\S]*?dt,[\\s\\S]*?th/);
    assert.match(finalLayer, /small,[\\s\\S]*?time,[\\s\\S]*?timestamp/);
    assert.match(finalLayer, /input,[\\s\\S]*?textarea/);
});


await test('dashboard workspace action surfaces use translucent glass instead of theme-white fills', () => {
    const actionLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Nested dashboard actions'));
    for (const selector of [
        '.dashboard-active-workspace-link',
        '.dashboard-profile-edit',
        '.dashboard-achievements-empty',
    ]) {
        assert.ok(actionLayer.includes(selector), `missing nested glass surface: ${selector}`);
    }
    assert.match(actionLayer, /border:\\s*1px solid rgba\\(255, 255, 255, 0\\.2\\)/);
    assert.match(actionLayer, /background:\\s*rgba\\(255, 255, 255, 0\\.1\\)/);
    assert.match(actionLayer, /background-image:\\s*none/);
    assert.match(actionLayer, /backdrop-filter:\\s*blur\\(8px\\)/);
    assert.match(actionLayer, /:is\\(:hover, :focus-visible\\)[\\s\\S]*?background:\\s*rgba\\(255, 255, 255, 0\\.2\\)/);
});

await test('filter forms and grouped form surfaces use a translucent glass panel', () => {
    const formLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Full glass treatment for form surfaces'));
    assert.match(formLayer, /form:not\(\[class\*='-card'\]\):not\(\[class\*='-panel'\]\)/);
    assert.match(formLayer, /\[class\*='rounded-'\]/);
    assert.match(formLayer, /background-color:\s*rgba\(255, 255, 255, 0\.06\)/);
    assert.match(formLayer, /backdrop-filter:\s*blur\(14px\) saturate\(1\.08\)/);
    assert.match(formLayer, /fieldset/);
});

await test('text, date, select and textarea fields use consistent translucent controls', () => {
    const formLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Full glass treatment for form surfaces'));
    assert.match(formLayer, /input:not\(\[type='checkbox'\]\)/);
    assert.match(formLayer, /textarea/);
    assert.match(formLayer, /select/);
    assert.match(formLayer, /background-color:\s*rgba\(255, 255, 255, 0\.08\)/);
    assert.match(formLayer, /color:\s*var\(--lenya-liquid-glass-text-primary\)/);
    assert.match(formLayer, /::placeholder/);
    assert.match(formLayer, /\[aria-invalid='true'\]/);
    assert.match(formLayer, /:focus-visible/);
});

await test('nested white utility surfaces and floating pickers are converted to glass', () => {
    const formLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Full glass treatment for form surfaces'));
    assert.match(formLayer, /bg-white/);
    assert.match(formLayer, /bg-background/);
    assert.match(formLayer, /bg-card/);
    assert.match(formLayer, /data-slot='popover-content'/);
    assert.match(formLayer, /data-slot='calendar'/);
    assert.match(formLayer, /data-slot='dialog-content'/);
    assert.match(formLayer, /backdrop-filter:\s*blur\(22px\) saturate\(1\.16\)/);
});

await test('neutral calendar and tab controls are glass while semantic action states are preserved', () => {
    const formLayer = unifiedGlass.slice(unifiedGlass.lastIndexOf('/* Full glass treatment for form surfaces'));
    assert.match(formLayer, /button\[aria-haspopup='dialog'\]/);
    assert.match(formLayer, /button\[aria-label\*='تقویم'\]/);
    assert.match(formLayer, /\[role='tab'\]/);
    assert.doesNotMatch(formLayer, /\\[data-slot='button'\\]\\[class\\*='bg-primary'\\]/);
    assert.doesNotMatch(formLayer, /\\[data-slot='button'\\]\\[class\\*='bg-destructive'\\]/);
    assert.match(formLayer, /\\[aria-invalid='true'\\]/);
});
