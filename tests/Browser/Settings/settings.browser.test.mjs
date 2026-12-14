import assert from 'node:assert/strict';
import {
    after,
    afterEach,
    before,
    beforeEach,
    describe,
    it,
} from 'node:test';

import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const fixtureUrl =
    process.env.LENYA_SETTINGS_BROWSER_URL ??
    'http://127.0.0.1:4174/tests/Browser/Settings/fixture.html';

let browser;
let context;
let page;
let pageErrors = [];
let mutatingRequests = [];

async function openSettings(
    pageName,
    {
        viewport = { width: 1365, height: 900 },
        deleteAccount = false,
    } = {},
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

    await page.goto(fixtureUrl + '?' + params.toString());

    try {
        await page.locator('#settings-browser-main .lenya-settings-shell').waitFor({
            state: 'visible',
            timeout: 15000,
        });
    } catch (error) {
        const diagnostic = await page.evaluate(() => ({
            body: document.body.innerText.slice(0, 1800),
            appMarkup: document.querySelector('#app')?.innerHTML.slice(0, 1400),
        }));

        throw new Error(
            'Settings fixture failed to render: ' +
                JSON.stringify({
                    pageErrors,
                    diagnostic,
                    cause: String(error),
                }),
        );
    }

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
            await context.close();
            context = undefined;
            page = undefined;
        }
    });

    void it('keeps profile fields localized, preserves LTR email/password input and shows the workspace deletion guard', async () => {
        await openSettings('profile');

        await page
            .getByRole('heading', { name: 'اطلاعات پروفایل' })
            .waitFor();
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

        await dialog.getByRole('button', { name: 'انصراف' }).click();
        await dialog.waitFor({ state: 'hidden' });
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

        const showPassword = page.getByRole('button', {
            name: 'نمایش رمز عبور',
        }).first();
        await showPassword.waitFor({ state: 'visible' });
        assert.equal(
            await showPassword.evaluate((element) => element === document.activeElement),
            true,
            'The password visibility control must be reachable by keyboard.',
        );

        await page.keyboard.press('Enter');
        assert.equal(await currentPassword.getAttribute('type'), 'text');
        const hidePassword = page.getByRole('button', {
            name: 'پنهان‌کردن رمز عبور',
        }).first();
        assert.equal(await hidePassword.getAttribute('aria-pressed'), 'true');
        await page.keyboard.press('Enter');
        assert.equal(await currentPassword.getAttribute('type'), 'password');

        await page
            .getByRole('heading', { name: 'نشست‌های فعال' })
            .waitFor();
        await page.getByText('این دستگاه', { exact: true }).waitFor();
        await page.getByText('دستگاه واردشده', { exact: true }).waitFor();

        assert.equal(
            await page.locator('form[action*="fixture-current-session"]').count(),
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
            await page.getByRole('button', {
                name: 'افزودن کلید عبور',
                exact: true,
            }).waitFor();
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
