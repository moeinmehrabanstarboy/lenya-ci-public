import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const read = (path) => readFileSync(fromRoot(path), 'utf8');
const routes = read('../../../routes/growth.php');
const settingsRoutes = read('../../../routes/settings.php');
const middleware = read('../../../app/Http/Middleware/HandleInertiaRequests.php');
const themeService = read('../../../app/Services/Backgrounds/DashboardThemeService.php');
const navigation = read('../../../resources/js/components/app-workspace-navigation.tsx');
const page = read('../../../resources/js/pages/admin/growth/backgrounds/index.tsx');
const mesh = read('../../../resources/js/components/dashboard/mesh-gradient-background.tsx');
const dashboard = read('../../../resources/js/pages/dashboard.tsx');
const controller = read('../../../app/Http/Controllers/PlatformAdmin/PlatformBackgroundController.php');
const locale = read('../../../resources/js/lib/locale.ts');
const packageJson = JSON.parse(read('../../../package.json'));

void test('background themes are user-managed and the legacy admin entry redirects to appearance', () => {
    assert.doesNotMatch(navigation, /href: '\/admin\/growth\/backgrounds'/);
    assert.match(routes, /Route::prefix\('admin\/growth'\)[\s\S]*EnsureGrowthPlatformAdmin::class/);
    assert.match(routes, /Route::redirect\('\/backgrounds', '\/settings\/appearance'\)/);
    assert.doesNotMatch(routes, /Route::patch\('\/backgrounds'/);
    assert.match(settingsRoutes, /DashboardThemePreferenceController::class, 'update'/);
    assert.match(settingsRoutes, /DashboardThemePreferenceController::class, 'unlock'/);
    assert.match(middleware, /DashboardThemeService::class\)->configurationFor\(\$user\)/);
    assert.match(themeService, /private const THEMES/);
    assert.match(themeService, /dashboard-theme-unlock:/);
    for (const key of [
        'dashboardTheme.title', 'dashboardTheme.description', 'dashboardTheme.balance',
        'dashboardTheme.unlock', 'dashboardTheme.select', 'dashboardTheme.selected',
        'dashboardTheme.processing', 'dashboardTheme.insufficient',
        'dashboardTheme.theme.default', 'dashboardTheme.theme.ink',
        'dashboardTheme.theme.purple', 'dashboardTheme.theme.beach',
        'dashboardTheme.theme.aurora', 'dashboardTheme.theme.ember',
    ]) {
        assert.equal(locale.split("'" + key + "':").length - 1, 5, key + ' must be translated in all five locales');
    }
});

void test('the admin editor exposes presets, live preview, colors, shader parameters, grain and transforms', () => {
    for (const key of [
        'adminBackgrounds.preview', 'adminBackgrounds.presets', 'adminBackgrounds.colorCount',
        'adminBackgrounds.speed', 'adminBackgrounds.scale', 'adminBackgrounds.distortion',
        'adminBackgrounds.swirl', 'adminBackgrounds.grainMixer', 'adminBackgrounds.grainOverlay',
        'adminBackgrounds.offsetX', 'adminBackgrounds.offsetY', 'adminBackgrounds.rotation',
        'adminBackgrounds.enabled',
    ]) assert.ok(page.includes(key), 'missing editor control ' + key);

    assert.match(page, /form\.patch\('\/admin\/growth\/backgrounds'/);
    assert.match(controller, /public function update\\(Request \\$request\\): RedirectResponse/);
    assert.match(controller, /PlatformBackgroundSetting::query\\(\\)->updateOrCreate\\(/);
    assert.match(page, /<DashboardMeshGradient settings=\{form\.data\} \/>/);
    assert.match(page, /aria-pressed=\{form\.data\.preset === preset\}/);
    assert.match(page, /type="color"/);
    assert.match(page, /type="range"/);
    assert.match(page, /setupRequired/);
});

void test('the personal theme catalog drives the shared dashboard shader independently of subscription state', () => {
    assert.match(dashboard, /dashboardBackground:\s*DashboardBackgroundSettings/);
    assert.match(dashboard, /<DashboardMeshGradient settings=\{dashboardBackground\} \/>/);
    assert.match(middleware, /DashboardThemeService::class\)->configurationFor\(\$user\)/);
    assert.match(themeService, /\$this->points->debit\(/);
    assert.match(themeService, /'dashboard_themes_unlocked'/);
    assert.match(themeService, /'dashboard_theme'/);
    assert.doesNotMatch(routes, /backgrounds\.update/);
    for (const prop of ['colors', 'speed', 'scale', 'distortion', 'swirl', 'grainMixer', 'grainOverlay', 'offsetX', 'offsetY', 'rotation']) {
        assert.match(mesh, new RegExp(prop + '=\\{settings\\.' + prop + '\\}'));
    }
    assert.match(mesh, /maxPixelCount=\{1_500_000\}/);
});

void test('navigation and editor messages are translated for all five locales', () => {
    for (const key of [
        'navigation.adminBackgrounds', 'adminBackgrounds.title', 'adminBackgrounds.description',
        'adminBackgrounds.enabled', 'adminBackgrounds.preview', 'adminBackgrounds.presets',
        'adminBackgrounds.colors', 'adminBackgrounds.colorCount', 'adminBackgrounds.parameters',
        'adminBackgrounds.speed', 'adminBackgrounds.scale', 'adminBackgrounds.distortion',
        'adminBackgrounds.swirl', 'adminBackgrounds.grain', 'adminBackgrounds.grainMixer',
        'adminBackgrounds.grainOverlay', 'adminBackgrounds.transform', 'adminBackgrounds.offsetX',
        'adminBackgrounds.offsetY', 'adminBackgrounds.rotation', 'adminBackgrounds.save',
        'adminBackgrounds.saved', 'adminBackgrounds.reset', 'adminBackgrounds.setupRequired',
        'adminBackgrounds.performanceHint',
    ]) {
        assert.equal(locale.split("'" + key + "':").length - 1, 5, key + ' must be translated in fa/en/zh/fr/ru');
    }
    assert.ok(packageJson.scripts['test:frontend:contracts'].includes('tests/Frontend/PlatformAdmin/background-manager.test.mjs'));
});
