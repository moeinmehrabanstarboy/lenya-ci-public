import assert from 'node:assert/strict';
import { test } from 'node:test';

import { chromium } from 'playwright';

const baseUrl = process.env.LENYA_AI_APP_URL ?? 'http://127.0.0.1:8000';
const email =
    process.env.AI_BROWSER_QA_EMAIL ?? 'assistant4-browser@example.test';
const password =
    process.env.AI_BROWSER_QA_PASSWORD ?? 'browser-qa-only-password';

void test('authenticated browser chat reaches the real Laravel AI API and persists history', async () => {
    const browser = await chromium.launch({
        headless: true,
        args: ['--no-sandbox'],
    });

    try {
        const context = await browser.newContext({
            viewport: { width: 1365, height: 900 },
        });
        const page = await context.newPage();
        const apiResponses = [];

        page.on('response', (response) => {
            if (response.url().includes('/api/ai/v1/')) {
                apiResponses.push({
                    url: response.url(),
                    method: response.request().method(),
                    status: response.status(),
                    contentType: response.headers()['content-type'] ?? '',
                });
            }
        });

        await page.goto(new URL('/login', baseUrl).toString(), {
            waitUntil: 'domcontentloaded',
            timeout: 60000,
        });
        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="password"]').fill(password);

        const loginResponsePromise = page.waitForResponse(
            (response) =>
                new URL(response.url()).pathname === '/login' &&
                response.request().method() === 'POST',
        );
        await page.locator('[data-test="login-button"]').click();
        const loginResponse = await loginResponsePromise;
        assert.ok(
            [200, 201, 204, 302].includes(loginResponse.status()),
            `Laravel login failed with HTTP ${loginResponse.status()}`,
        );

        await page.goto(new URL('/ai', baseUrl).toString(), {
            waitUntil: 'domcontentloaded',
            timeout: 60000,
        });
        await page
            .getByRole('region', { name: 'گفتگوی فاکی، دستیار هوشمند Lenya' })
            .waitFor({ state: 'visible' });

        const runtimeBootstrap = await page.evaluate(async () => {
            const response = await fetch('/api/ai/v1/bootstrap', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            return { status: response.status, body: await response.json() };
        });
        assert.equal(runtimeBootstrap.status, 200);
        assert.equal(
            runtimeBootstrap.body.data?.runtime?.driver,
            'test',
            'The explicit browser QA provider must supply the deterministic test runtime.',
        );
        assert.equal(runtimeBootstrap.body.data?.runtime?.status, 'ready');
        await page.locator('#ai-message-composer').waitFor({
            state: 'visible',
            timeout: 60000,
        });

        await page
            .getByLabel('نوشتن پیام برای فاکی')
            .fill('لطفاً یک پاسخ کوتاه آزمایشی بده.');
        const conversationPromise = page.waitForResponse(
            (response) =>
                new URL(response.url()).pathname ===
                    '/api/ai/v1/conversations' &&
                response.request().method() === 'POST',
        );
        const messagePromise = page.waitForResponse(
            (response) =>
                new URL(response.url()).pathname.match(
                    /^\/api\/ai\/v1\/conversations\/\d+\/messages$/,
                ) && response.request().method() === 'POST',
        );

        await page.getByRole('button', { name: 'ارسال پیام' }).click();

        const [conversationResponse, messageResponse] = await Promise.all([
            conversationPromise,
            messagePromise,
        ]);
        assert.equal(
            conversationResponse.status(),
            201,
            'The real conversation endpoint must create and persist a conversation.',
        );
        assert.equal(
            messageResponse.status(),
            200,
            'The real Laravel message endpoint must open an SSE response.',
        );
        assert.match(
            messageResponse.headers()['content-type'] ?? '',
            /text\/event-stream/i,
        );

        await page
            .getByRole('article', { name: 'پاسخ فاکی' })
            .getByText('پاسخ آزمایشی فاکی', { exact: false })
            .waitFor({ state: 'visible', timeout: 30000 });

        const createdConversation = await conversationResponse.json();
        const conversationId = String(
            createdConversation.data?.conversation?.id ?? '',
        );
        assert.ok(
            conversationId,
            'Laravel must return the persisted conversation id.',
        );

        const history = await page.evaluate(async () => {
            const response = await fetch('/api/ai/v1/conversations', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            return response.json();
        });

        assert.equal(history.errors?.length ?? 0, 0);
        const conversations = history.data?.items ?? [];
        assert.ok(conversations.length >= 1);
        assert.ok(
            conversations.some(
                (conversation) => String(conversation.id) === conversationId,
            ),
            'The conversation must be visible to its authenticated owner after the stream.',
        );

        const detailResponse = await page.evaluate(async (id) => {
            const response = await fetch(
                `/api/ai/v1/conversations/${encodeURIComponent(id)}`,
                {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                },
            );
            return { status: response.status, body: await response.json() };
        }, conversationId);

        assert.equal(detailResponse.status, 200);
        const storedMessages = detailResponse.body.data?.messages?.items ?? [];
        assert.ok(
            storedMessages.some(
                (message) =>
                    message.role === 'assistant' &&
                    message.content.includes('پاسخ آزمایشی فاکی'),
            ),
            'The assistant response must be persisted in conversation history.',
        );
        assert.ok(
            apiResponses.some(
                (entry) =>
                    entry.method === 'POST' &&
                    entry.url.includes('/messages') &&
                    entry.contentType.includes('text/event-stream'),
            ),
            'The browser must consume a real, unmocked Laravel SSE response.',
        );

        await context.close();
    } finally {
        await browser.close();
    }
});
