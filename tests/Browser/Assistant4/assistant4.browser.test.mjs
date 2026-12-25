import assert from 'node:assert/strict';
import { after, afterEach, before, beforeEach, describe, it } from 'node:test';

import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const fixtureUrl =
    process.env.LENYA_AI_BROWSER_URL ??
    'http://127.0.0.1:4173/tests/Browser/Assistant4/fixture.html';

const snapshotHash = 'a'.repeat(64);
const hostileCitation = '<img src=x onerror=alert(1)>';

let browser;
let context;
let page;
let apiState;

function envelope(data) {
    return {
        data,
        meta: { request_id: 'assistant4-browser-test' },
        errors: [],
    };
}

function eventStream(events) {
    return (
        events
            .map(
                ({ type, data }) =>
                    `event: ${type}\ndata: ${JSON.stringify(data)}`,
            )
            .join('\n\n') + '\n\n'
    );
}

async function installApiMocks(targetPage, options = {}) {
    const state = {
        createdConversations: 0,
        messages: 0,
        messageRequestIds: [],
        approvals: 0,
        executions: 0,
        draftUpdates: 0,
        draftPreviews: 0,
        transcriptions: 0,
        speechRequests: 0,
        liveSessions: 0,
        conversationSearches: [],
        conversationLoads: [],
    };

    await targetPage.route('**/api/ai/v1/**', async (route) => {
        const request = route.request();
        const url = new URL(request.url());
        const path = url.pathname;
        const method = request.method();

        if (path === '/api/ai/v1/bootstrap' && method === 'GET') {
            const runtime =
                options.runtimeMode === 'external'
                    ? {
                          status: 'ready',
                          driver: 'free-api-failover',
                          configured_providers: ['openrouter'],
                          available_providers: ['openrouter'],
                          data_processing_approved: true,
                      }
                    : {
                          status: 'ready',
                          driver: 'ollama-router',
                          selected_models: [
                              { node: 'default', model: 'qwen3.5:4b' },
                          ],
                          available_models: [
                              { name: 'qwen3.5:4b', size: 3100000000 },
                          ],
                      };

            await route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify(envelope({ runtime })),
            });
            return;
        }

        if (path === '/api/ai/v1/conversations' && method === 'GET') {
            const search = url.searchParams.get('search') ?? '';
            state.conversationSearches.push(search);
            const items = Array.isArray(options.historyItems)
                ? options.historyItems.filter((item) =>
                      String(item.title ?? '')
                          .toLocaleLowerCase()
                          .includes(search.toLocaleLowerCase()),
                  )
                : [];

            await route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify(envelope({ items })),
            });
            return;
        }

        if (path.startsWith('/api/ai/v1/conversations/') && method === 'GET') {
            const conversationId = path.split('/').at(-1);
            state.conversationLoads.push(conversationId);
            const conversation = (options.historyItems ?? []).find(
                (item) => item.id === conversationId,
            );

            if (conversation) {
                await route.fulfill({
                    contentType: 'application/json',
                    body: JSON.stringify(
                        envelope({
                            conversation,
                            messages: [
                                {
                                    id: 'history-message-assistant4',
                                    role: 'assistant',
                                    content: 'گفتگوی قبلی بارگذاری شد.',
                                    created_at: '2026-12-10T10:00:00Z',
                                },
                            ],
                        }),
                    ),
                });
                return;
            }
        }

        if (path === '/api/ai/v1/navigation/targets' && method === 'GET') {
            await route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify(envelope({ items: [] })),
            });
            return;
        }

        if (path === '/api/ai/v1/conversations' && method === 'POST') {
            state.createdConversations += 1;
            await route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify(
                    envelope({
                        id: 'conversation-assistant4-qa',
                        title: 'گفتگوی آزمون مرورگر',
                        scope: 'private',
                    }),
                ),
            });
            return;
        }

        if (
            path.endsWith('/messages') &&
            method === 'POST' &&
            path.startsWith('/api/ai/v1/conversations/')
        ) {
            state.messages += 1;
            const messagePayload = request.postDataJSON();
            state.messageRequestIds.push(
                messagePayload?.client_request_id ?? null,
            );

            if (options.messageMode === 'stall') {
                await new Promise((resolve) => setTimeout(resolve, 12000));
                try {
                    await route.fulfill({
                        status: 200,
                        contentType: 'text/event-stream; charset=utf-8',
                        body: eventStream([
                            {
                                type: 'message.delta',
                                data: { delta: 'این پاسخ باید متوقف شود.' },
                            },
                        ]),
                    });
                } catch {
                    // Aborting this request is the behavior under test.
                }
                return;
            }

            const longReply = Array.from(
                { length: 80 },
                (_, index) =>
                    `خط ${index + 1} از پاسخ آزمایشی برای بررسی پیمایش.\n`,
            );

            await route.fulfill({
                status: 200,
                contentType: 'text/event-stream; charset=utf-8',
                body: eventStream([
                    ...longReply.map((delta) => ({
                        type: 'message.delta',
                        data: { delta },
                    })),
                    {
                        type: 'citation',
                        data: {
                            title: 'راهنمای آزمایشی',
                            excerpt: hostileCitation,
                            sourceType: 'knowledge',
                            trustBoundary: 'untrusted_source_data',
                        },
                    },
                    {
                        type: 'action.preview_ready',
                        data: {
                            action: {
                                id: 'action-assistant4-qa',
                                status: 'pending_approval',
                                risk: 'low',
                                snapshot_hash: snapshotHash,
                                preview: {
                                    title: 'ثبت شعبه آزمایشی',
                                    summary:
                                        'این پیش‌نمایش برای آزمون رابط کاربری است.',
                                    impact: [
                                        {
                                            label: 'نام شعبه',
                                            value: 'شعبه آزمون',
                                        },
                                    ],
                                },
                            },
                        },
                    },
                    {
                        type: 'form.draft_ready',
                        data: {
                            draft: {
                                id: 'draft-assistant4-qa',
                                form_key: 'workspace.branch.create',
                                title: 'فرم ایجاد شعبه',
                                description: 'اطلاعات اولیه شعبه را تکمیل کنید.',
                                fields: [
                                    {
                                        key: 'branch_name',
                                        label: 'نام شعبه',
                                        type: 'text',
                                        required: true,
                                        value: '',
                                    },
                                ],
                                missing_fields: ['نام شعبه'],
                                validation_errors: {},
                            },
                        },
                    },
                    {
                        type: 'message.completed',
                        data: {
                            message: {
                                content: longReply.join(''),
                            },
                        },
                    },
                ]),
            });
            return;
        }

        if (
            path === '/api/ai/v1/actions/action-assistant4-qa/approve' &&
            method === 'POST'
        ) {
            state.approvals += 1;
            await route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify(
                    envelope({ action: { status: 'approved' } }),
                ),
            });
            return;
        }

        if (
            path === '/api/ai/v1/actions/action-assistant4-qa/execute' &&
            method === 'POST'
        ) {
            state.executions += 1;
            await route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify(
                    envelope({ action: { status: 'completed' } }),
                ),
            });
            return;
        }

        if (
            path === '/api/ai/v1/form-drafts/draft-assistant4-qa' &&
            method === 'PATCH'
        ) {
            state.draftUpdates += 1;
            await route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify(envelope({ id: 'draft-assistant4-qa' })),
            });
            return;
        }

        if (
            path === '/api/ai/v1/form-drafts/draft-assistant4-qa/preview' &&
            method === 'POST'
        ) {
            state.draftPreviews += 1;
            await route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify(
                    envelope({
                        summary: 'پیش‌نمایش معتبر از سرور دریافت شد.',
                        status: 'ready',
                        warnings: [],
                        impact: [],
                    }),
                ),
            });
            return;
        }

        if (path === '/api/ai/v1/voice/sessions' && method === 'POST') {
            state.liveSessions += 1;
            await route.fulfill({
                status: 201,
                contentType: 'application/json',
                body: JSON.stringify(
                    envelope({
                        session_id: 'session-assistant4-live',
                        websocket_url: 'ws://127.0.0.1:8090/live',
                        ticket: 'browser-test-one-time-ticket',
                        expires_at: Math.floor(Date.now() / 1000) + 45,
                        max_session_seconds: 900,
                        audio: {
                            encoding: 'pcm_s16le',
                            sample_rate: 16000,
                            channels: 1,
                            frame_samples: 320,
                        },
                    }),
                ),
            });
            return;
        }

        if (path === '/api/ai/v1/voice/transcriptions' && method === 'POST') {
            state.transcriptions += 1;
            await route.fulfill({
                contentType: 'application/json',
                body: JSON.stringify(
                    envelope({ transcript: 'متن تبدیل‌شده آزمایشی' }),
                ),
            });
            return;
        }

        if (path === '/api/ai/v1/voice/speech' && method === 'POST') {
            state.speechRequests += 1;
            await route.fulfill({
                status: 200,
                contentType: 'audio/wav',
                body: Buffer.alloc(128),
            });
            return;
        }

        await route.fulfill({
            status: 404,
            contentType: 'application/json',
            body: JSON.stringify({
                data: null,
                meta: { request_id: 'assistant4-browser-test' },
                errors: [
                    { code: 'not_found', message: 'Test endpoint not found.' },
                ],
            }),
        });
    });

    return state;
}

async function openFixture(options = {}) {
    apiState = await installApiMocks(page, options);
    page.on('pageerror', (error) => {
        console.error(
            `[Assistant 4 browser page error] ${error.stack ?? error.message}`,
        );
    });
    await page.goto(
        options.showLauncher ? `${fixtureUrl}?launcher=true` : fixtureUrl,
    );
    await page
        .getByRole('region', { name: 'گفتگوی فاکی، دستیار هوشمند Lenya' })
        .waitFor({ state: 'visible' });
    const textModeButton = page.getByRole('button', {
        name: 'متن',
        exact: true,
    });
    await textModeButton.waitFor({ state: 'visible' });

    if ((await textModeButton.getAttribute('aria-pressed')) !== 'true') {
        await textModeButton.click();
    }
    const pageChatPanel = page.locator('.lenya-ai-experience__chat-panel');
    const pageComposer = pageChatPanel.locator('#ai-message-composer');

    try {
        await pageComposer.waitFor({
            state: 'visible',
            timeout: 60000,
        });
    } catch (error) {
        const diagnostic = await page.evaluate(() => {
            const composer = document.querySelector(
                '.lenya-ai-experience__chat-panel #ai-message-composer',
            );
            const rect = composer?.getBoundingClientRect();

            return {
                title: document.title,
                bodyText: document.body.innerText.slice(0, 4000),
                composerCount: document.querySelectorAll('#ai-message-composer')
                    .length,
                composerDisplay: composer
                    ? getComputedStyle(composer).display
                    : null,
                composerVisibility: composer
                    ? getComputedStyle(composer).visibility
                    : null,
                composerRect: rect
                    ? {
                          x: rect.x,
                          y: rect.y,
                          width: rect.width,
                          height: rect.height,
                      }
                    : null,
                appMarkup:
                    document.getElementById('app')?.innerHTML.slice(0, 3000) ??
                    null,
            };
        });

        console.error(
            '[Assistant 4 composer visibility diagnostic]',
            JSON.stringify(diagnostic),
        );
        throw error;
    }
    const accessibleComposer = pageChatPanel.getByRole('textbox', {
        name: 'نوشتن پیام برای فاکی',
    });

    try {
        await accessibleComposer.waitFor({
            state: 'visible',
            timeout: 10000,
        });
    } catch (error) {
        const labelDiagnostic = await page.evaluate(() => {
            const composer = document.querySelector('#ai-message-composer');
            const labels = Array.from(
                document.querySelectorAll('label[for="ai-message-composer"]'),
            );

            return {
                composerCount: document.querySelectorAll('#ai-message-composer')
                    .length,
                composerLabels: composer
                    ? Array.from(composer.labels ?? []).map((label) =>
                          label.textContent?.trim().replace(/\\s+/g, ' '),
                      )
                    : null,
                matchingLabels: labels.map((label) => ({
                    text: label.textContent?.trim().replace(/\\s+/g, ' '),
                    htmlFor: label.htmlFor,
                })),
                activeExperienceModes: Array.from(
                    document.querySelectorAll(
                        'button.lenya-ai-experience__mode-button',
                    ),
                ).map((button) => ({
                    label: button.textContent?.trim(),
                    pressed: button.getAttribute('aria-pressed'),
                })),
            };
        });

        console.error(
            '[Assistant 4 accessible composer diagnostic]',
            JSON.stringify(labelDiagnostic),
        );
        throw error;
    }

    assert.equal(
        await accessibleComposer.count(),
        1,
        'The composer must expose its accessible Persian label.',
    );
}

void describe('Lenya AI Assistant 4 browser and accessibility QA', () => {
    before(async () => {
        browser = await chromium.launch({
            headless: true,
            args: [
                '--no-sandbox',
                '--use-fake-device-for-media-stream',
                '--use-fake-ui-for-media-stream',
            ],
        });
    });

    after(async () => {
        await browser?.close();
    });

    beforeEach(async () => {
        context = await browser.newContext({
            viewport: { width: 1365, height: 900 },
        });
        page = await context.newPage();
    });

    afterEach(async () => {
        await context?.close();
    });

    void it('drags the floating flame, restores its position after reload and keeps click activation', async () => {
        await openFixture({ showLauncher: true });

        const launcher = page.locator('.flame-assistant-launcher');
        const flameButton = launcher.locator('.flame-assistant-visual__stage');
        await flameButton.waitFor({ state: 'visible' });

        const initial = await launcher.boundingBox();
        assert.ok(initial, 'The floating flame launcher must be visible.');

        await page.mouse.move(
            initial.x + initial.width / 2,
            initial.y + initial.height / 2,
        );
        await page.mouse.down();
        await page.mouse.move(
            initial.x + initial.width / 2 - 180,
            initial.y + initial.height / 2 - 140,
            { steps: 12 },
        );
        await page.waitForFunction(
            () =>
                document
                    .querySelector('.flame-assistant-launcher')
                    ?.getAttribute('data-dragging') === 'true',
        );
        await page.mouse.up();
        await page.waitForFunction(
            () =>
                document
                    .querySelector('.flame-assistant-launcher')
                    ?.getAttribute('data-dragging') === 'false',
        );
        await page.waitForFunction(
            () =>
                document
                    .querySelector('.flame-assistant-launcher')
                    ?.getAttribute('data-throwing') === 'false',
            { timeout: 15000 },
        );

        const moved = await launcher.boundingBox();
        assert.ok(moved, 'The moved launcher must remain visible.');
        assert.ok(
            moved.x < initial.x - 100 && moved.y < initial.y - 80,
            'Dragging must move the launcher to the dropped location.',
        );
        assert.equal(
            await flameButton.getAttribute('aria-expanded'),
            'false',
            'A drag must not be interpreted as a click that opens the assistant.',
        );

        const savedPosition = await page.evaluate(() => {
            const value = window.localStorage.getItem(
                'lenya.ai.flame-launcher.position.v1',
            );
            return value ? JSON.parse(value) : null;
        });
        assert.ok(savedPosition);
        assert.ok(Math.abs(savedPosition.x - moved.x) < 1.5);
        assert.ok(Math.abs(savedPosition.y - moved.y) < 1.5);

        // The Inertia fixture replaces the browser URL with /dashboard during boot.
        // Restore the static fixture URL before reloading so the test server serves
        // the fixture again and the harness can reconstruct its dashboard state.
        const launcherFixtureUrl = new URL(fixtureUrl);
        launcherFixtureUrl.searchParams.set('launcher', 'true');
        await page.evaluate((path) => {
            window.history.replaceState(window.history.state, '', path);
        }, `${launcherFixtureUrl.pathname}${launcherFixtureUrl.search}`);
        await page.reload();
        await launcher.waitFor({ state: 'visible' });
        const restored = await launcher.boundingBox();
        assert.ok(restored);
        assert.ok(Math.abs(restored.x - moved.x) < 1.5);
        assert.ok(Math.abs(restored.y - moved.y) < 1.5);

        await flameButton.click();
        assert.equal(
            await page
                .locator('.flame-assistant-overlay')
                .getAttribute('data-open'),
            'true',
            'A normal click after dragging must still open the assistant.',
        );
    });

    void it('shows the microphone after waking the flame and hides it on the next flame click', async () => {
        await openFixture({ showLauncher: true });

        const launcher = page.locator('.flame-assistant-launcher');
        const flameButton = launcher.locator('.flame-assistant-visual__stage');
        const microphone = launcher.locator(
            '.flame-assistant-visual__voice-area',
        );
        const overlay = page.locator('.flame-assistant-overlay');

        await flameButton.waitFor({ state: 'visible' });
        assert.equal(await microphone.getAttribute('data-visible'), 'false');

        await flameButton.click();
        await page.waitForFunction(
            () =>
                document
                    .querySelector(
                        '.flame-assistant-launcher .flame-assistant-visual__voice-area',
                    )
                    ?.getAttribute('data-visible') === 'true',
        );
        assert.equal(await flameButton.getAttribute('aria-expanded'), 'true');
        assert.equal(await overlay.getAttribute('data-open'), 'true');

        await flameButton.click();
        await page.waitForFunction(
            () =>
                document
                    .querySelector(
                        '.flame-assistant-launcher .flame-assistant-visual__voice-area',
                    )
                    ?.getAttribute('data-visible') === 'false',
        );
        assert.equal(await flameButton.getAttribute('aria-expanded'), 'false');
        assert.equal(await overlay.getAttribute('data-open'), 'false');
    });

    void it('clearly discloses externally approved API processing', async () => {
        await openFixture({ runtimeMode: 'external' });

        assert.equal(
            await page
                .getByText(
                    'سرویس ابری رایگان فعال · پردازش گفتگو بیرون از دستگاه انجام می‌شود',
                )
                .count(),
            1,
        );
        assert.equal(
            await page
                .getByText(
                    'طبق تنظیم مدیر، متن گفتگو برای پاسخ‌گویی به ارائه‌دهنده بیرونی ارسال می‌شود.',
                )
                .count(),
            1,
        );
        assert.equal(await page.getByText(/مدل محلی آماده/).count(), 0);
    });

    void it('compact chat preserves external-processing disclosure and mobile history access', async () => {
        await openFixture({ runtimeMode: 'external' });

        const compactChat = page.locator('.lenya-ai-experience__chat-panel');

        assert.equal(
            await compactChat
                .getByText(
                    'سرویس ابری رایگان فعال · پردازش گفتگو بیرون از دستگاه انجام می‌شود',
                )
                .count(),
            1,
        );
        assert.equal(
            await compactChat
                .getByText(
                    'طبق تنظیم مدیر، متن گفتگو برای پاسخ‌گویی به ارائه‌دهنده بیرونی ارسال می‌شود.',
                )
                .count(),
            1,
        );

        const historyButton = compactChat.getByRole('button', {
            name: 'نمایش گفتگوهای قبلی',
        });
        assert.equal(await historyButton.count(), 1);

        await page.setViewportSize({ width: 375, height: 812 });
        assert.ok(await historyButton.isVisible());
    });

    void it('renders RTL on desktop and mobile without horizontal overflow', async () => {
        await openFixture();

        assert.equal(await page.locator('html').getAttribute('dir'), 'rtl');
        assert.ok(
            await page
                .getByRole('link', { name: 'Lenya Smart Assistant' })
                .isVisible(),
            'The approved Lenya brand must remain visible on desktop.',
        );
        assert.ok(
            await page
                .getByRole('group', { name: 'انتخاب روش گفتگو' })
                .isVisible(),
            'The three interaction modes must remain available.',
        );
        assert.equal(
            await page
                .getByRole('button', { name: 'متن', exact: true })
                .getAttribute('aria-pressed'),
            'true',
        );

        await page.setViewportSize({ width: 375, height: 812 });
        await page.waitForTimeout(100);

        const mobileOverflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth,
        );
        assert.ok(
            mobileOverflow <= 1,
            `Mobile viewport overflows by ${mobileOverflow}px`,
        );

        const frame = page.locator('.lenya-ai-experience__frame');
        const bounds = await frame.boundingBox();
        assert.ok(
            bounds,
            'The full-screen Lenya AI experience must remain visible.',
        );
        assert.ok(bounds.x >= 0);
        assert.ok(bounds.x + bounds.width <= 376);
        assert.ok(
            await page.locator('.lenya-ai-experience__mode-dock').isVisible(),
            'The mobile interaction-mode dock must remain available.',
        );
        assert.ok(
            await page.locator('.lenya-ai-experience__chat-panel').isVisible(),
            'The mobile conversation panel must remain available.',
        );
        assert.ok(
            await page
                .getByRole('button', { name: 'نمایش گفتگوهای قبلی' })
                .isVisible(),
            'Mobile history must remain reachable while the conversation is empty.',
        );
    });

    void it('opens and searches mobile history, then closes after selecting a conversation', async () => {
        await openFixture({
            historyItems: [
                {
                    id: 'history-conversation-assistant4',
                    title: 'گزارش فروش آذر',
                    scope: 'private',
                    updated_at: '2026-12-10T10:00:00Z',
                },
            ],
        });
        await page.setViewportSize({ width: 375, height: 812 });

        await page.getByRole('button', { name: 'نمایش گفتگوهای قبلی' }).click();

        const search = page.getByRole('searchbox', {
            name: 'جست‌وجوی عنوان گفتگوها',
        });
        await search.waitFor({ state: 'visible' });
        const searchRequest = page.waitForRequest((request) => {
            const url = new URL(request.url());

            return (
                request.method() === 'GET' &&
                url.pathname === '/api/ai/v1/conversations' &&
                url.searchParams.get('search') === 'گزارش فروش'
            );
        });
        await search.fill('گزارش فروش');
        const request = await searchRequest;
        await request.response();

        assert.ok(
            apiState.conversationSearches.includes('گزارش فروش'),
            'Mobile history search must reach the server-backed list endpoint.',
        );

        const previousConversation = page.getByRole('button', {
            name: 'گزارش فروش آذر',
        });
        await previousConversation.waitFor({ state: 'visible' });
        await previousConversation.click();

        await page
            .getByRole('article', { name: 'پاسخ فاکی' })
            .getByText('گفتگوی قبلی بارگذاری شد.', { exact: true })
            .waitFor({ state: 'visible' });
        assert.deepEqual(apiState.conversationLoads, [
            'history-conversation-assistant4',
        ]);
        await search.waitFor({ state: 'hidden' });
    });

    void it('streams chat and verifies citation, action, and form safety', async () => {
        await openFixture();

        const composer = page.getByLabel('نوشتن پیام برای فاکی');
        await composer.fill('برای ایجاد شعبه چه اطلاعاتی لازم است؟');
        await page.getByRole('button', { name: 'ارسال پیام' }).click();

        await page.getByText('راهنمای آزمایشی', { exact: true }).waitFor({
            state: 'visible',
        });

        await page
            .getByRole('article', { name: 'پاسخ فاکی' })
            .getByText('خط 80 از پاسخ آزمایشی برای بررسی پیمایش.', {
                exact: false,
            })
            .waitFor({ state: 'visible' });

        const scrollRegion = page.locator(
            '[aria-label="گفتگوی فاکی، دستیار هوشمند Lenya"] [data-chat-messages]',
        );
        const scrollState = await scrollRegion.evaluate((element) => ({
            scrollHeight: element.scrollHeight,
            clientHeight: element.clientHeight,
            scrollTop: element.scrollTop,
        }));
        assert.ok(
            scrollState.scrollHeight > scrollState.clientHeight,
            'The long streamed response must make the chat region scrollable.',
        );
        const distanceFromBottom =
            scrollState.scrollHeight -
            scrollState.clientHeight -
            scrollState.scrollTop;
        assert.ok(
            distanceFromBottom <= 2,
            'The chat must follow the final streamed response.',
        );
        await page.getByText('راهنمای آزمایشی', { exact: true }).click();
        await page.getByText(hostileCitation, { exact: true }).waitFor({
            state: 'visible',
        });

        const citationSection = page.getByRole('region', {
            name: 'منابع پاسخ',
        });
        assert.equal(await citationSection.locator('img').count(), 0);
        assert.equal(await citationSection.locator('script').count(), 0);

        const approval = page.getByRole('button', {
            name: 'تأیید و اجرای عملیات',
        });
        assert.equal(await approval.isDisabled(), true);

        await page
            .getByLabel(
                'جزئیات و اثر این عملیات را بررسی کرده‌ام و درخواست اجرای آن را دارم.',
            )
            .check();
        assert.equal(await approval.isDisabled(), false);
        await approval.click();

        await page
            .getByText('عملیات با وضعیت تکمیل‌شده از سرور تأیید شد.')
            .waitFor({ state: 'visible' });
        assert.equal(apiState.approvals, 1);
        assert.equal(apiState.executions, 1);

        await page.getByLabel('نام شعبه').fill('شعبه آزمون');
        await page.getByRole('button', { name: 'ذخیره پیش‌نویس' }).click();
        await page
            .getByText(
                /^(?:پیش‌نویس ذخیره شد؛ هنوز هیچ عملیاتی ثبت نشده است\.|تغییرات پیش‌نویس به‌صورت خودکار ذخیره شد\.)$/,
            )
            .waitFor({ state: 'visible' });
        assert.ok(
            apiState.draftUpdates >= 1,
            'Manual save or autosave must persist the edited form draft.',
        );
        assert.equal(
            apiState.executions,
            1,
            'Saving a draft must not execute another operation.',
        );

        await page.getByRole('button', { name: 'بررسی و پیش‌نمایش' }).click();
        await page
            .getByText('پیش‌نمایش معتبر از سرور دریافت شد.')
            .waitFor({ state: 'visible' });
        assert.equal(apiState.draftPreviews, 1);
        assert.equal(
            apiState.executions,
            1,
            'Previewing a saved draft must not execute the pending operation.',
        );
    });

    void it('stops an in-flight response when the user presses Stop', async () => {
        await openFixture({ messageMode: 'stall' });

        await page.getByLabel('نوشتن پیام برای فاکی').fill('پاسخ طولانی بده');
        const messageRequest = page.waitForRequest((request) => {
            const url = new URL(request.url());

            return (
                request.method() === 'POST' &&
                url.pathname.startsWith('/api/ai/v1/conversations/') &&
                url.pathname.endsWith('/messages')
            );
        });
        await page.getByRole('button', { name: 'ارسال پیام' }).click();
        await messageRequest;

        const stopButton = page.getByRole('button', { name: 'توقف پاسخ' });
        await stopButton.waitFor({ state: 'visible' });
        await stopButton.click();

        const stoppedAlert = page
            .getByRole('alert')
            .filter({ hasText: 'پاسخ متوقف شد.' });
        await stoppedAlert.waitFor({ state: 'visible' });
        assert.equal(
            await stoppedAlert.count(),
            1,
            'The stop state must be announced once.',
        );
        assert.equal(
            apiState.messages,
            1,
            'Stop must not submit a second message.',
        );
    });

    void it('streams microphone PCM and interrupts chunked speech when the user speaks again', async () => {
        await page.addInitScript(() => {
            const state = (window.__assistant4LiveVoice = {
                audioPlays: 0,
                audioPauses: 0,
                tracksStopped: 0,
                sentFrames: 0,
                ttsRequests: 0,
                ttsCancellations: 0,
                sessionStops: 0,
                socket: null,
                worklet: null,
                currentAudio: null,
            });

            const track = {
                enabled: true,
                stop: () => {
                    state.tracksStopped += 1;
                },
            };
            state.track = track;

            Object.defineProperty(navigator, 'mediaDevices', {
                configurable: true,
                value: {
                    getUserMedia: async () => ({
                        getTracks: () => [track],
                        getAudioTracks: () => [track],
                    }),
                },
            });

            class FakeAudioContext {
                state = 'running';
                sampleRate = 48000;
                destination = {};
                audioWorklet = {
                    addModule: async () => undefined,
                };

                async resume() {}

                async close() {
                    this.state = 'closed';
                }

                createMediaStreamSource() {
                    return {
                        connect() {},
                        disconnect() {},
                    };
                }
            }

            class FakeAudioWorkletNode {
                constructor() {
                    this.port = {
                        onmessage: null,
                    };
                    state.worklet = this;
                }

                connect() {}

                disconnect() {}
            }

            class FakeAudio {
                constructor(source) {
                    this.src = source;
                    this.preload = 'none';
                    this.onended = null;
                    this.onerror = null;
                    state.currentAudio = this;
                }

                play() {
                    state.audioPlays += 1;
                    state.currentAudio = this;
                    return Promise.resolve();
                }

                pause() {
                    state.audioPauses += 1;
                }

                removeAttribute(name) {
                    if (name === 'src') {
                        this.src = '';
                    }
                }

                load() {}
            }

            class FakeWebSocket {
                static CONNECTING = 0;
                static OPEN = 1;
                static CLOSING = 2;
                static CLOSED = 3;

                constructor(url) {
                    this.url = url;
                    this.readyState = FakeWebSocket.CONNECTING;
                    this.bufferedAmount = 0;
                    this.binaryType = 'blob';
                    this.onopen = null;
                    this.onmessage = null;
                    this.onerror = null;
                    this.onclose = null;
                    state.socket = this;

                    setTimeout(() => {
                        if (this.readyState !== FakeWebSocket.CONNECTING) {
                            return;
                        }

                        this.readyState = FakeWebSocket.OPEN;
                        this.onopen?.({});
                    }, 0);
                }

                emitJson(payload) {
                    this.onmessage?.({
                        data: JSON.stringify(payload),
                    });
                }

                send(data) {
                    if (data instanceof ArrayBuffer) {
                        state.sentFrames += 1;
                        return;
                    }

                    const payload = JSON.parse(String(data));
                    state.commands = state.commands ?? [];
                    state.commands.push(payload);

                    if (payload.type === 'auth') {
                        setTimeout(() => {
                            this.emitJson({
                                type: 'session.ready',
                                session_id: 'session-assistant4-live',
                                max_session_seconds: 900,
                                audio: {
                                    encoding: 'pcm_s16le',
                                    sample_rate: 16000,
                                    channels: 1,
                                    frame_samples: 320,
                                },
                            });
                        }, 0);
                    } else if (payload.type === 'tts.synthesize') {
                        state.ttsRequests += 1;
                        const requestId = payload.request_id;

                        setTimeout(() => {
                            this.emitJson({
                                type: 'tts.audio',
                                request_id: requestId,
                                mime_type: 'audio/wav',
                            });

                            const bytes = new Uint8Array(64);
                            bytes.set([82, 73, 70, 70], 0);
                            bytes.set([87, 65, 86, 69], 8);
                            this.onmessage?.({
                                data: bytes.buffer,
                            });

                            this.emitJson({
                                type: 'tts.done',
                                request_id: requestId,
                            });
                        }, 0);
                    } else if (payload.type === 'tts.cancel') {
                        state.ttsCancellations += 1;
                    } else if (payload.type === 'session.stop') {
                        state.sessionStops += 1;
                    }
                }

                close(code = 1000, reason = 'closed') {
                    if (this.readyState === FakeWebSocket.CLOSED) {
                        return;
                    }

                    this.readyState = FakeWebSocket.CLOSED;
                    setTimeout(() => {
                        this.onclose?.({ code, reason });
                    }, 0);
                }
            }

            Object.defineProperty(window, 'AudioContext', {
                configurable: true,
                value: FakeAudioContext,
            });
            Object.defineProperty(window, 'AudioWorkletNode', {
                configurable: true,
                value: FakeAudioWorkletNode,
            });
            Object.defineProperty(window, 'Audio', {
                configurable: true,
                value: FakeAudio,
            });
            Object.defineProperty(window, 'WebSocket', {
                configurable: true,
                value: FakeWebSocket,
            });

            state.emitPcmFrame = () => {
                const handler = state.worklet?.port?.onmessage;
                handler?.({
                    data: new ArrayBuffer(640),
                });
            };
            state.emitServerEvent = (payload) => {
                state.socket?.emitJson(payload);
            };
        });

        await openFixture();

        await page
            .getByRole('button', {
                name: 'مکالمه زنده',
                exact: true,
            })
            .click();
        await page.getByRole('button', { name: 'شروع گفت‌وگوی زنده' }).click();
        await page
            .getByRole('region', { name: 'گفت‌وگوی صوتی نوبت‌محور' })
            .getByText('نوبت شماست؛ برای شروع صحبت دکمه را بزنید.')
            .waitFor({ state: 'visible', timeout: 15000 });

        assert.equal(
            await page.evaluate(
                () => window.__assistant4LiveVoice.track.enabled,
            ),
            false,
            'The acquired microphone track must be physically muted between turns.',
        );
        await page.evaluate(() => {
            window.__assistant4LiveVoice.emitPcmFrame();
        });
        assert.equal(
            await page.evaluate(() => window.__assistant4LiveVoice.sentFrames),
            0,
            'The microphone must stay muted until the user explicitly starts a turn.',
        );

        await page.getByRole('button', { name: 'شروع صحبت' }).click();
        assert.equal(
            await page.evaluate(
                () => window.__assistant4LiveVoice.track.enabled,
            ),
            true,
            'The microphone track must be enabled only for an active turn.',
        );
        await page.evaluate(() => {
            window.__assistant4LiveVoice.emitPcmFrame();
            window.__assistant4LiveVoice.emitPcmFrame();
            window.__assistant4LiveVoice.emitPcmFrame();
        });
        await page.waitForFunction(
            () => window.__assistant4LiveVoice.sentFrames >= 3,
        );

        await page.evaluate(() => {
            window.__assistant4LiveVoice.emitServerEvent({
                type: 'speech.started',
                session_id: 'session-assistant4-live',
                utterance_id: 'utterance-first',
            });
            window.__assistant4LiveVoice.emitServerEvent({
                type: 'transcript.partial',
                session_id: 'session-assistant4-live',
                utterance_id: 'utterance-first',
                text: 'سلام',
            });
        });
        assert.equal(
            await page.getByText('سلام', { exact: true }).count(),
            0,
            'Live Voice must keep recognized speech hidden from the conversation UI.',
        );

        await page.getByRole('button', { name: 'پایان صحبت' }).click();
        assert.equal(
            await page.evaluate(
                () => window.__assistant4LiveVoice.track.enabled,
            ),
            false,
            'Finishing a turn must mute the microphone before ASR completes.',
        );
        await page.evaluate(() => {
            window.__assistant4LiveVoice.emitServerEvent({
                type: 'transcript.final',
                session_id: 'session-assistant4-live',
                utterance_id: 'utterance-first',
                text: 'سلام',
            });
            window.__assistant4LiveVoice.emitServerEvent({
                type: 'utterance.finished',
                session_id: 'session-assistant4-live',
            });
        });

        await page.waitForFunction(
            () =>
                window.__assistant4LiveVoice.audioPlays === 1 &&
                window.__assistant4LiveVoice.ttsRequests === 1 &&
                window.__assistant4LiveVoice.socket.readyState === 1,
            null,
            { timeout: 30000 },
        );
        assert.equal(apiState.messages, 1);
        assert.equal(
            await page.getByText('سلام', { exact: true }).count(),
            0,
            'The finalized Live Voice transcript must remain hidden while FAKI replies.',
        );

        await page
            .getByRole('button', { name: 'قطع پاسخ و صحبت جدید' })
            .click();
        assert.equal(
            await page.evaluate(
                () => window.__assistant4LiveVoice.track.enabled,
            ),
            true,
            'Barge-in must open a new explicit microphone turn.',
        );

        await page.waitForFunction(
            () =>
                window.__assistant4LiveVoice.audioPauses >= 1 &&
                window.__assistant4LiveVoice.ttsCancellations >= 1,
            null,
            { timeout: 10000 },
        );

        await page.waitForTimeout(150);
        await page.evaluate(() => {
            window.__assistant4LiveVoice.emitServerEvent({
                type: 'speech.started',
                session_id: 'session-assistant4-live',
                utterance_id: 'utterance-second',
            });
            window.__assistant4LiveVoice.emitServerEvent({
                type: 'transcript.partial',
                session_id: 'session-assistant4-live',
                utterance_id: 'utterance-second',
                text: 'گزارش فروش',
            });
        });
        assert.equal(
            await page.getByText('گزارش فروش', { exact: true }).count(),
            0,
            'Barge-in transcripts must remain hidden in Live Voice mode.',
        );

        await page.getByRole('button', { name: 'پایان صحبت' }).click();
        await page.evaluate(() => {
            window.__assistant4LiveVoice.emitServerEvent({
                type: 'transcript.final',
                session_id: 'session-assistant4-live',
                utterance_id: 'utterance-second',
                text: 'گزارش فروش',
            });
            window.__assistant4LiveVoice.emitServerEvent({
                type: 'utterance.finished',
                session_id: 'session-assistant4-live',
            });
        });

        await page.waitForFunction(
            () =>
                window.__assistant4LiveVoice.ttsRequests >= 2 &&
                window.__assistant4LiveVoice.audioPlays >= 2,
            null,
            { timeout: 30000 },
        );
        for (
            let attempt = 0;
            attempt < 100 && apiState.messages < 2;
            attempt += 1
        ) {
            await page.waitForTimeout(100);
        }
        assert.equal(apiState.messages, 2);
        assert.equal(
            await page.getByText('گزارش فروش', { exact: true }).count(),
            0,
        );
        assert.equal(apiState.liveSessions, 1);
        assert.equal(apiState.messageRequestIds.length, 2);
        assert.equal(new Set(apiState.messageRequestIds).size, 2);
        assert.ok(
            apiState.messageRequestIds.every((id) => typeof id === 'string'),
        );

        await page.getByRole('button', { name: 'پایان جلسه' }).click();
        await page.waitForFunction(
            () =>
                window.__assistant4LiveVoice.tracksStopped === 1 &&
                window.__assistant4LiveVoice.sessionStops === 1,
        );

        assert.equal(apiState.transcriptions, 0);
        assert.equal(
            await page.evaluate(
                () =>
                    window.__assistant4LiveVoice.commands.filter(
                        (command) => command.type === 'utterance.finish',
                    ).length,
            ),
            2,
        );
        assert.equal(
            await page
                .getByText('برای شروع مکالمه زنده، جلسه صوتی را آغاز کنید.', {
                    exact: true,
                })
                .count(),
            1,
        );
    });

    void it('handles microphone permission denial without sending', async () => {
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'mediaDevices', {
                configurable: true,
                value: {
                    getUserMedia: () =>
                        Promise.reject(
                            new DOMException(
                                'Permission denied',
                                'NotAllowedError',
                            ),
                        ),
                },
            });
        });

        await openFixture();

        const microphone = page.getByRole('button', {
            name: 'برای تبدیل گفتار به متن، دکمه را نگه دارید',
        });
        await microphone.hover();
        await page.mouse.down();

        await page
            .getByRole('alert')
            .filter({ hasText: 'اجازه میکروفون داده نشد.' })
            .waitFor({ state: 'visible' });

        await page.mouse.up();
        assert.equal(apiState.messages, 0);
        assert.equal(apiState.transcriptions, 0);
    });

    void it('cancels pending mic permission and releases the stream', async () => {
        await page.addInitScript(() => {
            window.__assistant4TrackStopped = false;
            window.__assistant4ResolveMic = null;

            Object.defineProperty(navigator, 'mediaDevices', {
                configurable: true,
                value: {
                    getUserMedia: () =>
                        new Promise((resolve) => {
                            window.__assistant4ResolveMic = () =>
                                resolve({
                                    getTracks: () => [
                                        {
                                            stop: () => {
                                                window.__assistant4TrackStopped = true;
                                            },
                                        },
                                    ],
                                });
                        }),
                },
            });
        });

        await openFixture();

        const microphone = page.getByRole('button', {
            name: 'برای تبدیل گفتار به متن، دکمه را نگه دارید',
        });
        await microphone.hover();
        await page.mouse.down();

        await page
            .getByText('در انتظار اجازه میکروفون…')
            .waitFor({ state: 'visible' });
        await page.mouse.up();

        await page.evaluate(() => window.__assistant4ResolveMic?.());

        await page.waitForFunction(
            () => window.__assistant4TrackStopped === true,
        );

        assert.equal(apiState.messages, 0);
        assert.equal(apiState.transcriptions, 0);
    });

    void it('transcribes after push-to-talk release without auto-send', async () => {
        await context.grantPermissions(['microphone']);
        await page.addInitScript(() => {
            window.__assistant4TrackStopped = false;
            const originalGetUserMedia =
                navigator.mediaDevices.getUserMedia.bind(
                    navigator.mediaDevices,
                );

            navigator.mediaDevices.getUserMedia = async (...args) => {
                const stream = await originalGetUserMedia(...args);
                stream.getTracks().forEach((track) => {
                    const originalStop = track.stop.bind(track);
                    Object.defineProperty(track, 'stop', {
                        configurable: true,
                        value: () => {
                            window.__assistant4TrackStopped = true;
                            originalStop();
                        },
                    });
                });
                return stream;
            };
        });

        await openFixture();

        const microphone = page.getByRole('button', {
            name: 'برای تبدیل گفتار به متن، دکمه را نگه دارید',
        });
        await microphone.hover();
        await page.mouse.down();

        await page
            .getByText('در حال ضبط؛ برای پایان، دکمه میکروفون را رها کنید.')
            .waitFor({ state: 'visible' });

        await page.waitForTimeout(700);
        await page.mouse.up();

        await page
            .getByLabel('نوشتن پیام برای فاکی')
            .waitFor({ state: 'visible' });

        await page.waitForFunction(
            () =>
                document.querySelector('#ai-message-composer')?.value ===
                'متن تبدیل‌شده آزمایشی',
        );

        assert.equal(apiState.transcriptions, 1);
        assert.equal(apiState.messages, 0);
        await page.waitForFunction(
            () => window.__assistant4TrackStopped === true,
        );
    });

    void it('passes axe scans on the page and floating panel', async () => {
        await openFixture();

        const pageScan = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
            .analyze();

        assert.deepEqual(
            pageScan.violations.map((violation) => ({
                id: violation.id,
                impact: violation.impact,
                description: violation.description,
                nodes: violation.nodes.map((node) => ({
                    target: node.target,
                    summary: node.failureSummary,
                })),
            })),
            [],
            'The full Assistant 4 page must not introduce axe accessibility violations.',
        );

        await openFixture({ showLauncher: true });
        await page
            .getByRole('button', { name: 'باز کردن دستیار هوشمند' })
            .click();
        await page
            .getByRole('dialog', { name: 'پنل شناور Lenya AI' })
            .waitFor({ state: 'visible' });

        const panelScan = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
            .analyze();

        assert.deepEqual(
            panelScan.violations.map((violation) => ({
                id: violation.id,
                impact: violation.impact,
                description: violation.description,
                nodes: violation.nodes.map((node) => ({
                    target: node.target,
                    summary: node.failureSummary,
                })),
            })),
            [],
            'The floating panel must have no axe violations.',
        );
    });

    void it('returns focus to the launcher after Escape', async () => {
        await openFixture({ showLauncher: true });

        const launcher = page.getByRole('button', {
            name: 'باز کردن دستیار هوشمند',
        });
        await launcher.click();

        const panel = page.getByRole('dialog', {
            name: 'پنل شناور Lenya AI',
        });
        await panel.waitFor({ state: 'visible' });
        await page.keyboard.press('Escape');
        await panel.waitFor({ state: 'detached' });

        assert.equal(
            await page.evaluate(() =>
                document.activeElement?.getAttribute('aria-label'),
            ),
            'باز کردن دستیار هوشمند',
        );
    });
});
