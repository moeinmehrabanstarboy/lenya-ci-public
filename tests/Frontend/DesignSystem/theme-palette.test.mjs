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
const alertComponent = readFileSync(
    fromRoot('../../../resources/js/components/ui/alert.tsx'),
    'utf8',
);
const buttonComponent = readFileSync(
    fromRoot('../../../resources/js/components/ui/button.tsx'),
    'utf8',
);
const app = readFileSync(fromRoot('../../../resources/js/app.tsx'), 'utf8');
const appCss = readFileSync(fromRoot('../../../resources/css/app.css'), 'utf8');
const appearance = readFileSync(
    fromRoot('../../../resources/js/pages/settings/appearance.tsx'),
    'utf8',
);
const appearanceDensity = readFileSync(
    fromRoot('../../../resources/js/components/appearance-density.tsx'),
    'utf8',
);
const densityService = readFileSync(
    fromRoot('../../../app/Services/UserPreferences/UserPreferenceService.php'),
    'utf8',
);
const densityRequest = readFileSync(
    fromRoot(
        '../../../app/Http/Requests/Settings/UpdateDensityPreferenceRequest.php',
    ),
    'utf8',
);
const densityController = readFileSync(
    fromRoot(
        '../../../app/Http/Controllers/Settings/UpdateDensityPreferenceController.php',
    ),
    'utf8',
);
const densityRoutes = readFileSync(
    fromRoot('../../../routes/settings.php'),
    'utf8',
);
const densityDashboard = readFileSync(
    fromRoot('../../../resources/js/pages/dashboard.tsx'),
    'utf8',
);
const densityLocale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const densityCss = readFileSync(
    fromRoot('../../../resources/css/lenya-theme-palettes.css'),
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
    assert.match(
        paletteCss,
        /\.lenya-palette-option\s*\{[^}]*min-height:\s*4\.25rem;/s,
    );
    assert.match(
        paletteCss,
        /\.lenya-palette-option:focus-visible\s*\{[^}]*outline:\s*2px solid var\(--lenya-color-interactive\)/s,
    );
    assert.match(paletteComponent, /aria-pressed=\{selected\}/);
    assert.match(paletteComponent, /type="button"/);
    assert.match(paletteComponent, /updatePalette\(value\)/);
    assert.match(paletteComponent, /selectPalette\(option\.value\)/);
});

void test('account-scoped dashboard density is accessible, localized and spacing-only', () => {
    assert.ok(appearance.includes('<AppearanceDensity />'));
    assert.ok(
        densityService.includes(
            "public const DENSITIES = ['comfortable', 'compact']",
        ),
    );
    assert.ok(densityService.includes("'density' => 'comfortable'"));
    assert.ok(densityService.includes("['palette', 'locale', 'density']"));
    assert.ok(
        densityRequest.includes('Rule::in(UserPreferenceService::DENSITIES)'),
    );
    assert.ok(
        densityController.includes(
            '$preferences->update($user, $request->validated())',
        ),
    );
    assert.ok(densityRoutes.includes('settings.preferences.density.update'));
    assert.match(
        densityDashboard,
        /data-density=\{\s*uxPreferences\?\.density === 'compact'/,
    );
    assert.match(appearanceDensity, /role="group"/);
    assert.ok(appearanceDensity.includes('aria-pressed={selected}'));
    assert.ok(appearanceDensity.includes('aria-busy={isSaving}'));
    assert.match(appearanceDensity, /role="status"/);
    assert.match(appearanceDensity, /X-CSRF-TOKEN/);
    assert.ok(appearanceDensity.includes("credentials: 'same-origin'"));
    assert.ok(appearanceDensity.includes('setDensity(value)'));
    assert.ok(!appearanceDensity.includes('localStorage'));
    assert.ok(!appearanceDensity.includes('document.cookie'));
    assert.ok(
        densityCss.includes(".dashboard-experience[data-density='compact']"),
    );

    const compactRules =
        densityCss.split(
            '/* Compact mode reduces dashboard whitespace without removing content or shrinking controls. */',
        )[1] ?? '';
    assert.notEqual(compactRules, '');
    assert.ok(!compactRules.includes('display: none'));
    assert.ok(!compactRules.includes('font-size:'));
    assert.ok(!compactRules.includes('min-height:'));

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = densityLocale.indexOf('    ' + language + ': {');
        assert.notEqual(start, -1, language);
        const nextLocale = ['fa', 'en', 'zh', 'fr', 'ru']
            .map((candidate) =>
                densityLocale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start)
            .sort((left, right) => left - right)[0];
        const dictionary = densityLocale.slice(
            start,
            nextLocale > 0 ? nextLocale : densityLocale.length,
        );
        for (const key of [
            'appearance.densityTitle',
            'appearance.densityDescription',
            'appearance.densityLabel',
            'appearance.densityComfortable',
            'appearance.densityCompact',
            'appearance.densitySaved',
            'appearance.densityFailed',
        ]) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});

function readOklchDeclaration(source, selector, property) {
    const selectorStart = source.indexOf(selector);
    assert.notEqual(selectorStart, -1, `Missing CSS selector: ${selector}`);

    const blockStart = source.indexOf('{', selectorStart);
    const blockEnd = source.indexOf('}', blockStart);
    assert.ok(blockStart >= 0 && blockEnd > blockStart);

    const block = source.slice(blockStart + 1, blockEnd);
    const declarationStart = block.indexOf(`--${property}:`);
    assert.notEqual(
        declarationStart,
        -1,
        `Missing --${property} in ${selector}`,
    );

    const colorStart = block.indexOf('oklch(', declarationStart);
    const colorEnd = block.indexOf(')', colorStart);
    assert.ok(colorStart >= 0 && colorEnd > colorStart);

    const components = block
        .slice(colorStart + 'oklch('.length, colorEnd)
        .trim()
        .split(' ')
        .filter((component) => component.length > 0)
        .slice(0, 3)
        .map(Number);

    assert.equal(components.length, 3);
    assert.ok(components.every(Number.isFinite));

    return components;
}

function oklchToLinearSrgb([lightness, chroma, hue]) {
    const angle = (hue * Math.PI) / 180;
    const a = chroma * Math.cos(angle);
    const b = chroma * Math.sin(angle);

    const l = Math.pow(lightness + 0.3963377774 * a + 0.2158037573 * b, 3);
    const m = Math.pow(lightness - 0.1055613458 * a - 0.0638541728 * b, 3);
    const s = Math.pow(lightness - 0.0894841775 * a - 1.291485548 * b, 3);

    const linear = [
        4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
        -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
        -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
    ];

    // The browser gamut-maps tiny out-of-sRGB OKLCH excursions.
    return linear.map((channel) => Math.min(1, Math.max(0, channel)));
}

function relativeLuminance(rgb) {
    return 0.2126 * rgb[0] + 0.7152 * rgb[1] + 0.0722 * rgb[2];
}

function contrastRatio(first, second) {
    const firstLuminance = relativeLuminance(oklchToLinearSrgb(first));
    const secondLuminance = relativeLuminance(oklchToLinearSrgb(second));
    const lighter = Math.max(firstLuminance, secondLuminance);
    const darker = Math.min(firstLuminance, secondLuminance);

    return (lighter + 0.05) / (darker + 0.05);
}

void test('accent palettes meet WCAG contrast for primary text and keyboard focus in light and dark modes', () => {
    for (const palette of ['orange', 'blue', 'green', 'red']) {
        for (const mode of ['light', 'dark']) {
            const paletteSelector =
                mode === 'dark'
                    ? `:root.dark[data-lenya-palette='${palette}']`
                    : `:root[data-lenya-palette='${palette}']`;
            const baseSelector = mode === 'dark' ? '.dark {' : ':root {';
            const primary = readOklchDeclaration(
                paletteCss,
                paletteSelector,
                'primary',
            );
            const foreground = readOklchDeclaration(
                paletteCss,
                paletteSelector,
                'primary-foreground',
            );
            const background = readOklchDeclaration(
                appCss,
                baseSelector,
                'background',
            );

            const textContrast = contrastRatio(primary, foreground);
            // The real focus outline uses --lenya-color-interactive,
            // which resolves to --primary for each accent palette.
            const focusContrast = contrastRatio(primary, background);

            assert.ok(
                textContrast >= 4.5,
                `${palette} ${mode} primary text contrast is ${textContrast.toFixed(2)}:1`,
            );
            assert.ok(
                focusContrast >= 3,
                `${palette} ${mode} focus indicator contrast is ${focusContrast.toFixed(2)}:1`,
            );
        }
    }
});

void test('destructive alerts and buttons meet WCAG AA contrast on their actual surfaces', () => {
    assert.doesNotMatch(alertComponent, /text-destructive-foreground\/80/);
    assert.match(
        alertComponent,
        /\*:data-\[slot=alert-description\]:text-destructive-foreground(?!\/)/,
    );
    assert.match(buttonComponent, /bg-destructive text-white/);
    for (const [mode, baseSelector] of [
        ['light', ':root {'],
        ['dark', '.dark {'],
    ]) {
        const foreground = readOklchDeclaration(
            appCss,
            baseSelector,
            'destructive-foreground',
        );
        const destructive = readOklchDeclaration(
            appCss,
            baseSelector,
            'destructive',
        );
        for (const surface of ['background', 'card', 'popover', 'sidebar']) {
            const surfaceColor = readOklchDeclaration(
                appCss,
                baseSelector,
                surface,
            );
            const textContrast = contrastRatio(foreground, surfaceColor);
            assert.ok(
                textContrast >= 4.5,
                mode +
                    ' destructive alert text on ' +
                    surface +
                    ' is ' +
                    textContrast.toFixed(2) +
                    ':1',
            );
        }
        const buttonContrast = contrastRatio([1, 0, 0], destructive);
        assert.ok(
            buttonContrast >= 4.5,
            mode +
                ' destructive button label is ' +
                buttonContrast.toFixed(2) +
                ':1',
        );
    }
});
