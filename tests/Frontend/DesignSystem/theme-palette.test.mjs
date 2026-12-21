import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const paletteHook = readFileSync(
    fromRoot('../../../resources/js/hooks/use-lenya-palette.ts'),
    'utf8',
);
const paletteComponent = readFileSync(
    fromRoot('../../../resources/js/components/appearance-palette.tsx'),
    'utf8',
);
const paletteCss = readFileSync(
    fromRoot('../../../resources/css/lenya-theme-palettes.css'),
    'utf8',
);
const app = readFileSync(fromRoot('../../../resources/js/app.tsx'), 'utf8');
const appCss = readFileSync(fromRoot('../../../resources/css/app.css'), 'utf8');
const appearance = readFileSync(
    fromRoot('../../../resources/js/pages/settings/appearance.tsx'),
    'utf8',
);

void test('palette preferences use an explicit whitelist and safe browser persistence', () => {
    for (const palette of ['default', 'orange', 'blue', 'green', 'red']) {
        assert.ok(paletteHook.includes(`'${palette}'`));
    }

    // The default palette intentionally preserves the existing Lenya brand.
    assert.doesNotMatch(paletteCss, /data-lenya-palette=['"]default['"]/);
    for (const palette of ['orange', 'blue', 'green', 'red']) {
        assert.ok(paletteCss.includes(`data-lenya-palette='${palette}'`));
    }

    assert.match(paletteHook, /isPalette\(stored\) \? stored : 'default'/);
    assert.match(paletteHook, /localStorage\.setItem\(STORAGE_KEY, palette\)/);
    assert.match(paletteHook, /SameSite=Lax/);
    assert.match(paletteHook, /addEventListener\('storage'/);
    assert.match(paletteHook, /dataset\.lenyaPalette = palette/);
    assert.match(
        paletteHook,
        /readServerPalette\(\) \?\? readStoredPalette\(\)/,
    );
    assert.match(paletteHook, /fetch\('\/settings\/preferences\/palette'/);
    assert.match(paletteHook, /X-CSRF-TOKEN/);
});

void test('the palette bootstrap runs with the existing light/dark theme initialization', () => {
    assert.match(
        app,
        /import \{ initializeLenyaPalette \} from '@\/hooks\/use-lenya-palette'/,
    );
    assert.match(app, /initializeTheme\(\);\s*initializeLenyaPalette\(\);/);
    assert.match(appCss, /@import '\.\/lenya-theme-palettes\.css'/);
});

void test('all color variants provide light and dark semantic tokens', () => {
    for (const palette of ['orange', 'blue', 'green', 'red']) {
        assert.match(
            paletteCss,
            new RegExp(
                `:root\\[data-lenya-palette=['"]${palette}['"]\\]\\s*\\{[^}]*--primary:`,
                's',
            ),
        );
        assert.match(
            paletteCss,
            new RegExp(
                `:root\\.dark\\[data-lenya-palette=['"]${palette}['"]\\]\\s*\\{[^}]*--primary:`,
                's',
            ),
        );
    }

    assert.match(paletteCss, /prefers-reduced-motion:\s*reduce/);
    assert.match(paletteCss, /:active:not\(\s*:disabled\s*\)/s);
});

void test('settings palette controls are keyboard-operable and announce the selected color', () => {
    assert.match(appearance, /<AppearancePalette \/>/);
    assert.match(paletteComponent, /role="group"/);
    assert.match(paletteComponent, /aria-pressed=\{selected\}/);
    assert.match(paletteComponent, /type="button"/);
    assert.match(paletteComponent, /updatePalette\(value\)/);
    assert.match(paletteComponent, /selectPalette\(option\.value\)/);
});
