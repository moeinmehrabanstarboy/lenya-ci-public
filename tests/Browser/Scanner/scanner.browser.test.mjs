import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { after, afterEach, before, test } from 'node:test';

import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const fixtureUrl =
    process.env.LENYA_SCANNER_BROWSER_URL ??
    'http://127.0.0.1:4175/scanner-browser';

let browser;
let context;
let page;
let pageErrors = [];
let browserDiagnostics = [];
let unexpectedMutations = [];
let resolverValues = [];

async function openScanner({
    viewport = { width: 1365, height: 900 },
    cameraPermission = false,
} = {}) {
    context = await browser.newContext({ viewport });

    if (cameraPermission) {
        await context.grantPermissions(['camera'], {
            origin: 'http://127.0.0.1:4175',
        });
    }

    page = await context.newPage();
    page.on('pageerror', (error) => pageErrors.push(error.message));
    page.on('console', (message) => {
        if (message.type() === 'error') {
            browserDiagnostics.push('console: ' + message.text());
        }
    });
    page.on('requestfailed', (request) => {
        browserDiagnostics.push(
            'request failed: ' +
                request.method() +
                ' ' +
                request.url() +
                ' ' +
                (request.failure()?.errorText ?? 'unknown failure'),
        );
    });
    page.on('response', (response) => {
        if (response.status() >= 400) {
            browserDiagnostics.push(
                'HTTP ' + response.status() + ': ' + response.url(),
            );
        }
    });
    page.on('request', (request) => {
        if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(request.method())) {
            return;
        }

        const url = new URL(request.url());
        if (url.pathname !== '/scanner-browser/resolve') {
            unexpectedMutations.push({
                method: request.method(),
                url: url.pathname,
            });
        }
    });

    await page.route('**/scanner-browser/resolve', async (route) => {
        const payload = route.request().postDataJSON();
        const value = typeof payload.value === 'string' ? payload.value : '';
        resolverValues.push(value);

        const products = {
            'CODE-001': {
                id: 101,
                sku: 'SCAN-001',
                name: 'کالای آزمایشی اول',
                type: 'product',
                unit: 'عدد',
                barcode: value,
            },
            'CODE-002': {
                id: 202,
                sku: 'SCAN-002',
                name: 'کالای آزمایشی دوم',
                type: 'product',
                unit: 'عدد',
                barcode: value,
            },
            'CODE-003': {
                id: 303,
                sku: 'SCAN-003',
                name: 'کالای آزمایشی سوم',
                type: 'product',
                unit: 'عدد',
                barcode: value,
            },
        };

        const product = products[value];
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify(
                product
                    ? {
                          status: 'matched',
                          matched_by: 'barcode',
                          product,
                      }
                    : { status: 'unknown' },
            ),
        });
    });

    await page.goto(fixtureUrl);
    try {
        await page.getByRole('dialog').waitFor({
            state: 'visible',
            timeout: 15000,
        });
    } catch (error) {
        const dom = await page.evaluate(() => ({
            title: document.title,
            readyState: document.readyState,
            bodyText: document.body.innerText.slice(0, 2500),
            appMarkup:
                document.querySelector('#app')?.innerHTML.slice(0, 6000) ??
                null,
            loadedModules: Array.from(document.scripts)
                .map((script) => script.src)
                .filter(Boolean),
        }));
        await mkdir('artifacts/scanner-browser', { recursive: true });
        await page.screenshot({
            path: 'artifacts/scanner-browser/scanner-fixture-failure.png',
            fullPage: true,
            animations: 'disabled',
        });
        throw new Error(
            'Scanner dialog failed to mount: ' +
                JSON.stringify({
                    dom,
                    pageErrors,
                    browserDiagnostics,
                    cause:
                        error instanceof Error ? error.message : String(error),
                }),
        );
    }

    return page;
}

async function scanWithHid(value) {
    const input = page.locator('#universal-scanner-hid-input');
    await input.waitFor({ state: 'visible' });
    await input.focus();
    await input.pressSequentially(value, { delay: 5 });
    await input.press('Enter');
}

async function waitForQueueCount(count) {
    await page.waitForFunction(
        (expected) =>
            document.querySelectorAll('[role="listitem"]').length === expected,
        count,
    );
}

async function captureCameraDiagnostics() {
    return page.evaluate(async () => {
        const stats = window.__scannerMediaStats;
        const devices = await navigator.mediaDevices
            .enumerateDevices()
            .catch((error) => [
                { kind: 'error', label: String(error), deviceId: '' },
            ]);
        const video = document.querySelector('video');

        return {
            bodyText: document.body.innerText.slice(0, 4000),
            buttons: Array.from(document.querySelectorAll('button')).map(
                (button) => ({
                    label: button.innerText.trim(),
                    disabled: button.disabled,
                }),
            ),
            media: stats
                ? {
                      calls: stats.calls,
                      stopCalls: stats.stopCalls,
                      requests: stats.requests,
                      errors: stats.errors,
                      tracks: stats.tracks.map((track) => ({
                          readyState: track.readyState,
                          label: track.label,
                          settings: track.getSettings(),
                      })),
                  }
                : null,
            devices: devices.map((device) => ({
                kind: device.kind,
                label: device.label,
                deviceId: device.deviceId,
            })),
            video:
                video instanceof HTMLVideoElement
                    ? {
                          readyState: video.readyState,
                          networkState: video.networkState,
                          paused: video.paused,
                          width: video.videoWidth,
                          height: video.videoHeight,
                          error: video.error?.message ?? null,
                          hasStream: video.srcObject instanceof MediaStream,
                      }
                    : null,
        };
    });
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
            targets: violation.nodes.map((node) => node.target),
        })),
        [],
        'Serious or critical WCAG violations were found in the scanner dialog.',
    );
}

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

afterEach(async () => {
    if (page) {
        assert.deepEqual(
            pageErrors,
            [],
            'The scanner fixture raised an uncaught browser error.',
        );
        assert.deepEqual(
            unexpectedMutations,
            [],
            'The scanner fixture must never write to an application endpoint.',
        );
    }

    await context?.close();
    context = undefined;
    page = undefined;
});

void test('HID multi-scan keeps duplicates, pauses safely, resumes and applies only a local draft', async () => {
    pageErrors = [];
    browserDiagnostics = [];
    unexpectedMutations = [];
    resolverValues = [];
    await openScanner();

    await page.getByRole('button', { name: 'اسکنر USB / Bluetooth' }).click();

    await scanWithHid('CODE-001');
    await waitForQueueCount(1);

    await scanWithHid('CODE-002');
    await waitForQueueCount(2);

    await page.getByRole('button', { name: 'توقف موقت' }).click();
    await page.getByText('اسکن موقتاً متوقف است').waitFor();

    await scanWithHid('CODE-003');
    assert.deepEqual(
        resolverValues,
        ['CODE-001', 'CODE-002'],
        'A paused session must not forward HID scans to the resolver.',
    );
    assert.equal(await page.locator('[role="listitem"]').count(), 2);

    await page.getByRole('button', { name: 'ادامه اسکن' }).click();
    await scanWithHid('CODE-001');

    await page.waitForFunction(() => {
        const quantity = document.querySelector(
            'input[aria-label="تعداد کالای آزمایشی اول"]',
        );
        return quantity instanceof HTMLInputElement && quantity.value === '2';
    });

    assert.deepEqual(
        resolverValues,
        ['CODE-001', 'CODE-002', 'CODE-001'],
        'Only active-session scans should reach the resolver.',
    );

    await page.getByRole('button', { name: 'انتقال صف به فرم' }).click();
    await page.getByRole('dialog').waitFor({ state: 'hidden' });

    const appliedText = await page.locator('#applied-queue').textContent();
    assert.ok(appliedText);
    const applied = JSON.parse(appliedText);

    assert.equal(applied.length, 2);
    assert.equal(applied[0].productId, '101');
    assert.equal(applied[0].quantity, '2');
    assert.equal(applied[1].productId, '202');
    assert.equal(applied[1].quantity, '1');
    assert.deepEqual(unexpectedMutations, []);
});

void test('scanner dialog remains responsive and has no serious or critical Axe violations', async () => {
    pageErrors = [];
    browserDiagnostics = [];
    unexpectedMutations = [];
    resolverValues = [];
    await openScanner({ viewport: { width: 390, height: 844 } });

    await assertNoSeriousAccessibilityViolations();

    const mobileOverflow = await page.evaluate(
        () =>
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
    );
    assert.ok(
        mobileOverflow <= 1,
        'Scanner dialog has horizontal overflow on mobile: ' +
            mobileOverflow +
            'px',
    );

    await mkdir('artifacts/scanner-browser', { recursive: true });
    await page.screenshot({
        path: 'artifacts/scanner-browser/scanner-mobile.png',
        fullPage: true,
        animations: 'disabled',
    });

    await page.setViewportSize({ width: 1365, height: 900 });
    const desktopOverflow = await page.evaluate(
        () =>
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
    );
    assert.ok(
        desktopOverflow <= 1,
        'Scanner dialog has horizontal overflow on desktop: ' +
            desktopOverflow +
            'px',
    );
    await page.screenshot({
        path: 'artifacts/scanner-browser/scanner-desktop.png',
        fullPage: true,
        animations: 'disabled',
    });
});

void test('camera media tracks are acquired only on demand and released on pause and close', async () => {
    pageErrors = [];
    browserDiagnostics = [];
    unexpectedMutations = [];
    resolverValues = [];

    await openScanner({ cameraPermission: true });
    await page.addInitScript(() => {
        const mediaDevices = navigator.mediaDevices;
        const originalGetUserMedia =
            mediaDevices.getUserMedia.bind(mediaDevices);
        const stats = {
            calls: 0,
            stopCalls: 0,
            requests: [],
            errors: [],
            tracks: [],
        };
        Object.defineProperty(window, '__scannerMediaStats', {
            configurable: true,
            value: stats,
        });

        Object.defineProperty(mediaDevices, 'getUserMedia', {
            configurable: true,
            value: async (constraints) => {
                stats.calls += 1;
                stats.requests.push(structuredClone(constraints));
                try {
                    const stream = await originalGetUserMedia(constraints);
                    for (const track of stream.getTracks()) {
                        const stop = track.stop.bind(track);
                        Object.defineProperty(track, 'stop', {
                            configurable: true,
                            value: () => {
                                stats.stopCalls += 1;
                                stop();
                            },
                        });
                        stats.tracks.push(track);
                    }
                    return stream;
                } catch (error) {
                    stats.errors.push(
                        error instanceof Error ? error.message : String(error),
                    );
                    throw error;
                }
            },
        });
    });

    // Re-load so the pre-document instrumentation is installed before React
    // creates the scanner session.
    await page.reload();
    await page.getByRole('dialog').waitFor({ state: 'visible' });

    assert.equal(
        await page.evaluate(() => window.__scannerMediaStats?.calls ?? -1),
        0,
        'Camera access must remain off until requested.',
    );

    await page.getByRole('button', { name: 'شروع اسکن دوربین' }).click();
    try {
        await page.getByRole('button', { name: 'توقف دوربین' }).waitFor({
            state: 'visible',
            timeout: 20000,
        });
        await page.waitForFunction(
            () => window.__scannerMediaStats?.calls === 1,
        );
    } catch (error) {
        const cameraDiagnostics = await captureCameraDiagnostics();
        throw new Error(
            'Camera first start failed: ' +
                JSON.stringify({
                    cameraDiagnostics,
                    pageErrors,
                    browserDiagnostics,
                    cause:
                        error instanceof Error ? error.message : String(error),
                }),
        );
    }

    await page.getByRole('button', { name: 'توقف موقت' }).click();
    await page.getByText('اسکن موقتاً متوقف است').waitFor();
    await page.waitForFunction(() => {
        const stats = window.__scannerMediaStats;
        return (
            stats?.tracks.length === 1 && stats.tracks[0].readyState === 'ended'
        );
    });

    assert.equal(
        await page
            .getByRole('button', { name: 'شروع اسکن دوربین' })
            .isDisabled(),
        true,
        'A paused session must not restart its camera without resuming first.',
    );

    await page.getByRole('button', { name: 'ادامه اسکن' }).click();
    try {
        await page.getByRole('button', { name: 'توقف دوربین' }).waitFor({
            state: 'visible',
            timeout: 20000,
        });
        await page.waitForFunction(
            () => window.__scannerMediaStats?.calls === 2,
        );
    } catch (error) {
        const cameraDiagnostics = await captureCameraDiagnostics();
        throw new Error(
            'Camera restart failed: ' +
                JSON.stringify({
                    cameraDiagnostics,
                    pageErrors,
                    browserDiagnostics,
                    cause:
                        error instanceof Error ? error.message : String(error),
                }),
        );
    }

    await page.getByRole('button', { name: 'لغو و پاک‌کردن صف' }).click();
    await page.getByRole('dialog').waitFor({ state: 'hidden' });
    await page.waitForFunction(() => {
        const stats = window.__scannerMediaStats;
        return (
            stats?.tracks.length === 2 &&
            stats.tracks.every((track) => track.readyState === 'ended')
        );
    });

    const finalStats = await page.evaluate(() => ({
        calls: window.__scannerMediaStats.calls,
        stopCalls: window.__scannerMediaStats.stopCalls,
        readyStates: window.__scannerMediaStats.tracks.map(
            (track) => track.readyState,
        ),
    }));
    assert.equal(finalStats.calls, 2);
    assert.ok(finalStats.stopCalls >= 2);
    assert.deepEqual(finalStats.readyStates, ['ended', 'ended']);
    assert.deepEqual(resolverValues, []);
});
