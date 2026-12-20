/* Lenya PWA Service Worker
 * Only immutable Vite build assets and a data-free offline document are cached.
 * Authenticated HTML, Inertia payloads, APIs and all mutations remain network-only.
 */
const CACHE_NAME = 'lenya-static-v1';
const MAX_CACHED_BUILD_ASSETS = 256;
const PRECACHE_URLS = ['/offline.html', '/manifest.webmanifest'];

// Vite's default production output uses an eight-character hash before supported
// static asset extensions. Reject arbitrary and query-varied paths in this directory.
const BUILD_ASSET_PATH_PATTERN =
    /^\/build\/assets\/(?:.*\/)?[^/]+-[A-Za-z0-9_-]{8}\.(?:css|js|mjs|woff2?|ttf|otf|svg|png|jpe?g|webp|avif|gif|ico|wasm)$/i;

const BUILD_ASSET_MIME_TYPES = {
    css: ['text/css'],
    js: ['text/javascript', 'application/javascript', 'application/ecmascript'],
    mjs: [
        'text/javascript',
        'application/javascript',
        'application/ecmascript',
    ],
    woff: ['font/woff', 'application/font-woff'],
    woff2: ['font/woff2', 'application/font-woff2'],
    ttf: ['font/ttf', 'application/x-font-ttf'],
    otf: ['font/otf', 'application/x-font-otf'],
    svg: ['image/svg+xml'],
    png: ['image/png'],
    jpg: ['image/jpeg'],
    jpeg: ['image/jpeg'],
    webp: ['image/webp'],
    avif: ['image/avif'],
    gif: ['image/gif'],
    ico: ['image/vnd.microsoft.icon', 'image/x-icon'],
    wasm: ['application/wasm'],
};

function isFingerprintBuildAsset(url) {
    return (
        url.origin === self.location.origin &&
        url.search === '' &&
        BUILD_ASSET_PATH_PATTERN.test(url.pathname)
    );
}

function hasExpectedBuildAssetContentType(url, response) {
    const extension = url.pathname.split('.').pop()?.toLowerCase();
    const allowedTypes = extension ? BUILD_ASSET_MIME_TYPES[extension] : null;
    const contentType = response.headers
        .get('content-type')
        ?.split(';', 1)[0]
        .trim()
        .toLowerCase();

    return Boolean(
        allowedTypes && contentType && allowedTypes.includes(contentType),
    );
}

// CacheStorage.keys() preserves insertion order; evict the oldest build entries first.
let buildAssetPruneQueue = Promise.resolve();

function pruneBuildAssetCache(cache) {
    const nextPrune = buildAssetPruneQueue.then(async () => {
        const requests = await cache.keys();
        const buildAssetRequests = requests.filter((request) => {
            const url = new URL(request.url);

            return (
                url.origin === self.location.origin &&
                url.pathname.startsWith('/build/assets/')
            );
        });
        const validBuildAssets = buildAssetRequests.filter((request) =>
            isFingerprintBuildAsset(new URL(request.url)),
        );
        const invalidBuildAssets = buildAssetRequests.filter(
            (request) => !isFingerprintBuildAsset(new URL(request.url)),
        );
        const overLimitBuildAssets = validBuildAssets.slice(
            0,
            Math.max(0, validBuildAssets.length - MAX_CACHED_BUILD_ASSETS),
        );
        const assetsToDelete = [...invalidBuildAssets, ...overLimitBuildAssets];

        await Promise.all(
            assetsToDelete.map((request) => cache.delete(request)),
        );
    });

    buildAssetPruneQueue = nextPrune.catch(() => undefined);

    return nextPrune;
}

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.addAll(PRECACHE_URLS)),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const names = await caches.keys();
            await Promise.all(
                names
                    .filter(
                        (name) =>
                            name.startsWith('lenya-static-') &&
                            name !== CACHE_NAME,
                    )
                    .map((name) => caches.delete(name)),
            );
            await self.clients.claim();
        })(),
    );
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'LENYA_SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    // Inertia responses can contain authenticated user, tenant and workspace data.
    // Never intercept or store them, even when the browser is offline.
    if (
        request.headers.has('X-Inertia') ||
        request.headers.has('X-Inertia-Partial-Data') ||
        url.pathname.startsWith('/api/') ||
        url.pathname.startsWith('/sanctum/')
    ) {
        return;
    }

    // Only Vite-generated, content-versioned asset filenames are cacheable.
    if (isFingerprintBuildAsset(url)) {
        event.respondWith(
            (async () => {
                const cache = await caches.open(CACHE_NAME);
                const cached = await cache.match(request);

                if (cached) {
                    if (
                        cached.ok &&
                        hasExpectedBuildAssetContentType(url, cached)
                    ) {
                        return cached;
                    }

                    // Older Service Worker versions may have cached an HTML fallback
                    // under a versioned asset URL. Never serve it as JavaScript/CSS.
                    await cache.delete(request);
                }

                const response = await fetch(request);

                if (
                    response.ok &&
                    response.type === 'basic' &&
                    hasExpectedBuildAssetContentType(url, response)
                ) {
                    try {
                        await cache.put(request, response.clone());
                        await pruneBuildAssetCache(cache);
                    } catch {
                        // Cache quota/storage errors must not block a successful network response.
                    }
                }

                return response;
            })(),
        );

        return;
    }

    // Never cache private HTML or page props. When a full document navigation cannot
    // reach Laravel, show only the static page that contains no account data.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => {
                const offlinePage = await caches.match('/offline.html');

                return offlinePage || Response.error();
            }),
        );
    }
});
