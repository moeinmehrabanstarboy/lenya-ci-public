import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const [
    manifestSource,
    serviceWorker,
    offlinePage,
    blade,
    app,
    appLayout,
    registration,
    icon192,
    icon512,
    draftsModule,
    pwaStatus,
] = await Promise.all([
    readFile(
        new URL('../../../public/manifest.webmanifest', import.meta.url),
        'utf8',
    ),
    readFile(new URL('../../../public/sw.js', import.meta.url), 'utf8'),
    readFile(new URL('../../../public/offline.html', import.meta.url), 'utf8'),
    readFile(
        new URL('../../../resources/views/app.blade.php', import.meta.url),
        'utf8',
    ),
    readFile(new URL('../../../resources/js/app.tsx', import.meta.url), 'utf8'),
    readFile(
        new URL(
            '../../../resources/js/layouts/app-layout.tsx',
            import.meta.url,
        ),
        'utf8',
    ),
    readFile(
        new URL('../../../resources/js/pwa/register.ts', import.meta.url),
        'utf8',
    ),
    readFile(new URL('../../../public/pwa-192.png', import.meta.url)),
    readFile(new URL('../../../public/pwa-512.png', import.meta.url)),
    readFile(
        new URL('../../../resources/js/pwa/drafts.ts', import.meta.url),
        'utf8',
    ),
    readFile(
        new URL(
            '../../../resources/js/components/pwa/pwa-status.tsx',
            import.meta.url,
        ),
        'utf8',
    ),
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
                icon.sizes === '512x512' && icon.purpose.includes('maskable'),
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
    assert.ok(serviceWorker.includes("request.method !== 'GET'"));
    assert.ok(serviceWorker.includes("request.headers.has('X-Inertia')"));
    assert.ok(serviceWorker.includes("url.pathname.startsWith('/api/')"));
    assert.ok(serviceWorker.includes('BUILD_ASSET_PATH_PATTERN'));
    assert.ok(serviceWorker.includes('function isFingerprintBuildAsset'));
    assert.ok(serviceWorker.includes("url.search === ''"));
    assert.ok(serviceWorker.includes('invalidBuildAssets'));
    assert.ok(serviceWorker.includes('assetsToDelete'));
    assert.ok(serviceWorker.includes('cache.put(request, response.clone())'));
    assert.ok(serviceWorker.includes('fetch(request).catch'));
});

void test('service worker validates network and cached asset MIME types before serving Cache Storage', () => {
    assert.ok(serviceWorker.includes('BUILD_ASSET_MIME_TYPES'));
    assert.ok(
        serviceWorker.includes('function hasExpectedBuildAssetContentType'),
    );
    assert.ok(
        serviceWorker.includes(
            'hasExpectedBuildAssetContentType(url, response)',
        ),
    );
    assert.ok(
        serviceWorker.includes('hasExpectedBuildAssetContentType(url, cached)'),
    );
    assert.ok(serviceWorker.includes('await cache.delete(request)'));
    assert.ok(serviceWorker.includes("css: ['text/css']"));
    assert.ok(serviceWorker.includes("js: ['text/javascript'"));
    assert.ok(serviceWorker.includes("wasm: ['application/wasm']"));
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

void test('page-aware PWA status is rendered under the Inertia page context', () => {
    assert.match(app, /createInertiaApp/);
    assert.match(app, /registerPwa\(\)/);
    assert.match(app, /<Toaster\s*\/>/);
    assert.doesNotMatch(app, /<PwaStatus\s*\/>/);
    assert.match(appLayout, /<PwaStatus\s*\/>/);
    assert.match(
        appLayout,
        /import\s*\{\s*PwaStatus\s*\}\s*from\s*['"]@\/components\/pwa\/pwa-status['"]/,
    );
    assert.match(pwaStatus, /usePage/);
    assert.match(app, /AssistantShell/);
    assert.match(
        registration,
        /navigator\.serviceWorker\s*\.register\('\/sw\.js'/,
    );
    assert.match(registration, /updateViaCache:\s*'none'/);
});

void test('local drafts use a versioned IndexedDB store with user and scope indexes', () => {
    assert.match(draftsModule, /DATABASE_VERSION = 1/);
    assert.match(draftsModule, /createIndex\(SCOPE_INDEX/);
    assert.match(draftsModule, /createIndex\(USER_INDEX/);
    assert.match(draftsModule, /createIndex\(EXPIRY_INDEX/);
    assert.match(
        draftsModule,
        /JSON\.stringify\(\[userId, tenantId, workspaceId\]\)/,
    );
});

void test('draft operations enforce scope, expiry and storage bounds', () => {
    assert.match(draftsModule, /DEFAULT_DRAFT_TTL_MS/);
    assert.match(draftsModule, /MAX_DRAFTS_PER_SCOPE = 50/);
    assert.match(draftsModule, /MAX_DRAFT_BODY_LENGTH = 20_000/);
    assert.match(draftsModule, /record\.scopeKey !== scopeKey/);
    assert.match(draftsModule, /purgeDraftsForScope/);
    assert.match(draftsModule, /purgeDraftsForUser/);
    assert.match(draftsModule, /purgeExpiredDrafts/);
});

void test('logout and account changes trigger prior-user draft cleanup', () => {
    assert.match(pwaStatus, /ACTIVE_USER_STORAGE_KEY/);
    assert.match(pwaStatus, /purgeDraftsForUser/);
    assert.match(pwaStatus, /purgeExpiredDrafts/);
});

void test('Service Worker bounds fingerprinted asset cache growth', () => {
    assert.ok(serviceWorker.includes('MAX_CACHED_BUILD_ASSETS = 256'));
    assert.ok(serviceWorker.includes('pruneBuildAssetCache'));
    assert.ok(serviceWorker.includes('validBuildAssets.slice('));
    assert.ok(
        serviceWorker.includes(
            'validBuildAssets.length - MAX_CACHED_BUILD_ASSETS',
        ),
    );
    assert.ok(
        serviceWorker.includes(
            'assetsToDelete = [...invalidBuildAssets, ...overLimitBuildAssets]',
        ),
    );
    assert.ok(serviceWorker.includes('assetsToDelete.map('));
    assert.ok(serviceWorker.includes('cache.delete(request)'));
});

void test('user draft cleanup is propagated between application tabs', () => {
    assert.match(
        draftsModule,
        /new BroadcastChannel\(DRAFT_CLEANUP_CHANNEL_NAME\)/,
    );
    assert.match(draftsModule, /announceUserPurge/);
    assert.match(pwaStatus, /openDraftCleanupChannel/);
    assert.match(pwaStatus, /cleanupChannel\?\.announceUserPurge/);
});
