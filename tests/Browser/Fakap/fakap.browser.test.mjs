import assert from 'node:assert/strict';
import { after, afterEach, before, beforeEach, describe, it } from 'node:test';

import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const fixtureUrl =
    process.env.LENYA_FAKAP_BROWSER_URL ??
    'http://127.0.0.1:4174/tests/Browser/Fakap/fixture.html';

let browser;
let context;
let page;
const pageErrors = [];

async function openFixture(
    name,
    viewport = { width: 1365, height: 900 },
    firstRun = false,
) {
    context = await browser.newContext({ viewport });
    page = await context.newPage();
    page.on('pageerror', (error) => pageErrors.push(error.message));
    await page.goto(
        fixtureUrl +
            '?page=' +
            name +
            (firstRun ? '&first-run=1' : ''),
    );
    try {
        await page.locator('#app > *').first().waitFor({
            state: 'visible',
            timeout: 15000,
        });
    } catch (error) {
        const diagnostic = await page.evaluate(() => ({
            body: document.body.innerText.slice(0, 1800),
            appMarkup: document.querySelector('#app')?.innerHTML.slice(0, 1200),
        }));
        throw new Error(
            'Fakap fixture failed to render: ' +
                JSON.stringify({
                    pageErrors,
                    diagnostic,
                    cause: String(error),
                }),
        );
    }
}

async function assertNoHorizontalOverflow() {
    const overflow = await page.evaluate(
        () =>
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
    );
    assert.ok(
        overflow <= 1,
        'RTL viewport has horizontal overflow of ' + overflow + 'px',
    );
}

async function assertNoSeriousAccessibilityViolations() {
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
        .analyze();
    const serious = results.violations.filter(
        (violation) =>
            violation.impact === 'serious' || violation.impact === 'critical',
    );
    assert.deepEqual(
        serious.map((violation) => ({
            id: violation.id,
            impact: violation.impact,
            description: violation.description,
            nodes: violation.nodes.map((node) => ({
                target: node.target,
                html: node.html,
                failureSummary: node.failureSummary,
            })),
        })),
        [],
        'Serious or critical WCAG violations were found.',
    );
}

void describe('Fakap workspace dashboard and pricing browser QA', () => {
    before(async () => {
        browser = await chromium.launch({
            headless: true,
            args: ['--no-sandbox'],
        });
    });

    after(async () => {
        await browser?.close();
    });

    beforeEach(async () => {
        page = undefined;
    });

    afterEach(async () => {
        await context?.close();
        context = undefined;
        page = undefined;
        pageErrors.length = 0;
    });

    void it('offers contextual help on first dashboard visit without blocking the default fixture', async () => {
        await openFixture('dashboard', { width: 1365, height: 900 }, true);

        await page
            .getByRole('heading', { name: 'داشبورد شخصی' })
            .waitFor({ state: 'visible' });
        await page.getByRole('dialog').waitFor({ state: 'visible' });
    });

    void it('keeps the personal workspace visible while business-family filters change', async () => {
        await openFixture('dashboard');

        const personalHeading = page.getByRole('heading', {
            name: 'فضای شخصی',
        });
        await personalHeading.waitFor({ state: 'visible' });

        const filters = page.getByRole('group', {
            name: 'فیلتر خانواده‌های فضای کاری',
        });

        await filters.getByRole('button', { name: /صنعتی/ }).click();
        await personalHeading.waitFor({ state: 'visible' });
        await page.getByRole('heading', { name: 'فضاهای صنعتی' }).waitFor();

        await filters.getByRole('button', { name: /پیمانکاری/ }).click();
        await personalHeading.waitFor({ state: 'visible' });
        await page.getByRole('heading', { name: 'فضاهای پیمانکاری' }).waitFor();

        await filters
            .getByRole('button', { name: /همه فضاهای کسب‌وکاری/ })
            .click();
        await personalHeading.waitFor({ state: 'visible' });
    });

    void it('filters, searches and exposes profile-specific dashboard destinations', async () => {
        await openFixture('dashboard');

        const filters = page.getByRole('group', {
            name: 'فیلتر خانواده‌های فضای کاری',
        });

        await filters.getByRole('button', { name: /مشارکتی/ }).click();
        await page
            .locator('[data-slot="card-title"]')
            .filter({ hasText: 'فروشگاه مشارکتی' })
            .waitFor();
        await page
            .getByText('مالک: مالک مجموعه دیگر', { exact: true })
            .waitFor();

        await filters
            .getByRole('button', { name: /همه فضاهای کسب‌وکاری/ })
            .click();

        const search = page.getByRole('searchbox', {
            name: 'جست‌وجوی فضای کاری',
        });
        await search.fill('کارخانه سپهر');
        await page
            .locator('[data-slot="card-title"]')
            .filter({ hasText: 'کارخانه سپهر' })
            .waitFor();
        await search.fill('');

        await filters
            .getByRole('button', { name: /همه فضاهای کسب‌وکاری/ })
            .click();

        const gamingLink = page.getByRole('link', {
            name: /ورود به داشبورد گیم‌نت/,
        });
        await gamingLink.waitFor();
        assert.equal(
            await gamingLink.getAttribute('href'),
            '/workspaces/11/gaming',
        );

        const factoryLink = page.getByRole('link', {
            name: /ورود به پنل مدیریت تولید/,
        });
        await factoryLink.waitFor();
        assert.equal(
            await factoryLink.getAttribute('href'),
            '/workspaces/12/manufacturing',
        );

        const contractorLink = page.getByRole('link', {
            name: /ورود به مدیریت پروژه‌ها/,
        });
        await contractorLink.waitFor();
        assert.equal(
            await contractorLink.getAttribute('href'),
            '/workspaces/13/projects',
        );
    });

    void it('shows archived workspaces separately and supports vertical scrolling on mobile', async () => {
        await openFixture('dashboard', { width: 375, height: 812 });

        await assertNoHorizontalOverflow();
        await page.getByRole('heading', { name: 'فضای شخصی' }).waitFor();
        await page
            .getByRole('heading', { name: 'بایگانی فضاهای کاری' })
            .waitFor();

        const dimensions = await page.evaluate(() => ({
            clientHeight: document.documentElement.clientHeight,
            scrollHeight: document.documentElement.scrollHeight,
        }));
        assert.ok(
            dimensions.scrollHeight > dimensions.clientHeight,
            'The full dashboard must remain vertically scrollable on mobile.',
        );

        await page.evaluate(() =>
            window.scrollTo(0, document.body.scrollHeight),
        );
        await page
            .locator('[data-slot="card-title"]')
            .filter({ hasText: 'فروشگاه بایگانی‌شده' })
            .waitFor({ state: 'visible' });
        await assertNoHorizontalOverflow();
    });

    void it('keeps desktop dashboard content within the viewport and passes serious accessibility checks', async () => {
        await openFixture('dashboard');
        await page.waitForFunction(
            () => {
                const accountBar = document.querySelector(
                    '.dashboard-account-bar',
                );

                return (
                    accountBar !== null &&
                    Number.parseFloat(
                        window.getComputedStyle(accountBar).opacity,
                    ) >= 0.999
                );
            },
            null,
            { timeout: 10000 },
        );
        await assertNoHorizontalOverflow();
        await assertNoSeriousAccessibilityViolations();
    });

    void it('supports a compact desktop workspace rail without losing navigation', async () => {
        await openFixture('dashboard');

        const sidebar = page.locator('.lenya-workspace-sidebar');
        await page
            .getByRole('navigation', { name: 'بخش‌های فضای کاری' })
            .waitFor({ state: 'visible' });

        const expandedWidth = await sidebar.evaluate(
            (element) => element.getBoundingClientRect().width,
        );
        await page.getByRole('button', { name: 'جمع‌کردن ناوبری' }).click();
        await page
            .locator('.lenya-workspace-shell.is-sidebar-collapsed')
            .waitFor();

        await page.waitForFunction(() => {
            const rail = document.querySelector('.lenya-workspace-sidebar');

            return rail !== null && rail.getBoundingClientRect().width <= 80;
        });

        const collapsedWidth = await sidebar.evaluate(
            (element) => element.getBoundingClientRect().width,
        );
        assert.ok(
            collapsedWidth < expandedWidth,
            'The desktop navigation should collapse to a compact icon rail.',
        );
        await assertNoHorizontalOverflow();
    });

    void it('opens the shared command center from the mobile navigation dock', async () => {
        await openFixture('dashboard', { width: 375, height: 812 });

        const mobileNavigation = page.getByRole('navigation', {
            name: 'ناوبری سریع',
        });
        await mobileNavigation.waitFor({ state: 'visible' });
        await mobileNavigation
            .getByRole('button', { name: 'بازکردن همه بخش‌ها' })
            .click();
        await page
            .getByRole('heading', { name: 'همه ابزارها، یک دسترسی' })
            .waitFor({ state: 'visible' });
    });

    void it('visits internal routes through Inertia without reloading the document or remounting the shell', async () => {
        await openFixture('dashboard');

        await page.evaluate(() => {
            window.__lenyaShellBeforeSpaVisit = document.querySelector(
                '.lenya-workspace-shell',
            );
        });

        const documentNavigations = [];
        page.on('request', (request) => {
            if (
                request.isNavigationRequest() &&
                request.frame() === page.mainFrame()
            ) {
                documentNavigations.push(request.url());
            }
        });

        await page.route(
            (url) =>
                url.pathname === '/dashboard' &&
                url.searchParams.get('spa-shell-test') === '1',
            async (route) => {
                const requestHeaders = route.request().headers();
                assert.equal(
                    requestHeaders['x-inertia'],
                    'true',
                    'Internal navigation should use the Inertia protocol.',
                );

                const initialPage = await page.evaluate(
                    () => window.__LENYA_FAKAP_INITIAL_PAGE__,
                );
                await route.fulfill({
                    status: 200,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Inertia': 'true',
                        Vary: 'Accept',
                    },
                    body: JSON.stringify({
                        ...initialPage,
                        url: '/dashboard?spa-shell-test=1',
                    }),
                });
            },
        );

        await page.getByTestId('spa-navigation-probe').click();
        await page.waitForURL(/spa-shell-test=1/);

        const shellWasPreserved = await page.evaluate(
            () =>
                window.__lenyaShellBeforeSpaVisit ===
                document.querySelector('.lenya-workspace-shell'),
        );

        assert.equal(
            documentNavigations.length,
            0,
            'An Inertia route visit must not request a new HTML document.',
        );
        assert.equal(
            shellWasPreserved,
            true,
            'The persistent application shell must stay mounted across route visits.',
        );
    });

    void it('renders all four plan records and locks subscribed plan definitions', async () => {
        await openFixture('plans');

        await page
            .getByRole('heading', { name: 'مدیریت پلن‌ها و ظرفیت‌ها' })
            .waitFor();
        for (const name of ['شروع', 'رشد', 'حرفه‌ای', 'سازمانی']) {
            await page.getByRole('heading', { name, exact: true }).waitFor();
        }

        const growthCard = page.locator('article').filter({
            hasText: 'growth_3',
        });
        assert.equal(
            await growthCard
                .locator('input[type="number"]')
                .first()
                .isDisabled(),
            true,
            'A plan with active subscribers must not expose editable quota fields.',
        );
        assert.equal(
            await growthCard
                .locator('input[type="checkbox"]')
                .first()
                .isDisabled(),
            true,
            'A protected plan must not expose editable module toggles.',
        );
    });

    void it('allows finite configuration edits on an unprotected plan without exposing prices', async () => {
        await openFixture('plans');

        const startCard = page.locator('article').filter({ hasText: 'start' });
        const workspaceLimit = startCard.locator('input[type="number"]').nth(0);
        await workspaceLimit.fill('2');
        assert.equal(await workspaceLimit.inputValue(), '2');

        const manufacturing = startCard.getByLabel('تولید و ساخت').first();
        await manufacturing.check();
        assert.equal(await manufacturing.isChecked(), true);

        await assertNoHorizontalOverflow();
        await assertNoSeriousAccessibilityViolations();
    });

    void it('keeps the pricing editor responsive and vertically scrollable on a phone viewport', async () => {
        await openFixture('plans', { width: 375, height: 812 });
        await assertNoHorizontalOverflow();

        const dimensions = await page.evaluate(() => ({
            clientHeight: document.documentElement.clientHeight,
            scrollHeight: document.documentElement.scrollHeight,
        }));
        assert.ok(
            dimensions.scrollHeight > dimensions.clientHeight,
            'Plan cards and module controls must remain reachable by vertical scrolling.',
        );

        await page.evaluate(() =>
            window.scrollTo(0, document.body.scrollHeight),
        );
        await page
            .getByText('قیمت‌گذاری، شناسه‌های درگاه و انتشار پلن', {
                exact: false,
            })
            .last()
            .waitFor({ state: 'visible' });
    });
});
