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
                await new Promise((resolve) => setTimeout(resolve, 1800));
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
    await page.goto(fixtureUrl);
    await page
        .getByRole('region', { name: 'گفتگوی Lenya AI' })
        .waitFor({ state: 'visible' });
    await page.locator('#ai-message-composer').waitFor({
        state: 'visible',
        timeout: 60000,
    });
    assert.equal(
        await page.getByLabel('پیام خود را بنویسید').count(),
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

    void it('renders RTL on desktop and mobile without horizontal overflow', async () => {
        await openFixture();

        assert.equal(await page.locator('html').getAttribute('dir'), 'rtl');
        assert.ok(
            await page.getByRole('heading', { name: 'Lenya AI' }).isVisible(),
        );
        assert.equal(
            await page.getByText('مدل محلی آماده · qwen3.5:4b').count(),
            1,
        );
        assert.equal(
            await page
                .getByRole('button', {
                    name: 'بررسی دوباره وضعیت سرویس هوش مصنوعی',
                })
                .count(),
            1,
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

        const launcher = page.getByRole('button', {
            name: 'باز کردن دستیار هوشمند',
        });
        await launcher.click();

        const panel = page.getByRole('dialog', {
            name: 'پنل شناور Lenya AI',
        });
        await panel.waitFor({ state: 'visible' });

        const bounds = await panel.boundingBox();
        assert.ok(bounds);
        assert.ok(bounds.x >= 0);
        assert.ok(bounds.x + bounds.width <= 376);
        assert.ok(bounds.y >= 0);
        assert.ok(bounds.y + bounds.height <= 813);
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
        await search.fill('گزارش فروش');
        await page.waitForTimeout(350);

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
            .getByText('گفتگوی قبلی بارگذاری شد.', { exact: true })
            .waitFor({ state: 'visible' });
        assert.deepEqual(apiState.conversationLoads, [
            'history-conversation-assistant4',
        ]);
        await search.waitFor({ state: 'hidden' });
    });

    void it('streams chat and verifies citation, action, and form safety', async () => {
        await openFixture();

        const composer = page.getByLabel('پیام خود را بنویسید');
        await composer.fill('برای ایجاد شعبه چه اطلاعاتی لازم است؟');
        await page.getByRole('button', { name: 'ارسال پیام' }).click();

        await page.getByText('راهنمای آزمایشی', { exact: true }).waitFor({
            state: 'visible',
        });

        await page
            .getByText('خط 80 از پاسخ آزمایشی برای بررسی پیمایش.', {
                exact: false,
            })
            .waitFor({ state: 'visible' });

        const scrollRegion = page.locator(
            '[aria-label="گفتگوی Lenya AI"] [aria-live="polite"]',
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
            .getByText('پیش‌نویس ذخیره شد؛ هنوز هیچ عملیاتی ثبت نشده است.')
            .waitFor({ state: 'visible' });
        assert.equal(apiState.draftUpdates, 1);

        await page.getByRole('button', { name: 'بررسی و پیش‌نمایش' }).click();
        await page
            .getByText('پیش‌نمایش معتبر از سرور دریافت شد.')
            .waitFor({ state: 'visible' });
        assert.equal(apiState.draftPreviews, 1);
    });

    void it('stops an in-flight response when the user presses Stop', async () => {
        await openFixture({ messageMode: 'stall' });

        await page.getByLabel('پیام خود را بنویسید').fill('پاسخ طولانی بده');
        await page.getByRole('button', { name: 'ارسال پیام' }).click();

        const stopButton = page.getByRole('button', { name: 'توقف پاسخ' });
        await stopButton.waitFor({ state: 'visible' });
        await stopButton.click();

        await page.getByText('پاسخ متوقف شد.').waitFor({ state: 'visible' });
        assert.equal(
            apiState.messages,
            1,
            'Stop must not submit a second message.',
        );
    });

    void it('interrupts local speech playback when the user speaks again', async () => {
        await page.addInitScript(() => {
            const state = (window.__assistant4LiveVoice = {
                rms: 0,
                recorderStarts: 0,
                audioPlays: 0,
                audioPauses: 0,
                tracksStopped: 0,
            });
            const track = {
                stop: () => {
                    state.tracksStopped += 1;
                },
            };

            Object.defineProperty(navigator, 'mediaDevices', {
                configurable: true,
                value: {
                    getUserMedia: async () => ({
                        getTracks: () => [track],
                    }),
                },
            });

            class FakeAudioContext {
                state = 'running';

                async resume() {}

                async close() {
                    this.state = 'closed';
                }

                createMediaStreamSource() {
                    return { connect() {} };
                }

                createAnalyser() {
                    return {
                        fftSize: 2048,
                        smoothingTimeConstant: 0.15,
                        getFloatTimeDomainData(samples) {
                            samples.fill(state.rms);
                        },
                    };
                }
            }

            class FakeMediaRecorder {
                static isTypeSupported() {
                    return true;
                }

                constructor(_stream, options = {}) {
                    this.mimeType = options.mimeType ?? 'audio/webm';
                    this.state = 'inactive';
                    this.ondataavailable = null;
                    this.onstop = null;
                    this.onerror = null;
                }

                start() {
                    this.state = 'recording';
                    state.recorderStarts += 1;
                }

                stop() {
                    if (this.state !== 'recording') {
                        return;
                    }

                    this.state = 'inactive';
                    this.ondataavailable?.({
                        data: new Blob([new Uint8Array(2048)], {
                            type: this.mimeType,
                        }),
                    });
                    this.onstop?.();
                }
            }

            class FakeAudio {
                constructor(source) {
                    this.src = source;
                    this.preload = 'none';
                    this.onended = null;
                    this.onerror = null;
                }

                play() {
                    state.audioPlays += 1;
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

            Object.defineProperty(window, 'AudioContext', {
                configurable: true,
                value: FakeAudioContext,
            });
            Object.defineProperty(window, 'MediaRecorder', {
                configurable: true,
                value: FakeMediaRecorder,
            });
            Object.defineProperty(window, 'Audio', {
                configurable: true,
                value: FakeAudio,
            });
        });

        await openFixture();

        await page
            .getByRole('button', { name: 'شروع مکالمه صوتی زنده' })
            .click();
        await page
            .getByText('جلسه صوتی فعال است؛ پس از مکث گفتار ارسال می‌شود.')
            .waitFor({ state: 'visible' });

        await page.evaluate(() => {
            window.__assistant4LiveVoice.rms = 0.08;
        });
        await page
            .getByText('در حال ضبط بخش گفتاری…')
            .waitFor({ state: 'visible' });
        await page.waitForTimeout(650);
        await page.evaluate(() => {
            window.__assistant4LiveVoice.rms = 0;
        });

        await page
            .getByText(
                'در حال پخش پاسخ؛ برای قطع صدا و صحبت‌کردن شروع کنید.',
            )
            .waitFor({ state: 'visible', timeout: 30000 });
        await page.waitForFunction(
            () => window.__assistant4LiveVoice.audioPlays === 1,
        );

        await page.evaluate(() => {
            window.__assistant4LiveVoice.rms = 0.08;
        });
        await page
            .getByText('در حال ضبط بخش گفتاری…')
            .waitFor({ state: 'visible', timeout: 10000 });
        await page.waitForFunction(
            () =>
                window.__assistant4LiveVoice.audioPauses >= 1 &&
                window.__assistant4LiveVoice.recorderStarts >= 2,
            null,
            { timeout: 10000 },
        );

        assert.equal(apiState.transcriptions, 1);
        assert.equal(apiState.messages, 1);
        assert.equal(apiState.speechRequests, 1);

        await page
            .getByRole('button', { name: 'پایان مکالمه صوتی زنده' })
            .click();
        await page.waitForFunction(
            () => window.__assistant4LiveVoice.tracksStopped === 1,
        );
        assert.equal(
            await page
                .getByText('ضبط فقط با نگه‌داشتن دکمه میکروفون فعال می‌شود.')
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
            name: 'برای ضبط صوت، دکمه را نگه دارید',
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
            name: 'برای ضبط صوت، دکمه را نگه دارید',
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
            name: 'برای ضبط صوت، دکمه را نگه دارید',
        });
        await microphone.hover();
        await page.mouse.down();

        await page
            .getByText('در حال ضبط؛ برای پایان، دکمه میکروفون را رها کنید.')
            .waitFor({ state: 'visible' });

        await page.waitForTimeout(700);
        await page.mouse.up();

        await page
            .getByLabel('پیام خود را بنویسید')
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
        await openFixture();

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
