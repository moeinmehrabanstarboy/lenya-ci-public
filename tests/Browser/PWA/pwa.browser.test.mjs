import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { after, afterEach, before, beforeEach, describe, it } from 'node:test';

import { chromium } from 'playwright';
import ts from 'typescript';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const publicRoot = resolve(root, 'public');

const fixture = `<!doctype html>
<html lang="fa-IR" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>Lenya PWA Browser Test</title>
</head>
<body>
    <h1>Lenya PWA Browser Test</h1>
    <script type="module">
        import * as drafts from '/drafts.js';

        window.draftsApi = drafts;

        navigator.serviceWorker.register('/sw.js', {
            scope: '/',
            updateViaCache: 'none',
        }).then(() => {
            window.__serviceWorkerRegistered = true;
        }).catch((error) => {
            window.__serviceWorkerError = String(error);
        });
    </script>
</body>
</html>`;

let server;
let browser;
let context;
let page;
let baseUrl;
let pageErrors = [];
let mutationRequests = 0;
let draftsJavaScript;
let staticFiles;

function send(response, status, contentType, body, headers = {}) {
    response.writeHead(status, {
        'Content-Type': contentType,
        'Cache-Control': 'no-store',
        ...headers,
    });
    response.end(body);
}

async function handleRequest(request, response) {
    const url = new URL(request.url ?? '/', 'http://127.0.0.1');
    const pathname = url.pathname;

    if (pathname === '/' && request.method === 'GET') {
        send(response, 200, 'text/html; charset=utf-8', fixture);
        return;
    }

    if (pathname === '/sw.js' && request.method === 'GET') {
        send(
            response,
            200,
            'text/javascript; charset=utf-8',
            staticFiles.serviceWorker,
        );
        return;
    }

    if (pathname === '/offline.html' && request.method === 'GET') {
        send(
            response,
            200,
            'text/html; charset=utf-8',
            staticFiles.offlinePage,
        );
        return;
    }

    if (pathname === '/manifest.webmanifest' && request.method === 'GET') {
        send(
            response,
            200,
            'application/manifest+json; charset=utf-8',
            staticFiles.manifest,
        );
        return;
    }

    if (pathname === '/pwa-192.png' && request.method === 'GET') {
        send(response, 200, 'image/png', staticFiles.icon192);
        return;
    }

    if (pathname === '/pwa-512.png' && request.method === 'GET') {
        send(response, 200, 'image/png', staticFiles.icon512);
        return;
    }

    if (pathname === '/drafts.js' && request.method === 'GET') {
        send(response, 200, 'text/javascript; charset=utf-8', draftsJavaScript);
        return;
    }

    if (
        pathname === '/build/assets/html-fallback-deadbeef.js' &&
        request.method === 'GET'
    ) {
        send(
            response,
            200,
            'text/html; charset=utf-8',
            '<!doctype html><html><body>Fallback document</body></html>',
        );
        return;
    }

    if (
        pathname.startsWith('/build/assets/') &&
        pathname.endsWith('.js') &&
        request.method === 'GET'
    ) {
        send(
            response,
            200,
            'text/javascript; charset=utf-8',
            `window.__lenyaCachedAsset = ${JSON.stringify(pathname)};`,
        );
        return;
    }

    if (pathname === '/private/page' && request.method === 'GET') {
        send(
            response,
            200,
            'text/html; charset=utf-8',
            '<!doctype html><html lang="fa-IR"><body><h1>Private authenticated page</h1><p>PRIVATE_PAGE_SENTINEL</p></body></html>',
            { 'X-Lenya-Private': 'true' },
        );
        return;
    }

    if (pathname === '/api/private' && request.method === 'GET') {
        send(
            response,
            200,
            'application/json; charset=utf-8',
            JSON.stringify({ secret: 'API_PRIVATE_SENTINEL' }),
        );
        return;
    }

    if (pathname === '/inertia/private' && request.method === 'GET') {
        send(
            response,
            200,
            'application/json; charset=utf-8',
            JSON.stringify({
                component: 'PrivatePage',
                props: { secret: 'INERTIA_PRIVATE_SENTINEL' },
            }),
            { 'X-Inertia': 'true' },
        );
        return;
    }

    if (pathname === '/mutating' && request.method === 'POST') {
        mutationRequests += 1;
        send(response, 204, 'text/plain; charset=utf-8', '');
        return;
    }

    send(response, 404, 'text/plain; charset=utf-8', 'Not Found');
}

void describe('Lenya PWA offline, privacy and IndexedDB browser acceptance', () => {
    before(async () => {
        staticFiles = {
            serviceWorker: await readFile(resolve(publicRoot, 'sw.js'), 'utf8'),
            offlinePage: await readFile(
                resolve(publicRoot, 'offline.html'),
                'utf8',
            ),
            manifest: await readFile(
                resolve(publicRoot, 'manifest.webmanifest'),
                'utf8',
            ),
            icon192: await readFile(resolve(publicRoot, 'pwa-192.png')),
            icon512: await readFile(resolve(publicRoot, 'pwa-512.png')),
        };

        const draftsSource = await readFile(
            resolve(root, 'resources/js/pwa/drafts.ts'),
            'utf8',
        );

        draftsJavaScript = ts.transpile(draftsSource, {
            module: ts.ModuleKind.ES2022,
            target: ts.ScriptTarget.ES2022,
        });

        server = createServer((request, response) => {
            void handleRequest(request, response).catch((error) => {
                if (!response.headersSent) {
                    send(
                        response,
                        500,
                        'text/plain; charset=utf-8',
                        'Fixture server error',
                    );
                } else {
                    response.destroy(error);
                }
            });
        });

        await new Promise((resolveListen, rejectListen) => {
            server.once('error', rejectListen);
            server.listen(0, '127.0.0.1', resolveListen);
        });

        const address = server.address();
        assert.ok(address && typeof address === 'object');
        baseUrl = `http://127.0.0.1:${address.port}`;

        browser = await chromium.launch({
            headless: true,
            args: ['--no-sandbox'],
        });
    });

    after(async () => {
        await browser?.close();

        if (server?.listening) {
            await new Promise((resolveClose, rejectClose) => {
                server.close((error) => {
                    if (error) rejectClose(error);
                    else resolveClose();
                });
            });
        }
    });

    beforeEach(async () => {
        pageErrors = [];
        context = await browser.newContext();
        page = await context.newPage();
        page.on('pageerror', (error) => pageErrors.push(error.message));

        await page.goto(baseUrl);
        await page.waitForFunction(
            () => window.__serviceWorkerRegistered === true,
        );
        await page.evaluate(() => navigator.serviceWorker.ready);

        if (
            !(await page.evaluate(() =>
                Boolean(navigator.serviceWorker.controller),
            ))
        ) {
            await page.reload();
        }

        await page.waitForFunction(
            () =>
                Boolean(navigator.serviceWorker.controller) &&
                Boolean(window.draftsApi),
        );
    });

    afterEach(async () => {
        assert.deepEqual(
            pageErrors,
            [],
            'The PWA browser fixture raised an uncaught JavaScript error.',
        );

        await context?.close();
        context = undefined;
        page = undefined;
    });

    void it('serves the installable Persian RTL manifest and both PNG icons', async () => {
        const manifest = await page.evaluate(async () => {
            const response = await fetch('/manifest.webmanifest');
            if (!response.ok) {
                throw new Error('Unexpected HTTP status: ' + response.status);
            }
            return response.json();
        });

        assert.equal(manifest.name, 'Lenya');
        assert.equal(manifest.lang, 'fa-IR');
        assert.equal(manifest.dir, 'rtl');
        assert.equal(manifest.display, 'standalone');
        assert.equal(manifest.start_url, '/dashboard');

        const iconResults = await page.evaluate(async () => {
            const paths = ['/pwa-192.png', '/pwa-512.png'];

            return Promise.all(
                paths.map(async (path) => {
                    const response = await fetch(path);
                    return {
                        path,
                        status: response.status,
                        contentType: response.headers.get('content-type'),
                    };
                }),
            );
        });

        assert.deepEqual(
            iconResults.map(({ status, contentType }) => ({
                status,
                contentType,
            })),
            [
                { status: 200, contentType: 'image/png' },
                { status: 200, contentType: 'image/png' },
            ],
        );

        assert.equal(staticFiles.icon192.readUInt32BE(16), 192);
        assert.equal(staticFiles.icon192.readUInt32BE(20), 192);
        assert.equal(staticFiles.icon512.readUInt32BE(16), 512);
        assert.equal(staticFiles.icon512.readUInt32BE(20), 512);
    });

    void it('caches fingerprinted build assets but never private HTML, API or Inertia responses', async () => {
        const paths = await page.evaluate(async () => {
            await fetch('/build/assets/app-test-deadbeef.js');
            await fetch('/private/page');
            await fetch('/api/private');
            await fetch('/inertia/private', {
                headers: { 'X-Inertia': 'true' },
            });

            const names = await caches.keys();
            const paths = [];

            for (const name of names) {
                const cache = await caches.open(name);
                const requests = await cache.keys();

                for (const request of requests) {
                    paths.push(new URL(request.url).pathname);
                }
            }

            return paths;
        });

        assert.ok(paths.includes('/offline.html'));
        assert.ok(paths.includes('/manifest.webmanifest'));
        assert.ok(paths.includes('/build/assets/app-test-deadbeef.js'));
        assert.ok(!paths.includes('/private/page'));
        assert.ok(!paths.includes('/api/private'));
        assert.ok(!paths.includes('/inertia/private'));
        assert.ok(!paths.some((path) => path.includes('PRIVATE_SENTINEL')));
    });

    void it('keeps the fingerprinted build-asset cache within its configured limit', async () => {
        const result = await page.evaluate(async () => {
            for (let index = 0; index < 261; index += 1) {
                const asset = String(index).padStart(3, '0');
                const response = await fetch(
                    `/build/assets/cache-${asset}-deadbeef.js`,
                );

                if (!response.ok) {
                    throw new Error(
                        'A fingerprinted test asset failed to load.',
                    );
                }
            }

            const cache = await caches.open('lenya-static-v1');
            const paths = (await cache.keys()).map(
                (request) => new URL(request.url).pathname,
            );
            const buildAssets = paths.filter((path) =>
                path.startsWith('/build/assets/'),
            );

            return {
                count: buildAssets.length,
                oldest: buildAssets.includes(
                    '/build/assets/cache-000-deadbeef.js',
                ),
                newest: buildAssets.includes(
                    '/build/assets/cache-260-deadbeef.js',
                ),
            };
        });

        assert.equal(result.count, 256);
        assert.equal(result.oldest, false);
        assert.equal(result.newest, true);
    });

    void it('does not cache HTML fallback responses served for fingerprinted asset URLs', async () => {
        const result = await page.evaluate(async () => {
            const path = '/build/assets/html-fallback-deadbeef.js';
            const response = await fetch(path);
            const cache = await caches.open('lenya-static-v1');

            return {
                status: response.status,
                contentType: response.headers.get('content-type'),
                cached: Boolean(await cache.match(path)),
            };
        });

        assert.equal(result.status, 200);
        assert.match(result.contentType ?? '', /^text\/html/i);
        assert.equal(result.cached, false);
    });

    void it('evicts a stale HTML cache hit before returning a fingerprinted JavaScript asset', async () => {
        const result = await page.evaluate(async () => {
            const path = '/build/assets/stale-cache-deadbeef.js';
            const cache = await caches.open('lenya-static-v1');

            await cache.put(
                path,
                new Response('<!doctype html>stale fallback', {
                    status: 200,
                    headers: { 'Content-Type': 'text/html; charset=utf-8' },
                }),
            );

            const response = await fetch(path);
            const responseText = await response.text();
            const cached = await cache.match(path);

            return {
                responseContentType: response.headers.get('content-type'),
                responseText,
                cachedContentType: cached?.headers.get('content-type'),
                cachedText: cached ? await cached.text() : null,
            };
        });

        assert.match(result.responseContentType ?? '', /^text\\/javascript/i);
        assert.match(result.responseText, /window\\.__lenyaCachedAsset/);
        assert.match(result.cachedContentType ?? '', /^text\\/javascript/i);
        assert.match(result.cachedText ?? '', /window\\.__lenyaCachedAsset/);
    });

    void it('keeps the fingerprinted asset cache bounded during concurrent requests', async () => {
        const result = await page.evaluate(async () => {
            const paths = Array.from({ length: 300 }, (_, index) => {
                const asset = String(index).padStart(3, '0');

                return `/build/assets/parallel-${asset}-c0ffee00.js`;
            });
            const responses = await Promise.all(
                paths.map((path) => fetch(path)),
            );
            const cache = await caches.open('lenya-static-v1');
            const cachedPaths = (await cache.keys()).map(
                (request) => new URL(request.url).pathname,
            );
            const buildAssets = cachedPaths.filter((path) =>
                path.startsWith('/build/assets/'),
            );

            return {
                allSuccessful: responses.every((response) => response.ok),
                count: buildAssets.length,
                newest: buildAssets.includes(
                    '/build/assets/parallel-299-c0ffee00.js',
                ),
            };
        });

        assert.equal(result.allSuccessful, true);
        assert.equal(result.count, 256);
        assert.equal(result.newest, true);
    });

    void it('does not cache arbitrary or query-varied paths under the build assets directory', async () => {
        await page.evaluate(async () => {
            await fetch('/build/assets/runtime.js');
            await fetch('/build/assets/private-deadbeef.js?preview=1');

            // Simulate an entry written by the previous, broader Service Worker.
            const cache = await caches.open('lenya-static-v1');
            await cache.put(
                '/build/assets/legacy-unversioned.js',
                new Response('legacy cache entry'),
            );

            await fetch('/build/assets/cleanup-probe-deadbeef.js');
        });

        const cachedPaths = await page.evaluate(async () => {
            const cache = await caches.open('lenya-static-v1');

            return (await cache.keys()).map(
                (request) => new URL(request.url).pathname,
            );
        });

        assert.ok(!cachedPaths.includes('/build/assets/runtime.js'));
        assert.ok(!cachedPaths.includes('/build/assets/private-deadbeef.js'));
        assert.ok(!cachedPaths.includes('/build/assets/legacy-unversioned.js'));
        assert.ok(
            cachedPaths.includes('/build/assets/cleanup-probe-deadbeef.js'),
        );
    });

    void it('shows only the data-free fallback on offline navigation and serves cached static assets', async () => {
        await page.evaluate(() => fetch('/build/assets/app-test-deadbeef.js'));
        await context.setOffline(true);

        await page.goto(`${baseUrl}/private/page`);

        assert.equal(
            (await page.locator('h1').innerText()).trim(),
            'اتصال اینترنت برقرار نیست',
        );
        assert.ok(!(await page.locator('text=PRIVATE_PAGE_SENTINEL').count()));

        const cachedAsset = await page.evaluate(async () => {
            const response = await fetch('/build/assets/app-test-deadbeef.js');

            return {
                status: response.status,
                body: await response.text(),
            };
        });

        assert.equal(cachedAsset.status, 200);
        assert.ok(cachedAsset.body.includes('__lenyaCachedAsset'));
    });

    void it('does not queue or replay offline API, Inertia or mutation requests', async () => {
        const onlineMutationStatus = await page.evaluate(async () => {
            const response = await fetch('/mutating', { method: 'POST' });
            return response.status;
        });

        assert.equal(onlineMutationStatus, 204);
        const mutationCountBeforeOffline = mutationRequests;

        await context.setOffline(true);

        const outcomes = await page.evaluate(async () => {
            async function tryRequest(url, options) {
                try {
                    const response = await fetch(url, options);
                    return { succeeded: true, status: response.status };
                } catch {
                    return { succeeded: false, status: null };
                }
            }

            return {
                api: await tryRequest('/api/private'),
                inertia: await tryRequest('/inertia/private', {
                    headers: { 'X-Inertia': 'true' },
                }),
                mutation: await tryRequest('/mutating', { method: 'POST' }),
            };
        });

        assert.equal(outcomes.api.succeeded, false);
        assert.equal(outcomes.inertia.succeeded, false);
        assert.equal(outcomes.mutation.succeeded, false);
        assert.equal(
            mutationRequests,
            mutationCountBeforeOffline,
            'An offline mutation must not be replayed by the Service Worker.',
        );
    });

    void it('isolates draft CRUD by user, tenant and workspace', async () => {
        const result = await page.evaluate(async () => {
            const scopeA = {
                userId: 'user-1',
                tenantId: 'tenant-1',
                workspaceId: 'workspace-a',
            };
            const scopeB = {
                userId: 'user-1',
                tenantId: 'tenant-1',
                workspaceId: 'workspace-b',
            };

            const draftA = await window.draftsApi.saveLocalDraft(scopeA, {
                title: '  پیش‌نویس فضای کاری الف  ',
                body: 'یادداشت آزمایشی الف',
            });
            const draftB = await window.draftsApi.saveLocalDraft(scopeB, {
                title: 'پیش‌نویس فضای کاری ب',
                body: 'یادداشت آزمایشی ب',
            });

            const listA = await window.draftsApi.listLocalDrafts(scopeA);
            const listB = await window.draftsApi.listLocalDrafts(scopeB);
            const crossScopeRead = await window.draftsApi.getLocalDraft(
                scopeB,
                draftA.id,
            );
            const wrongScopeDelete = await window.draftsApi.deleteLocalDraft(
                scopeB,
                draftA.id,
            );
            const correctScopeDelete = await window.draftsApi.deleteLocalDraft(
                scopeA,
                draftA.id,
            );

            return {
                draftA,
                draftB,
                listA: listA.map((draft) => draft.id),
                listB: listB.map((draft) => draft.id),
                crossScopeRead,
                wrongScopeDelete,
                correctScopeDelete,
                remainingA: (await window.draftsApi.listLocalDrafts(scopeA))
                    .length,
            };
        });

        assert.equal(result.draftA.title, 'پیش‌نویس فضای کاری الف');
        assert.deepEqual(result.listA, [result.draftA.id]);
        assert.deepEqual(result.listB, [result.draftB.id]);
        assert.equal(result.crossScopeRead, null);
        assert.equal(result.wrongScopeDelete, false);
        assert.equal(result.correctScopeDelete, true);
        assert.equal(result.remainingA, 0);
    });

    void it('enforces draft count limits and expires old local records', async () => {
        const result = await page.evaluate(async () => {
            const scope = {
                userId: 'limit-user',
                tenantId: 'limit-tenant',
                workspaceId: 'limit-workspace',
            };

            for (let index = 0; index < 55; index += 1) {
                await window.draftsApi.saveLocalDraft(scope, {
                    id: `draft-${index}`,
                    title: `پیش‌نویس ${index}`,
                    body: 'متن کوتاه',
                });
            }

            const retainedCount = (
                await window.draftsApi.listLocalDrafts(scope)
            ).length;
            const originalNow = Date.now;

            try {
                Date.now = () => originalNow() + 8 * 24 * 60 * 60 * 1000;
                const afterExpiry =
                    await window.draftsApi.listLocalDrafts(scope);

                return {
                    retainedCount,
                    expiredCount: afterExpiry.length,
                };
            } finally {
                Date.now = originalNow;
            }
        });

        assert.equal(result.retainedCount, 50);
        assert.equal(result.expiredCount, 0);
    });

    void it('broadcasts previous-user draft cleanup to another open application tab', async () => {
        const scope = {
            userId: 'cross-tab-user',
            tenantId: 'cross-tab-tenant',
            workspaceId: 'cross-tab-workspace',
        };

        await page.evaluate(async (draftScope) => {
            await window.draftsApi.saveLocalDraft(draftScope, {
                id: 'cross-tab-draft',
                title: 'پیش‌نویس پیش از خروج',
                body: 'این پیش‌نویس باید در تب دیگر هم پاک شود.',
            });
        }, scope);

        const siblingPage = await context.newPage();
        siblingPage.on('pageerror', (error) => pageErrors.push(error.message));
        await siblingPage.goto(baseUrl);
        await siblingPage.waitForFunction(
            () => window.__serviceWorkerRegistered === true,
        );
        await siblingPage.evaluate(() => navigator.serviceWorker.ready);
        await siblingPage.waitForFunction(() => Boolean(window.draftsApi));

        await siblingPage.evaluate(() => {
            window.__draftCleanupMessages = [];
            window.__draftCleanupReceiver =
                window.draftsApi.openDraftCleanupChannel((userId) => {
                    window.__draftCleanupMessages.push(userId);
                    void window.draftsApi
                        .purgeDraftsForUser(userId)
                        .catch(() => undefined);
                });
        });

        await page.evaluate(() => {
            window.__draftCleanupSender =
                window.draftsApi.openDraftCleanupChannel(() => undefined);
            window.__draftCleanupSender.announceUserPurge('cross-tab-user');
        });

        await siblingPage.waitForFunction(
            () =>
                window.__draftCleanupMessages?.includes('cross-tab-user') ===
                true,
        );
        await siblingPage.waitForFunction(async (draftScope) => {
            return (
                (await window.draftsApi.listLocalDrafts(draftScope)).length ===
                0
            );
        }, scope);

        const remaining = await siblingPage.evaluate(async (draftScope) => {
            const count = (await window.draftsApi.listLocalDrafts(draftScope))
                .length;

            window.__draftCleanupReceiver?.close();

            return count;
        }, scope);
        await page.evaluate(() => window.__draftCleanupSender?.close());

        assert.equal(remaining, 0);
    });

    void it('purges one user’s drafts across workspaces without deleting another user’s records', async () => {
        const result = await page.evaluate(async () => {
            const firstUserScopeA = {
                userId: 'user-a',
                tenantId: 'tenant-a',
                workspaceId: 'workspace-a',
            };
            const firstUserScopeB = {
                userId: 'user-a',
                tenantId: 'tenant-a',
                workspaceId: 'workspace-b',
            };
            const secondUserScope = {
                userId: 'user-b',
                tenantId: 'tenant-b',
                workspaceId: 'workspace-c',
            };

            await window.draftsApi.saveLocalDraft(firstUserScopeA, {
                id: 'user-a-draft-1',
                title: 'پیش‌نویس اول',
                body: 'متن اول',
            });
            await window.draftsApi.saveLocalDraft(firstUserScopeB, {
                id: 'user-a-draft-2',
                title: 'پیش‌نویس دوم',
                body: 'متن دوم',
            });
            await window.draftsApi.saveLocalDraft(secondUserScope, {
                id: 'user-b-draft',
                title: 'پیش‌نویس کاربر دوم',
                body: 'متن مستقل',
            });

            const deleted = await window.draftsApi.purgeDraftsForUser('user-a');

            return {
                deleted,
                firstUserRemaining:
                    (await window.draftsApi.listLocalDrafts(firstUserScopeA))
                        .length +
                    (await window.draftsApi.listLocalDrafts(firstUserScopeB))
                        .length,
                secondUserRemaining: (
                    await window.draftsApi.listLocalDrafts(secondUserScope)
                ).length,
            };
        });

        assert.equal(result.deleted, 2);
        assert.equal(result.firstUserRemaining, 0);
        assert.equal(result.secondUserRemaining, 1);
    });
});
