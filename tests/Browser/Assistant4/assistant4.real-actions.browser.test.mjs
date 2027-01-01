import assert from 'node:assert/strict';
import { test } from 'node:test';

import { chromium } from 'playwright';

const baseUrl = process.env.LENYA_AI_APP_URL ?? 'http://127.0.0.1:8000';
const email =
    process.env.AI_BROWSER_QA_EMAIL ?? 'assistant4-browser@example.test';
const password =
    process.env.AI_BROWSER_QA_PASSWORD ?? 'browser-qa-only-password';
const workspaceId = Number(process.env.AI_BROWSER_QA_WORKSPACE_ID ?? 0);

async function branchRecords(page) {
    return page.evaluate(async (id) => {
        const response = await fetch(`/workspaces/${id}/branches`, {
            credentials: 'same-origin',
            headers: {
                Accept: 'text/html, application/xhtml+xml',
                'X-Inertia': 'true',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const pageData = response.ok ? await response.json() : {};
        const data = pageData.props?.branches?.data;

        return {
            status: response.status,
            component: pageData.component ?? null,
            props: Object.keys(pageData.props ?? {}),
            branchPayload: pageData.props?.branches ?? null,
            branches: Array.isArray(data)
                ? data.map((branch) => ({
                      name: branch.name,
                      code: branch.code,
                  }))
                : [],
        };
    }, workspaceId);
}

async function approveAndExecute(page, card) {
    await card.getByRole('checkbox').check();

    const approvalPromise = page.waitForResponse(
        (response) =>
            response.request().method() === 'POST' &&
            new URL(response.url()).pathname.endsWith('/approve'),
    );
    const executionPromise = page.waitForResponse(
        (response) =>
            response.request().method() === 'POST' &&
            new URL(response.url()).pathname.endsWith('/execute'),
    );

    await card.getByRole('button', { name: 'تأیید و اجرای عملیات' }).click();

    const [approvalResponse, executionResponse] = await Promise.all([
        approvalPromise,
        executionPromise,
    ]);
    assert.equal(approvalResponse.status(), 200);
    assert.equal(executionResponse.status(), 200);

    const approval = await approvalResponse.json();
    const execution = await executionResponse.json();
    assert.equal(approval.data?.status, 'approved');
    assert.equal(execution.data?.status, 'completed');

    await card
        .getByText('عملیات با وضعیت تکمیل‌شده از سرور تأیید شد.')
        .waitFor({ state: 'visible', timeout: 15000 });

    return execution;
}

void test('browser completes real workspace tool and form preview-approval-execute lifecycle against Laravel and database', async () => {
    assert.ok(
        Number.isSafeInteger(workspaceId) && workspaceId > 0,
        'The isolated business workspace id must be provided by the Laravel seed step.',
    );

    const browser = await chromium.launch({
        headless: true,
        args: ['--no-sandbox'],
    });

    try {
        const context = await browser.newContext({
            viewport: { width: 1365, height: 900 },
        });
        const page = await context.newPage();

        await page.goto(new URL('/login', baseUrl).toString());
        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="password"]').fill(password);

        const loginPromise = page.waitForResponse(
            (response) =>
                new URL(response.url()).pathname === '/login' &&
                response.request().method() === 'POST',
        );
        await page.locator('[data-test="login-button"]').click();
        const login = await loginPromise;
        assert.ok(
            [200, 201, 204, 302].includes(login.status()),
            `Laravel login failed with HTTP ${login.status()}`,
        );

        await page.waitForLoadState('domcontentloaded');
        const csrfCookie = (await context.cookies(baseUrl)).find(
            (cookie) => cookie.name === 'XSRF-TOKEN',
        );
        assert.ok(
            csrfCookie,
            'Laravel must issue its XSRF-TOKEN cookie after authentication.',
        );
        const csrfToken = decodeURIComponent(csrfCookie.value);

        const workspaceSwitch = await page.evaluate(
            async ({ id, token }) => {
                const response = await fetch('/workspace/switch', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ workspace_id: id }),
                });

                return { status: response.status, url: response.url };
            },
            { id: workspaceId, token: csrfToken },
        );
        assert.ok(
            workspaceSwitch.status < 400,
            `The browser QA owner could not select the seeded workspace: HTTP ${workspaceSwitch.status}`,
        );

        await page.goto(new URL('/ai', baseUrl).toString());
        await page
            .getByRole('region', { name: 'گفتگوی فاکی، دستیار هوشمند Lenya' })
            .waitFor({ state: 'visible' });
        const conversationScope = page.locator(
            'select[aria-label="محدوده گفتگو"]',
        );
        await conversationScope.waitFor({ state: 'visible' });
        await conversationScope.selectOption('workspace');

        const bootstrap = await page.evaluate(async () => {
            const response = await fetch('/api/ai/v1/bootstrap', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });

            return { status: response.status, body: await response.json() };
        });
        assert.equal(bootstrap.status, 200);
        assert.equal(bootstrap.body.data?.runtime?.driver, 'test');
        assert.equal(bootstrap.body.data?.runtime?.status, 'ready');

        // The isolated QA model only requests the tool. Laravel performs all real
        // authorization, preview, approval, execution, audit and database writes.
        await page
            .getByLabel('نوشتن پیام برای فاکی')
            .fill('__AI_BROWSER_QA_CREATE_BRANCH__');

        const directMessagePromise = page.waitForResponse(
            (response) =>
                new URL(response.url()).pathname.match(
                    /^\/api\/ai\/v1\/conversations\/\d+\/messages$/,
                ) && response.request().method() === 'POST',
        );
        await page.getByRole('button', { name: 'ارسال پیام' }).click();
        const directMessage = await directMessagePromise;
        assert.equal(directMessage.status(), 200);
        assert.match(
            directMessage.headers()['content-type'] ?? '',
            /text\/event-stream/i,
        );

        const directCard = page
            .getByRole('region', { name: 'پیش‌نمایش عملیات' })
            .first();
        await directCard.waitFor({ state: 'visible', timeout: 30000 });

        const beforeDirectApproval = await branchRecords(page);
        assert.equal(beforeDirectApproval.status, 200);
        assert.equal(
            beforeDirectApproval.branches.some(
                (branch) => branch.name === 'شعبه آزمون ابزار مرورگر',
            ),
            false,
            'The write tool must not mutate the database before explicit approval.',
        );

        const directExecution = await approveAndExecute(page, directCard);

        const afterDirectExecution = await branchRecords(page);
        assert.equal(afterDirectExecution.status, 200);
        assert.ok(
            afterDirectExecution.branches.some(
                (branch) =>
                    branch.name === 'شعبه آزمون ابزار مرورگر' &&
                    /^BR-\d+$/.test(branch.code),
            ),
            `The approved tool action must persist the actual branch. Records: ${JSON.stringify(afterDirectExecution)}; execution: ${JSON.stringify(directExecution)}`,
        );

        // Form path: load the server catalog, edit the branch created above,
        // receive a server preview and approve the generated update action.
        await page.getByRole('button', { name: 'گفتگوی جدید' }).click();
        await page
            .locator('select[aria-label="محدوده گفتگو"]')
            .selectOption('workspace');
        await page
            .getByRole('button', { name: 'نمایش فرم‌های قابل استفاده' })
            .click();
        const branchFormButton = page.getByRole('button', {
            name: 'ویرایش مشخصات شعبه',
        });
        await branchFormButton.waitFor({ state: 'visible' });
        await branchFormButton.click();

        const formCard = page
            .getByRole('region', { name: 'فرم تعاملی' })
            .last();
        await formCard.waitFor({ state: 'visible' });
        await formCard
            .getByLabel('نام شعبه از فهرست مجاز')
            .fill('شعبه آزمون ابزار مرورگر');
        await formCard
            .getByLabel('نام جدید شعبه')
            .fill('شعبه بروزرسانی‌شده از فرم مرورگر');

        const previewButton = formCard.getByRole('button', {
            name: 'بررسی و پیش‌نمایش',
        });
        const autoSavingNotice = formCard.getByText(
            'در حال ذخیره خودکار پیش‌نویس…',
        );
        await autoSavingNotice.waitFor({
            state: 'visible',
            timeout: 5000,
        });
        const visibleFormErrors = await formCard
            .getByRole('alert')
            .allTextContents();
        assert.equal(
            await previewButton.isEnabled(),
            true,
            'Form preview must remain actionable during autosave. Visible errors: ' +
                JSON.stringify(visibleFormErrors),
        );

        const updateDraftPromise = page
            .waitForResponse(
                (response) => {
                    const path = new URL(response.url()).pathname;

                    return (
                        response.request().method() === 'PATCH' &&
                        path.startsWith('/api/ai/v1/form-drafts/') &&
                        !path.endsWith('/preview')
                    );
                },
                { timeout: 15000 },
            )
            .then((response) => ({ response, error: null }))
            .catch((error) => ({ response: null, error }));
        const formPreviewPromise = page
            .waitForResponse(
                (response) => {
                    const path = new URL(response.url()).pathname;

                    return (
                        response.request().method() === 'POST' &&
                        path.startsWith('/api/ai/v1/form-drafts/') &&
                        path.endsWith('/preview')
                    );
                },
                { timeout: 15000 },
            )
            .then((response) => ({ response, error: null }))
            .catch((error) => ({ response: null, error }));

        await previewButton.click();

        const updateDraftResult = await updateDraftPromise;
        assert.ok(
            updateDraftResult.response,
            'Form draft update request did not complete: ' +
                String(updateDraftResult.error),
        );
        const updateDraftResponse = updateDraftResult.response;
        assert.equal(
            updateDraftResponse.status(),
            200,
            'Form draft update failed: ' +
                JSON.stringify(await updateDraftResponse.json()),
        );

        const formPreviewResult = await formPreviewPromise;
        assert.ok(
            formPreviewResult.response,
            'Form preview request did not complete: ' +
                String(formPreviewResult.error),
        );
        const formPreviewResponse = formPreviewResult.response;
        assert.equal(
            formPreviewResponse.status(),
            200,
            'Form server preview failed: ' +
                JSON.stringify(await formPreviewResponse.json()),
        );

        const serverPreview = formCard.getByRole('region', {
            name: 'نتیجه پیش‌نمایش سرور',
        });
        await serverPreview.waitFor({ state: 'visible', timeout: 30000 });
        const formActionCard = serverPreview.getByRole('region', {
            name: 'پیش‌نمایش عملیات',
        });
        await formActionCard.waitFor({ state: 'visible' });

        const beforeFormApproval = await branchRecords(page);
        assert.equal(beforeFormApproval.status, 200);
        const originalBranch = beforeFormApproval.branches.find(
            (branch) => branch.name === 'شعبه آزمون ابزار مرورگر',
        );
        assert.ok(
            originalBranch &&
                originalBranch.code.startsWith('BR-') &&
                Number.isSafeInteger(Number(originalBranch.code.slice(3))),
            'A form draft and preview must not modify the business database.',
        );
        assert.equal(
            beforeFormApproval.branches.some(
                (branch) => branch.name === 'شعبه بروزرسانی‌شده از فرم مرورگر',
            ),
            false,
            'A form preview must not apply the proposed branch update.',
        );

        await approveAndExecute(page, formActionCard);

        const afterFormExecution = await branchRecords(page);
        assert.equal(afterFormExecution.status, 200);
        assert.ok(
            afterFormExecution.branches.some(
                (branch) =>
                    branch.name === 'شعبه بروزرسانی‌شده از فرم مرورگر' &&
                    branch.code === originalBranch.code,
            ),
            'The approved form update must persist the actual branch in the workspace database.',
        );
        await context.close();
    } finally {
        await browser.close();
    }
});
