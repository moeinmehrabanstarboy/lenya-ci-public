import assert from 'node:assert/strict';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { after, before, it } from 'node:test';
import { fileURLToPath } from 'node:url';

import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../../', import.meta.url));
const inventoryPath = resolve(root, 'docs/UI_PAGE_INVENTORY.md');
const fixturePropsPath = resolve(
    root,
    'tests/Browser/UX131/page-props.generated.json',
);
const routeInventoryPath = resolve(root, 'runtime-page-route-inventory.json');
const reportPath = resolve(root, 'artifacts/ux131/page-acceptance.json');
const inventory = readFileSync(inventoryPath, 'utf8');
const requestedPages = [
    ...inventory.matchAll(/^\|\s*(\d+)\s*\|\s*`([^`]+)`\s*\|/gm),
]
    .map(([, number, pagePath]) => ({
        number: Number(number),
        pagePath,
    }))
    .filter(({ number }) => number <= 131)
    .sort((left, right) => left.number - right.number);
const debugPagePath = process.env.LENYA_UX131_DEBUG_PAGE ?? '';
const selectedPages = debugPagePath
    ? requestedPages.filter(({ pagePath }) => pagePath === debugPagePath)
    : requestedPages;

if (debugPagePath && selectedPages.length !== 1) {
    throw new Error(
        'LENYA_UX131_DEBUG_PAGE must match exactly one inventory page: ' +
            debugPagePath,
    );
}
const fixtureUrl =
    process.env.LENYA_UX131_BROWSER_URL ??
    'http://127.0.0.1:4173/tests/Browser/UX131/fixture.html';
const fixtureOrigin = new URL(fixtureUrl).origin;

let browser;
let context;
let page;
let activePageErrors = [];
const blockedMutationRequests = [];
const blockedExternalRequests = [];

before(async () => {
    browser = await chromium.launch({
        headless: true,
        args: ['--no-sandbox'],
    });
    context = await browser.newContext({
        viewport: { width: 1440, height: 1000 },
        locale: 'fa-IR',
        timezoneId: 'Asia/Tehran',
        colorScheme: 'light',
        reducedMotion: 'no-preference',
    });
    page = await context.newPage();
    page.on('pageerror', (error) => activePageErrors.push(error.message));
    await page.route('**/*', async (route) => {
        const request = route.request();
        const method = request.method();

        if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
            blockedMutationRequests.push({
                method,
                url: request.url(),
            });
            await route.abort();
            return;
        }

        if (new URL(request.url()).origin !== fixtureOrigin) {
            blockedExternalRequests.push(request.url());
            await route.abort();
            return;
        }

        await route.continue();
    });
});

after(async () => {
    await context?.close();
    await browser?.close();
});

function resolveFixtureRoute(routePage, aliasPage) {
    const route = routePage?.routes?.[0] ?? aliasPage?.routes?.[0] ?? null;

    if (!route?.uri) {
        return null;
    }

    const parameters = route.route_parameters ?? {};
    const path = route.uri
        .replace(/^\/+|\/+$/g, '')
        .replace(/\{([^}?]+)(\?)?\}/g, (placeholder, key, optional) => {
            const value = parameters[key];

            if (value !== undefined && value !== null && String(value) !== '') {
                return encodeURIComponent(String(value));
            }

            if (key === 'workspace' || key === 'branch' || key === 'tenant') {
                return '131';
            }

            if (key === 'page' && route.name === 'workspaces.store.vertical') {
                return 'customers';
            }

            return optional ? '' : '131';
        })
        .replace(/\/+/g, '/')
        .replace(/\/$/g, '');

    return '/' + path;
}

function axeSummary(results) {
    return {
        passes: results.passes.length,
        incomplete: results.incomplete.length,
        violations: results.violations.map((violation) => ({
            id: violation.id,
            impact: violation.impact,
            description: violation.description,
            help: violation.help,
            nodes: violation.nodes.slice(0, 6).map((node) => ({
                target: node.target,
                html: node.html.slice(0, 500),
                failureSummary: node.failureSummary,
            })),
        })),
    };
}

async function collectViewportState() {
    return page.evaluate(() => {
        const app = document.getElementById('app');
        const rootWidth = document.documentElement.clientWidth;
        const scrollWidth = Math.max(
            document.documentElement.scrollWidth,
            document.body.scrollWidth,
        );

        return {
            viewportWidth: window.innerWidth,
            documentWidth: rootWidth,
            horizontalOverflow: Math.max(0, scrollWidth - rootWidth),
            direction: document.documentElement.dir,
            darkMode: document.documentElement.classList.contains('dark'),
            appChildren: app?.childElementCount ?? 0,
            textLength: document.body.innerText.trim().length,
            h1Count: document.querySelectorAll('h1').length,
            mainCount: document.querySelectorAll('main').length,
            errorBoundary: Boolean(
                document.querySelector('[data-ux131-render-error]'),
            ),
            renderStatus: window.__lenyaUx131RenderStatus ?? null,
        };
    });
}

void it(
    'mounts each of the 131 real page components with typed fixtures and records per-page Axe evidence',
    { timeout: 600_000 },
    async () => {
        assert.equal(requestedPages.length, 131);
        assert.equal(selectedPages.length, debugPagePath ? 1 : 131);
        assert.equal(
            new Set(requestedPages.map(({ pagePath }) => pagePath)).size,
            131,
        );
        assert.ok(
            readFileSync(fixturePropsPath, 'utf8').length > 0,
            'TypeScript-generated page props must exist before browser acceptance.',
        );

        const fixtureDocument = JSON.parse(
            readFileSync(fixturePropsPath, 'utf8'),
        );
        assert.equal(fixtureDocument.scope_page_count, 131);
        assert.equal(Object.keys(fixtureDocument.pages).length, 131);

        const routeInventory = JSON.parse(
            readFileSync(routeInventoryPath, 'utf8'),
        );
        assert.equal(routeInventory.scope_page_count, 131);
        assert.equal(routeInventory.pages.length, 131);
        const routePageByPath = new Map(
            routeInventory.pages.map((routePage) => [
                routePage.path,
                routePage,
            ]),
        );

        const report = {
            schema_version: 1,
            generated_at: new Date().toISOString(),
            source: 'Chromium mount of real Inertia page components using TypeScript-derived fixture props',
            scope_page_count: 131,
            diagnostic_mode: Boolean(debugPagePath),
            fixture_inference_counts: fixtureDocument.inference_counts,
            pages: [],
            blocked_mutation_requests: blockedMutationRequests,
            blocked_external_requests: blockedExternalRequests,
        };
        const failures = [];

        try {
            for (const { number, pagePath } of selectedPages) {
                activePageErrors = [];
                const pageRecord = {
                    number,
                    pagePath,
                    fixture_inference:
                        fixtureDocument.pages[pagePath].inference,
                    route_evidence: null,
                    mount: null,
                    viewports: [],
                    axe: {},
                    browser_errors: [],
                };

                try {
                    const routeEvidence = routePageByPath.get(pagePath);

                    if (!routeEvidence) {
                        throw new Error(
                            'The runtime Laravel route inventory is missing ' +
                                pagePath,
                        );
                    }

                    pageRecord.route_evidence = {
                        acceptance_status: routeEvidence.acceptance_status,
                        module_alias_of: routeEvidence.module_alias_of ?? null,
                        route_count: routeEvidence.route_count,
                        routes: routeEvidence.routes.map((route) => ({
                            methods: route.methods,
                            uri: route.uri,
                            name: route.name,
                            action: route.action,
                            controller: route.controller,
                            controller_method: route.controller_method,
                            route_middleware: route.route_middleware,
                            effective_middleware: route.effective_middleware,
                            web_group_middleware: route.web_group_middleware,
                            authorization_signals: route.authorization_signals,
                            source_file: route.source_file,
                            source_line_start: route.source_line_start,
                            mapping_confidence: route.mapping_confidence,
                        })),
                    };

                    const aliasPage = routeEvidence.module_alias_of
                        ? routeInventory.pages.find(
                              (candidate) =>
                                  candidate.component ===
                                  routeEvidence.module_alias_of,
                          )
                        : null;
                    const routeUrl = resolveFixtureRoute(
                        routeEvidence,
                        aliasPage,
                    );
                    const url = new URL(fixtureUrl);
                    url.searchParams.set('page', pagePath);
                    url.searchParams.set('dir', 'rtl');
                    url.searchParams.set('theme', 'light');
                    if (routeUrl) {
                        url.searchParams.set('url', routeUrl);
                    }

                    await page.setViewportSize({
                        width: 1440,
                        height: 1000,
                    });
                    await page.goto(url.toString(), {
                        waitUntil: 'domcontentloaded',
                    });
                    await page.waitForFunction(
                        () =>
                            window.__lenyaUx131RenderStatus?.status ===
                                'ready' ||
                            window.__lenyaUx131RenderStatus?.status === 'error',
                        undefined,
                        { timeout: 20000 },
                    );

                    pageRecord.mount = await collectViewportState();
                    pageRecord.browser_errors = [...activePageErrors];

                    if (
                        pageRecord.mount.renderStatus?.status !== 'ready' ||
                        pageRecord.mount.appChildren < 1 ||
                        pageRecord.mount.errorBoundary
                    ) {
                        failures.push({
                            pagePath,
                            reason:
                                pageRecord.mount.renderStatus?.message ??
                                'The component did not produce a mounted React tree.',
                            browserErrors: pageRecord.browser_errors,
                        });
                        report.pages.push(pageRecord);
                        continue;
                    }

                    const desktopAxe = await new AxeBuilder({ page })
                        .withTags([
                            'wcag2a',
                            'wcag2aa',
                            'wcag21a',
                            'wcag21aa',
                            'wcag22aa',
                        ])
                        .analyze();
                    pageRecord.axe.desktop_rtl_light = axeSummary(desktopAxe);

                    await page.evaluate(() => {
                        document.documentElement.dir = 'ltr';
                        document.documentElement.lang = 'en';
                        document.documentElement.classList.add('dark');
                    });
                    await page.setViewportSize({
                        width: 390,
                        height: 844,
                    });
                    await page.waitForTimeout(80);
                    pageRecord.viewports.push({
                        name: 'mobile-ltr-dark',
                        ...(await collectViewportState()),
                    });

                    const mobileAxe = await new AxeBuilder({ page })
                        .withTags([
                            'wcag2a',
                            'wcag2aa',
                            'wcag21a',
                            'wcag21aa',
                            'wcag22aa',
                        ])
                        .analyze();
                    pageRecord.axe.mobile_ltr_dark = axeSummary(mobileAxe);

                    await page.evaluate(() => {
                        document.documentElement.dir = 'rtl';
                        document.documentElement.lang = 'fa';
                        document.documentElement.classList.remove('dark');
                    });
                    await page.setViewportSize({
                        width: 768,
                        height: 1024,
                    });
                    await page.waitForTimeout(80);
                    pageRecord.viewports.push({
                        name: 'tablet-rtl-light',
                        ...(await collectViewportState()),
                    });
                    pageRecord.browser_errors = [...activePageErrors];
                } catch (error) {
                    const message =
                        error instanceof Error ? error.message : String(error);

                    failures.push({
                        pagePath,
                        reason: message,
                        browserErrors: [...activePageErrors],
                    });
                    pageRecord.execution_error = message;
                }

                report.pages.push(pageRecord);
            }
        } finally {
            report.blocked_mutation_requests = [...blockedMutationRequests];
            report.blocked_external_requests = [...blockedExternalRequests];
            report.summary = {
                pages_examined: report.pages.length,
                route_mapped_pages: report.pages.filter(
                    ({ route_evidence }) =>
                        (route_evidence?.route_count ?? 0) > 0,
                ).length,
                route_alias_only_pages: report.pages.filter(
                    ({ route_evidence }) =>
                        (route_evidence?.route_count ?? 0) === 0 &&
                        Boolean(route_evidence?.module_alias_of),
                ).length,
                legacy_unrouted_pages: report.pages.filter(
                    ({ route_evidence }) =>
                        route_evidence?.acceptance_status ===
                        'legacy_unrouted_module',
                ).length,
                mounted_pages: report.pages.filter(
                    ({ mount }) =>
                        mount?.renderStatus?.status === 'ready' &&
                        mount?.appChildren > 0 &&
                        !mount?.errorBoundary,
                ).length,
                pages_with_browser_errors: report.pages.filter(
                    ({ browser_errors }) => browser_errors.length > 0,
                ).length,
                pages_with_execution_errors: report.pages.filter(
                    ({ execution_error }) => Boolean(execution_error),
                ).length,
                pages_with_horizontal_overflow: report.pages.filter(
                    (item) =>
                        (item.mount?.horizontalOverflow ?? 0) > 1 ||
                        item.viewports.some(
                            ({ horizontalOverflow }) => horizontalOverflow > 1,
                        ),
                ).length,
                axe_violations: report.pages.reduce(
                    (total, item) =>
                        total +
                        Object.values(item.axe).reduce(
                            (subtotal, result) =>
                                subtotal + result.violations.length,
                            0,
                        ),
                    0,
                ),
                blocked_mutation_requests: blockedMutationRequests.length,
                blocked_external_requests: blockedExternalRequests.length,
            };

            mkdirSync(resolve(root, 'artifacts/ux131'), {
                recursive: true,
            });
            writeFileSync(
                reportPath,
                JSON.stringify(report, null, 2) + '\n',
                'utf8',
            );
        }

        assert.deepEqual(
            blockedMutationRequests,
            [],
            'The read-only page fixture attempted to issue a mutation request.',
        );
        assert.deepEqual(
            failures,
            [],
            'One or more of the 131 page components failed to mount. See artifacts/ux131/page-acceptance.json.',
        );
        assert.equal(report.pages.length, debugPagePath ? 1 : 131);
        if (!debugPagePath) {
            assert.equal(report.summary.pages_examined, 131);
            assert.equal(report.summary.route_mapped_pages, 114);
            assert.equal(report.summary.route_alias_only_pages, 16);
            assert.equal(report.summary.legacy_unrouted_pages, 1);
            assert.equal(report.summary.mounted_pages, 131);
            assert.equal(report.summary.pages_with_browser_errors, 0);
            assert.equal(report.summary.pages_with_execution_errors, 0);
            assert.equal(report.summary.pages_with_horizontal_overflow, 0);
            assert.equal(report.summary.axe_violations, 0);
            assert.equal(
                report.pages.filter(
                    (item) => Object.keys(item.axe).length === 2,
                ).length,
                131,
                'Every page must complete desktop and mobile WCAG 2.2 AA Axe scans.',
            );
        }

        console.log(
            [
                'UX131_RENDERED_PAGES=' + report.summary.mounted_pages,
                'UX131_PAGE_ERRORS=' + report.summary.pages_with_browser_errors,
                'UX131_OVERFLOW_PAGES=' +
                    report.summary.pages_with_horizontal_overflow,
                'UX131_AXE_VIOLATIONS=' + report.summary.axe_violations,
            ].join('; '),
        );
    },
);
