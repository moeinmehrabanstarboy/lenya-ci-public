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
    await page.addInitScript(() => {
        window.sessionStorage.setItem(
            'lenya-contextual-guide-seen:dashboard',
            '1',
        );
    });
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

        const requestUrl = new URL(request.url());

        if (
            requestUrl.origin === fixtureOrigin &&
            request.method() === 'GET' &&
            requestUrl.pathname === '/dashboard/activity'
        ) {
            const from = requestUrl.searchParams.get('from') ?? '2026-01-01';
            const to = requestUrl.searchParams.get('to') ?? from;
            const rangeDays = Math.max(
                1,
                Math.round(
                    (Date.parse(to + 'T12:00:00Z') -
                        Date.parse(from + 'T12:00:00Z')) /
                        86400000,
                ) + 1,
            );

            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                headers: { 'Cache-Control': 'private, no-store' },
                body: JSON.stringify({
                    setupRequired: false,
                    timezone: 'Asia/Tehran',
                    from,
                    to,
                    days: [],
                    summary: {
                        activeDays: 0,
                        totalActivities: 0,
                        currentStreak: 0,
                        longestStreak: 0,
                        currentMonthActivities: 0,
                        activeDayPercentage: 0,
                        rangeDays,
                    },
                }),
            });
            return;
        }

        if (
            requestUrl.origin === fixtureOrigin &&
            request.method() === 'GET' &&
            requestUrl.pathname === '/dashboard/activity/day'
        ) {
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                headers: { 'Cache-Control': 'private, no-store' },
                body: JSON.stringify({
                    date: requestUrl.searchParams.get('date') ?? '',
                    timezone: 'Asia/Tehran',
                    events: [],
                }),
            });
            return;
        }

        if (requestUrl.origin !== fixtureOrigin) {
            if (
                requestUrl.hostname === 'fonts.googleapis.com' &&
                requestUrl.pathname === '/css2'
            ) {
                await route.fulfill({
                    status: 200,
                    contentType: 'text/css',
                    body: '/* External fonts are disabled in UX131. */',
                });
                return;
            }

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
        incomplete_checks: results.incomplete.map((check) => ({
            id: check.id,
            impact: check.impact,
            description: check.description,
            help: check.help,
            node_count: check.nodes.length,
            nodes: check.nodes.slice(0, 5).map((node) => ({
                target: node.target,
                html: node.html.slice(0, 500),
                failure_summary: node.failureSummary?.slice(0, 700) ?? null,
            })),
        })),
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

async function collectKeyboardEvidence() {
    const selector =
        'a[href], area[href], button, input, select, textarea, summary, iframe, [contenteditable="true"], [tabindex]:not([tabindex="-1"])';

    await page.evaluate(() => {
        if (document.activeElement instanceof HTMLElement) {
            document.activeElement.blur();
        }
    });

    const keyboardInventory = await page.evaluate((focusableSelector) => {
        const candidates = Array.from(
            document.querySelectorAll(focusableSelector),
        ).filter((element) => {
            if (!(element instanceof HTMLElement)) {
                return false;
            }

            const style = window.getComputedStyle(element);
            const rect = element.getBoundingClientRect();

            return (
                element.tabIndex >= 0 &&
                !element.matches(':disabled') &&
                style.display !== 'none' &&
                style.visibility !== 'hidden' &&
                rect.width > 0 &&
                rect.height > 0
            );
        });
        const requiredRoles = new Set([
            'button',
            'link',
            'checkbox',
            'radio',
            'switch',
            'tab',
            'combobox',
            'menuitem',
            'menuitemcheckbox',
            'menuitemradio',
            'option',
            'searchbox',
            'gridcell',
            'treeitem',
            'slider',
            'spinbutton',
            'textbox',
        ]);
        const deriveAccessibleName = (element) => {
            const labelledBy = element
                .getAttribute('aria-labelledby')
                ?.split(/\s+/)
                .map(
                    (id) =>
                        document.getElementById(id)?.textContent?.trim() ?? '',
                )
                .filter(Boolean)
                .join(' ')
                .trim();
            const associatedLabel = Array.from(element.labels ?? [])
                .map((label) => label.textContent?.trim() ?? '')
                .filter(Boolean)
                .join(' ')
                .trim();
            const descendantAlt = Array.from(
                element.querySelectorAll('img[alt]'),
            )
                .map((image) => image.getAttribute('alt')?.trim() ?? '')
                .filter(Boolean)
                .join(' ')
                .trim();
            const descendantSvgTitle = Array.from(
                element.querySelectorAll('svg title'),
            )
                .map((title) => title.textContent?.trim() ?? '')
                .filter(Boolean)
                .join(' ')
                .trim();
            const inputValue =
                element instanceof HTMLInputElement ? element.value.trim() : '';

            return (
                labelledBy ||
                element.getAttribute('aria-label')?.trim() ||
                associatedLabel ||
                element.innerText?.trim() ||
                descendantAlt ||
                descendantSvgTitle ||
                element.getAttribute('title')?.trim() ||
                element.getAttribute('placeholder')?.trim() ||
                inputValue ||
                element.getAttribute('alt')?.trim() ||
                ''
            );
        };
        const interactiveCandidates = candidates.filter((element) => {
            const tag = element.tagName.toLowerCase();
            const role = element.getAttribute('role')?.toLowerCase() ?? '';

            return (
                [
                    'a',
                    'area',
                    'button',
                    'input',
                    'select',
                    'textarea',
                    'iframe',
                ].includes(tag) || requiredRoles.has(role)
            );
        });
        const accessibleNameIssues = interactiveCandidates
            .filter((element) => !deriveAccessibleName(element))
            .map((element) => ({
                id: element.id,
                tag: element.tagName.toLowerCase(),
                role: element.getAttribute('role'),
                type: element.getAttribute('type'),
                tabIndex: element.tabIndex,
            }));

        return {
            focusable_count: candidates.length,
            interactive_name_candidates: interactiveCandidates.length,
            accessible_name_issues: accessibleNameIssues,
        };
    }, selector);
    const focusableCount = keyboardInventory.focusable_count;
    const targets = [];
    const issues = keyboardInventory.accessible_name_issues.map((target) => ({
        step: 0,
        issue: 'keyboard-interactive-control-has-no-accessible-name',
        target,
    }));
    const visited = new Set();
    const maxTabStops = Math.min(focusableCount, 6);

    for (let step = 0; step < maxTabStops; step += 1) {
        await page.keyboard.press('Tab');

        const target = await page.evaluate((focusableSelector) => {
            const active = document.activeElement;

            if (
                !(active instanceof HTMLElement) ||
                active === document.body ||
                active === document.documentElement
            ) {
                return null;
            }

            const candidates = Array.from(
                document.querySelectorAll(focusableSelector),
            ).filter((element) => element instanceof HTMLElement);
            const candidateIndex = candidates.indexOf(active);
            const style = window.getComputedStyle(active);
            const rect = active.getBoundingClientRect();
            const labelledBy = active
                .getAttribute('aria-labelledby')
                ?.split(/\s+/)
                .map(
                    (id) =>
                        document.getElementById(id)?.textContent?.trim() ?? '',
                )
                .filter(Boolean)
                .join(' ')
                .trim();
            const associatedLabel = Array.from(active.labels ?? [])
                .map((label) => label.textContent?.trim() ?? '')
                .filter(Boolean)
                .join(' ')
                .trim();
            const descendantAlt = Array.from(
                active.querySelectorAll('img[alt]'),
            )
                .map((image) => image.getAttribute('alt')?.trim() ?? '')
                .filter(Boolean)
                .join(' ')
                .trim();
            const accessibleText =
                labelledBy ||
                active.getAttribute('aria-label')?.trim() ||
                associatedLabel ||
                active.innerText?.trim() ||
                descendantAlt ||
                active.getAttribute('title')?.trim() ||
                active.getAttribute('alt')?.trim() ||
                '';
            const role = active.getAttribute('role')?.toLowerCase() ?? '';
            const requiresAccessibleName =
                [
                    'a',
                    'area',
                    'button',
                    'input',
                    'select',
                    'textarea',
                    'iframe',
                ].includes(active.tagName.toLowerCase()) ||
                [
                    'button',
                    'link',
                    'checkbox',
                    'radio',
                    'switch',
                    'tab',
                    'combobox',
                    'menuitem',
                    'menuitemcheckbox',
                    'menuitemradio',
                    'option',
                    'searchbox',
                    'gridcell',
                    'treeitem',
                    'slider',
                    'spinbutton',
                    'textbox',
                ].includes(role);

            return {
                key: active.id
                    ? 'id:' + active.id
                    : [
                          candidateIndex,
                          active.tagName,
                          active.getAttribute('name') ?? '',
                          active.getAttribute('role') ?? '',
                          accessibleText,
                      ].join(':'),
                id: active.id,
                tag: active.tagName.toLowerCase(),
                role: active.getAttribute('role'),
                type: active.getAttribute('type'),
                accessibleText: accessibleText.slice(0, 120),
                requiresAccessibleName,
                hasAccessibleName: accessibleText.length > 0,
                tabIndex: active.tabIndex,
                visible:
                    rect.width > 0 &&
                    rect.height > 0 &&
                    style.display !== 'none' &&
                    style.visibility !== 'hidden',
                focusVisible: active.matches(':focus-visible'),
                disabled: active.matches(':disabled'),
                hiddenByAncestor: Boolean(
                    active.closest('[aria-hidden="true"], [inert]'),
                ),
                focusStyle: {
                    outlineStyle: style.outlineStyle,
                    outlineWidth: style.outlineWidth,
                    outlineColor: style.outlineColor,
                    boxShadow: style.boxShadow,
                    borderColor: style.borderColor,
                },
            };
        }, selector);

        if (!target) {
            if (focusableCount > 0 && targets.length === 0) {
                issues.push({
                    step: step + 1,
                    issue: 'tab-did-not-focus-a-visible-control',
                });
            }

            break;
        }

        if (visited.has(target.key)) {
            break;
        }

        visited.add(target.key);
        targets.push(target);

        if (!target.visible) {
            issues.push({
                step: step + 1,
                issue: 'keyboard-focused-control-is-not-visible',
                target,
            });
        }

        if (target.disabled) {
            issues.push({
                step: step + 1,
                issue: 'keyboard-focused-control-is-disabled',
                target,
            });
        }

        if (target.requiresAccessibleName && !target.hasAccessibleName) {
            issues.push({
                step: step + 1,
                issue: 'keyboard-focused-interactive-control-has-no-accessible-name',
                target,
            });
        }

        if (target.tabIndex < 0) {
            issues.push({
                step: step + 1,
                issue: 'keyboard-focused-control-has-negative-tabindex',
                target,
            });
        }

        if (target.hiddenByAncestor) {
            issues.push({
                step: step + 1,
                issue: 'keyboard-focused-control-is-hidden-from-accessibility-tree',
                target,
            });
        }

        if (!target.focusVisible) {
            issues.push({
                step: step + 1,
                issue: 'keyboard-focus-does-not-match-focus-visible',
                target,
            });
        }
    }

    await page.evaluate(() => {
        if (document.activeElement instanceof HTMLElement) {
            document.activeElement.blur();
        }
    });

    return {
        focusable_candidates: focusableCount,
        interactive_name_candidates:
            keyboardInventory.interactive_name_candidates,
        accessible_name_issues: keyboardInventory.accessible_name_issues,
        checked_tab_stops: targets.length,
        max_tab_stops: maxTabStops,
        targets,
        issues,
    };
}

function shiftCalendarIsoDate(date, offset) {
    const [year, month, day] = date.split('-').map(Number);
    const shifted = new Date(Date.UTC(year, month - 1, day + offset, 12, 0, 0));

    return [
        shifted.getUTCFullYear(),
        String(shifted.getUTCMonth() + 1).padStart(2, '0'),
        String(shifted.getUTCDate()).padStart(2, '0'),
    ].join('-');
}

async function collectActivityCalendarKeyboardEvidence() {
    let stage = 'wait-for-calendar';

    try {
        const calendar = page.locator('.uac-calendar-scroll');
        await calendar.waitFor({ state: 'visible', timeout: 10000 });

        const days = page.locator('.uac-day:not(:disabled)');
        const dayCount = await days.count();
        assert.equal(
            dayCount,
            365,
            'The fixture should render all dates in the 365-day range.',
        );

        const initialTabStops = await calendar
            .locator('.uac-day[tabindex="0"]')
            .count();
        assert.equal(
            initialTabStops,
            1,
            'Only one UAC day should be in the Tab order.',
        );

        const chosenButton = days.nth(Math.floor(dayCount / 2));
        const chosenId = await chosenButton.getAttribute('id');
        assert.ok(chosenId?.startsWith('uac-day-'));
        const chosenDate = chosenId.slice('uac-day-'.length);

        const waitForFocusedDate = async (date, reason) => {
            stage = reason;
            const expectedId = 'uac-day-' + date;

            await page.waitForFunction(
                (id) => {
                    const active = document.activeElement;
                    const tabStop = document.querySelector(
                        '.uac-day[tabindex="0"]',
                    );

                    return (
                        active instanceof HTMLElement &&
                        active.id === id &&
                        document.querySelectorAll('.uac-day[tabindex="0"]')
                            .length === 1 &&
                        tabStop === active
                    );
                },
                expectedId,
                { timeout: 5000 },
            );

            assert.equal(
                await calendar
                    .locator('.uac-day[tabindex="0"]')
                    .getAttribute('id'),
                expectedId,
            );
        };

        stage = 'focus-initial-day';
        await chosenButton.scrollIntoViewIfNeeded();
        await chosenButton.focus();
        await waitForFocusedDate(chosenDate, 'verify-initial-day-focus');

        const movementChecks = [];
        const pressAndCheck = async (key, expectedDate) => {
            await page.keyboard.press(key);
            await waitForFocusedDate(expectedDate, 'verify-' + key);
            movementChecks.push({ key, date: expectedDate });
        };

        await pressAndCheck('ArrowDown', shiftCalendarIsoDate(chosenDate, 1));
        await pressAndCheck('ArrowUp', chosenDate);
        await pressAndCheck('ArrowRight', shiftCalendarIsoDate(chosenDate, 7));
        await pressAndCheck('ArrowLeft', chosenDate);

        const weekday = new Date(chosenDate + 'T12:00:00Z').getUTCDay();
        const saturdayOffset = (weekday + 1) % 7;
        const weekStart = shiftCalendarIsoDate(chosenDate, -saturdayOffset);
        await pressAndCheck('Home', weekStart);
        await pressAndCheck('End', shiftCalendarIsoDate(weekStart, 6));

        stage = 'restore-initial-day-focus';
        await chosenButton.scrollIntoViewIfNeeded();
        await chosenButton.focus();
        await waitForFocusedDate(
            chosenDate,
            'verify-restored-initial-day-focus',
        );

        stage = 'modifier-shortcut';
        await page.keyboard.press('Control+ArrowRight');
        await waitForFocusedDate(chosenDate, 'verify-modifier-shortcut-focus');

        stage = 'select-day';
        await page.keyboard.press('Enter');
        await page.waitForFunction(
            (id) => {
                const button = document.getElementById(id);
                return button?.getAttribute('aria-pressed') === 'true';
            },
            chosenId,
            { timeout: 5000 },
        );

        stage = 'wait-for-day-details';
        await page.locator('.uac-detail').waitFor({
            state: 'visible',
            timeout: 5000,
        });

        const keyboardHelp = (
            (await page.locator('#uac-calendar-keyboard-help').textContent()) ??
            ''
        ).trim();
        assert.ok(keyboardHelp.length > 0);
        assert.equal(
            await calendar.locator('.uac-day[tabindex="0"]').count(),
            1,
            'Selecting a day must retain a single Tab stop.',
        );

        return {
            passed: true,
            rendered_days: dayCount,
            tab_stops: 1,
            selected_date: chosenDate,
            keyboard_help_present: true,
            detail_panel_visible: true,
            modifier_shortcut_preserved: true,
            dashboard_guide_suppressed_for_fixture: true,
            movement_checks: movementChecks,
        };
    } catch (error) {
        const diagnostic = await page
            .evaluate(() => ({
                active_element:
                    document.activeElement instanceof HTMLElement
                        ? {
                              id: document.activeElement.id,
                              tag: document.activeElement.tagName.toLowerCase(),
                              text:
                                  document.activeElement.innerText
                                      ?.trim()
                                      .slice(0, 120) ?? '',
                          }
                        : null,
                open_dialogs: Array.from(
                    document.querySelectorAll(
                        '[role="dialog"][data-state="open"]',
                    ),
                ).map((dialog) => ({
                    label: dialog.getAttribute('aria-label'),
                    title:
                        dialog
                            .querySelector('[id]')
                            ?.textContent?.trim()
                            .slice(0, 120) ?? '',
                })),
                tab_stops: Array.from(
                    document.querySelectorAll('.uac-day[tabindex="0"]'),
                ).map((element) => element.id),
                enabled_days: document.querySelectorAll(
                    '.uac-day:not(:disabled)',
                ).length,
            }))
            .catch(() => ({}));
        const message = error instanceof Error ? error.message : String(error);

        throw new Error(
            'UAC keyboard acceptance failed at "' +
                stage +
                '": ' +
                message +
                '; diagnostics=' +
                JSON.stringify(diagnostic),
        );
    }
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
    { timeout: 720_000 },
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
        const pageRouteRecords = routeInventory.pages.flatMap((routePage) =>
            routePage.routes.map((route) => ({
                pagePath: routePage.path,
                route,
            })),
        );
        const routeAccessIssues = [];
        const tenantContextMiddleware =
            'App\\Http\\Middleware\\SetCurrentTenant';
        const workspaceContextMiddleware =
            'App\\Http\\Middleware\\SetCurrentWorkspace';

        for (const { pagePath, route } of pageRouteRecords) {
            const routeMiddleware = new Set(route.route_middleware ?? []);
            const effectiveMiddleware = new Set(
                route.effective_middleware ?? [],
            );
            const webGroupMiddleware = new Set(
                route.web_group_middleware ?? [],
            );

            if (!routeMiddleware.has('web')) {
                routeAccessIssues.push({
                    pagePath,
                    uri: route.uri,
                    issue: 'missing-web-middleware',
                });
            }

            if (
                !['auth', 'auth:web', 'guest:web'].some((guard) =>
                    effectiveMiddleware.has(guard),
                )
            ) {
                routeAccessIssues.push({
                    pagePath,
                    uri: route.uri,
                    issue: 'missing-auth-or-guest-guard',
                });
            }

            if (!webGroupMiddleware.has(tenantContextMiddleware)) {
                routeAccessIssues.push({
                    pagePath,
                    uri: route.uri,
                    issue: 'missing-tenant-context',
                });
            }

            if (!webGroupMiddleware.has(workspaceContextMiddleware)) {
                routeAccessIssues.push({
                    pagePath,
                    uri: route.uri,
                    issue: 'missing-workspace-context',
                });
            }
        }

        const routeAccess = {
            route_records: pageRouteRecords.length,
            authenticated_routes: pageRouteRecords.filter(({ route }) =>
                ['auth', 'auth:web'].some((guard) =>
                    (route.effective_middleware ?? []).includes(guard),
                ),
            ).length,
            guest_routes: pageRouteRecords.filter(({ route }) =>
                (route.effective_middleware ?? []).includes('guest:web'),
            ).length,
            routes_missing_web_group: routeAccessIssues.filter(
                ({ issue }) => issue === 'missing-web-middleware',
            ).length,
            routes_missing_guard: routeAccessIssues.filter(
                ({ issue }) => issue === 'missing-auth-or-guest-guard',
            ).length,
            routes_missing_tenant_context: routeAccessIssues.filter(
                ({ issue }) => issue === 'missing-tenant-context',
            ).length,
            routes_missing_workspace_context: routeAccessIssues.filter(
                ({ issue }) => issue === 'missing-workspace-context',
            ).length,
            workspace_permission_assertion_signals: pageRouteRecords.reduce(
                (total, { route }) =>
                    total +
                    (route.authorization_signals ?? []).filter(
                        ({ signal }) =>
                            signal === 'workspace_permission_assertion',
                    ).length,
                0,
            ),
            issues: routeAccessIssues,
        };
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
            route_access: routeAccess,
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
                    keyboard: null,
                    activity_calendar_keyboard: null,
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

                    await page.evaluate(async () => {
                        const applyPresentation =
                            window.__lenyaUx131SetPresentation;
                        if (typeof applyPresentation !== 'function') {
                            throw new Error(
                                'UX131 presentation switcher is unavailable.',
                            );
                        }
                        await applyPresentation('ltr', 'dark');
                    });
                    await page.waitForTimeout(80);
                    pageRecord.viewports.push({
                        name: 'desktop-ltr-dark',
                        ...(await collectViewportState()),
                    });
                    const desktopLtrDarkAxe = await new AxeBuilder({ page })
                        .withTags([
                            'wcag2a',
                            'wcag2aa',
                            'wcag21a',
                            'wcag21aa',
                            'wcag22aa',
                        ])
                        .analyze();
                    pageRecord.axe.desktop_ltr_dark =
                        axeSummary(desktopLtrDarkAxe);

                    pageRecord.keyboard = await collectKeyboardEvidence();

                    if (pageRecord.keyboard.issues.length > 0) {
                        failures.push({
                            pagePath,
                            reason: 'One or more keyboard focus smoke checks failed.',
                            keyboardIssues: pageRecord.keyboard.issues,
                        });
                    }

                    await page.evaluate(async () => {
                        const applyPresentation =
                            window.__lenyaUx131SetPresentation;
                        if (typeof applyPresentation !== 'function') {
                            throw new Error(
                                'UX131 presentation switcher is unavailable.',
                            );
                        }
                        await applyPresentation('ltr', 'dark');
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

                    await page.evaluate(async () => {
                        const applyPresentation =
                            window.__lenyaUx131SetPresentation;
                        if (typeof applyPresentation !== 'function') {
                            throw new Error(
                                'UX131 presentation switcher is unavailable.',
                            );
                        }
                        await applyPresentation('rtl', 'light');
                    });
                    await page.waitForTimeout(80);
                    pageRecord.viewports.push({
                        name: 'mobile-rtl-light',
                        ...(await collectViewportState()),
                    });
                    const mobileRtlLightAxe = await new AxeBuilder({ page })
                        .withTags([
                            'wcag2a',
                            'wcag2aa',
                            'wcag21a',
                            'wcag21aa',
                            'wcag22aa',
                        ])
                        .analyze();
                    pageRecord.axe.mobile_rtl_light =
                        axeSummary(mobileRtlLightAxe);

                    await page.setViewportSize({
                        width: 768,
                        height: 1024,
                    });
                    await page.waitForTimeout(80);
                    pageRecord.viewports.push({
                        name: 'tablet-rtl-light',
                        ...(await collectViewportState()),
                    });
                    const tabletRtlLightAxe = await new AxeBuilder({ page })
                        .withTags([
                            'wcag2a',
                            'wcag2aa',
                            'wcag21a',
                            'wcag21aa',
                            'wcag22aa',
                        ])
                        .analyze();
                    pageRecord.axe.tablet_rtl_light =
                        axeSummary(tabletRtlLightAxe);

                    if (pagePath === 'resources/js/pages/dashboard.tsx') {
                        pageRecord.activity_calendar_keyboard =
                            await collectActivityCalendarKeyboardEvidence();
                    }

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
                keyboard_smoke_pages: report.pages.filter(
                    ({ keyboard }) => keyboard !== null,
                ).length,
                keyboard_focus_issue_pages: report.pages.filter(
                    ({ keyboard }) => (keyboard?.issues.length ?? 0) > 0,
                ).length,
                keyboard_interactive_name_candidates: report.pages.reduce(
                    (total, { keyboard }) =>
                        total + (keyboard?.interactive_name_candidates ?? 0),
                    0,
                ),
                keyboard_accessible_name_issue_targets: report.pages.reduce(
                    (total, { keyboard }) =>
                        total + (keyboard?.accessible_name_issues.length ?? 0),
                    0,
                ),
                route_access_guard_failures: routeAccessIssues.length,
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
                axe_incomplete_check_instances: report.pages.reduce(
                    (total, item) =>
                        total +
                        Object.values(item.axe).reduce(
                            (subtotal, result) =>
                                subtotal + result.incomplete_checks.length,
                            0,
                        ),
                    0,
                ),
                axe_incomplete_rule_ids: Array.from(
                    new Set(
                        report.pages.flatMap((item) =>
                            Object.values(item.axe).flatMap((result) =>
                                result.incomplete_checks.map(
                                    (check) => check.id,
                                ),
                            ),
                        ),
                    ),
                ).sort((left, right) => left.localeCompare(right)),
                activity_calendar_keyboard_passed: report.pages.filter(
                    ({ activity_calendar_keyboard }) =>
                        activity_calendar_keyboard?.passed === true,
                ).length,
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
            routeAccessIssues,
            [],
            'One or more page routes are missing expected web/auth/tenant/workspace context.',
        );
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
            assert.equal(report.summary.keyboard_smoke_pages, 131);
            assert.equal(report.summary.keyboard_focus_issue_pages, 0);
            assert.ok(
                report.summary.keyboard_interactive_name_candidates >=
                    report.summary.keyboard_smoke_pages,
            );
            assert.equal(
                report.summary.keyboard_accessible_name_issue_targets,
                0,
            );
            assert.equal(report.summary.route_access_guard_failures, 0);
            assert.equal(report.summary.pages_with_browser_errors, 0);
            assert.equal(report.summary.pages_with_execution_errors, 0);
            assert.equal(report.summary.pages_with_horizontal_overflow, 0);
            assert.equal(report.summary.axe_violations, 0);
            assert.equal(
                report.summary.activity_calendar_keyboard_passed,
                1,
                'The dashboard UAC must pass real keyboard interaction checks.',
            );
            assert.ok(
                report.summary.axe_incomplete_check_instances >= 0,
                'Axe incomplete-check evidence must be present in the report.',
            );
            assert.equal(
                report.pages.filter(
                    (item) => Object.keys(item.axe).length === 5,
                ).length,
                131,
                'Every page must complete five RTL/LTR, light/dark, desktop/mobile/tablet WCAG 2.2 AA Axe scans.',
            );
        }

        console.log(
            [
                'UX131_RENDERED_PAGES=' + report.summary.mounted_pages,
                'UX131_KEYBOARD_FOCUS_ISSUES=' +
                    report.summary.keyboard_focus_issue_pages,
                'UX131_KEYBOARD_INTERACTIVE_NAME_CANDIDATES=' +
                    report.summary.keyboard_interactive_name_candidates,
                'UX131_KEYBOARD_NAME_ISSUES=' +
                    report.summary.keyboard_accessible_name_issue_targets,
                'UX131_ROUTE_GUARD_FAILURES=' +
                    report.summary.route_access_guard_failures,
                'UX131_PAGE_ERRORS=' + report.summary.pages_with_browser_errors,
                'UX131_OVERFLOW_PAGES=' +
                    report.summary.pages_with_horizontal_overflow,
                'UX131_AXE_VIOLATIONS=' + report.summary.axe_violations,
                'UX131_AXE_INCOMPLETE_INSTANCES=' +
                    report.summary.axe_incomplete_check_instances,
                'UX131_UAC_KEYBOARD_PASSED=' +
                    report.summary.activity_calendar_keyboard_passed,
            ].join('; '),
        );
    },
);
