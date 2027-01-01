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

await test('the unified glass layer is loaded after the existing glass foundations', () => {
    const calendarImport = appCss.indexOf("@import './calendar-liquid-glass.css';");
    const unifiedImport = appCss.indexOf("@import './liquid-glass-unified-surfaces.css';");

    assert.ok(calendarImport >= 0);
    assert.ok(unifiedImport > calendarImport);
});

await test('semantic and custom card surfaces share a translucent chromatic material', () => {
    assert.match(unifiedGlass, /\[data-slot='card'\]/);
    assert.match(unifiedGlass, /article\[class\*='-card'\]/);
    assert.match(unifiedGlass, /section\[class\*='-card'\]/);
    assert.match(unifiedGlass, /div\[class\*='-card'\]/);
    assert.match(unifiedGlass, /backdrop-filter:\s*blur\(var\(--lenya-glass-blur-surface\)\)/);
    assert.match(unifiedGlass, /--lenya-glass-ambient-cyan/);
    assert.match(unifiedGlass, /--lenya-glass-ambient-violet/);
});

await test('card titles, descriptions and labels use readable semantic colors', () => {
    assert.match(unifiedGlass, /--lenya-readable-secondary/);
    assert.match(unifiedGlass, /\[data-slot='card-title'\]/);
    assert.match(unifiedGlass, /\[data-slot='card-description'\]/);
    assert.match(unifiedGlass, /color:\s*var\(--lenya-color-content\)/);
    assert.match(unifiedGlass, /opacity:\s*1/);
});

await test('the activity journey receives the chromatic glass treatment and clear typography', () => {
    assert.match(unifiedGlass, /\.lenya-app-content \.uac-card/);
    assert.match(unifiedGlass, /\.uac-heading h2/);
    assert.match(unifiedGlass, /\.uac-heading p/);
    assert.match(unifiedGlass, /\.uac-stat strong/);
    assert.match(unifiedGlass, /\.uac-calendar-scroll/);
    assert.match(unifiedGlass, /\.uac-range-picker button\[aria-pressed='true'\]/);
});

await test('responsive, reduced-motion and no-backdrop-filter fallbacks are present', () => {
    assert.match(unifiedGlass, /@media \(max-width:\s*48rem\)/);
    assert.match(unifiedGlass, /@media \(prefers-reduced-motion:\s*reduce\)/);
    assert.match(unifiedGlass, /@supports not/);
});
