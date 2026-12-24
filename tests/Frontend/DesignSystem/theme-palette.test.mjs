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
    assert.ok(
        densityDashboard.includes(
            "data-density={uxPreferences?.density === 'compact'",
        ),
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
