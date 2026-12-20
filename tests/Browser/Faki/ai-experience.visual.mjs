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
    process.env.FAKI_VISUAL_OUTPUT_DIR ??
        'docs/ai-execution/faki/visual-regression',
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
    const welcomeText = await page
        .locator('.lenya-ai-experience__welcome-bubble')
        .innerText();
    assert.match(
        welcomeText,
        /فاکی/,
        'The idle assistant greeting must identify FAKI.',
    );
    assert.doesNotMatch(
        welcomeText,
        /لنیا/,
        'The assistant persona must not be mislabeled as Lenya.',
    );
    const centralBubble = page.locator(
        '.lenya-ai-experience__assistant-bubble',
    );
    await centralBubble.waitFor({ state: 'visible', timeout: 10000 });
    const centralBubbleText = await centralBubble.innerText();
    assert.match(
        centralBubbleText,
        /من فاکی هستم/,
        'The central greeting must identify FAKI.',
    );
    assert.match(
        centralBubbleText,
        /چه کاری از دستم برمیاد/,
        'The entire two-line greeting must remain visible.',
    );
    const bubbleTextMetrics = await centralBubble
        .locator('p')
        .evaluate((element) => ({
            scrollHeight: element.scrollHeight,
            clientHeight: element.clientHeight,
            scrollWidth: element.scrollWidth,
            clientWidth: element.clientWidth,
        }));
    assert.ok(
        bubbleTextMetrics.scrollHeight <= bubbleTextMetrics.clientHeight + 1,
        'The central greeting must not be clipped vertically.',
    );
    assert.ok(
        bubbleTextMetrics.scrollWidth <= bubbleTextMetrics.clientWidth + 1,
        'The central greeting must not overflow horizontally.',
    );
    await page.evaluate(async () => {
        await document.fonts.ready;
    });
    assert.equal(
        await page.locator('.lenya-ai-experience__reference').count(),
        0,
        'The approved reference must never be rendered as the application background.',
    );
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
        `${JSON.stringify(geometry, null, 4)}\n`,
    );
    await writeFile(
        resolve(outputDir, 'browser-errors.json'),
        `${JSON.stringify(pageErrors, null, 4)}\n`,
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
    const frame = geometry.elements.frame;
    const sidebar = geometry.elements.sidebar;
    const stage = geometry.elements.stage;
    const chatPanel = geometry.elements.chatPanel;

    assert.ok(frame.x >= 0 && frame.y >= 0);
    assert.ok(frame.x + frame.width <= geometry.viewport.width + 1);
    assert.ok(frame.y + frame.height <= geometry.viewport.height + 1);
    assert.deepEqual(sidebar, {
        x: frame.x,
        y: frame.y,
        width: 286,
        height: frame.height,
    });
    assert.deepEqual(stage, {
        x: sidebar.x + sidebar.width,
        y: frame.y,
        width: frame.width - sidebar.width - chatPanel.width,
        height: frame.height,
    });
    assert.deepEqual(chatPanel, {
        x: frame.x + frame.width - 395,
        y: frame.y,
        width: 395,
        height: frame.height,
    });
    assert.equal(
        pageErrors.length,
        0,
        'The page must not throw browser runtime errors.',
    );

    const navigation = page.locator('.lenya-ai-experience__navigation');
    assert.equal(
        await navigation.locator('button').count(),
        4,
        'Assistant, tools, memory and automation must be real buttons.',
    );
    assert.equal(
        await navigation.locator('a').count(),
        1,
        'Settings must be a real navigation link.',
    );
    assert.equal(
        await navigation.locator('.lenya-ai-experience__reference').count(),
        0,
    );
    assert.equal(
        await navigation
            .getByRole('button', { name: 'دستیار هوشمند' })
            .getAttribute('aria-pressed'),
        'true',
    );
    const menuOpacity = await navigation
        .locator('button')
        .evaluateAll((buttons) =>
            buttons.map((button) => Number(getComputedStyle(button).opacity)),
        );
    assert.ok(
        menuOpacity.every((opacity) => opacity >= 1),
        'All sidebar controls must be visible, not hidden under a reference image.',
    );
    assert.equal(
        await navigation
            .getByRole('link', { name: 'تنظیمات و شخصی‌سازی' })
            .getAttribute('href'),
        '/settings/appearance',
    );

    await navigation.getByRole('button', { name: 'ابزارها و دستورات' }).click();
    await page.getByRole('heading', { name: 'ابزارها و دستورات' }).waitFor();
    await page
        .getByRole('heading', { name: 'ابزارهای مجاز این حساب' })
        .waitFor();
    await navigation.getByRole('button', { name: 'حافظه و دانش' }).click();
    await page.getByRole('heading', { name: 'حافظه و دانش' }).waitFor();
    await navigation
        .getByRole('button', { name: 'اتوماسیون و گردش کار' })
        .click();
    await page.getByRole('heading', { name: 'گردش‌کارهای قابل اجرا' }).waitFor();
    await page
        .getByRole('heading', { name: 'عملیات نوشتنی و تأییدشده' })
        .waitFor();
    await page
        .getByText(
            'عملیات تغییردهنده فقط پس از پیش‌نمایش و تأیید صریح اجرا می‌شوند.',
        )
        .waitFor();
    await navigation.getByRole('button', { name: 'دستیار هوشمند' }).click();
    assert.equal(
        await navigation
            .getByRole('button', { name: 'دستیار هوشمند' })
            .getAttribute('aria-pressed'),
        'true',
    );

    const voiceMessageMode = page.getByRole('button', {
        name: 'پیام صوتی',
        exact: true,
    });
    const textMode = page.getByRole('button', { name: 'متن', exact: true });
    const liveMode = page.getByRole('button', {
        name: 'مکالمه زنده',
        exact: true,
    });

    await voiceMessageMode.click();
    assert.equal(await voiceMessageMode.getAttribute('aria-pressed'), 'true');
    const voiceBubbleText = await centralBubble.innerText();
    assert.match(voiceBubbleText, /برای ضبط پیام صوتی/);
    assert.doesNotMatch(voiceBubbleText, /من فاکی/);
    assert.equal(await page.locator('#ai-message-composer').count(), 0);
    assert.equal(
        await page
            .getByRole('button', {
                name: 'برای ضبط پیام صوتی، دکمه را نگه دارید',
            })
            .count(),
        1,
    );

    await liveMode.click();
    assert.equal(await liveMode.getAttribute('aria-pressed'), 'true');
    const liveBubbleText = await centralBubble.innerText();
    assert.match(liveBubbleText, /گفت‌وگوی زنده/);
    assert.doesNotMatch(liveBubbleText, /من فاکی/);
    assert.equal(
        await page.getByRole('button', { name: 'شروع گفت‌وگوی زنده' }).count(),
        1,
    );

    await textMode.click();
    assert.equal(await textMode.getAttribute('aria-pressed'), 'true');
    assert.match(await centralBubble.innerText(), /فاکی/);
    assert.equal(await page.locator('#ai-message-composer').count(), 1);

    await page.setViewportSize({ width: 1024, height: 768 });
    const tabletLayout = await page.evaluate(() => ({
        width: document.documentElement.scrollWidth,
        viewport: window.innerWidth,
        sidebar: Boolean(
            document.querySelector('.lenya-ai-experience__sidebar'),
        ),
        stage: Boolean(document.querySelector('.lenya-ai-experience__stage')),
        chat: Boolean(
            document.querySelector('.lenya-ai-experience__chat-panel'),
        ),
        modes: Boolean(
            document.querySelector('.lenya-ai-experience__mode-dock'),
        ),
    }));
    assert.ok(tabletLayout.width <= tabletLayout.viewport);
    assert.ok(
        tabletLayout.sidebar &&
            tabletLayout.stage &&
            tabletLayout.chat &&
            tabletLayout.modes,
    );

    await page.setViewportSize({ width: 390, height: 844 });
    const mobileLayout = await page.evaluate(() => ({
        width: document.documentElement.scrollWidth,
        viewport: window.innerWidth,
        sidebar: Boolean(
            document.querySelector('.lenya-ai-experience__sidebar'),
        ),
        stage: Boolean(document.querySelector('.lenya-ai-experience__stage')),
        chat: Boolean(
            document.querySelector('.lenya-ai-experience__chat-panel'),
        ),
        modes: Boolean(
            document.querySelector('.lenya-ai-experience__mode-dock'),
        ),
    }));
    assert.ok(mobileLayout.width <= mobileLayout.viewport);
    assert.ok(
        mobileLayout.sidebar &&
            mobileLayout.stage &&
            mobileLayout.chat &&
            mobileLayout.modes,
    );

    await context.close();
    process.stdout.write(
        'Captured desktop screenshot: ' + screenshotPath + '\n',
    );
} finally {
    await browser.close();
}
