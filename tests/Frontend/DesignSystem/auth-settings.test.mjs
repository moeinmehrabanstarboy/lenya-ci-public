import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const authLayout = readFileSync(
    fromRoot('../../../resources/js/layouts/auth/auth-simple-layout.tsx'),
    'utf8',
);
const settingsLayout = readFileSync(
    fromRoot('../../../resources/js/layouts/settings/layout.tsx'),
    'utf8',
);
const designSystem = readFileSync(
    fromRoot('../../../resources/css/lenya-design-system.css'),
    'utf8',
);

void test('authentication layout uses the shared Lenya surface and a labelled heading', () => {
    assert.match(authLayout, /lenya-auth-shell/);
    assert.match(authLayout, /lenya-auth-panel/);
    assert.match(authLayout, /aria-labelledby="lenya-auth-title"/);
    assert.match(authLayout, /id="lenya-auth-title"/);
    assert.match(authLayout, /aria-label="Lenya — بازگشت به صفحه اصلی لنیا"/);
    assert.match(designSystem, /\.lenya-auth-panel\s*\{/);
});

void test('settings navigation exposes the current page and preserves named routes', () => {
    assert.ok(settingsLayout.includes('aria-current={'));
    assert.ok(settingsLayout.includes("active ? 'page' : undefined"));
    assert.match(settingsLayout, /isCurrentOrParentUrl\(item\.href\)/);
    assert.match(settingsLayout, /editSecurity\(\)/);
    assert.match(settingsLayout, /editAppearance\(\)/);
    assert.match(settingsLayout, /edit\(\)/);
    assert.match(designSystem, /\.lenya-settings-link\[aria-current='page'\]/);
});

void test('authentication and settings styles use semantic tokens and reduced-motion-safe transitions', () => {
    for (const token of [
        '--lenya-color-canvas',
        '--lenya-color-surface',
        '--lenya-color-content',
        '--lenya-color-interactive',
        '--lenya-radius-sheet',
        '--lenya-duration-fast',
    ]) {
        assert.ok(
            designSystem.includes(token),
            `Missing semantic token: ${token}`,
        );
    }

    assert.match(designSystem, /\.lenya-auth-shell/);
    assert.match(designSystem, /\.lenya-settings-layout/);
    assert.match(designSystem, /prefers-reduced-motion:\s*reduce/);
});
