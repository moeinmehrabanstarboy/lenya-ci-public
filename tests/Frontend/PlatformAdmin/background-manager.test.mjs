import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const read = (path) => readFileSync(fromRoot(path), 'utf8');
const routes = read('../../../routes/growth.php');
const navigation = read('../../../resources/js/components/app-workspace-navigation.tsx');
const page = read('../../../resources/js/pages/admin/growth/backgrounds/index.tsx');
const mesh = read('../../../resources/js/components/dashboard/mesh-gradient-background.tsx');
const dashboard = read('../../../resources/js/pages/dashboard.tsx');
const controller = read('../../../app/Http/Controllers/PlatformAdmin/PlatformBackgroundController.php');
const locale = read('../../../resources/js/lib/locale.ts');
const packageJson = JSON.parse(read('../../../package.json'));

void test('background manager is linked only inside the platform-admin navigation catalog', () => {
    assert.match(navigation, /href: '\/admin\/growth\/backgrounds'/);
    assert.match(navigation, /title: 'navigation\.adminBackgrounds'/);
    assert.match(navigation, /\{growth\.isPlatformAdmin && \(/);
    assert.match(routes, /Route::prefix\('admin\/growth'\)[\s\S]*EnsureGrowthPlatformAdmin::class/);
    assert.match(routes, /Route::get\('\/backgrounds',[\s\S]*PlatformBackgroundController::class/);
    assert.match(routes, /Route::patch\('\/backgrounds',[\s\S]*PlatformBackgroundController::class/);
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
    assert.match(page, /<DashboardMeshGradient settings=\{form\.data\} \/>/);
    assert.match(page, /aria-pressed=\{form\.data\.preset === preset\}/);
    assert.match(page, /type="color"/);
    assert.match(page, /type="range"/);
    assert.match(page, /setupRequired/);
});

void test('saved global settings feed the dashboard shader rather than remaining admin-only preview state', () => {
    assert.match(dashboard, /dashboardBackground:\s*DashboardBackgroundSettings/);
    assert.match(dashboard, /<DashboardMeshGradient settings=\{dashboardBackground\} \/>/);
    assert.match(controller, /PlatformBackgroundSetting::query\(\)->updateOrCreate/);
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
