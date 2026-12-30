import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('browser product telemetry is automatically collected for enabled accounts and sends only coarse allowlisted events', () => {
    const client = read('resources/js/lib/platform-intelligence.ts');
    const app = read('resources/js/app.tsx');
    const middleware = read('app/Http/Middleware/HandleInertiaRequests.php');
    const recorder = read('app/Services/PlatformIntelligence/RecordPlatformIntelligenceEvent.php');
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
    assert.ok(middleware.includes("$user->disabled_at === null"));
    assert.ok(recorder.includes("whereNull('disabled_at')"));
    assert.equal(recorder.includes('intelligence_analytics_consent_at'), false);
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

void test('Customer 360 feature adoption table exposes first and last use with accessible column headers', () => {
    const customer = read('resources/js/pages/admin/intelligence/customer.tsx');

    assert.match(customer, /<caption className="sr-only">/);
    assert.ok(customer.includes('adminIntelligence.customer.firstUse'));
    assert.ok(customer.includes('adminIntelligence.customer.lastUse'));
    assert.ok(customer.includes('feature.first_used_at'));
    assert.ok(customer.includes('feature.last_used_at'));
});

void test('Customer 360 feature adoption includes automatically tracked accounts and exposes only structured usage metadata', () => {
    const customer = read('resources/js/pages/admin/intelligence/customer.tsx');
    const metrics = read(
        'app/Services/PlatformIntelligence/PlatformIntelligenceMetrics.php',
    );
    const catalog = read(
        'app/Support/PlatformIntelligence/PlatformFeatureCatalog.php',
    );

    assert.ok(customer.includes('data.analytics_tracking_enabled'));
    assert.ok(customer.includes('data.feature_usage_summary'));
    assert.ok(customer.includes('data.feature_usage.map'));
    assert.ok(
        customer.includes(
            "localizedValue(locale, 'feature', feature.feature_key)",
        ),
    );
    assert.equal(customer.includes('{feature.label}'), false);
    assert.ok(customer.includes('data.unknown_features'));
    assert.ok(customer.includes('adminIntelligence.customer.partialCoverage'));
    assert.ok(metrics.includes("->where('event_name', 'feature.used')"));
    assert.ok(
        metrics.includes(
            "'feature_usage_status' => 'partial'",
        ),
    );
    assert.ok(metrics.includes('PlatformFeatureCatalog::keys()'));
    assert.ok(catalog.includes("'workspace.branch.create'"));
    assert.ok(catalog.includes("'financial.transaction.record'"));
});
