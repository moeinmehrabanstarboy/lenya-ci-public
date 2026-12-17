import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const [
    manifestSource,
    serviceWorker,
    offlinePage,
    blade,
    app,
    registration,
    icon192,
    icon512,
] = await Promise.all([
    readFile(new URL('../../../public/manifest.webmanifest', import.meta.url), 'utf8'),
    readFile(new URL('../../../public/sw.js', import.meta.url), 'utf8'),
    readFile(new URL('../../../public/offline.html', import.meta.url), 'utf8'),
    readFile(new URL('../../../resources/views/app.blade.php', import.meta.url), 'utf8'),
    readFile(new URL('../../../resources/js/app.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../../../resources/js/pwa/register.ts', import.meta.url), 'utf8'),
    readFile(new URL('../../../public/pwa-192.png', import.meta.url)),
    readFile(new URL('../../../public/pwa-512.png', import.meta.url)),
]);

const manifest = JSON.parse(manifestSource);

void test('manifest declares an RTL standalone Lenya app with required icon sizes', () => {
    assert.equal(manifest.name, 'Lenya');
    assert.equal(manifest.lang, 'fa-IR');
    assert.equal(manifest.dir, 'rtl');
    assert.equal(manifest.start_url, '/dashboard');
    assert.equal(manifest.scope, '/');
    assert.equal(manifest.display, 'standalone');
    assert.ok(manifest.icons.some((icon) => icon.sizes === '192x192'));
    assert.ok(
        manifest.icons.some(
            (icon) =>
                icon.sizes === '512x512' &&
                icon.purpose.includes('maskable'),
        ),
    );
});

void test('PWA icons are valid PNGs with their declared dimensions', () => {
    for (const [icon, dimension] of [
        [icon192, 192],
        [icon512, 512],
    ]) {
        assert.equal(icon.subarray(0, 8).toString('hex'), '89504e470d0a1a0a');
        assert.equal(icon.readUInt32BE(16), dimension);
        assert.equal(icon.readUInt32BE(20), dimension);
    }
});

void test('service worker limits cache writes to fingerprinted build assets', () => {
    assert.match(serviceWorker, /request\.method !== 'GET'/);
    assert.match(serviceWorker, /request\.headers\.has\('X-Inertia'\)/);
    assert.match(serviceWorker, /url\.pathname\.startsWith\('\/api\/'\)/);
    assert.match(serviceWorker, /url\.pathname\.startsWith\('\/build\/assets\/'\)/);
    assert.match(serviceWorker, /cache\.put\(request, response\.clone\(\)\)/);
    assert.match(serviceWorker, /fetch\(request\)\.catch/);
});

void test('offline document contains no account data and offers a retry action', () => {
    assert.match(offlinePage, /lang="fa-IR" dir="rtl"/);
    assert.match(offlinePage, /window\.location\.reload\(\)/);
    assert.doesNotMatch(offlinePage, /data-page|csrf-token|auth\/user/i);
});

void test('Laravel root view exposes manifest and platform installation metadata', () => {
    assert.match(blade, /rel="manifest" href="\/manifest\.webmanifest"/);
    assert.match(blade, /apple-mobile-web-app-capable/);
    assert.match(blade, /viewport-fit=cover/);
});

void test('React entrypoint registers PWA enhancement without replacing Inertia layouts', () => {
    assert.match(app, /createInertiaApp/);
    assert.match(app, /registerPwa\(\)/);
    assert.match(app, /<PwaStatus\s*\/>/);
    assert.match(app, /AssistantShell/);
    assert.match(registration, /navigator\.serviceWorker\.register\('\/sw\.js'/);
    assert.match(registration, /updateViaCache:\s*'none'/);
});
