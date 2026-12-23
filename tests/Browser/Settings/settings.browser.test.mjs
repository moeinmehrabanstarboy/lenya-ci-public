import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { after, afterEach, before, beforeEach, describe, it } from 'node:test';

import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const fixtureUrl =
    process.env.LENYA_SETTINGS_BROWSER_URL ??
    'http://127.0.0.1:4175/tests/Browser/Settings/fixture.html';

let browser;
let context;
let page;
let pageErrors = [];
let mutatingRequests = [];

async function openSettings(
    pageName,
    { viewport = { width: 1365, height: 900 }, deleteAccount = false } = {},
) {
    context = await browser.newContext({
        viewport,
        colorScheme: 'light',
    });
    await context.addInitScript(() => {
        localStorage.setItem('appearance', 'light');
    });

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

    const params = new URLSearchParams({ page: pageName });

    if (deleteAccount) {
        params.set('deleteAccount', 'true');
    }

    const url = fixtureUrl + '?' + params.toString();
    let lastFailure;

    for (let attempt = 0; attempt < 3; attempt += 1) {
        if (attempt === 0) {
            await page.goto(url);
        } else {
            await page.waitForTimeout(1000 * attempt);
            await page.reload();
        }

        try {
            await page
                .locator('#settings-browser-main .lenya-settings-shell')
                .waitFor({
                    state: 'visible',
                    timeout: 10000,
                });

            return page;
        } catch (error) {
            lastFailure = error;
            const diagnostic = await page.evaluate(() => ({
                body: document.body.innerText.slice(0, 1800),
                appMarkup: document
                    .querySelector('#app')
                    ?.innerHTML.slice(0, 1400),
            }));

            const isViteFallback = diagnostic.body.includes(
                'This is the Vite development server',
            );

            if (!isViteFallback || attempt === 2) {
                throw new Error(
                    'Settings fixture failed to render: ' +
                        JSON.stringify({
                            pageErrors,
                            diagnostic,
                            cause: String(error),
                        }),
                );
            }
        }
    }

    throw new Error(
        'Settings fixture did not become ready: ' + String(lastFailure),
    );
}

const screenshotDirectory = 'artifacts/settings-browser';

async function captureSettingsScreenshot(name) {
    await mkdir(screenshotDirectory, { recursive: true });
    await page.screenshot({
        path: screenshotDirectory + '/' + name + '.png',
        fullPage: true,
        animations: 'disabled',
    });
}

async function assertNoHorizontalOverflow() {
    const overflow = await page.evaluate(
        () =>
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
    );

    assert.ok(
        overflow <= 1,
        'Settings viewport has horizontal overflow of ' + overflow + 'px',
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

void describe('Lenya Settings responsive and accessibility browser QA', () => {
    before(async () => {
        browser = await chromium.launch({
            headless: true,
            args: ['--no-sandbox'],
        });
    });

    after(async () => {
        await browser?.close();
    });

    beforeEach(() => {
        pageErrors = [];
        mutatingRequests = [];
        page = undefined;
    });

    afterEach(async () => {
        if (page) {
            assert.deepEqual(
                pageErrors,
                [],
                'The Settings page raised an uncaught browser error.',
            );
            assert.deepEqual(
                mutatingRequests,
                [],
                'The browser fixture must never submit a real mutation.',
            );
        }

        await context?.close();
        context = undefined;
        page = undefined;
    });

    void it('renders Persian RTL settings navigation and marks exactly one active route', async () => {
        for (const [pageName, expectedLabel] of [
            ['profile', 'پروفایل'],
            ['appearance', 'ظاهر'],
            ['security', 'امنیت'],
        ]) {
            await openSettings(pageName);

            const shell = page.locator('.lenya-settings-shell');
            assert.equal(await shell.getAttribute('lang'), 'fa');
            assert.equal(await shell.getAttribute('dir'), 'rtl');

            const navigation = page.getByRole('navigation', {
                name: 'بخش‌های تنظیمات حساب',
            });
            const activeLinks = navigation.locator('a[aria-current="page"]');

            assert.equal(
                await activeLinks.count(),
                1,
                'Exactly one settings destination must be marked current.',
            );
            assert.equal(
                (await activeLinks.first().innerText()).trim(),
                expectedLabel,
            );

            await assertNoHorizontalOverflow();
            await captureSettingsScreenshot('settings-' + pageName);
            await context.close();
            context = undefined;
            page = undefined;
        }
    });

    void it('keeps profile fields localized, preserves LTR email/password input and shows the workspace deletion guard', async () => {
        await openSettings('profile');

        await page.getByRole('heading', { name: 'اطلاعات پروفایل' }).waitFor();
        assert.equal(await page.locator('#name').getAttribute('dir'), 'rtl');
        assert.equal(await page.locator('#email').getAttribute('dir'), 'ltr');
        assert.equal(
            await page.locator('#current_password').getAttribute('dir'),
            'ltr',
        );
        await page
            .getByText(
                'تا زمانی که حساب شما به یک فضای کاری متصل است، حذف آن در دسترس نیست.',
                { exact: true },
            )
            .waitFor();
        assert.equal(
            await page.getByRole('button', { name: 'حذف حساب کاربری' }).count(),
            0,
            'Account deletion must remain unavailable when the server fixture denies permission.',
        );
        await assertNoSeriousAccessibilityViolations();
    });

    void it('opens the delete-account confirmation without sending a destructive request', async () => {
        await openSettings('profile', { deleteAccount: true });

        await page.locator('[data-test="delete-user-button"]').click();
        const dialog = page.getByRole('dialog');
        await dialog.waitFor({ state: 'visible' });
        await dialog
            .getByRole('heading', {
                name: 'آیا از حذف حساب کاربری خود مطمئن هستید؟',
            })
            .waitFor();
        assert.equal(
            await dialog.locator('input[name="password"]').getAttribute('type'),
            'password',
        );
        await assertNoSeriousAccessibilityViolations();

        const cancel = dialog.locator('[data-test="delete-account-cancel"]');
        assert.equal(await cancel.count(), 1);
        assert.equal(await cancel.getAttribute('type'), 'button');
        await cancel.evaluate((button) => {
            const dialogElement = button.closest('[role="dialog"]');
            const eventLog: Array<Record<string, string | boolean | null>> = [];
            const observe = (target: EventTarget | null, label: string) => {
                if (!target) return;
                for (const type of ['pointerdown', 'pointerup', 'click']) {
                    target.addEventListener(
                        type,
                        (event) => {
                            eventLog.push({
                                label,
                                type,
                                target:
                                    event.target instanceof Element
                                        ? event.target.tagName
                                        : null,
                                defaultPrevented: event.defaultPrevented,
                            });
                        },
                        true,
                    );
                }
            };
            observe(button, 'button');
            observe(dialogElement, 'dialog');
            observe(document, 'document');
            (window as Window & { __deleteCancelEvents?: typeof eventLog }).__deleteCancelEvents =
                eventLog;
        });
        await cancel.click();
        await page.waitForTimeout(100);
        const diagnostic = await page.evaluate(() => {
            const button = document.querySelector<HTMLButtonElement>(
                '[data-test="delete-account-cancel"]',
            );
            const dialogElement = document.querySelector<HTMLElement>(
                '[role="dialog"]',
            );
            return {
                events: (
                    window as Window & {
                        __deleteCancelEvents?: Array<Record<string, string | boolean | null>>;
                    }
                ).__deleteCancelEvents ?? [],
                buttonDisabled: button?.disabled ?? null,
                buttonHtml: button?.outerHTML ?? null,
                dialogState: dialogElement?.getAttribute('data-state') ?? null,
                dialogOpen: dialogElement !== null,
            };
        });
        console.info('Delete-account Cancel diagnostics:', JSON.stringify(diagnostic));
        await dialog.waitFor({ state: 'hidden' });
    });

    void it('keeps security notifications mandatory while optional categories can be changed', async () => {
        await openSettings('notifications');
        const product = page.getByRole('checkbox', {
            name: 'محصول و به‌روزرسانی‌ها',
        });
        const workspace = page.getByRole('checkbox', {
            name: 'فعالیت فضای کاری',
        });
        const billing = page.getByRole('checkbox', { name: 'اشتراک و پرداخت' });
        const security = page.getByRole('checkbox', { name: 'امنیت حساب' });
        await product.waitFor({ state: 'visible' });
        assert.equal(await product.isChecked(), true);
        assert.equal(await workspace.isChecked(), true);
        assert.equal(await billing.isChecked(), true);
        assert.equal(await security.isChecked(), true);
        assert.equal(await security.isDisabled(), true);
        await product.click();
        assert.equal(await product.isChecked(), false);
        await assertNoHorizontalOverflow();
        await assertNoSeriousAccessibilityViolations();
    });

    void it('switches Light, Dark and System appearance modes with an accessible pressed state', async () => {
        await openSettings('appearance');

        const modes = page.getByRole('group', { name: 'حالت نمایش' });
        const light = modes.getByRole('button', { name: 'روشن', exact: true });
        const dark = modes.getByRole('button', { name: 'تاریک', exact: true });
        const system = modes.getByRole('button', {
            name: 'پیروی از سیستم',
            exact: true,
        });

        await dark.click();
        assert.equal(await dark.getAttribute('aria-pressed'), 'true');
        await captureSettingsScreenshot('appearance-dark');
        assert.equal(
            await page.evaluate(() =>
                document.documentElement.classList.contains('dark'),
            ),
            true,
        );

        await light.click();
        assert.equal(await light.getAttribute('aria-pressed'), 'true');
        assert.equal(
            await page.evaluate(() =>
                document.documentElement.classList.contains('dark'),
            ),
            false,
        );

        await system.click();
        assert.equal(await system.getAttribute('aria-pressed'), 'true');
        await assertNoHorizontalOverflow();
        await assertNoSeriousAccessibilityViolations();
    });

    void it('keeps security password visibility keyboard-accessible and preserves LTR secrets', async () => {
        await openSettings('security');

        const currentPassword = page.locator('#current_password');
        assert.equal(await currentPassword.getAttribute('dir'), 'ltr');
        await currentPassword.focus();
        await page.keyboard.press('Tab');

        const showPassword = page
            .getByRole('button', {
                name: 'نمایش رمز عبور',
            })
            .first();
        await showPassword.waitFor({ state: 'visible' });
        assert.equal(
            await showPassword.evaluate(
                (element) => element === document.activeElement,
            ),
            true,
            'The password visibility control must be reachable by keyboard.',
        );

        await page.keyboard.press('Enter');
        assert.equal(await currentPassword.getAttribute('type'), 'text');
        const hidePassword = page
            .getByRole('button', {
                name: 'پنهان‌کردن رمز عبور',
            })
            .first();
        assert.equal(await hidePassword.getAttribute('aria-pressed'), 'true');
        await page.keyboard.press('Enter');
        assert.equal(await currentPassword.getAttribute('type'), 'password');

        await page.getByRole('heading', { name: 'نشست‌های فعال' }).waitFor();
        await page.getByText('این دستگاه', { exact: true }).waitFor();
        await page.getByText('دستگاه واردشده', { exact: true }).waitFor();

        assert.equal(
            await page
                .locator('form[action*="fixture-current-session"]')
                .count(),
            0,
            'The current session must never offer a revoke action.',
        );

        await page.getByText('خاتمه نشست', { exact: true }).click();
        const remoteSessionForm = page.locator(
            'form[action="/settings/sessions/fixture-remote-session"]',
        );
        await remoteSessionForm.waitFor({ state: 'visible' });
        assert.equal(
            await remoteSessionForm
                .locator('input[name="current_password"]')
                .getAttribute('dir'),
            'ltr',
        );

        await page.getByText('خروج از همه دستگاه‌ها', { exact: true }).click();
        const signOutForm = page.locator('form[action="/settings/sessions"]');
        await signOutForm.waitFor({ state: 'visible' });
        await signOutForm.locator('input[name="current_password"]').waitFor();

        await page
            .getByRole('button', { name: 'فعال‌کردن تأیید دومرحله‌ای' })
            .waitFor();
        await assertNoHorizontalOverflow();
    });

    void it('keeps passkey removal behind a confirmation dialog and registration behind an explicit form', async () => {
        await openSettings('security');

        await page.getByText('کلیدهای عبور', { exact: true }).first().waitFor();
        await page.getByRole('button', { name: 'حذف کلید عبور' }).click();

        const dialog = page.getByRole('dialog');
        await dialog.waitFor({ state: 'visible' });
        await dialog.getByRole('heading', { name: 'حذف کلید عبور' }).waitFor();
        await dialog.getByText(/کلید عبور «کلید آزمایشی»/).waitFor();
        await dialog.getByRole('button', { name: 'انصراف' }).click();
        await dialog.waitFor({ state: 'hidden' });

        const addPasskey = page.getByRole('button', {
            name: 'افزودن کلید عبور',
            exact: true,
        });

        if (await addPasskey.count()) {
            await addPasskey.click();
            await page.getByLabel('نام کلید عبور').waitFor();
            await page.getByRole('button', { name: 'انصراف' }).last().click();
            await page
                .getByRole('button', {
                    name: 'افزودن کلید عبور',
                    exact: true,
                })
                .waitFor();
        } else {
            await page
                .getByText('این مرورگر از کلید عبور پشتیبانی نمی‌کند.', {
                    exact: true,
                })
                .waitFor();
        }

        await assertNoSeriousAccessibilityViolations();
    });

    void it('has no horizontal overflow on phone, tablet or desktop viewports', async () => {
        for (const viewport of [
            { width: 375, height: 812 },
            { width: 768, height: 1024 },
            { width: 1440, height: 900 },
        ]) {
            for (const pageName of ['profile', 'appearance', 'security']) {
                await openSettings(pageName, { viewport });
                await assertNoHorizontalOverflow();
                await context.close();
                context = undefined;
                page = undefined;
            }
        }
    });

    void it('reveals and hides only the mock recovery codes and keeps them LTR', async () => {
        await openSettings('two-factor-recovery');
        await captureSettingsScreenshot('two-factor-recovery-initial');

        await page
            .getByRole('heading', { name: 'آزمون کدهای بازیابی' })
            .waitFor();
        const reveal = page.locator(
            'button[aria-controls="recovery-codes-section"]',
        );
        const section = page.locator('#recovery-codes-section');

        assert.equal(
            await reveal.count(),
            1,
            'Recovery-code toggle missing. Rendered content: ' +
                (await page.locator('#settings-browser-main').innerText()),
        );
        assert.equal((await reveal.innerText()).trim(), 'نمایش کدهای بازیابی');
        assert.equal(await reveal.getAttribute('aria-expanded'), 'false');
        assert.equal(await section.getAttribute('aria-hidden'), 'true');

        await reveal.click();
        assert.equal(await reveal.getAttribute('aria-expanded'), 'true');
        assert.equal(await section.getAttribute('aria-hidden'), 'false');

        const codes = page.getByRole('list', { name: 'کدهای بازیابی' });
        assert.equal(await codes.getAttribute('dir'), 'ltr');
        assert.equal(await codes.getByRole('listitem').count(), 4);
        await page.getByText('DEMO-RECOVERY-01', { exact: true }).waitFor();
        await page.getByText('DEMO-RECOVERY-04', { exact: true }).waitFor();
        await page.getByRole('button', { name: /تولید دوباره کدها/ }).waitFor();

        await captureSettingsScreenshot('two-factor-recovery-visible');
        await assertNoSeriousAccessibilityViolations();

        await page.waitForFunction(() => {
            const toggle = document.querySelector(
                'button[aria-controls="recovery-codes-section"]',
            );

            return (
                toggle?.getAttribute('aria-expanded') === 'true' &&
                toggle.innerText.includes('پنهان‌کردن')
            );
        });
        await reveal.click();
        await page.waitForFunction(() => {
            const toggle = document.querySelector(
                'button[aria-controls="recovery-codes-section"]',
            );

            return (
                toggle?.getAttribute('aria-expanded') === 'false' &&
                toggle.innerText.includes('نمایش')
            );
        });
        assert.equal(await reveal.getAttribute('aria-expanded'), 'false');
        assert.equal(await section.getAttribute('aria-hidden'), 'true');
    });

    void it('walks through mock 2FA setup and six-digit OTP input without submission', async () => {
        await openSettings('two-factor-setup');

        const dialog = page.getByRole('dialog');
        await dialog.waitFor({ state: 'visible' });
        await dialog
            .getByRole('heading', { name: 'فعال‌کردن تأیید دومرحله‌ای' })
            .waitFor();

        await dialog.locator('svg[aria-label="کد QR آزمایشی"]').waitFor();
        const setupKey = dialog.locator('input[aria-label="کلید راه‌اندازی"]');
        assert.equal(await setupKey.getAttribute('dir'), 'ltr');
        assert.equal(await setupKey.inputValue(), 'DEMO-ONLY-2FA-SETUP-KEY');
        await captureSettingsScreenshot('two-factor-setup');
        await assertNoSeriousAccessibilityViolations();

        await dialog.getByRole('button', { name: 'ادامه' }).click();
        await dialog
            .getByRole('heading', { name: 'تأیید کد احراز هویت' })
            .waitFor();

        const otp = dialog.locator('#otp');
        await otp.waitFor();
        assert.equal(await otp.getAttribute('dir'), 'ltr');

        const verify = dialog.getByRole('button', {
            name: 'تأیید',
            exact: true,
        });
        assert.equal(await verify.isDisabled(), true);

        await otp.fill('12345');
        assert.equal(await verify.isDisabled(), true);
        await otp.fill('123456');
        assert.equal(await verify.isDisabled(), false);

        await assertNoSeriousAccessibilityViolations();
        await captureSettingsScreenshot('two-factor-otp-filled');

        await dialog.getByRole('button', { name: 'بازگشت' }).click();
        await dialog
            .getByRole('heading', { name: 'فعال‌کردن تأیید دومرحله‌ای' })
            .waitFor();
    });

    void it('keeps the live avatar preview responsive inside the constrained Settings column', async () => {
        for (const viewport of [
            { width: 375, height: 812 },
            { width: 768, height: 1024 },
            { width: 1440, height: 900 },
        ]) {
            await openSettings('avatar', { viewport });

            const preview = page.locator('.lenya-avatar-preview');
            await preview.waitFor({ state: 'visible' });
            await page
                .locator('.lenya-avatar-gallery__grid')
                .waitFor({ state: 'visible' });
            await page
                .locator('.flame-assistant-visual__stage')
                .waitFor({ state: 'visible' });

            const metrics = await preview.evaluate((element) => {
                const figure = element.querySelector(
                    '.lenya-avatar-preview__figure',
                );
                const stage = element.querySelector(
                    '.flame-assistant-visual__stage',
                );
                const gallery = element.querySelector(
                    '.lenya-avatar-gallery__grid',
                );
                const firstOption = gallery?.children.item(0);
                const secondOption = gallery?.children.item(1);
                const figureBounds = figure?.getBoundingClientRect();
                const stageBounds = stage?.getBoundingClientRect();
                const firstBounds = firstOption?.getBoundingClientRect();
                const secondBounds = secondOption?.getBoundingClientRect();

                return {
                    cardWidth: element.clientWidth,
                    cardScrollWidth: element.scrollWidth,
                    columnCount: getComputedStyle(element)
                        .gridTemplateColumns.trim()
                        .split(/\s+/).length,
                    figureWidth: figure?.clientWidth ?? 0,
                    figureScrollWidth: figure?.scrollWidth ?? 0,
                    figureRight: figureBounds?.right ?? 0,
                    stageRight: stageBounds?.right ?? 0,
                    viewportWidth: document.documentElement.clientWidth,
                    galleryColumns:
                        firstBounds &&
                        secondBounds &&
                        Math.abs(firstBounds.left - secondBounds.left) > 1
                            ? 2
                            : 1,
                };
            });

            assert.ok(
                metrics.cardWidth > 0,
                'The avatar preview card must have a measurable width.',
            );
            assert.ok(
                metrics.cardScrollWidth <= metrics.cardWidth + 1,
                'The avatar preview card must not overflow its own width.',
            );
            assert.equal(
                metrics.columnCount,
                1,
                'The constrained Settings column must stack the preview on every viewport.',
            );
            assert.ok(
                metrics.figureWidth > 0 &&
                    metrics.figureScrollWidth <= metrics.figureWidth + 1,
                'The live Visi stage must fit inside the avatar figure column.',
            );
            assert.ok(
                metrics.stageRight <= metrics.figureRight + 1,
                'The live Visi stage must stay inside its preview area.',
            );
            assert.ok(
                metrics.figureRight <= metrics.viewportWidth + 1,
                'The avatar illustration must stay inside the viewport.',
            );

            if (viewport.width <= 420) {
                assert.equal(
                    metrics.galleryColumns,
                    1,
                    'The avatar gallery must use a single column on narrow phones.',
                );
            }

            await page.locator('.lenya-avatar-option').first().click();
            await page.waitForFunction(
                () =>
                    document
                        .querySelector('.lenya-avatar-preview__copy h2')
                        ?.textContent?.trim() === 'نگهبان',
            );

            await assertNoHorizontalOverflow();
            await assertNoSeriousAccessibilityViolations();
            await captureSettingsScreenshot(
                'avatar-responsive-' + viewport.width,
            );

            await context.close();
            context = undefined;
            page = undefined;
        }
    });

    void it('passes serious WCAG A/AA checks on Profile, Appearance and Security', async () => {
        for (const pageName of ['profile', 'appearance', 'security']) {
            await openSettings(pageName);
            await assertNoSeriousAccessibilityViolations();
            await context.close();
            context = undefined;
            page = undefined;
        }
    });
});
