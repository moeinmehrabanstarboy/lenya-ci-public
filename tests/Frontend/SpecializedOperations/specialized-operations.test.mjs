import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) =>
    readFileSync(resolve(root, path), 'utf8').replace(/\s+/g, ' ');

void test('gaming sessions use manager-operated PlayStation and billiard stations with recorded outcomes', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const migration = read(
        'database/migrations/2026_12_03_130000_create_gaming_session_results.php',
    );

    assert.match(page, /value="playstation"/);
    assert.match(page, /value="billiard"/);
    assert.match(page, /winner_name/);
    assert.match(page, /loser_name/);
    assert.match(page, /ثبت نتیجه و پایان/);
    assert.match(page, /session\.result\?\.winnerName/);
    assert.match(service, /gaming_session_results/);
    assert.match(service, /requiresMatchResult/);
    assert.match(service, /winner_name/);
    assert.match(service, /loser_name/);
    assert.match(controller, /winner_name/);
    assert.match(controller, /loser_name/);
    assert.match(migration, /gaming_session_results_session_fk/);
    assert.match(migration, /gaming_session_results_session_unique/);
    assert.doesNotMatch(page, /device SDK|hardware gateway|sendDeviceCommand/i);
});

void test('kitchen queue auto-refresh stays within the authenticated workspace and branch', () => {
    const page = read(
        'resources/js/pages/verticals/restaurant/orders/index.tsx',
    );
    const service = read('app/Services/Restaurant/RestaurantService.php');

    assert.match(page, /window\.setInterval\(refreshQueue, 4000\)/);
    assert.match(
        page,
        /props\.workspace\.id \+ '\/branches\/' \+ props\.branch\.id/,
    );
    assert.match(page, /router\.reload\(\{ only: \['orders', 'serverTime'\]/);
    assert.match(page, /document\.visibilityState !== 'visible'/);
    assert.match(page, /pollingRef\.current/);
    assert.match(service, /public function kitchenQueueData/);
    assert.match(service, /where\('tenant_id', \$tenant->getKey\(\)\)/);
    assert.match(service, /where\('branch_id', \$branch->id\)/);
});
