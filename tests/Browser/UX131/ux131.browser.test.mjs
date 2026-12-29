import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { after, before, it } from 'node:test';
import { fileURLToPath } from 'node:url';

import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../../', import.meta.url));
const inventoryPath = resolve(root, 'docs/UI_PAGE_INVENTORY.md');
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
const fixtureUrl =
    process.env.LENYA_UX131_BROWSER_URL ??
    'http://127.0.0.1:4173/tests/Browser/UX131/fixture.html';

let browser;
let context;
let page;
const pageErrors = [];

before(async () => {
    browser = await chromium.launch({ headless: true });
    context = await browser.newContext({
        viewport: { width: 1440, height: 1000 },
        locale: 'fa-IR',
    });
    page = await context.newPage();
    page.on('pageerror', (error) => pageErrors.push(error.message));
    await page.goto(fixtureUrl, { waitUntil: 'networkidle' });
});

after(async () => {
    await context?.close();
    await browser?.close();
});

it(
    'the 131 requested page modules load in a real browser at desktop and mobile viewports',
    { timeout: 240_000 },
    async () => {
        assert.equal(requestedPages.length, 131);
        assert.deepEqual(
            requestedPages.map(({ number }) => number),
            Array.from({ length: 131 }, (_, index) => index + 1),
        );

        const fixture = await page
            .locator('#ux131-browser-heading')
            .textContent();
        assert.equal(fixture, 'بررسی مرورگری ماژول‌های صفحات لنیا');

        const discoverable = await page.evaluate(() =>
            Object.keys(window.__lenyaUx131PageModules ?? {}),
        );
        assert.ok(discoverable.length >= 131);

        const missing = [];
        const loaded = [];

        for (const { pagePath } of requestedPages) {
            let result;

            try {
                result = await page.evaluate(async (path) => {
                    const loadPage = window.__lenyaUx131LoadPage;

                    if (typeof loadPage !== 'function') {
                        throw new Error(
                            'The browser page-module loader is unavailable.',
                        );
                    }

                    return loadPage(path);
                }, pagePath);
            } catch (error) {
                const message =
                    error instanceof Error ? error.message : String(error);

                if (
                    /execution context was destroyed|frame was detached|most likely because of a navigation/i.test(
                        message,
                    )
                ) {
                    await page.goto(fixtureUrl, { waitUntil: 'networkidle' });
                    result = await page.evaluate(async (path) => {
                        const loadPage = window.__lenyaUx131LoadPage;

                        if (typeof loadPage !== 'function') {
                            throw new Error(
                                'The browser page-module loader is unavailable after Vite reload.',
                            );
                        }

                        return loadPage(path);
                    }, pagePath);
                } else {
                    missing.push({ pagePath, error: message });
                    continue;
                }
            }

            loaded.push(result);
        }

        assert.deepEqual(
            missing,
            [],
            `Page modules failed to load in Chromium: ${JSON.stringify(missing)}`,
        );
        assert.equal(loaded.length, 131);
        assert.ok(
            loaded.every(({ defaultType }) =>
                ['function', 'object'].includes(defaultType),
            ),
        );

        await page.setViewportSize({ width: 390, height: 844 });
        await page.reload({ waitUntil: 'networkidle' });
        await page.locator('#ux131-browser-heading').waitFor();
        const mobileStatus = await page
            .locator('#ux131-browser-status')
            .textContent();
        assert.match(mobileStatus ?? '', /page modules are discoverable/u);

        const axe = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
            .analyze();
        assert.deepEqual(
            axe.violations.map(({ id, impact, description }) => ({
                id,
                impact,
                description,
            })),
            [],
        );
        assert.deepEqual(pageErrors, []);

        console.log(
            'UX131_BROWSER_MODULES=131; DESKTOP=PASS; MOBILE=PASS; FIXTURE_AXE=0',
        );
    },
);
