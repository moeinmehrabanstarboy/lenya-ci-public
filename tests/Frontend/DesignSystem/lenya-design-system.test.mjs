import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const appCss = readFileSync(fromRoot('../../../resources/css/app.css'), 'utf8');
const designSystem = readFileSync(
    fromRoot('../../../resources/css/lenya-design-system.css'),
    'utf8',
);

test('the Lenya design-system foundation is loaded by the primary stylesheet', () => {
    assert.match(appCss, /@import\s+['"]\.\/lenya-design-system\.css['"]/);
});

test('semantic tokens cover surfaces, content, status, typography and layout', () => {
    for (const token of [
        '--lenya-color-canvas',
        '--lenya-color-surface',
        '--lenya-color-content',
        '--lenya-color-interactive',
        '--lenya-color-success',
        '--lenya-color-warning',
        '--lenya-color-danger',
        '--lenya-font-family',
        '--lenya-line-height-body',
        '--lenya-space-4',
        '--lenya-radius-card',
        '--lenya-shadow-raised',
        '--lenya-duration-standard',
        '--lenya-breakpoint-tablet',
    ]) {
        assert.ok(designSystem.includes(token), `Missing token: ${token}`);
    }
});

test('light and dark themes define their own interactive and semantic surfaces', () => {
    assert.match(designSystem, /:root\s*\{[^}]*color-scheme:\s*light/s);
    assert.match(designSystem, /\.dark\s*\{[^}]*color-scheme:\s*dark/s);
    assert.match(designSystem, /--lenya-color-interactive-hover:/);
    assert.match(designSystem, /--lenya-color-danger:\s*var\(--destructive\)/);
});

test('motion and skeleton styles respect reduced-motion preferences', () => {
    assert.match(designSystem, /prefers-reduced-motion:\s*no-preference/);
    assert.match(designSystem, /prefers-reduced-motion:\s*reduce/);
    assert.match(designSystem, /\.lenya-skeleton--text/);
    assert.match(designSystem, /\.lenya-skeleton--avatar/);
    assert.match(designSystem, /\.lenya-skeleton--card/);
    assert.match(designSystem, /\.lenya-skeleton--row/);
    assert.doesNotMatch(designSystem, /animation:\s*[^;]*infinite[^;]*;[^}]*prefers-reduced-motion/s);
});

test('motion utilities are opt-in and avoid global page-wide animation rules', () => {
    assert.match(designSystem, /\.lenya-motion-enter/);
    assert.match(designSystem, /\.lenya-motion-fade/);
    assert.doesNotMatch(designSystem, /(^|\n)\s*\*\s*\{[^}]*animation\s*:/s);
});
