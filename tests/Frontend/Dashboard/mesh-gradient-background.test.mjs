import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { resolve } from 'node:path';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');
const dashboard = read('resources/js/pages/dashboard.tsx');
const appShell = read('resources/js/components/app-shell.tsx');
const appContent = read('resources/js/components/app-content.tsx');
const component = read(
    'resources/js/components/dashboard/mesh-gradient-background.tsx',
);
const styles = read('resources/css/liquid-glass-dashboard.css');
const shellStyles = read('resources/css/liquid-glass-shell.css');
const packageJson = JSON.parse(read('package.json'));
const packageLock = JSON.parse(read('package-lock.json'));

void test('the Paper mesh shader is mounted once at the dashboard application shell', () => {
    assert.match(
        appShell,
        /import DashboardMeshGradient,\s*\{[\s\S]*?DashboardBackgroundSettings/,
    );
    assert.match(
        appShell,
        /<DashboardMeshGradient settings=\{dashboardBackground\} \/>/,
    );
    assert.match(appShell, /has-dashboard-background/);
    assert.doesNotMatch(dashboard, /<DashboardMeshGradient/);
    assert.match(
        dashboard,
        /className="dashboard-experience space-y-8 p-4 sm:p-6 lg:p-8"/,
    );
    assert.match(appContent, /isDashboardRoute = currentPath/);
    assert.match(appContent, /max-w-none/);
});

void test('mesh colors follow the active light or dark appearance', () => {
    assert.match(component, /new MutationObserver\(syncEnvironment\)/);
    assert.match(component, /classList\.contains\('dark'\)/);
    assert.match(component, /data-theme=\{theme\}/);
    assert.match(styles, /data-theme='dark'/);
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
    assert.match(styles, /@media \(prefers-reduced-motion: reduce\)/);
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

void test('the mesh gradient has a visible fallback before and after the shader loads', () => {
    assert.match(
        component,
        /<div className="dashboard-mesh-gradient__fallback" \/>/,
    );
    assert.match(component, /<Suspense fallback=\{null\}>/);
    assert.match(component, /ShaderErrorBoundary/);
});

void test('the mesh layer fills the viewport below the complete dashboard shell', () => {
    assert.match(
        shellStyles,
        /\.lenya-app-shell\.has-dashboard-background > \.dashboard-mesh-gradient\s*\{[\s\S]*?position:\s*fixed;[\s\S]*?z-index:\s*0;/,
    );
    assert.match(
        shellStyles,
        /\.lenya-app-shell\.has-dashboard-background \.lenya-workspace-shell\s*\{[\s\S]*?z-index:\s*1;/,
    );
    assert.match(
        styles,
        /\.dashboard-mesh-gradient__fallback\s*\{[\s\S]*?radial-gradient/,
    );
    assert.match(styles, /pointer-events:\s*none/);
});

void test('dashboard navigation, breadcrumb, sidebar, and main have no opaque canvas', () => {
    assert.match(
        shellStyles,
        /has-dashboard-background \.lenya-app-nav\s*\{[\s\S]*?background:\s*transparent;/,
    );
    assert.match(
        shellStyles,
        /has-dashboard-background \.lenya-app-nav-context-inner--page\s*\{[\s\S]*?background:\s*transparent;/,
    );
    assert.match(
        shellStyles,
        /has-dashboard-background \.lenya-workspace-sidebar\s*\{[\s\S]*?background:\s*transparent;/,
    );
    assert.match(
        shellStyles,
        /has-dashboard-background \.lenya-app-content\.is-dashboard-route\s*\{[\s\S]*?max-width:\s*none;[\s\S]*?padding:\s*0;/,
    );
});
