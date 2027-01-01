import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { resolve } from 'node:path';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');
const dashboard = read('resources/js/pages/dashboard.tsx');
const appShell = read('resources/js/components/app-shell.tsx');
const middleware = read('app/Http/Middleware/HandleInertiaRequests.php');
const component = read(
    'resources/js/components/dashboard/mesh-gradient-background.tsx',
);
const styles = read('resources/css/liquid-glass-dashboard.css');
const packageJson = JSON.parse(read('package.json'));
const packageLock = JSON.parse(read('package-lock.json'));

void test('the same persisted mesh is shared by every authenticated header-layout page', () => {
    assert.match(
        middleware,
        /'dashboardBackground'\s*=>\s*fn \(\)\s*=>\s*\$user !== null\s*\?\s*app\(DashboardThemeService::class\)->configurationFor\(\$user\)/,
    );
    assert.match(
        middleware,
        /'dashboardThemeStore'\s*=>\s*fn \(\)\s*=>\s*\$user !== null && \$request->routeIs\('appearance\.edit'\)\s*\?\s*app\(DashboardThemeService::class\)->storeFor\(\$user\)/,
    );
    assert.doesNotMatch(middleware, /DashboardBackgroundConfiguration::current\(\)/);
    assert.match(
        middleware,
        /use App\\Services\\Backgrounds\\DashboardThemeService;/,
    );
    assert.match(
        middleware,
        /use App\\Support\\Backgrounds\\DashboardBackgroundConfiguration;/,
    );
    assert.match(appShell, /DashboardMeshGradient/);
    assert.match(appShell, /DEFAULT_DASHBOARD_BACKGROUND/);
    assert.match(appShell, /variant === 'header'/);
    assert.match(appShell, /data-app-background=/);
    assert.match(
        appShell,
        /<DashboardMeshGradient settings=\{dashboardBackground\} \/>/,
    );
    assert.doesNotMatch(appShell, /isDashboardPage/);
    assert.doesNotMatch(dashboard, /DashboardMeshGradient/);
    assert.match(
        dashboard,
        /dashboardBackground:\s*DashboardBackgroundSettings/,
    );
    assert.match(component, /import\('@paper-design\/shaders-react'\)/);
    assert.match(component, /aria-hidden="true"/);
});

void test('the viewport layer spans the screen and stays behind the full app shell', () => {
    assert.match(
        styles,
        /\.lenya-app-shell\[data-app-background='true'\]\s*\{[\s\S]*?isolation:\s*isolate;[\s\S]*?background:\s*transparent;/,
    );
    assert.match(
        styles,
        /\.lenya-app-shell\[data-app-background='true'\] > \.dashboard-mesh-gradient\s*\{[\s\S]*?position:\s*fixed;[\s\S]*?z-index:\s*0;[\s\S]*?inset:\s*0;/,
    );
    assert.match(
        styles,
        /\.lenya-app-shell\[data-app-background='true'\] \.lenya-workspace-shell\s*\{[\s\S]*?z-index:\s*1;/,
    );
    assert.match(
        styles,
        /\.lenya-app-shell\[data-app-background='true'\] \.lenya-workspace-main\s*\{[\s\S]*?background-color:\s*transparent;/,
    );
    assert.match(
        styles,
        /\.lenya-app-shell\[data-app-background='true'\] \.lenya-app-content\s*\{[\s\S]*?background-color:\s*transparent;[\s\S]*?background-image:\s*none;/,
    );
    assert.match(
        styles,
        /\.dashboard-experience\s*\{[\s\S]*?background:\s*transparent;/,
    );
    assert.doesNotMatch(
        styles,
        /\.dashboard-experience > \.dashboard-mesh-gradient/,
    );
});

void test('light and dark mesh styling uses the already-initialized document theme', () => {
    assert.doesNotMatch(component, /useState<DashboardTheme>/);
    assert.doesNotMatch(component, /data-theme=\{theme\}/);
    assert.match(styles, /html\.dark \.dashboard-mesh-gradient__fallback/);
    assert.match(styles, /html\.dark \.dashboard-mesh-gradient__wash/);
});

void test('reduced motion and pixel limits are respected by the shader', () => {
    assert.match(component, /prefers-reduced-motion: reduce/);
    assert.match(
        component,
        /const shouldRenderShader = mounted && !reducedMotion && pageVisible/,
    );
    assert.match(component, /maxPixelCount=\{1_500_000\}/);
    assert.match(component, /document\.visibilityState === 'visible'/);
    assert.match(component, /minPixelRatio=\{1\}/);
    assert.match(styles, /@keyframes lenya-mesh-canvas-reveal/);
    assert.match(styles, /animation: lenya-mesh-canvas-reveal 1100ms/);
    assert.match(styles, /@media \(prefers-reduced-motion: reduce\)/);
});

void test('the mesh gradient has a visible fallback before and after the shader loads', () => {
    assert.match(
        component,
        /<div className="dashboard-mesh-gradient__fallback" \/>/,
    );
    assert.match(component, /<Suspense fallback=\{null\}>/);
    assert.match(component, /ShaderErrorBoundary/);
    assert.match(
        styles,
        /\.dashboard-mesh-gradient__fallback\s*\{[\s\S]*?radial-gradient/,
    );
});

void test('the platform-admin preview keeps its local mesh layer', () => {
    assert.match(
        styles,
        /\.admin-background-preview > \.dashboard-mesh-gradient\s*\{[\s\S]*?position:\s*absolute;/,
    );
});

void test('the installed shader version is pinned and consistent in the npm lockfile', () => {
    const version = '0.0.78';
    const reactShader =
        packageLock.packages['node_modules/@paper-design/shaders-react'];
    const coreShader =
        packageLock.packages['node_modules/@paper-design/shaders'];

    assert.equal(
        packageJson.dependencies['@paper-design/shaders-react'],
        version,
    );
    assert.equal(
        packageLock.packages[''].dependencies['@paper-design/shaders-react'],
        version,
    );
    assert.equal(reactShader.version, version);
    assert.equal(coreShader.version, version);
    assert.equal(reactShader.dependencies['@paper-design/shaders'], version);
    assert.ok(reactShader.integrity);
    assert.ok(coreShader.integrity);
    assert.ok(
        packageJson.scripts['test:frontend:contracts'].includes(
            'tests/Frontend/Dashboard/mesh-gradient-background.test.mjs',
        ),
    );
});
