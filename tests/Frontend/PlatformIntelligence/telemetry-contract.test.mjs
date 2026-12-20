import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('browser product telemetry is consent-gated and sends only coarse allowlisted events', () => {
    const client = read('resources/js/lib/platform-intelligence.ts');
    const app = read('resources/js/app.tsx');
    const middleware = read('app/Http/Middleware/HandleInertiaRequests.php');
    const controller = read(
        'app/Http/Controllers/PlatformAdmin/PlatformIntelligenceEventController.php',
    );

    assert.ok(app.includes('initializePlatformIntelligenceTracking'));
    assert.ok(client.includes('intelligenceAnalyticsEnabled'));
    assert.ok(client.includes("router.on('navigate'"));
    assert.ok(client.includes("'module.viewed'"));
    assert.ok(client.includes("'feature.used'"));
    assert.ok(client.includes('[data-intelligence-feature]'));
    assert.ok(client.includes('crypto?.randomUUID?.()'));
    assert.ok(client.includes("fetch('/intelligence/events'"));
    assert.ok(middleware.includes("'intelligenceAnalyticsEnabled'"));
    assert.ok(controller.includes("'flame'"));

    for (const forbidden of [
        'page_path',
        'referrer',
        'session_id',
        'textContent',
        'innerText',
    ]) {
        assert.equal(
            client.includes(forbidden),
            false,
            forbidden + ' must not be sent or collected',
        );
    }
});

void test('platform administration and unauthenticated pages are excluded from customer module navigation events', () => {
    const client = read('resources/js/lib/platform-intelligence.ts');

    assert.match(client, /name\.startsWith\('admin\/'\)/);
    assert.match(client, /name\.startsWith\('auth\/'\)/);
    assert.match(client, /name\.startsWith\('articles\/'\)/);
    assert.match(client, /page\.props\.auth\?\.user/);
});
