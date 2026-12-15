import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const read = (path) => readFileSync(resolve(root, path), 'utf8');

void test('shared live elapsed timer advances from a server snapshot without polling', () => {
    const timer = read(
        'resources/js/components/workspaces/core/LiveElapsedTime.tsx',
    );

    assert.match(timer, /initialSeconds: number/);
    assert.match(timer, /window\.setInterval\([\s\S]*?,\s*1000\)/);
    assert.match(timer, /Date\.now\(\)/);
    assert.match(timer, /previous\.running/);
    assert.match(timer, /previousElapsed/);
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
    assert.match(page, /station\s*\.activeSession\s*\?\s*\.billing/);
    assert.match(page, /برآورد/);
    assert.match(service, /billing_unit_minutes_snapshot/);
    assert.match(service, /time_package_minutes_snapshot/);
    assert.match(
        service,
        /'billing'\s*=>\s*!\s*\$canViewFinance\s*\?\s*null\s*:/,
    );
    assert.match(preview, /prorateCurrencyAmount/);
    assert.match(preview, /BigInt/);
    assert.doesNotMatch(preview, /Math\\.ceil/);
    assert.match(preview, /half_even/);
    assert.match(preview, /half_up/);
});

void test('hospitality active stays show elapsed time and freeze after checkout', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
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
    assert.match(service, /status_pause/);
    assert.match(service, /status_resume/);
    assert.ok(
        service.includes('$totalSeconds - $pausedSeconds'),
        'paused time must be excluded from active operation duration',
    );
    assert.match(page, /order\.status ===/);
});

void test('restaurant kitchen queue shows time since the latest status event', () => {
    const page = read(
        'resources/js/pages/verticals/restaurant/orders/index.tsx',
    );
    const service = read('app/Services/Restaurant/RestaurantService.php');

    assert.match(page, /<LiveElapsedTime/);
    assert.match(page, /order\.statusElapsedSeconds/);
    assert.match(service, /\$latestEvent->to_status === \$order->status/);
    assert.match(service, /\$order->statusElapsedSeconds = max\(/);
});

void test('open cash register shifts show a live timer and closed shifts freeze', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');

    assert.match(page, /<LiveElapsedTime/);
    assert.match(page, /row\.elapsed_seconds/);
    assert.match(page, /row\.status === 'open'/);
    assert.match(service, /\$shift->closed_at !== null/);
    assert.match(service, /\$shift->elapsed_seconds = max\(/);
});

void test('gaming live estimate prorates exact seconds and package overtime with currency rounding', async () => {
    const typescriptModule = await import('typescript');
    const typescript = typescriptModule.default ?? typescriptModule;
    const source = read('resources/js/lib/gaming-billing-preview.ts');
    const compiled = typescript.transpileModule(source, {
        compilerOptions: {
            module: typescript.ModuleKind.ES2022,
            target: typescript.ScriptTarget.ES2022,
        },
    }).outputText;
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(compiled, 'utf8').toString('base64');
    const { estimateLiveGamingCharge } = await import(moduleUrl);

    const perMinute = {
        rateAmount: '2.5000',
        billingUnitMinutes: 1,
        minimumUnits: 1,
        packageMinutes: null,
        packagePrice: null,
    };
    assert.equal(
        estimateLiveGamingCharge(0, perMinute, 2, 'half_up'),
        '0.0000',
    );
    assert.equal(
        estimateLiveGamingCharge(60, perMinute, 2, 'half_up'),
        '2.5000',
    );
    assert.equal(
        estimateLiveGamingCharge(61, perMinute, 2, 'half_up'),
        '2.5400',
    );
    assert.equal(
        estimateLiveGamingCharge(
            5,
            { ...perMinute, minimumUnits: 2 },
            2,
            'half_up',
        ),
        '0.2100',
    );

    const hourly = {
        rateAmount: '1500000.0000',
        billingUnitMinutes: 60,
        minimumUnits: 1,
        packageMinutes: null,
        packagePrice: null,
    };
    assert.equal(
        estimateLiveGamingCharge(29, hourly, 0, 'half_up'),
        '12083.0000',
    );
    assert.equal(
        estimateLiveGamingCharge(29, hourly, 2, 'half_up'),
        '12083.3300',
    );
    assert.equal(
        estimateLiveGamingCharge(3600, hourly, 0, 'half_up'),
        '1500000.0000',
    );
    assert.equal(
        estimateLiveGamingCharge(
            29,
            { ...hourly, minimumUnits: 100 },
            0,
            'half_up',
        ),
        '12083.0000',
    );

    const packageBilling = {
        rateAmount: '1.2500',
        billingUnitMinutes: 1,
        minimumUnits: 1,
        packageMinutes: 60,
        packagePrice: '15.5000',
    };
    assert.equal(
        estimateLiveGamingCharge(3600, packageBilling, 2, 'half_up'),
        '15.5000',
    );
    assert.equal(
        estimateLiveGamingCharge(3660, packageBilling, 2, 'half_up'),
        '16.7500',
    );
    assert.equal(
        estimateLiveGamingCharge(3661, packageBilling, 2, 'half_up'),
        '16.7700',
    );

    const halfAmount = { ...perMinute, rateAmount: '1.0050' };
    assert.equal(
        estimateLiveGamingCharge(60, halfAmount, 2, 'half_up'),
        '1.0100',
    );
    assert.equal(
        estimateLiveGamingCharge(60, halfAmount, 2, 'half_even'),
        '1.0000',
    );
});

void test('gaming waitlist timer runs until session start and freezes on terminal status events', () => {
    const page = read('resources/js/pages/verticals/gaming/waitlist/index.tsx');
    const service = read('app/Services/Gaming/GamingCenterService.php');

    assert.match(page, /<LiveElapsedTime/);
    assert.match(page, /entry\.elapsed_seconds/);
    assert.match(
        page,
        /\[\s*'waiting',\s*'ready',\s*'assigned',?\s*\]\s*\.includes\(\s*entry\.status,?\s*\)/,
    );
    assert.match(
        service,
        /\$queueIsActive = in_array\(\$entry->status, \['waiting', 'ready', 'assigned'\]/,
    );
    assert.match(service, /\$event->to_status === \$entry->status/);
    assert.match(service, /'elapsed_seconds' => max\(0, \$endedAt/);
});

void test('restaurant waitlist timer runs while waiting or ready and freezes after cancellation', () => {
    const page = read(
        'resources/js/pages/verticals/restaurant/reservations/index.tsx',
    );
    const service = read('app/Services/Restaurant/RestaurantService.php');

    assert.match(page, /<LiveElapsedTime/);
    assert.match(page, /entry\.elapsed_seconds/);
    assert.match(
        page,
        /entry\.status\s*===\s*'waiting'\s*\|\|\s*entry\.status\s*===\s*'ready'/,
    );
    assert.match(
        service,
        /\$queueIsActive = in_array\(\$entry->status, \['waiting', 'ready'\]/,
    );
    assert.match(service, /\$event->to_status === \$entry->status/);
    assert.match(service, /'elapsed_seconds' => max\(0, \$endedAt/);
});

void test('housekeeping timer starts on its first in-progress event and freezes at completion', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');

    assert.match(page, /task\.elapsed_seconds\s*!==\s*null/);
    assert.match(
        page,
        /task\.status\s*===\s*'in_progress'\s*\|\|\s*task\.status\s*===\s*'inspection'/,
    );
    assert.match(
        service,
        /\$events->first\(static fn \(object \$event\): bool => \$event->to_status === 'in_progress'\)/,
    );
    assert.match(service, /\$task->completed_at !== null/);
    assert.match(service, /'elapsed_seconds' => \$elapsedSeconds/);
});
