import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';

import { chromium } from 'playwright';

const baseUrl = process.env.LENYA_AI_APP_URL ?? 'http://127.0.0.1:8000';
const email =
    process.env.AI_BROWSER_QA_EMAIL ?? 'assistant4-browser@example.test';
const password =
    process.env.AI_BROWSER_QA_PASSWORD ?? 'browser-qa-only-password';
const outputDir = resolve(
    process.env.JULIET_VISUAL_OUTPUT_DIR ??
        'docs/ai-execution/juliet/visual-regression',
);

const browser = await chromium.launch({
    headless: true,
    args: ['--no-sandbox'],
});

try {
    const context = await browser.newContext({
        viewport: { width: 1680, height: 936 },
        deviceScaleFactor: 1,
        colorScheme: 'dark',
    });
    const page = await context.newPage();
    const pageErrors = [];

    page.on('pageerror', (error) => pageErrors.push(error.message));

    await page.goto(new URL('/login', baseUrl).toString(), {
        waitUntil: 'domcontentloaded',
    });
    await page.locator('input[name="email"]').fill(email);
    await page.locator('input[name="password"]').fill(password);
    await page.locator('[data-test="login-button"]').click();
    await page.waitForURL((url) => !url.pathname.endsWith('/login'), {
        timeout: 30000,
    });

    await page.goto(new URL('/ai', baseUrl).toString(), {
        waitUntil: 'networkidle',
        timeout: 60000,
    });
    await page.locator('.lenya-ai-experience__frame').waitFor({
        state: 'visible',
        timeout: 30000,
    });
    await page
        .locator('.lenya-ai-experience__reference')
        .evaluate(async (image) => {
            if (image instanceof HTMLImageElement && !image.complete) {
                await new Promise((resolve, reject) => {
                    image.addEventListener('load', resolve, { once: true });
                    image.addEventListener('error', reject, { once: true });
                });
            }
            await document.fonts.ready;
        });
    await page.waitForTimeout(700);

    await mkdir(outputDir, { recursive: true });
    const screenshotPath = resolve(outputDir, 'current.png');
    await page.screenshot({
        path: screenshotPath,
        fullPage: false,
        animations: 'disabled',
        caret: 'hide',
    });

    const selectors = {
        frame: '.lenya-ai-experience__frame',
        sidebar: '.lenya-ai-experience__sidebar',
        stage: '.lenya-ai-experience__stage',
        chatPanel: '.lenya-ai-experience__chat-panel',
        modeDock: '.lenya-ai-experience__mode-dock',
        reference: '.lenya-ai-experience__reference',
    };
    const geometry = await page.evaluate((entries) => {
        const output = {};
        for (const [name, selector] of Object.entries(entries)) {
            const element = document.querySelector(selector);
            const rect = element?.getBoundingClientRect();
            output[name] = rect
                ? {
                      x: Number(rect.x.toFixed(2)),
                      y: Number(rect.y.toFixed(2)),
                      width: Number(rect.width.toFixed(2)),
                      height: Number(rect.height.toFixed(2)),
                  }
                : null;
        }
        return {
            viewport: {
                width: window.innerWidth,
                height: window.innerHeight,
                devicePixelRatio: window.devicePixelRatio,
            },
            elements: output,
        };
    }, selectors);

    await writeFile(
        resolve(outputDir, 'geometry.json'),
        JSON.stringify(geometry, null, 2),
    );
    await writeFile(
        resolve(outputDir, 'browser-errors.json'),
        JSON.stringify(pageErrors, null, 2),
    );

    assert.deepEqual(geometry.viewport, {
        width: 1680,
        height: 936,
        devicePixelRatio: 1,
    });
    assert.ok(
        geometry.elements.sidebar,
        'The reference sidebar must be visible.',
    );
    assert.ok(geometry.elements.stage, 'The character stage must be visible.');
    assert.ok(
        geometry.elements.chatPanel,
        'The conversation panel must be visible.',
    );
    assert.ok(
        geometry.elements.modeDock,
        'All three interaction modes must be available.',
    );
    assert.deepEqual(geometry.elements.frame, {
        x: 0,
        y: 0,
        width: 1680,
        height: 936,
    });
    assert.deepEqual(geometry.elements.sidebar, {
        x: 0,
        y: 0,
        width: 286,
        height: 936,
    });
    assert.deepEqual(geometry.elements.stage, {
        x: 286,
        y: 0,
        width: 999,
        height: 936,
    });
    assert.deepEqual(geometry.elements.chatPanel, {
        x: 1285,
        y: 0,
        width: 395,
        height: 936,
    });
    assert.deepEqual(geometry.elements.reference, {
        x: 0,
        y: 0,
        width: 1680,
        height: 936,
    });
    assert.equal(
        pageErrors.length,
        0,
        'The page must not throw browser runtime errors.',
    );

    await context.close();
    process.stdout.write(
        'Captured desktop screenshot: ' + screenshotPath + '\n',
    );
} finally {
    await browser.close();
}
