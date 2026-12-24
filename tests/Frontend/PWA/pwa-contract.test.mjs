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
    localeSource,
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
    readFile(
        new URL('../../../resources/js/lib/locale.ts', import.meta.url),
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
    assert.match(offlinePage, /role="status"[\s\S]*?aria-live="polite"/);
    assert.doesNotMatch(offlinePage, /data-page|csrf-token|auth\/user/i);
});

void test('offline fallback restores only an allow-listed locale and localizes every visible string', () => {
    assert.match(pwaStatus, /OFFLINE_LOCALE_STORAGE_KEY = 'lenya-locale'/);
    assert.match(
        pwaStatus,
        /localStorage\.setItem\(OFFLINE_LOCALE_STORAGE_KEY, locale\)/,
    );
    assert.match(offlinePage, /localStorage\.getItem\('lenya-locale'\)/);
    assert.match(
        offlinePage,
        /Object\.prototype\.hasOwnProperty\.call\(\s*messages\s*,\s*storedLocale\s*,?\s*\)/,
    );
    assert.match(offlinePage, /document\.documentElement\.lang = copy\.lang/);
    assert.match(offlinePage, /document\.documentElement\.dir = copy\.dir/);
    assert.match(
        offlinePage,
        /getElementById\('offline-message'\)\.textContent/,
    );

    const translatedLabels = [
        ['fa-IR', 'اتصال اینترنت برقرار نیست', 'تلاش دوباره'],
        ['en', 'You are offline', 'Try again'],
        ['zh-CN', '当前处于离线状态', '重试'],
        ['fr-FR', 'Vous êtes hors ligne', 'Réessayer'],
        ['ru-RU', 'Нет подключения к интернету', 'Повторить'],
    ];

    for (const [language, heading, retry] of translatedLabels) {
        assert.ok(offlinePage.includes("lang: '" + language + "'"), language);
        assert.ok(offlinePage.includes("heading: '" + heading + "'"), language);
        assert.ok(offlinePage.includes("retry: '" + retry + "'"), language);
    }

    assert.match(offlinePage, /catch \{/);
    assert.match(offlinePage, /selectedLocale = 'fa'/);
    assert.doesNotMatch(
        offlinePage,
        /innerHTML|data-page|csrf-token|auth\/user/i,
    );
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

void test('PWA connection, update and install prompts follow the selected locale', () => {
    assert.match(pwaStatus, /normalizeLocale\(pageProps\.locale\)/);
    assert.match(pwaStatus, /localeDirection\(locale\)/);
    assert.match(pwaStatus, /dir=\{direction\}/);
    assert.match(pwaStatus, /pwa\.offline\.message/);
    assert.match(pwaStatus, /pwa\.update\.available/);
    assert.match(pwaStatus, /pwa\.install\.guide\.instruction/);
    assert.match(pwaStatus, /aria-live="polite"/);

    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = [
        'pwa.offline.message',
        'pwa.update.available',
        'pwa.update.action',
        'pwa.update.activated',
        'pwa.update.reload',
        'pwa.install.description',
        'pwa.install.action',
        'pwa.install.guideAction',
        'pwa.install.guide.label',
        'pwa.install.guide.instruction',
    ];

    for (const [index, language] of languages.entries()) {
        const start = localeSource.indexOf('    ' + language + ': {');
        const nextLocale = languages
            .slice(index + 1)
            .map((candidate) =>
                localeSource.indexOf('    ' + candidate + ': {', start + 1),
            )
            .find((position) => position > start);
        const dictionary = localeSource.slice(
            start,
            nextLocale ?? localeSource.length,
        );

        assert.notEqual(start, -1, language + ' dictionary must exist');

        for (const key of keys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' dictionary is missing ' + key,
            );
        }
    }

    for (const legacyCopy of [
        'اتصال اینترنت برقرار نیست؛ اطلاعات حساب',
        'نسخه تازه Lenya آماده است.',
        'Lenya را روی دستگاه خود نصب کنید.',
        'در Safari، گزینه Share را باز کنید',
    ]) {
        assert.ok(
            !pwaStatus.includes(legacyCopy),
            'Untranslated PWA copy remains: ' + legacyCopy,
        );
    }
});
