/* Lenya PWA Service Worker
 * Only immutable Vite build assets and a data-free offline document are cached.
 * Authenticated HTML, Inertia payloads, APIs and all mutations remain network-only.
 */
const CACHE_NAME = 'lenya-static-v1';
const PRECACHE_URLS = ['/offline.html', '/manifest.webmanifest'];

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
                    .filter((name) => name.startsWith('lenya-static-') && name !== CACHE_NAME)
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

    // Vite's fingerprinted assets are safe to cache because their URLs change on build.
    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(
            (async () => {
                const cache = await caches.open(CACHE_NAME);
                const cached = await cache.match(request);

                if (cached) {
                    return cached;
                }

                const response = await fetch(request);

                if (response.ok && response.type === 'basic') {
                    await cache.put(request, response.clone());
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
