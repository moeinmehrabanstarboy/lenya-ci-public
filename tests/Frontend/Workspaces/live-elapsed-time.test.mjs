import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const read = (path) => readFileSync(resolve(root, path), 'utf8');

void test('shared live elapsed timer advances from a server snapshot without polling', () => {
    const timer = read('resources/js/components/workspaces/core/LiveElapsedTime.tsx');

    assert.match(timer, /initialSeconds: number/);
    assert.match(timer, /window\.setInterval\(updateClock, 1000\)/);
    assert.match(timer, /Date\.now\(\)/);
    assert.match(timer, /role="timer"/);
    assert.match(timer, /motion-reduce:animate-none/);
    assert.match(timer, /window\.clearInterval/);
});

void test('gaming live billing preview follows stored tariff and time-package snapshots', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const preview = read('resources/js/lib/gaming-billing-preview.ts');

    assert.match(page, /<LiveElapsedTime/);
    assert.match(page, /estimateLiveGamingCharge\(/);
    assert.match(page, /station\.activeSession\?\.billing/);
    assert.match(page, /برآورد لحظه‌ای/);
    assert.match(service, /billing_unit_minutes_snapshot/);
    assert.match(service, /time_package_minutes_snapshot/);
    assert.match(service, /'billing' => ! \$canViewFinance \? null/);
    assert.match(preview, /Math\.ceil\(overtimeSeconds \/ unitSeconds\)/);
    assert.match(preview, /billing\.minimumUnits/);
    assert.match(preview, /half_even/);
    assert.match(preview, /half_up/);
});

void test('hospitality active stays show elapsed time and freeze after checkout', () => {
    const page = read('resources/js/pages/verticals/hospitality/live/index.tsx');
    const service = read('app/Services/Hospitality/HospitalityService.php');

    assert.match(page, /<LiveElapsedTime/);
    assert.match(page, /stay\.elapsed_seconds/);
    assert.match(page, /stay\.status === 'active'/);
    assert.match(service, /'elapsed_seconds' => max\(/);
    assert.match(service, /\$stay->checked_out_at !== null/);
});

void test('manufacturing operation timers use recorded start and completion timestamps', () => {
    const page = read('resources/js/pages/workspaces/manufacturing/order.tsx');
    const service = read('app/Services/Manufacturing/ManufacturingService.php');

    assert.match(page, /<LiveElapsedTime/);
    assert.match(page, /operation\.elapsed_seconds/);
    assert.match(page, /operation\.status === 'in_progress'/);
    assert.match(service, /\$operation->started_at !== null/);
    assert.match(service, /\$operation->completed_at/);
});

void test('restaurant kitchen queue shows time since the latest status event', () => {
    const page = read('resources/js/pages/verticals/restaurant/orders/index.tsx');
    const service = read('app/Services/Restaurant/RestaurantService.php');

    assert.match(page, /<LiveElapsedTime/);
    assert.match(page, /order\.statusElapsedSeconds/);
    assert.match(service, /\$latestEvent->to_status === \$order->status/);
    assert.match(service, /\$order->statusElapsedSeconds = max\(/);
});
