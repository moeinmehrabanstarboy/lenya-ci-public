import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { after, afterEach, before, beforeEach, describe, it } from 'node:test';

import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const baseUrl = process.env.LENYA_DOCS_BROWSER_URL ?? 'http://127.0.0.1:8000';
const screenshotDirectory = 'artifacts/docs-browser';

let browser;
let context;
let page;
let pageErrors = [];
let mutatingRequests = [];
let allowFeedbackSubmission = false;

async function openDocs(
    path = '/docs',
    viewport = { width: 1365, height: 900 },
    appearance = 'light',
) {
    context = await browser.newContext({ viewport, colorScheme: 'light' });
    page = await context.newPage();

    page.on('pageerror', (error) => pageErrors.push(error.message));
    page.on('request', (request) => {
        if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(request.method())) {
            mutatingRequests.push({
                method: request.method(),
                url: request.url(),
            });
        }
    });

    await page.addInitScript(
        (mode) => localStorage.setItem('appearance', mode),
        appearance,
    );
    await page.goto(baseUrl + path, { waitUntil: 'commit' });
    await page.locator('.lenya-docs').waitFor({
        state: 'visible',
        timeout: 30000,
    });
    // The SSR shell is visible before Inertia hydrates; wait for app.tsx's
    // focus-modality initializer before exercising client-side Docs behavior.
    await page.waitForFunction(
        () => document.documentElement.dataset.inputModality === 'pointer',
        null,
        { timeout: 30000 },
    );
    return page;
}

async function assertNoHorizontalOverflow() {
    const overflow = await page.evaluate(
        () =>
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
    );

    assert.ok(
        overflow <= 1,
        'Docs viewport has horizontal overflow of ' + overflow + 'px',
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
            targets: violation.nodes.map((node) => node.target),
        })),
        [],
        'Serious or critical WCAG violations were found on Lenya Docs.',
    );
}

void describe('Lenya Docs public browser, responsive and accessibility QA', () => {
    before(async () => {
        browser = await chromium.launch({
            headless: true,
            args: ['--no-sandbox'],
        });
        await mkdir(screenshotDirectory, { recursive: true });
    });

    after(async () => {
        await browser?.close();
    });

    beforeEach(() => {
        pageErrors = [];
        mutatingRequests = [];
        allowFeedbackSubmission = false;
        page = undefined;
    });

    afterEach(async () => {
        if (page) {
            assert.deepEqual(
                pageErrors,
                [],
                'Lenya Docs raised an uncaught browser error.',
            );
            if (allowFeedbackSubmission) {
                assert.equal(mutatingRequests.length, 1);
                assert.equal(mutatingRequests[0].method, 'POST');
                assert.match(
                    mutatingRequests[0].url,
                    /\/docs\/flame-assistant\/feedback$/,
                );
            } else {
                assert.deepEqual(
                    mutatingRequests,
                    [],
                    'Public documentation browsing must not submit a mutating request.',
                );
            }
        }

        await context?.close();
        context = undefined;
        page = undefined;
    });

    void it('renders the public home in Persian RTL without horizontal overflow', async () => {
        await openDocs();

        const shell = page.locator('.lenya-docs');
        assert.equal(await shell.getAttribute('dir'), 'rtl');
        await page
            .getByRole('heading', { name: /هر چیزی که برای کار با لنیا/ })
            .waitFor();
        await page.getByRole('search').waitFor();
        await assertNoHorizontalOverflow();
        await assertNoSeriousAccessibilityViolations();

        await page.screenshot({
            path: screenshotDirectory + '/docs-home-desktop.png',
            fullPage: true,
            animations: 'disabled',
        });
    });

    void it('respects the saved dark appearance preference on the public docs pages', async () => {
        await openDocs('/docs', { width: 1280, height: 900 }, 'dark');

        await page.waitForFunction(
            () =>
                document.documentElement.classList.contains('dark') &&
                document.documentElement.style.colorScheme === 'dark',
        );

        const dark = await page.evaluate(() => ({
            enabled: document.documentElement.classList.contains('dark'),
            colorScheme: document.documentElement.style.colorScheme,
        }));

        assert.deepEqual(dark, { enabled: true, colorScheme: 'dark' });
        await assertNoHorizontalOverflow();
        await assertNoSeriousAccessibilityViolations();
    });

    void it('supports Arabic/Persian search variants, keyboard focus and a shareable query URL', async () => {
        await openDocs();

        const search = page.getByRole('textbox', {
            name: 'جست‌وجو در مستندات لنیا',
        });
        await page.locator('.lenya-docs-hero h1').click();
        await page.keyboard.press('Control+k');
        assert.equal(
            await search.evaluate(
                (element) => element === document.activeElement,
            ),
            true,
        );

        await search.fill('مشتري');
        const result = page.locator('.lenya-docs-result');
        await result.first().waitFor({ state: 'visible' });
        assert.match(
            await result.first().innerText(),
            /مشتریان و طرف‌های تجاری/,
        );

        await search.press('Enter');
        await page.waitForURL(/\/docs\?q=/);
        assert.match(page.url(), /q=%D9%85%D8%B4%D8%AA%D8%B1%D9%8A/);

        await search.fill('docs-search-no-result-92831');
        await page.locator('.lenya-docs-empty').waitFor({ state: 'visible' });
        await page.getByRole('button', { name: 'پاک کردن' }).click();
        assert.equal(await search.inputValue(), '');
        await assertNoHorizontalOverflow();
    });


    void it('shows delayed non-blocking feedback while the current Docs page stays usable', async () => {
        await openDocs();

        const search = page.getByRole('textbox', {
            name: 'جست‌وجو در مستندات لنیا',
        });
        const articleLink = page.locator(
            '.lenya-docs-feature-grid a[href="/docs/flame-assistant"]',
        );
        await articleLink.waitFor({ state: 'visible' });

        await page.route('**/docs/flame-assistant*', async (route) => {
            await new Promise((resolve) => setTimeout(resolve, 700));
            await route.continue();
        });

        await articleLink.focus();
        const requestStarted = page.waitForRequest(
            (request) =>
                request.method() === 'GET' &&
                new URL(request.url()).pathname === '/docs/flame-assistant',
        );
        await articleLink.press('Enter');
        await requestStarted;

        const status = page.locator(
            '.lenya-docs-navigation-status[data-active="true"]',
        );
        await status.waitFor({ state: 'visible' });
        assert.match(await status.innerText(), /در حال آماده‌سازی راهنما/);

        await page
            .getByRole('heading', { name: /هر چیزی که برای کار با لنیا/ })
            .waitFor({ state: 'visible' });
        assert.equal(await search.isEnabled(), true);

        await page
            .getByRole('heading', { name: 'آشنایی با دستیار Flame' })
            .waitFor({ state: 'visible' });
        await page
            .locator('.lenya-docs-navigation-status[data-active="false"]')
            .waitFor({ state: 'hidden' });
    });

    void it('opens a public article with a generated table of contents and working section links', async () => {
        await openDocs('/docs/flame-assistant');

        await page
            .getByRole('heading', { name: 'آشنایی با دستیار Flame' })
            .waitFor();
        const toc = page.locator('.lenya-docs-toc nav a');
        assert.ok(
            (await toc.count()) > 0,
            'Article table of contents should be generated from headings.',
        );

        const firstLink = toc.first();
        const hash = await firstLink.getAttribute('href');
        assert.ok(hash?.startsWith('#'));
        await firstLink.click();
        await page.waitForFunction(
            (expectedHash) =>
                decodeURIComponent(window.location.hash) ===
                decodeURIComponent(expectedHash),
            hash,
        );
        await assertNoHorizontalOverflow();
    });

    void it('stores an article helpfulness vote without requiring sign-in', async () => {
        await openDocs('/docs/flame-assistant');

        await page
            .getByRole('heading', { name: 'آشنایی با دستیار Flame' })
            .waitFor({ state: 'visible' });
        await page
            .locator('.lenya-docs-feedback-actions button')
            .first()
            .waitFor({ state: 'visible' });

        allowFeedbackSubmission = true;
        const requestPromise = page.waitForRequest(
            (request) =>
                request.method() === 'POST' &&
                new URL(request.url()).pathname ===
                    '/docs/flame-assistant/feedback',
        );

        await page.getByRole('button', { name: 'بله' }).click();

        const request = await requestPromise;
        const response = await request.response();
        assert.ok(response, 'Feedback POST did not receive an HTTP response.');
        assert.ok(
            response.status() >= 200 && response.status() < 400,
            'Feedback request returned HTTP ' + response.status(),
        );
        await page.getByText('ممنون از بازخوردت').waitFor({ state: 'visible' });
        await page.reload();
        await page.getByText('ممنون از بازخوردت').waitFor({ state: 'visible' });
        await assertNoSeriousAccessibilityViolations();
    });

    void it('keeps article navigation usable on a narrow mobile viewport', async () => {
        await openDocs('/docs/flame-assistant', { width: 390, height: 844 });

        const mobileNavigation = page.locator('.lenya-docs-side-mobile');
        const summary = mobileNavigation.locator('summary');
        await summary.waitFor({ state: 'visible' });
        await summary.click();
        assert.equal(
            await mobileNavigation.evaluate((element) => element.open),
            true,
        );
        assert.equal(await page.locator('.lenya-docs-toc').isVisible(), false);
        await assertNoHorizontalOverflow();

        await page.screenshot({
            path: screenshotDirectory + '/docs-article-mobile.png',
            fullPage: true,
            animations: 'disabled',
        });
    });
});
