import assert from 'node:assert/strict';
import { after, afterEach, before, beforeEach, describe, it } from 'node:test';

import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const fixtureUrl =
    process.env.LENYA_ASSISTANT2_BROWSER_URL ??
    'http://127.0.0.1:4174/tests/Browser/Assistant2/fixture.html';

let browser;
let context;
let page;
let browserErrors = [];
let browserFailedRequests = [];

async function openFixture(query) {
    await page.goto(fixtureUrl + query, { waitUntil: 'domcontentloaded' });
    try {
        await page.locator('#app main').waitFor({
            state: 'visible',
            timeout: 20000,
        });
    } catch (error) {
        const diagnostic = {
            url: page.url(),
            bodyText: await page
                .locator('body')
                .innerText()
                .catch(() => ''),
            appHtml: await page
                .locator('#app')
                .innerHTML()
                .catch(() => ''),
            browserErrors,
            failedRequests: browserFailedRequests,
        };

        throw new Error(
            'Assistant 2 fixture failed to render its main region: ' +
                JSON.stringify(diagnostic),
            { cause: error },
        );
    }

    const expectedHeading = query.includes('page=bank')
        ? 'تطبیق بانکی و ورود تراکنش‌ها'
        : query.includes('page=payables')
          ? 'حساب‌های پرداختنی'
          : 'تراکنش‌های تکرارشونده';

    await page.getByRole('heading', { name: expectedHeading }).waitFor({
        state: 'visible',
        timeout: 20000,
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
        'Viewport overflows horizontally by ' + overflow + 'px',
    );
}

async function assertAccessible() {
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();

    assert.deepEqual(
        results.violations.map((violation) => ({
            id: violation.id,
            impact: violation.impact,
            description: violation.description,
            nodes: violation.nodes.map((node) => ({
                target: node.target,
                summary: node.failureSummary,
            })),
        })),
        [],
        'Assistant 2 page must pass the selected WCAG A/AA axe rules.',
    );
}

void describe('Lenya Assistant 2 financial browser and accessibility QA', () => {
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
        context = await browser.newContext({
            viewport: { width: 1365, height: 900 },
        });
        page = await context.newPage();
        browserErrors = [];
        browserFailedRequests = [];

        page.on('pageerror', (error) => {
            browserErrors.push(error.stack ?? error.message);
        });
        page.on('requestfailed', (request) => {
            browserFailedRequests.push({
                url: request.url(),
                method: request.method(),
                error: request.failure()?.errorText ?? 'unknown',
            });
        });
        page.on('console', (message) => {
            if (message.type() === 'error') {
                browserErrors.push(message.text());
            }
        });
    });

    afterEach(async () => {
        await context?.close();
    });

    void it('renders recurring finance in RTL, preserves the manual default and fits mobile', async () => {
        await openFixture('?page=recurring&feature=off');

        assert.equal(await page.locator('html').getAttribute('dir'), 'rtl');

        const recurringHeading = page.getByRole('heading', {
            name: 'تراکنش‌های تکرارشونده',
        });
        assert.ok(
            await recurringHeading.isVisible(),
            'Recurring heading missing. Body: ' +
                (await page.locator('body').innerText()) +
                '\\nBrowser errors: ' +
                browserErrors.join(' | '),
        );
        assert.ok(
            await page
                .getByText('ثبت خودکار در این محیط خاموش است', {
                    exact: false,
                })
                .isVisible(),
        );
        assert.equal(
            await page
                .getByRole('button', { name: 'فعال‌سازی ثبت خودکار' })
                .count(),
            0,
        );

        const historyRegion = page.getByRole('region', {
            name: 'جدول سوابق اجرا و بازبینی موعدها',
        });
        assert.ok(await historyRegion.isVisible());
        assert.equal(await historyRegion.getAttribute('tabindex'), '0');

        await page.getByRole('button', { name: 'قانون جدید' }).click();
        const dueTimeInput = page.getByLabel('ساعت اجرا در منطقه زمانی قاعده');
        assert.equal(await dueTimeInput.getAttribute('type'), 'text');
        assert.equal(await dueTimeInput.getAttribute('inputmode'), 'numeric');
        assert.equal(await dueTimeInput.inputValue(), '۰۹:۰۰');
        assert.equal(
            await page.locator('input[aria-expanded]').count(),
            0,
            'Text inputs must not expose the calendar popup expanded state.',
        );
        const calendarTrigger = page
            .getByRole('button', { name: 'باز کردن تقویم خورشیدی' })
            .first();
        assert.equal(
            await calendarTrigger.getAttribute('aria-haspopup'),
            'dialog',
        );
        assert.equal(
            await calendarTrigger.getAttribute('aria-expanded'),
            'false',
        );
        await calendarTrigger.click();
        assert.equal(
            await calendarTrigger.getAttribute('aria-expanded'),
            'true',
        );
        assert.ok(
            await page
                .getByRole('dialog', { name: 'تقویم خورشیدی' })
                .isVisible(),
        );
        await page.keyboard.press('Escape');
        assert.equal(
            await calendarTrigger.getAttribute('aria-expanded'),
            'false',
        );
        assert.equal(
            await page.getByRole('dialog', { name: 'تقویم خورشیدی' }).count(),
            0,
        );
        assert.ok(
            await page
                .getByText('ساعت بر اساس منطقه زمانی انتخاب‌شده محاسبه می‌شود.')
                .isVisible(),
        );

        await page.setViewportSize({ width: 375, height: 812 });
        await assertNoHorizontalOverflow();
        await assertAccessible();
    });

    void it('requires an explicit confirmation before enabling recurring ledger posting', async () => {
        await openFixture('?page=recurring&feature=on');

        const enable = page.getByRole('button', {
            name: 'فعال‌سازی ثبت خودکار',
        });
        assert.ok(
            await enable.isVisible(),
            'Auto-post consent control missing. Body: ' +
                (await page.locator('body').innerText()) +
                '\\nBrowser errors: ' +
                browserErrors.join(' | '),
        );

        let confirmation = '';
        page.once('dialog', async (dialog) => {
            confirmation = dialog.message();
            await dialog.dismiss();
        });

        await enable.click();
        assert.match(confirmation, /سند حسابداری/);
        assert.match(confirmation, /پرداخت بانکی نیست/);
        assert.match(confirmation, /رضایت می‌دهید/);
    });

    void it('renders bank match suggestions as review-only and fits desktop and mobile', async () => {
        await openFixture('?page=bank');

        assert.equal(await page.locator('html').getAttribute('dir'), 'rtl');
        assert.ok(
            await page
                .getByRole('heading', {
                    name: 'تطبیق بانکی و ورود تراکنش‌ها',
                })
                .isVisible(),
        );
        assert.ok(
            await page
                .getByText('پیشنهادهای احتمالی دفترکل — فقط برای بررسی', {
                    exact: true,
                })
                .isVisible(),
        );
        assert.ok(
            await page
                .getByText('پیشنهاد نزدیک خودکار ثبت نمی‌شود', {
                    exact: false,
                })
                .isVisible(),
        );
        assert.ok(
            await page
                .getByText('اختلاف 150000 IRR', { exact: true })
                .isVisible(),
        );

        await assertAccessible();
        await page.setViewportSize({ width: 375, height: 812 });
        await assertNoHorizontalOverflow();
    });

    void it('restricts grouped supplier settlement to compatible payables and valid allocation amounts', async () => {
        await openFixture('?page=payables');

        assert.equal(await page.locator('html').getAttribute('dir'), 'rtl');
        assert.ok(
            await page
                .getByRole('heading', { name: 'حساب‌های پرداختنی' })
                .isVisible(),
        );

        const selections = page.locator('input[type="checkbox"]');
        assert.equal(await selections.count(), 3);

        await selections.nth(0).check();
        await selections.nth(2).check();
        assert.ok(
            await page
                .getByRole('alert')
                .getByText(/برای تسویه گروهی حداقل دو سند ثبت‌شده/)
                .isVisible(),
            'Payables from different suppliers must not enter one settlement.',
        );
        assert.equal(
            await page.getByRole('button', { name: 'ثبت تسویه گروهی' }).count(),
            0,
            'An incompatible selection must not expose the settlement action.',
        );

        await selections.nth(2).uncheck();
        await selections.nth(1).check();

        assert.ok(
            await page
                .getByText('تسویه گروهی اسناد تأمین‌کننده', { exact: true })
                .isVisible(),
        );
        assert.equal(
            await page.getByRole('alert').count(),
            0,
            'Compatible supplier payables must clear the selection warning.',
        );

        const batchCard = page
            .locator('[data-slot="card"]')
            .filter({ hasText: 'تسویه گروهی اسناد تأمین‌کننده' })
            .first();
        const submit = batchCard.getByRole('button', {
            name: 'ثبت تسویه گروهی',
        });
        assert.equal(
            await submit.isDisabled(),
            true,
            'A settlement requires a valid financial account.',
        );

        await batchCard.getByLabel('حساب پرداخت').selectOption('12');
        const allocationAmount = batchCard
            .getByLabel('مبلغ تخصیص')
            .first();

        await allocationAmount.fill('999999999');
        assert.equal(
            await submit.isDisabled(),
            true,
            'An allocation above the payable balance must be blocked in the UI.',
        );

        await allocationAmount.fill('400');
        assert.equal(await submit.isEnabled(), true);

        await page.setViewportSize({ width: 375, height: 812 });
        await assertNoHorizontalOverflow();
        await assertAccessible();
    });
});
