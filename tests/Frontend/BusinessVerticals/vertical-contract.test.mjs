// formatter workflow trigger
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const pages = [
    'resources/js/pages/verticals/store/index.tsx',
    'resources/js/pages/verticals/store/products/index.tsx',
    'resources/js/pages/verticals/store/inventory/index.tsx',
    'resources/js/pages/verticals/store/purchases/index.tsx',
    'resources/js/pages/verticals/store/sales/index.tsx',
    'resources/js/pages/verticals/store/returns/index.tsx',
    'resources/js/pages/verticals/store/customers/index.tsx',
    'resources/js/pages/verticals/store/suppliers/index.tsx',
    'resources/js/pages/verticals/store/variants/index.tsx',
    'resources/js/pages/verticals/restaurant/index.tsx',
    'resources/js/pages/verticals/restaurant/floor/index.tsx',
    'resources/js/pages/verticals/restaurant/menu/index.tsx',
    'resources/js/pages/verticals/restaurant/orders/index.tsx',
    'resources/js/pages/verticals/restaurant/reservations/index.tsx',
    'resources/js/pages/verticals/restaurant/billing/index.tsx',
    'resources/js/pages/verticals/gaming/index.tsx',
    'resources/js/pages/verticals/gaming/stations/index.tsx',
    'resources/js/pages/verticals/gaming/sessions/index.tsx',
    'resources/js/pages/verticals/gaming/reservations/index.tsx',
    'resources/js/pages/verticals/gaming/tariffs/index.tsx',
    'resources/js/pages/verticals/gaming/waitlist/index.tsx',
    'resources/js/pages/verticals/gaming/services/index.tsx',
    'resources/js/pages/verticals/hospitality/index.tsx',
    'resources/js/pages/verticals/hospitality/rooms/index.tsx',
    'resources/js/pages/verticals/hospitality/room-types/index.tsx',
    'resources/js/pages/verticals/hospitality/reservations/index.tsx',
    'resources/js/pages/verticals/hospitality/check-in/index.tsx',
    'resources/js/pages/verticals/hospitality/housekeeping/index.tsx',
    'resources/js/pages/verticals/hospitality/folio/index.tsx',
    'resources/js/pages/verticals/hospitality/rates/index.tsx',
];

const read = (path) =>
    readFileSync(resolve(root, path), 'utf8').replace(/\s+/g, ' ');

const readRaw = (path) => readFileSync(resolve(root, path), 'utf8');

function readEffectiveAbsolute(absolutePath, seen = new Set()) {
    if (seen.has(absolutePath))
        throw new Error('Circular compatibility entry: ' + absolutePath);
    const nextSeen = new Set(seen);
    nextSeen.add(absolutePath);
    const source = readFileSync(absolutePath, 'utf8');
    const reexport = source.match(
        /export\s+\{\s*default\s*\}\s+from\s+['"]([^'"]+)['"]\s*;?/,
    );
    if (!reexport) return source.replace(/\s+/g, ' ');
    const targetBase = resolve(dirname(absolutePath), reexport[1]);
    const candidates = [
        targetBase + '.tsx',
        targetBase + '.ts',
        targetBase + '.jsx',
        resolve(targetBase, 'index.tsx'),
        resolve(targetBase, 'index.ts'),
        resolve(targetBase, 'index.jsx'),
    ];
    const target = candidates.find((candidate) => existsSync(candidate));
    if (!target)
        throw new Error('Cannot resolve compatibility entry: ' + absolutePath);
    return readEffectiveAbsolute(target, nextSeen);
}

const readEffectivePage = (path) => readEffectiveAbsolute(resolve(root, path));

void test('business vertical entry points resolve to their live or compatibility pages', () => {
    for (const path of pages) {
        const absolute = resolve(root, path);
        assert.ok(existsSync(absolute), 'Missing vertical page: ' + path);
        const source = readRaw(path);
        const compatibility = source.match(
            /export\s+\{\s*default\s*\}\s+from\s+['"]([^'"]+)['"]/,
        );
        const effectiveSource = readEffectivePage(path);
        const delegatesToSharedOperations = /<OperationsLivePage\b/.test(
            effectiveSource,
        );
        if (!/<Head\b/.test(effectiveSource)) {
            assert.ok(
                delegatesToSharedOperations,
                'Missing document title or canonical live page: ' + path,
            );
            assert.match(
                read(
                    'resources/js/components/workspaces/operations/operations-live-page.tsx',
                ),
                /<Head\b/,
                'Shared Operations page must render its own document title.',
            );
        }
        assert.ok(
            effectiveSource.length > (delegatesToSharedOperations ? 40 : 200),
            'Resolved page is unexpectedly empty: ' + path,
        );
        if (effectiveSource.includes('vertical-prototype-notice')) {
            assert.match(
                effectiveSource,
                /aria-describedby="vertical-prototype-notice"/,
            );
        }
        if (compatibility) {
            assert.notEqual(effectiveSource, source.replace(/\s+/g, ' '));
        }
    }
});
void test('vertical pages avoid external APIs and browser persistence', () => {
    const forbidden = [
        /\bfetch\s*\(\s*['"]https?:\/\//i,
        /\baxios\b/i,
        /\blocalStorage\b/i,
        /\bsessionStorage\b/i,
        /\bindexedDB\b/i,
        /\bnew\s+XMLHttpRequest\s*\(/i,
        /\bsendBeacon\b/i,
    ];
    for (const path of pages) {
        const source = read(path);
        for (const pattern of forbidden) {
            assert.doesNotMatch(
                source,
                pattern,
                'Unexpected external operation in ' + path + ': ' + pattern,
            );
        }
        assert.doesNotMatch(
            source,
            /fetch\s*\([^)]{0,500}method\s*:\s*['"](?:POST|PUT|PATCH|DELETE)['"]/i,
            'Vertical detail reads must not perform mutations: ' + path,
        );
    }
});

void test('restaurant order board uses revision-guarded live transitions and reasoned cancellation', () => {
    const source = read(
        'resources/js/pages/verticals/restaurant/orders/index.tsx',
    );
    assert.match(source, /const nextTransition/);
    assert.match(source, /props\.orders/);
    assert.match(source, /order\.items\.map/);
    assert.match(
        source,
        /router\.patch\(\s*base\s*\+\s*'\/orders\/' \+ order\.id \+ '\/status'/,
    );
    assert.match(source, /expected_revision: order\.revision/);
    assert.match(source, /expected_status: order\.status/);
    assert.match(source, /next_status: nextStatus/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
    assert.match(source, /nextStatus === 'cancelled' && !reason\.trim\(\)/);
    assert.match(source, /props\.canManage/);
    assert.match(source, /busyOrder !== null/);
    assert.match(source, /aria-live="polite"/);
});

void test('vertical workflows avoid third-party integrations and browser persistence', () => {
    const sources = pages.map(read).join('\n');
    assert.doesNotMatch(sources, /\baxios\b/i);
    assert.doesNotMatch(
        sources,
        /\b(?:localStorage|sessionStorage|indexedDB|sendBeacon)\b/i,
    );
    assert.doesNotMatch(sources, /\bfetch\s*\(\s*['"]https?:\/\//i);
    assert.doesNotMatch(sources, /\b(?:Stripe|PayPal|Braintree|Adyen)\b/i);
    assert.match(sources, /router\.(?:post|put|patch)/);
    assert.match(sources, /نمونه|نمایشی|داده زنده|داده واقعی/);
});

void test('gaming session page uses server-timed, revision-aware start and end operations', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const routes = read('routes/gaming.php');
    assert.ok(page.includes('function startSession('));
    assert.ok(page.includes('function endSession('));
    assert.ok(page.includes("base + '/stations/' + station.id + '/sessions'"));
    assert.ok(page.includes("base + '/sessions/' + session.id + '/end'"));
    assert.ok(page.includes('expected_revision: session.revision'));
    assert.ok(page.includes('idempotency_key: requestKey()'));
    const endSession = page.slice(
        page.indexOf('function endSession('),
        page.indexOf('function correctSessionResult('),
    );
    assert.match(
        endSession,
        /if \(!props\.canManage \|\| submitting\) return;/,
    );
    assert.ok(page.includes('زمان مرجع سرور'));
    assert.ok(page.includes('stationSessionDialogId'));
    assert.ok(page.includes('توقف و پایان نشست'));
    assert.ok(page.includes('<DialogContent'));
    assert.match(page, /payBill\(\s*stationSessionDialog\s*,?\s*\)/);
    assert.ok(page.includes('setStationSessionDialogId('));
    assert.ok(page.includes('.activeSession'));
    assert.match(
        page,
        /stationSessionDialog\.bill[\s\S]{0,120}remainingAmount/,
    );
    assert.ok(page.includes('preserveState: true'));
    assert.match(
        endSession,
        /onSuccess: \(\) => \{\s*closeStationSessionDialog\(\);[\s\S]*?نشست با موفقیت پایان یافت و فاکتور آن ثبت شد/,
    );
    assert.match(endSession, /onError: \(validationErrors\) =>/);
    assert.match(endSession, /onHttpException: \(response\) =>/);
    assert.match(endSession, /onNetworkError: \(\) =>/);
    assert.equal((endSession.match(/return false;/g) ?? []).length, 2);
    assert.doesNotMatch(endSession, /router\.reload\(/);
    assert.match(page, /submitting \? \([\s\S]*?در حال پایان نشست/);
    assert.match(
        page,
        /const fullySettled = refreshedSession\?\.bill[\s\S]*?closeStationSessionDialog\(\)/,
    );
    assert.match(
        page,
        /پرداخت با موفقیت ثبت شد و صورتحساب به‌طور کامل تسویه شد/,
    );
    assert.ok(controller.includes('public function startSession('));
    assert.ok(controller.includes('public function endSession('));
    assert.ok(routes.includes("Route::post('/stations/{station}/sessions'"));
    assert.ok(routes.includes("Route::patch('/sessions/{session}/end'"));
    assert.ok(
        routes.includes(
            "Route::post('/sessions/{session}/bills/{bill}/payments'",
        ),
    );
    assert.ok(controller.includes('public function paySessionBill('));
    assert.doesNotMatch(page, /stationEvents\.map|sessionEvents\.map/);
    const reports = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    assert.match(reports, /gamingSessionHistory/);
    assert.match(reports, /stationEvents\.map/);
    assert.match(reports, /sessionEvents\.map/);
});

void test('gaming station tariff selection follows the compatible tariff count', () => {
    const page = readRaw('resources/js/pages/verticals/gaming/live/index.tsx');
    const controller = readRaw(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const service = readRaw('app/Services/Gaming/GamingCenterService.php');

    assert.match(page, /stationTariffOptions\.length\s*===\s*1/);
    assert.match(page, /stationTariffOptions\.length\s*>\s*1/);
    assert.match(page, /stationTariffOptions\.length\s*===\s*0/);
    assert.match(page, /setTariffGuideStationId\(\s*station\.id,?\s*\)/);
    assert.match(page, /router\.visit\(base \+ '\/tariffs'\)/);
    assert.match(page, /Number\(\s*selectedStationTariffId,?\s*\)/);
    assert.match(
        controller,
        /'tariff_id' => \['nullable', 'integer', 'min:1'\]/,
    );
    assert.match(controller, /isset\(\$data\['tariff_id'\]\)/);
    assert.match(service, /\?int \$tariffId/);
    assert.match(service, /if \(\$tariffId === null\)/);
    assert.match(service, /->limit\(2\)/);
    assert.match(service, /->where\('device_type', \$station->device_type\)/);
    assert.match(service, /whereNull\('branch_id'\).*branch_id/s);
});

void test('hospitality reservations use the server for availability, creation, cancellation and check-in', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const routes = read('routes/hospitality.php');
    assert.ok(page.includes('function createReservation('));
    assert.ok(page.includes('function updateDates('));
    assert.ok(page.includes('function cancelReservation('));
    assert.ok(page.includes('function checkIn('));
    assert.ok(page.includes('availabilityRooms === null'));
    assert.ok(page.includes('guest_count: Number(guestCount)'));
    assert.ok(page.includes('expected_revision: reservation.revision'));
    assert.ok(page.includes('idempotency_key: requestKey()'));
    assert.ok(page.includes('برای لغو رزرو، دلیل را وارد کنید'));
    assert.ok(controller.includes('public function storeReservation('));
    assert.ok(controller.includes('public function cancelReservation('));
    assert.ok(controller.includes('public function checkIn('));
    assert.ok(
        controller.includes(
            "'guest_count' => ['required', 'integer', 'min:1', 'max:300']",
        ),
    );
    assert.ok(routes.includes("Route::post('/reservations'"));
    assert.ok(
        routes.includes("Route::post('/reservations/{reservation}/cancel'"),
    );
    assert.ok(
        routes.includes("Route::post('/reservations/{reservation}/check-in'"),
    );
});

void test('store purchasing uses shared server-backed orders, receipts and reasoned returns', () => {
    const page = read(
        'resources/js/pages/verticals/store/live/purchases/index.tsx',
    );
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const routes = read('routes/operations.php');
    assert.match(page, /OperationsLivePage section="purchasing"/);
    assert.match(
        operationsPage,
        /const createPath = purchase \? '\/purchasing' : '\/sales'/,
    );
    assert.match(operationsPage, /items: lineItems\.map/);
    assert.match(operationsPage, /purchase_return_quantity/);
    assert.match(controller, /function createPurchase\(/);
    assert.match(controller, /function receivePurchase\(/);
    assert.match(controller, /function returnPurchase\(/);
    assert.match(service, /function createPurchase\(/);
    assert.match(service, /function receivePurchase\(/);
    assert.match(service, /function returnPurchase\(/);
    assert.match(routes, /Route::post\('\/purchasing'/);
    assert.match(routes, /Route::post\('\/purchasing\/\{order\}\/receipts'/);
    assert.match(routes, /Route::post\('\/purchasing\/\{order\}\/returns'/);
    assert.match(controller, /'reason' => \['required', 'string'/);
    assert.match(service, /lockForUpdate\(\)/);
});
void test('store purchase receipts accept partial quantities and enforce server bounds', () => {
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(
        controller,
        /'items' => \['required', 'array', 'min:1', 'max:100'\]/,
    );
    assert.match(controller, /'items\.\*\.quantity' => \['required_without/);
    assert.match(controller, /function receivePurchase\(/);
    assert.match(service, /function receivePurchase\(/);
    assert.match(service, /receivedQty/);
    assert.match(service, /partially_received/);
    assert.match(service, /purchase_receipt/);
    assert.match(operationsPage, /received_quantity/);
    assert.match(operationsPage, /purchase_return_quantity/);
});
void test('store purchase orders preserve independently validated item lines', () => {
    const page = read(
        'resources/js/pages/verticals/store/live/purchases/index.tsx',
    );
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    assert.match(page, /OperationsLivePage section="purchasing"/);
    assert.match(operationsPage, /lineItems\.map/);
    assert.match(operationsPage, /product_id: Number\(line\.product_id\)/);
    assert.match(controller, /function orderRules\(/);
    assert.match(controller, /'items' => \['required', 'array'/);
    assert.match(service, /function createPurchase\(/);
    assert.match(service, /operations_purchase_order_items/);
});
void test('hospitality check-in and checkout use confirmed revision-guarded server transitions', () => {
    const page = readEffectivePage(
        'resources/js/pages/verticals/hospitality/check-in/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const routes = read('routes/hospitality.php');
    assert.match(page, /function checkIn\(reservation: Reservation\)/);
    assert.match(page, /function checkOut\(stay: Stay\)/);
    assert.match(page, /window\.confirm/);
    assert.match(page, /expected_revision: reservation\.revision/);
    assert.match(page, /expected_revision: stay\.revision/);
    assert.match(page, /idempotency_key: requestKey\(\)/);
    assert.match(controller, /function checkIn\(/);
    assert.match(controller, /function checkOut\(/);
    assert.match(
        controller,
        /'expected_revision' => \['required', 'integer', 'min:1'\]/,
    );
    assert.match(service, /function checkIn\(/);
    assert.match(service, /function checkOut\(/);
    assert.match(service, /lockForUpdate\(\)/);
    assert.match(routes, /reservations\/\{reservation\}\/check-in/);
    assert.match(routes, /stays\/\{stay\}\/check-out/);
});
void test('restaurant floor uses persisted revision-guarded table lifecycle transitions', () => {
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/RestaurantController.php',
    );
    const routes = read('routes/restaurant.php');
    assert.match(page, /function toggleTableStatus\(table: DiningTable\)/);
    assert.match(page, /expected_revision: table\.revision/);
    assert.match(
        page,
        /next_status: table\.status === 'available' \? 'out_of_service' : 'available'/,
    );
    assert.match(page, /idempotency_key: requestKey\(\)/);
    assert.match(page, /برای خارج‌کردن میز از سرویس، دلیل را وارد کنید/);
    assert.match(page, /pageMode === 'all' \|\| pageMode === 'floor'/);
    assert.match(controller, /function transitionDiningTableStatus\(/);
    assert.match(routes, /Route::patch\('\/dining\/tables\/\{table\}\/status'/);
    assert.match(page, /tableStatus\s*\[\s*table\.status\s*\]/);
});
void test('gaming station maintenance transitions require a reason and preserve server history', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const routes = read('routes/gaming.php');
    assert.ok(page.includes('const allowedTargets'));
    assert.ok(page.includes('function updateStation('));
    assert.ok(page.includes('!reason.trim()'));
    assert.ok(page.includes('expected_revision: station.revision'));
    assert.ok(page.includes('next_status: nextStatus'));
    assert.ok(page.includes('if (!props.canManage) return'));
    const reports = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    assert.match(reports, /stationEvents\.map/);
    assert.ok(controller.includes('public function updateStationStatus('));
    assert.ok(
        controller.includes("'reason' => ['required', 'string', 'min:2'"),
    );
    assert.ok(routes.includes("Route::patch('/stations/{station}/status'"));
});

void test('restaurant menu subpage uses persisted server-backed menu and modifier configuration', () => {
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/RestaurantController.php',
    );
    const routes = read('routes/restaurant.php');
    const wrapper = read(
        'resources/js/pages/verticals/restaurant/menu/index.tsx',
    );
    assert.match(routes, /Route::get\('\/menu'/);
    assert.match(controller, /pageMode' => 'menu'/);
    assert.match(controller, /verticals\/restaurant\/menu\/index/);
    assert.match(page, /pageMode === 'all' \|\| pageMode === 'menu'/);
    assert.match(page, /menuCategories\.map/);
    assert.match(page, /menuItems/);
    assert.match(page, /modifierGroups/);
    assert.match(page, /post\(\s*'\/menu\/categories'/);
    assert.match(page, /post\(\s*'\/menu\/items'/);
    assert.match(page, /expected_revision/);
    assert.match(page, /idempotency_key: requestKey\(\)/);
    assert.match(wrapper, /export \{ default \} from '\.\.\/live\/index'/);
});
void test('restaurant floor subpage uses branch-scoped persisted dining tables', () => {
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/RestaurantController.php',
    );
    const routes = read('routes/restaurant.php');
    assert.ok(
        routes.includes(
            "Route::get('/floor', [RestaurantController::class, 'floorPage'])",
        ),
    );
    assert.ok(controller.includes("'pageMode' => 'floor'"));
    assert.ok(controller.includes('verticals/restaurant/floor/index'));
    assert.ok(page.includes("pageMode === 'all' || pageMode === 'floor'"));
    assert.ok(page.includes('areas.map'));
    assert.ok(page.includes('tables.map'));
    assert.ok(page.includes('dining/tables'));
    assert.ok(
        read(
            'resources/js/pages/verticals/restaurant/floor/index.tsx',
        ).includes("export { default } from '../live/index'"),
    );
});

void test('restaurant reservations use server-backed intake, table assignment and reasoned transitions', () => {
    const source = read(
        'resources/js/pages/verticals/restaurant/reservations/index.tsx',
    );
    assert.match(source, /function createReservation/);
    assert.match(source, /function confirmReservation/);
    assert.match(source, /function transitionReservation/);
    assert.match(source, /post\(\s*'\/reservations'/);
    assert.match(
        source,
        /post\(\s*'\/reservations\/' \+ reservation\.id \+ '\/confirm'/,
    );
    assert.match(source, /expected_revision: reservation\.revision/);
    assert.match(source, /table_id: Number\(selectedTableId\)/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
    assert.match(source, /\['cancelled', 'no_show'\]\.includes\(nextStatus\)/);
    assert.match(source, /برای لغو یا ثبت عدم حضور، دلیل الزامی است/);
    assert.match(
        source,
        /nextStatus === 'no_show' && !isPast\(reservation\.ends_at\)/,
    );
    assert.match(source, /router\.post/);
    assert.match(source, /router\.patch/);
    assert.match(source, /aria-live="polite"/);
});

void test('hospitality housekeeping uses audited server tasks and revision-guarded transitions', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const routes = read('routes/hospitality.php');
    const service = read('app/Services/Hospitality/HospitalityService.php');
    assert.match(page, /function createTask\(/);
    assert.match(page, /function assignTask\(/);
    assert.match(page, /function transitionTask\(/);
    assert.match(page, /expected_revision: task\.revision/);
    assert.match(page, /assignee_user_id: assigneeUserId/);
    assert.match(page, /next_status: nextStatus/);
    assert.match(page, /نتیجه بازرسی برای تکمیل وظیفه الزامی است/);
    assert.match(page, /task\.events/);
    assert.match(controller, /public function storeHousekeepingTask\(/);
    assert.match(controller, /public function assignHousekeepingTask\(/);
    assert.match(controller, /public function transitionHousekeepingTask\(/);
    assert.match(routes, /Route::post\('\/housekeeping\/tasks'/);
    assert.match(
        routes,
        /Route::patch\('\/housekeeping\/tasks\/\{task\}\/assignee'/,
    );
    assert.match(
        routes,
        /Route::patch\('\/housekeeping\/tasks\/\{task\}\/status'/,
    );
    assert.match(service, /public function createHousekeepingTask\(/);
    assert.match(service, /public function transitionHousekeepingTask\(/);
});

void test('store POS uses shared sales, price lists, settlement and reasoned returns', () => {
    const page = read(
        'resources/js/pages/verticals/store/live/sales/index.tsx',
    );
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const routes = read('routes/operations.php');
    assert.match(page, /OperationsLivePage section="pos"/);
    assert.match(operationsPage, /section === 'pos'/);
    assert.match(operationsPage, /items: lineItems\.map/);
    assert.match(operationsPage, /price_list_id/);
    assert.match(operationsPage, /sale_return_quantity/);
    assert.match(controller, /function createSale\(/);
    assert.match(controller, /function postPosSale\(/);
    assert.match(controller, /function returnSale\(/);
    assert.match(service, /function postSale\(/);
    assert.match(service, /function returnSale\(/);
    assert.match(routes, /Route::post\('\/sales'/);
    assert.match(routes, /Route::post\('\/pos\/sales\/\{order\}\/post'/);
    assert.match(routes, /Route::post\('\/sales\/\{order\}\/returns'/);
});
void test('gaming waitlist uses server-backed intake, compatible station assignment and reasoned cancellation', () => {
    const source = read(
        'resources/js/pages/verticals/gaming/waitlist/index.tsx',
    );
    assert.match(source, /function createEntry/);
    assert.match(source, /function transition\(\s*entry: Entry/);
    assert.match(source, /function startSession\(entry: Entry\)/);
    assert.match(source, /post\(\s*'\/waitlist'/);
    assert.match(source, /const stationOptions = props\.stations\.filter/);
    assert.match(source, /station\.status === 'available'/);
    assert.match(source, /station\.device_type === entry\.device_type/);
    assert.match(source, /station\.capacity >= entry\.party_size/);
    assert.match(source, /nextStatus === 'assigned' && !stationId/);
    assert.match(source, /nextStatus === 'cancelled' && !reason\.trim\(\)/);
    assert.match(source, /expected_revision: entry\.revision/);
    assert.match(source, /station_id: stationId/);
    assert.match(source, /idempotency_key: key\(\)/);
    assert.match(source, /router\.post/);
    assert.match(source, /router\.patch/);
    assert.match(source, /props\.canManage/);
    assert.match(source, /aria-live="polite"/);
});
void test('gaming reservation and waitlist forms retain guest drafts until the server confirms success', () => {
    const waitlist = read(
        'resources/js/pages/verticals/gaming/waitlist/index.tsx',
    );
    const reservations = read(
        'resources/js/pages/verticals/gaming/reservations/index.tsx',
    );

    for (const [source, helper, endpoint] of [
        [waitlist, 'post', "'/waitlist'"],
        [reservations, 'submit', "'/reservations'"],
    ]) {
        const normalized = source.replace(/\s+/g, ' ');

        assert.ok(normalized.includes('function ' + helper + '('));
        assert.ok(normalized.includes('afterSuccess?: () => void'));
        assert.ok(
            normalized.includes(
                'onSuccess: () => { setNotice(success); afterSuccess?.(); }',
            ),
        );
        assert.ok(normalized.includes(endpoint));
        assert.ok(normalized.includes("setGuest(''); setContact('');"));
        assert.ok(normalized.includes('onError: () => setNotice('));
        assert.ok(
            normalized.includes('afterSuccess?.();'),
            'The submit helper must invoke its reset callback only from onSuccess.',
        );
        assert.ok(
            normalized.indexOf(
                'onSuccess: () => { setNotice(success); afterSuccess?.(); }',
            ) > normalized.indexOf('function ' + helper + '('),
        );
        assert.ok(
            normalized.includes("() => { setGuest(''); setContact(''); }"),
            'Guest/contact drafts are cleared together in the success callback.',
        );
    }
});

void test('hospitality reservation dates use revision-guarded server updates', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const routes = read('routes/hospitality.php');
    assert.match(page, /dateChanges/);
    assert.match(page, /function updateDates\(/);
    assert.match(page, /arrival_date: dates\.arrival/);
    assert.match(page, /departure_date: dates\.departure/);
    assert.match(page, /expected_revision: reservation\.revision/);
    assert.match(page, /idempotency_key: requestKey\(\)/);
    assert.match(controller, /public function updateReservationDates\(/);
    assert.match(
        controller,
        /'expected_revision' => \['required', 'integer', 'min:1'\]/,
    );
    assert.match(service, /public function updateReservationDates\(/);
    assert.match(
        service,
        /if \(\(int\) \$reservation->revision !== \$expectedRevision/,
    );
    assert.match(
        routes,
        /Route::patch\('\/reservations\/\{reservation\}\/dates'/,
    );
});

void test('hospitality room details use live availability and audited housekeeping requests', () => {
    const page = readEffectivePage(
        'resources/js/pages/verticals/hospitality/rooms/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const routes = read('routes/hospitality.php');
    assert.match(page, /function checkAvailability\(/);
    assert.match(page, /function createTask\(/);
    assert.match(page, /function createRoom\(/);
    assert.match(page, /availability/);
    assert.match(page, /housekeeping\/tasks/);
    assert.match(controller, /function storeHousekeepingTask\(/);
    assert.match(service, /function createHousekeepingTask\(/);
    assert.match(service, /lockForUpdate\(\)/);
    assert.match(routes, /housekeeping\/tasks/);
    assert.match(page, /aria-live="polite"/);
});
void test('restaurant preparation queue reads server orders and advances revision-guarded status', () => {
    const source = read(
        'resources/js/pages/verticals/restaurant/orders/index.tsx',
    );
    assert.match(source, /type Props = \{[\s\S]*?orders: Order\[\]/);
    assert.match(source, /props\.orders\.filter/);
    assert.match(source, /order\.items\.map/);
    assert.match(source, /nextTransition\[order\.status\]/);
    assert.match(source, /router\.patch/);
    assert.match(source, /expected_revision: order\.revision/);
    assert.match(source, /expected_status: order\.status/);
    assert.match(source, /reason: reason\.trim\(\) \|\| null/);
    assert.match(source, /صف آماده‌سازی سفارش‌ها/);
    assert.match(source, /ثبت سفارش، تغییر قیمت، تسویه/);
    assert.doesNotMatch(source, /function createOrder/);
    assert.match(source, /aria-live="polite"/);
});

void test('restaurant kitchen queue refreshes automatically without overlapping or hidden-tab polling', () => {
    const source = read(
        'resources/js/pages/verticals/restaurant/orders/index.tsx',
    );
    assert.match(source, /useEffect/);
    assert.match(source, /useRef\(false\)/);
    assert.match(source, /setInterval\(refreshQueue, 4000\)/);
    assert.match(source, /pollingRef\.current/);
    assert.match(source, /document\.visibilityState !== 'visible'/);
    assert.match(source, /visibilitychange/);
    assert.match(source, /clearInterval\(interval\)/);
    assert.match(source, /only: \['orders', 'serverTime'\]/);
    assert.match(
        source,
        /router\.reload\(\s*\{\s*only: \['orders', 'serverTime'\]/,
    );
    assert.match(source, /onFinish: \(\) =>/);
});

void test('store catalog uses shared tenant-scoped product and variant management', () => {
    const page = read(
        'resources/js/pages/verticals/store/live/products/index.tsx',
    );
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const routes = read('routes/operations.php');
    assert.match(page, /OperationsLivePage section="catalog"/);
    assert.match(operationsPage, /section === 'catalog'/);
    assert.match(controller, /function storeProduct\(/);
    assert.match(controller, /function productRules\(/);
    assert.match(controller, /idempotency_key/);
    assert.match(service, /function storeProduct\(/);
    assert.match(service, /operations_products/);
    assert.match(routes, /Route::post\('\/catalog\/products'/);
    assert.match(routes, /Route::patch\('\/catalog\/products\/\{product\}/);
});
void test('store inventory uses shared stock movements, transfers and stocktakes', () => {
    const page = read(
        'resources/js/pages/verticals/store/live/inventory/index.tsx',
    );
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const routes = read('routes/operations.php');
    assert.match(page, /OperationsLivePage section="inventory"/);
    assert.match(operationsPage, /section === 'inventory'/);
    assert.match(operationsPage, /inventory\/adjustments/);
    assert.match(operationsPage, /inventory\/transfers/);
    assert.match(controller, /function adjustInventory\(/);
    assert.match(controller, /function transferInventory\(/);
    assert.match(controller, /function recordStocktake\(/);
    assert.match(controller, /'reason' => \['required', 'string'/);
    assert.match(service, /function adjustInventory\(/);
    assert.match(service, /function transferInventory\(/);
    assert.match(routes, /inventory\/adjustments/);
    assert.match(routes, /inventory\/transfers/);
});
void test('store returns use the shared purchase and sale return ledgers', () => {
    const page = read('resources/js/pages/verticals/store/returns/index.tsx');
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const routes = read('routes/operations.php');
    assert.match(page, /export \{ default \} from '\.\.\/live\/sales'/);
    assert.match(operationsPage, /sale_return_quantity/);
    assert.match(operationsPage, /purchase_return_quantity/);
    assert.match(controller, /function returnPurchase\(/);
    assert.match(controller, /function returnSale\(/);
    assert.match(controller, /'reason' => \['required', 'string'/);
    assert.match(service, /function returnPurchase\(/);
    assert.match(service, /function returnSale\(/);
    assert.match(service, /lockForUpdate\(\)/);
    assert.match(routes, /purchasing\/\{order\}\/returns/);
    assert.match(routes, /sales\/\{order\}\/returns/);
});
void test('restaurant billing subpage uses split bills, partial payments and ledger-backed settlement', () => {
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/RestaurantController.php',
    );
    const routes = read('routes/restaurant.php');
    assert.ok(
        routes.includes(
            "Route::get('/billing', [RestaurantController::class, 'billingPage'])",
        ),
    );
    assert.ok(controller.includes("'pageMode' => 'billing'"));
    assert.ok(controller.includes('verticals/restaurant/billing/index'));
    assert.ok(page.includes("pageMode === 'all' || pageMode === 'billing'"));
    assert.ok(page.includes('function createBills'));
    assert.ok(page.includes('function payBill'));
    assert.ok(page.includes('billAllocationComplete'));
    assert.ok(page.includes('billPaymentAccounts'));
    assert.ok(page.includes('ledgerEntryId'));
    assert.ok(page.includes('expected_revision'));
    assert.ok(page.includes('idempotency_key: requestKey()'));
    assert.ok(routes.includes("Route::post('/orders/{order}/bills'"));
    assert.ok(
        routes.includes("Route::post('/orders/{order}/bills/{bill}/payments'"),
    );
    assert.ok(
        read(
            'resources/js/pages/verticals/restaurant/billing/index.tsx',
        ).includes("export { default } from '../live/index'"),
    );
});

void test('gaming reservations use server-backed intake, station approval and reasoned transitions', () => {
    const source = read(
        'resources/js/pages/verticals/gaming/reservations/index.tsx',
    );
    assert.match(source, /function createReservation/);
    assert.match(source, /function confirm\(\s*reservation: Reservation\)/);
    assert.match(source, /function transition\(\s*reservation: Reservation/);
    assert.match(source, /submit\(\s*'\/reservations'/);
    assert.match(source, /expected_revision: reservation\.revision/);
    assert.match(source, /station_id: stationId/);
    assert.match(source, /idempotency_key: key\(\)/);
    assert.match(source, /برای لغو یا عدم حضور، دلیل الزامی است/);
    assert.match(source, /nextStatus === 'no_show'/);
    assert.match(source, /function startSession/);
    assert.match(source, /tariff_id: tariffId/);
    assert.match(source, /router\.post/);
    assert.match(source, /router\.patch/);
    assert.match(source, /aria-live="polite"/);
});
void test('gaming tariffs use the workspace currency and server-validated prices', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const routes = read('routes/gaming.php');
    assert.match(page, /function createTariff\(/);
    assert.match(page, /base \+ '\/tariffs'/);
    assert.match(page, /rate_amount: tariffRate/);
    assert.match(page, /currency: workspace\.currency/);
    assert.match(page, /billing_unit_minutes/);
    assert.match(page, /minimum_units/);
    assert.match(page, /idempotency_key: requestKey\(\)/);
    assert.match(page, /props\.canManage/);
    assert.match(controller, /public function storeTariff\(/);
    assert.match(routes, /Route::post\('\/tariffs'/);
    assert.match(routes, /Route::patch\('\/tariffs\/\{tariff\}\/status'/);
});

void test('hospitality room types use persisted creation and status lifecycle', () => {
    const page = readEffectivePage(
        'resources/js/pages/verticals/hospitality/room-types/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const routes = read('routes/hospitality.php');
    assert.match(page, /function createRoomType\(/);
    assert.match(page, /roomTypes/);
    assert.match(page, /capacity/);
    assert.match(page, /amenities/);
    assert.match(controller, /function storeRoomType\(/);
    assert.match(service, /function createRoomType\(/);
    assert.match(service, /hospitality_room_types/);
    assert.match(routes, /Route::post\('\/room-types'/);
});
void test('hospitality folio entries and payments post through the financial backend', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const routes = read('routes/hospitality.php');
    assert.match(page, /function addFolioItem\(/);
    assert.match(page, /function settleFolio\(/);
    assert.match(page, /\/folio-items/);
    assert.match(page, /\/folios\/' \+ stay\.folio_id \+ '\/settlement/);
    assert.match(page, /financial_account_id: Number\(accountId\)/);
    assert.match(page, /expected_revision: stay\.revision/);
    assert.match(page, /idempotency_key: requestKey\(\)/);
    assert.match(page, /props\.canSettle/);
    assert.match(controller, /public function addFolioItem\(/);
    assert.match(controller, /public function settleFolio\(/);
    assert.match(routes, /Route::post\('\/stays\/\{stay\}\/folio-items'/);
    assert.match(routes, /Route::post\('\/folios\/\{folio\}\/settlement'/);
});

void test('gaming session ancillary services and bill payments use server snapshots and ledger entries', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const routes = read('routes/gaming.php');

    assert.match(page, /function addSessionService\(/);
    assert.match(page, /\/sessions\/' \+ session\.id \+ '\/services/);
    assert.match(page, /service_id: Number\(serviceId\)/);
    assert.match(page, /quantity,/);
    assert.match(page, /function payBill\(/);
    assert.match(page, /financial_account_id: Number\(accountId\)/);
    assert.match(page, /ledgerEntryId/);
    assert.match(page, /idempotency_key: requestKey\(\)/);
    assert.match(
        service,
        /'ledgerEntryId' => \(int\) \$payment->ledger_entry_id/,
    );
    assert.match(controller, /public function addSessionService\(/);
    assert.match(controller, /public function paySessionBill\(/);
    assert.match(routes, /Route::post\('\/sessions\/\{session\}\/services'/);
    assert.match(
        routes,
        /Route::post\('\/sessions\/\{session\}\/bills\/\{bill\}\/payments'/,
    );
});

void test('industry reports use shared database-backed report data and accessible date filters', () => {
    const reports = [
        'resources/js/pages/verticals/store/reports/index.tsx',
        'resources/js/pages/verticals/restaurant/reports/index.tsx',
        'resources/js/pages/verticals/gaming/reports/index.tsx',
        'resources/js/pages/verticals/hospitality/reports/index.tsx',
    ];

    for (const path of reports) {
        const source = read(path);
        assert.match(source, /OperationalReportsPage/);
        assert.doesNotMatch(source, /snapshots|const periods|نمونه نمایشی/);
    }

    const shared = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    assert.match(shared, /router\.get\(\s*props\.reportUrl/);
    assert.match(shared, /type="date"/);
    assert.match(shared, /aria-label="شاخص‌های گزارش"/);
});

void test('shared operational report filters announce concise updates without live-announcing the full report', () => {
    const shared = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    assert.match(
        shared,
        /className="sr-only" aria-live="polite" aria-atomic="true"/,
    );
    assert.match(shared, /بازه گزارش به‌روزرسانی شد/);
    assert.doesNotMatch(shared, /<section[^>]*aria-live="polite"/);
});

void test('hospitality reservation edits and guest counts are validated by the live page and backend', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    assert.match(page, /guest_count: Number\(guestCount\)/);
    assert.match(page, /departureDate/);
    assert.match(page, /function updateDates\(/);
    assert.match(page, /expected_revision: reservation\.revision/);
    assert.match(
        controller,
        /'guest_count' => \['required', 'integer', 'min:1', 'max:300'\]/,
    );
    assert.match(
        controller,
        /'departure_date' => \['required', 'date_format:Y-m-d', 'after:arrival_date'\]/,
    );
    assert.match(service, /\$guestCount > \$roomCapacity/);
    assert.match(service, /\$guestCount > \(int\) \$rate->max_occupancy/);
    assert.match(
        service,
        /if \(\$arrivalDate < \$today \|\| \$guestCount < 1 \|\| \$guestCount > 300\)/,
    );
});

void test('selected vertical forms expose controls or delegate to the accessible shared operations form', () => {
    const paths = [
        'resources/js/pages/verticals/store/products/index.tsx',
        'resources/js/pages/verticals/store/inventory/index.tsx',
        'resources/js/pages/verticals/restaurant/live/index.tsx',
        'resources/js/pages/verticals/gaming/live/index.tsx',
        'resources/js/pages/verticals/hospitality/live/index.tsx',
        'resources/js/pages/verticals/hospitality/rooms/index.tsx',
        'resources/js/pages/verticals/hospitality/room-types/index.tsx',
    ];
    for (const path of paths) {
        const source = readEffectivePage(path);
        const controls = [...source.matchAll(/<(?:input|select|textarea)\b/g)]
            .length;
        assert.ok(
            controls > 0 || /OperationsLivePage/.test(source),
            'Expected controls or shared Operations page in ' + path,
        );
    }
    const shared = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(shared, /<Field|<Input|<SelectField|<input/);
    const styles = read('resources/css/app.css');
    assert.match(styles, /:where\(input, select, textarea\):focus-visible/);
    assert.match(styles, /outline:\s*2px solid var\(--ring\)/);
    assert.match(styles, /outline-offset:\s*2px/);
});
void test('business dashboards route vertical entrypoints to persisted live pages', () => {
    const store = readEffectivePage(
        'resources/js/pages/verticals/store/index.tsx',
    );
    assert.ok(store.includes('<Head'));
    assert.match(store, /href|Link/);
    assert.match(store, /store|products|inventory|purchasing|sales/i);

    for (const [legacyPath, livePath] of [
        [
            'resources/js/pages/verticals/restaurant/index.tsx',
            'resources/js/pages/verticals/restaurant/live/index.tsx',
        ],
        [
            'resources/js/pages/verticals/gaming/index.tsx',
            'resources/js/pages/verticals/gaming/live/index.tsx',
        ],
        [
            'resources/js/pages/verticals/hospitality/index.tsx',
            'resources/js/pages/verticals/hospitality/live/index.tsx',
        ],
    ]) {
        assert.ok(
            read(legacyPath).includes(
                "export { default } from './live/index';",
            ),
            'Legacy entrypoint must delegate to its active live page: ' +
                legacyPath,
        );
        const live = read(livePath);
        assert.ok(live.includes('<Head'));
        assert.ok(live.includes('usePage()'));
        assert.ok(
            live.includes('router.post(') || live.includes('router.patch('),
        );
    }
});
void test('restaurant order operations are server-backed, responsive and accessible', () => {
    const source = read(
        'resources/js/pages/verticals/restaurant/orders/index.tsx',
    );
    assert.ok(source.includes('usePage()'));
    assert.ok(source.includes('visibleOrders.map('));
    assert.match(source, /className="grid gap-3 sm:grid-cols-2/);
    assert.ok(source.includes('aria-pressed={filter === value}'));
    assert.match(source, /role="status"/);
    assert.match(source, /aria-live="polite"/);
    assert.ok(source.includes('router.patch('));
});
void test('hospitality reservation creation validates integer guest counts against room capacity', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    assert.match(page, /guest_count: Number\(guestCount\)/);
    assert.match(page, /type="number"/);
    assert.match(page, /max=\{300\}/);
    assert.match(
        controller,
        /'guest_count' => \['required', 'integer', 'min:1', 'max:300'\]/,
    );
    assert.match(service, /\$guestCount > \$roomCapacity/);
    assert.match(service, /\$guestCount > \(int\) \$rate->max_occupancy/);
});

void test('hospitality reservation edits and cancellation use revision and state guards', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const routes = read('routes/hospitality.php');
    assert.match(page, /function updateDates\(/);
    assert.match(page, /function cancelReservation\(/);
    assert.match(page, /function checkIn\(/);
    assert.match(page, /expected_revision: reservation\.revision/);
    assert.match(page, /reason,/);
    assert.match(page, /idempotency_key: requestKey\(\)/);
    assert.match(
        controller,
        /'expected_revision' => \['required', 'integer', 'min:1'\]/,
    );
    assert.match(
        service,
        /\(int\) \$reservation->revision !== \$expectedRevision/,
    );
    assert.match(service, /\$reservation->status !== 'confirmed'/);
    assert.match(
        routes,
        /Route::patch\('\/reservations\/\{reservation\}\/dates'/,
    );
    assert.match(
        routes,
        /Route::post\('\/reservations\/\{reservation\}\/cancel'/,
    );
});

void test('all native reservation form controls expose visible keyboard focus', () => {
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const styles = read('resources/css/app.css');
    const controls = [...page.matchAll(/<(?:input|select|textarea)\b/g)].length;
    assert.ok(controls >= 20, 'Expected live hospitality form controls.');
    assert.match(styles, /:where\(input, select, textarea\):focus-visible/);
    assert.match(styles, /outline:\s*2px solid var\(--ring\)/);
    assert.match(page, /aria-label=/);
});

void test('store, restaurant, gaming and hospitality reports use the shared live database report page', () => {
    const reportPages = [
        'resources/js/pages/verticals/store/reports/index.tsx',
        'resources/js/pages/verticals/restaurant/reports/index.tsx',
        'resources/js/pages/verticals/gaming/reports/index.tsx',
        'resources/js/pages/verticals/hospitality/reports/index.tsx',
    ];

    for (const path of reportPages) {
        const source = read(path);
        assert.match(source, /OperationalReportsPage/);
        assert.doesNotMatch(source, /snapshots|const periods|نمونه نمایشی/);
    }

    const shared = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    assert.match(shared, /router\.get\(\s*props\.reportUrl/);
    assert.match(shared, /financialTotals/);
    assert.match(shared, /props\.metrics\.map/);
    assert.match(shared, /props\.trend\.map/);
    assert.match(shared, /overflow-x-auto/);
    assert.match(shared, /aria-label="شاخص‌های گزارش"/);
});

void test('live restaurant billing uses server-issued split bills, immutable tax and partial ledger payments', () => {
    const source = read(
        'resources/js/pages/verticals/restaurant/live/index.tsx',
    );
    assert.match(source, /function createBills\(order: RestaurantOrder\)/);
    assert.match(
        source,
        /function payBill\(order: RestaurantOrder, bill: RestaurantBill\)/,
    );
    assert.match(source, /billAllocationComplete/);
    assert.match(source, /discount_type: draft\.discountType/);
    assert.match(source, /tax_rate: draft\.taxRate/);
    assert.match(source, /\/orders\/' \+ order\.id \+ '\/bills/);
    assert.match(source, /\/bills\/' \+ bill\.id \+ '\/payments/);
    assert.match(source, /preserveScroll: true/);
    assert.match(source, /bill\.remainingAmount/);
    assert.match(source, /bill\.payments/);
    assert.match(source, /order\.bills\.length > 0/);
    assert.match(source, /مبالغ و مالیات در هر فاکتور ثابت شده‌اند/);
    assert.match(source, /aria-live="polite"/);
});

void test('gaming dashboard supplies the branch collection expected by the branch switcher', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const switcher = read(
        'resources/js/components/workspaces/core/WorkspaceBranchSwitcher.tsx',
    );

    assert.ok(page.includes('branches: {'));
    assert.ok(page.includes('branches={props.branches}'));
    assert.ok(!page.includes('availableBranches'));
    assert.ok(switcher.includes('Array.isArray(branches)'));
    assert.ok(switcher.includes('branches.map('));
});

void test('gaming bill payments retain account selection and do not expose income category selection', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');

    const contracts = [
        'function paymentAccountOptions(',
        'account.currency === session.bill?.currency',
        'account.branch_id === null || account.branch_id === branch.id',
        "return accounts.length === 1 ? String(accounts[0].id) : '';",
        'function paymentConfigurationNotice(',
        '): PaymentConfigurationGuide | null',
        'const paymentGuide = paymentConfigurationNotice(session);',
        "title: 'حساب دریافت وجه برای این صورتحساب آماده نیست'",
        "title: 'حساب دریافت وجه را انتخاب کنید'",
        'paymentGuide.requiresSelection',
        '!selectedPaymentAccountId(session)',
        "paymentAmounts[session.id] ?? bill?.remainingAmount ?? ''",
        'value={selectedPaymentAccountId( session, )}',
        'financial_account_id: Number(accountId)',
    ];

    for (const contract of contracts) {
        assert.ok(
            page.includes(contract),
            'Missing gaming payment account contract: ' + contract,
        );
    }

    assert.doesNotMatch(
        page,
        /incomeCategories|paymentCategories|selectedPaymentCategoryId|دسته درآمد|دستهٔ درآمد/,
    );
});

void test('gaming result correction fields stay collapsed until requested and after a successful save', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');

    assert.match(
        page,
        /const \[matchResultCorrectionOpen, setMatchResultCorrectionOpen\] = useState/,
    );
    assert.match(
        page,
        /hidden=\{\s*matchResultCorrectionOpen\s*\[\s*session\s*\.id\s*\]\s*!==\s*true\s*\}/,
    );
    assert.match(
        page,
        /aria-expanded=\{\s*matchResultCorrectionOpen\s*\[\s*session\s*\.id\s*\]\s*===\s*true\s*\}/,
    );
    assert.match(
        page,
        /\[\s*session\s*\.id\s*\]\s*:\s*current\s*\[\s*session\s*\.id\s*\]\s*!==\s*true/,
    );
    assert.match(
        page,
        /setMatchResultCorrectionOpen\(\s*\(current\)\s*=>\s*\(\{\s*\.\.\.current,\s*\[\s*session\s*\.id\s*\]\s*:\s*false/,
    );
});

void test('gaming reports move histories off the active operations page and paginate completed sessions newest-first', () => {
    const operationsPage = read(
        'resources/js/pages/verticals/gaming/live/index.tsx',
    );
    const reports = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    const reportService = read(
        'app/Services/Workspaces/BuildVerticalOperationalReport.php',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/VerticalOperationalReportController.php',
    );

    assert.doesNotMatch(operationsPage, /تاریخچه نشست‌ها|تاریخچه ایستگاه‌ها/);
    assert.match(reports, /تاریخچه نشست‌ها/);
    assert.match(reports, /تاریخچه ایستگاه‌ها/);
    assert.match(reports, /۱۰ نشست قبلی/);
    assert.match(reports, /تمام نشست‌ها/);
    assert.match(reports, /session_limit: nextLimit/);
    assert.match(reportService, /where\('sessions\.status', 'completed'\)/);
    assert.match(reportService, /orderByDesc\('sessions\.ended_at'\)/);
    assert.match(reportService, /sessionHistoryCount/);
    assert.match(controller, /session_limit/);
});

void test('hospitality and gaming subpages expose a consistent link to their branch vertical home', () => {
    const homeLink = read(
        'resources/js/components/verticals/vertical-home-link.tsx',
    );
    const hospitality = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const gaming = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const gamingReservations = read(
        'resources/js/pages/verticals/gaming/reservations/index.tsx',
    );
    const gamingWaitlist = read(
        'resources/js/pages/verticals/gaming/waitlist/index.tsx',
    );
    const reports = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    const reportController = readRaw(
        'app/Http/Controllers/Workspaces/VerticalOperationalReportController.php',
    );

    assert.match(homeLink, /<Link href=\{href\}/);
    assert.match(homeLink, /<LayoutDashboard/);
    assert.match(
        hospitality,
        /<VerticalHomeLink href=\{base\} label="صفحه اصلی اقامت‌داری"/,
    );
    assert.match(
        gaming,
        /<VerticalHomeLink href=\{base\} label="داشبورد گیم‌نت"/,
    );
    assert.match(
        gamingReservations,
        /<VerticalHomeLink href=\{base\} label="داشبورد گیم‌نت"/,
    );
    assert.match(
        gamingWaitlist,
        /<VerticalHomeLink href=\{base\} label="داشبورد گیم‌نت"/,
    );
    assert.match(reports, /verticalHomeUrl\?: string/);
    assert.match(reports, /props\.verticalHomeUrl && props\.verticalHomeLabel/);
    assert.match(
        reportController,
        /verticalHomeUrl.*workspaces\.gaming\.show/s,
    );
    assert.match(
        reportController,
        /verticalHomeUrl.*workspaces\.hospitality\.show/s,
    );
});

void test('hospitality creation workflows use compact accessible task disclosures', () => {
    const page = readRaw(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const disclosure = readRaw(
        'resources/js/components/workspaces/core/TaskDisclosure.tsx',
    );
    const service = readRaw('app/Services/Hospitality/HospitalityService.php');

    const workflows = [
        ['تعریف نوع اتاق', 'createRoomType'],
        ['ثبت اتاق فیزیکی', 'createRoom'],
        ['تعریف تعرفه اتاق', 'createRate'],
        ['ثبت رزرو', 'createReservation'],
        ['ایجاد وظیفه خانه‌داری', 'createTask'],
    ];

    for (const [title, handler] of workflows) {
        const titleAt = page.indexOf('title="' + title + '"');
        assert.notEqual(titleAt, -1, 'Missing task disclosure title: ' + title);

        const disclosureStart = page.lastIndexOf('<TaskDisclosure', titleAt);
        const disclosureEnd = page.indexOf(
            '</TaskDisclosure>',
            disclosureStart,
        );
        const formAt = page.indexOf(
            'onSubmit={' + handler + '}',
            disclosureStart,
        );

        assert.ok(disclosureStart >= 0, 'Missing disclosure wrapper: ' + title);
        assert.ok(
            formAt > titleAt,
            'Form is not inside the disclosure: ' + title,
        );
        assert.ok(
            disclosureEnd > formAt,
            'Disclosure closes before its form: ' + title,
        );
    }

    assert.match(disclosure, /<CollapsibleTrigger asChild>/);
    assert.match(disclosure, /<CollapsibleContent/);
    assert.match(disclosure, /type="button"/);
    assert.match(disclosure, /defaultOpen = false/);
    assert.match(disclosure, /focus-visible:ring-2/);
    assert.match(disclosure, /aria-expanded|CollapsibleTrigger/);

    const roomStart = service.indexOf('public function createRoom(');
    const rateStart = service.indexOf('public function createRate(', roomStart);
    assert.ok(
        roomStart >= 0 && rateStart > roomStart,
        'Cannot locate room registration service',
    );
    const createRoom = service.slice(roomStart, rateStart);
    assert.match(createRoom, /->where\('branch_id', \$branch->id\)/);
    assert.match(createRoom, /شماره اتاق در این شعبه تکراری است/);
});

void test('all business operational pages collapse cards that contain native forms', () => {
    const pages = [
        'resources/js/pages/verticals/gaming/live/index.tsx',
        'resources/js/pages/verticals/gaming/reservations/index.tsx',
        'resources/js/pages/verticals/gaming/waitlist/index.tsx',
        'resources/js/pages/verticals/hospitality/live/index.tsx',
        'resources/js/pages/verticals/restaurant/live/index.tsx',
        'resources/js/pages/verticals/restaurant/reservations/index.tsx',
        'resources/js/pages/verticals/store/variants/index.tsx',
        'resources/js/pages/verticals/store/live/purchase-payments/index.tsx',
        'resources/js/pages/workspaces/manufacturing/index.tsx',
        'resources/js/pages/workspaces/manufacturing/order.tsx',
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    ];

    for (const path of pages) {
        assert.ok(
            readRaw(path).includes('import { default as Card }'),
            'Business page does not use disclosure-aware cards: ' + path,
        );
    }

    const taskCard = readRaw(
        'resources/js/components/workspaces/core/BusinessTaskCard.tsx',
    );
    const disclosure = readRaw(
        'resources/js/components/workspaces/core/TaskDisclosure.tsx',
    );

    assert.ok(taskCard.includes('function hasNativeForm'));
    assert.ok(taskCard.includes('node.type === TaskDisclosure'));
    assert.ok(taskCard.includes("child.type.toLowerCase() === 'form'"));
    assert.ok(taskCard.includes('CardHeader'));
    assert.ok(taskCard.includes('CardTitle'));
    assert.ok(taskCard.includes('CardDescription'));
    assert.ok(taskCard.includes('CardContent'));
    assert.ok(taskCard.includes('hasInlineValidationError'));
    assert.ok(taskCard.includes('headerActions'));
    assert.ok(taskCard.includes('removeElement'));
    assert.ok(taskCard.includes('containsDescendantByName'));
    assert.ok(disclosure.includes('headerActions'));
    assert.ok(disclosure.includes('<CollapsibleTrigger asChild>'));
    assert.ok(disclosure.includes('<CollapsibleContent'));
    assert.ok(disclosure.includes('forceOpen'));
});

void test('the shared Card primitive collapses form-bearing cards across every Inertia page', () => {
    const card = readRaw('resources/js/components/ui/card.tsx');
    const taskCard = readRaw(
        'resources/js/components/workspaces/core/BusinessTaskCard.tsx',
    );
    const disclosure = readRaw(
        'resources/js/components/workspaces/core/TaskDisclosure.tsx',
    );
    const financeKit = readRaw(
        'resources/js/components/verticals/personal-finance/finance-kit.tsx',
    );
    const organizationSection = readRaw(
        'resources/js/components/workspaces/core/OrganizationSection.tsx',
    );
    const taskSection = readRaw(
        'resources/js/components/workspaces/core/BusinessTaskSection.tsx',
    );

    assert.match(card, /import BusinessTaskCard from/);
    assert.match(card, /<BusinessTaskCard/);
    assert.match(taskCard, /function hasNativeForm/);
    assert.match(taskCard, /node\.type === TaskDisclosure/);
    assert.match(taskCard, /name === 'Card'/);
    assert.match(taskCard, /findDescendantByName/);
    assert.match(taskCard, /taskTitle\?/);
    assert.match(taskCard, /hasInlineValidationError/);
    assert.match(
        taskCard,
        /function hasInlineValidationError[\s\S]*?isNestedCard\(child\)/,
        'Validation errors in nested cards must not open the parent card.',
    );
    assert.match(disclosure, /<CollapsibleTrigger asChild>/);
    assert.match(disclosure, /<CollapsibleContent/);
    assert.match(
        disclosure,
        /<CollapsibleContent\s+forceMount\s+hidden=\{!isOpen\}/,
        'Collapsed form content must stay mounted but hidden while preserving entered values.',
    );
    assert.match(
        disclosure,
        /aria-hidden=\{!isOpen\}/,
        'Collapsed form content must be removed from the accessibility tree.',
    );
    assert.doesNotMatch(disclosure, /from ['"]@\/components\/ui\/card['"]/);
    assert.match(financeKit, /export function SectionCard/);
    assert.match(financeKit, /return\s*\(\s*<Card/);
    assert.match(
        organizationSection,
        /<Card\s+data-lenya-tour-target=\{tourTarget\}\s+forceCollapsible/,
        'Organization cards must remain collapsible when their form is owned by a parent.',
    );
    assert.match(card, /forceCollapsible=\{forceCollapsible\}/);
    assert.match(taskCard, /forceCollapsible/);

    const workspaceCreate = readRaw('resources/js/pages/workspaces/create.tsx');
    const organizationEdit = readRaw(
        'resources/js/pages/workspaces/organization/edit.tsx',
    );
    assert.match(workspaceCreate, /<OrganizationSection/);
    assert.match(workspaceCreate, /<form\b/);
    assert.match(organizationEdit, /<OrganizationSection/);
    assert.match(organizationEdit, /<form\b/);
    assert.match(taskSection, /<Card/);
    assert.match(taskSection, /CardTitle/);
    assert.match(taskSection, /CardDescription/);
});

void test('workspace task cards collapse all major form-bearing configuration sections', () => {
    const sections = [
        [
            'resources/js/pages/workspaces/branches/index.tsx',
            'workspace-branches-form',
        ],
        [
            'resources/js/pages/workspaces/branches/members/index.tsx',
            'workspace-branch-members-panel',
        ],
        [
            'resources/js/pages/workspaces/branches/transfers/index.tsx',
            'workspace-branch-transfers-panel',
        ],
        [
            'resources/js/pages/workspaces/branches/reports/index.tsx',
            'branch-report-filters-card',
        ],
        [
            'resources/js/pages/workspaces/budgets/index.tsx',
            'budget-creation-panel',
        ],
        ['resources/js/pages/workspaces/cheques/index.tsx', 'ثبت چک'],
        [
            'resources/js/pages/workspaces/cheques/aging.tsx',
            'cheque-working-calendar-card',
        ],
        [
            'resources/js/pages/workspaces/cheques/reminders.tsx',
            'cheque-reminder-create-card',
        ],
        [
            'resources/js/pages/workspaces/api-tokens/index.tsx',
            'api-token-create-card',
        ],
        [
            'resources/js/pages/workspaces/bank-reconciliation/index.tsx',
            'bank-reconciliation-import-card',
        ],
        [
            'resources/js/pages/workspaces/data-exchange/index.tsx',
            'شروع Import',
        ],
        [
            'resources/js/pages/workspaces/data-exchange/import.tsx',
            'data-import-mapping-card',
        ],
        [
            'resources/js/pages/workspaces/financial-accounts/index.tsx',
            'financial-account-create-card',
        ],
        [
            'resources/js/pages/workspaces/financial-analytics/index.tsx',
            'financial-analytics-filter-card',
        ],
        [
            'resources/js/pages/workspaces/financial-balances/index.tsx',
            'financial-opening-balance-card',
        ],
        [
            'resources/js/pages/workspaces/financial-reports/index.tsx',
            'financial-report-filters-card',
        ],
        [
            'resources/js/pages/workspaces/ledger/index.tsx',
            'ledger-transaction-create-card',
        ],
        [
            'resources/js/pages/workspaces/loyalty/index.tsx',
            'loyalty-program-card',
        ],
        [
            'resources/js/pages/workspaces/members/index.tsx',
            'workspace-member-invite-card',
        ],
        [
            'resources/js/pages/workspaces/payroll/components.tsx',
            'payroll-component-create-card',
        ],
        [
            'resources/js/pages/workspaces/payroll/contract-revisions.tsx',
            'payroll-contract-revision-card',
        ],
        [
            'resources/js/pages/workspaces/payroll/corrections/index.tsx',
            'payroll-correction-draft-card',
        ],
        [
            'resources/js/pages/workspaces/payroll/reports/index.tsx',
            'payroll-report-filters-card',
        ],
        [
            'resources/js/pages/workspaces/payroll/time-entries/index.tsx',
            'payroll-time-entry-create-card',
        ],
        [
            'resources/js/pages/workspaces/settings/edit.tsx',
            'workspace-settings-form-card',
        ],
        [
            'resources/js/pages/workspaces/payroll/index.tsx',
            'payroll-employee-create-card',
        ],
        ['resources/js/pages/workspaces/sms/index.tsx', 'sms-settings-card'],
        [
            'resources/js/pages/workspaces/tax-invoices/index.tsx',
            'tax-profile-create-card',
        ],
        [
            'resources/js/pages/workspaces/tax-invoices/fiscal-memories/index.tsx',
            'tax-fiscal-memory-create-card',
        ],
        [
            'resources/js/pages/workspaces/tax-invoices/submissions/show.tsx',
            'tax-fiscal-assignment-card',
        ],
        [
            'resources/js/pages/workspaces/webhooks/index.tsx',
            'webhook-endpoint-create-card',
        ],
    ];

    for (const [path, marker] of sections) {
        const page = readRaw(path);
        assert.ok(
            page.includes('BusinessTaskSection') ||
                page.includes('TaskDisclosure'),
            'Missing shared task disclosure component: ' + path,
        );
        assert.ok(
            page.includes(marker),
            'Missing compact task card marker: ' + marker + ' in ' + path,
        );
        assert.match(
            page,
            /<(?:form|Form)\b/,
            'Expected at least one form in ' + path,
        );
    }

    const payrollCorrections = readRaw(
        'resources/js/pages/workspaces/payroll/corrections/index.tsx',
    );
    assert.match(
        payrollCorrections,
        /title="لغو پیش‌نویس اصلاحیه"[\s\S]*?defaultOpen/,
    );
    assert.match(
        payrollCorrections,
        /title="رد اصلاحیه حقوق"[\s\S]*?defaultOpen/,
    );

    const payrollTimeEntries = readRaw(
        'resources/js/pages/workspaces/payroll/time-entries/index.tsx',
    );
    assert.match(
        payrollTimeEntries,
        /title="رد ورودی کارکرد"[\s\S]*?defaultOpen/,
    );

    const ledger = readRaw('resources/js/pages/workspaces/ledger/index.tsx');
    const categoryStart = ledger.indexOf(
        'className="ledger-category-create-card"',
    );
    const categoryEnd = ledger.indexOf(
        'className="ledger-cost-center-create-card"',
    );
    assert.ok(categoryStart >= 0 && categoryEnd > categoryStart);
    const categorySection = ledger.slice(categoryStart, categoryEnd);
    assert.match(
        categorySection,
        /\{canManageWorkspaceWide\s*&&\s*\(\s*<form\b/,
        'Category creation must remain permission-gated.',
    );
    assert.match(categorySection, /<\/form>\s*\)\}/);
});

void test('personal finance form cards use the shared disclosure-aware SectionCard', () => {
    const pages = [
        'resources/js/pages/verticals/personal-finance/accounts/index.tsx',
        'resources/js/pages/verticals/personal-finance/budgets/index.tsx',
        'resources/js/pages/verticals/personal-finance/goals/index.tsx',
        'resources/js/pages/verticals/personal-finance/recurring/index.tsx',
        'resources/js/pages/verticals/personal-finance/reports/index.tsx',
        'resources/js/pages/verticals/personal-finance/transactions/index.tsx',
    ];

    for (const path of pages) {
        const page = readRaw(path);
        assert.match(page, /finance-kit/);
        assert.match(page, /<SectionCard\b/);
        assert.match(page, /<form\b/);
    }

    const financeKit = readRaw(
        'resources/js/components/verticals/personal-finance/finance-kit.tsx',
    );
    assert.match(financeKit, /export function SectionCard/);
    assert.match(financeKit, /return\s*\(\s*<Card/);
});

void test('payables payment form remains inside the shared disclosure-aware Card', () => {
    const page = readRaw(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );
    const cardOpening = page.match(/<Card\s+key=\{item\.id\}[^>]*>/);
    const cardStart = cardOpening?.index ?? -1;
    const formStart = page.indexOf('<form', cardStart);
    const cardEnd = page.indexOf('</Card>', formStart);
    assert.ok(cardStart >= 0 && formStart > cardStart && cardEnd > formStart);
});

void test('gaming station dialog retains its completed session and records the payment destination method', () => {
    const page = readRaw('resources/js/pages/verticals/gaming/live/index.tsx');
    const service = readRaw('app/Services/Gaming/GamingCenterService.php');
    const controller = readRaw(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const endSession = page.slice(
        page.indexOf('function endSession('),
        page.indexOf('function correctSessionResult('),
    );

    assert.match(page, /stationSessionDialogSnapshot/);
    assert.match(
        page,
        /stationSessionDialogSnapshot\?\.id === stationSessionDialogId/,
    );
    assert.doesNotMatch(endSession, /rememberSessionFromResponse/);
    assert.match(
        endSession,
        /if \(!props\.canManage \|\| submitting\) return;/,
    );
    assert.match(
        endSession,
        /onSuccess: \(\) => \{\s*closeStationSessionDialog\(\);[\s\S]*?نشست با موفقیت پایان یافت و فاکتور آن ثبت شد/,
    );
    assert.match(endSession, /onError: \(validationErrors\) =>/);
    assert.match(endSession, /onHttpException: \(response\) =>/);
    assert.match(endSession, /onNetworkError: \(\) =>/);
    assert.equal((endSession.match(/return false;/g) ?? []).length, 2);
    assert.doesNotMatch(endSession, /router\.reload\(/);
    assert.match(page, /closeStationSessionDialog\(\)/);
    assert.match(page, /submitting \? \([\s\S]*?در حال پایان نشست/);
    assert.doesNotMatch(endSession, /router\.visit\(/);
    assert.doesNotMatch(endSession, /preserveScroll:\s*true/);
    assert.doesNotMatch(endSession, /preserveState:\s*true/);
    assert.match(endSession, /getElementById\('gaming-sessions'\)/);
    assert.match(controller, /return to_route\('workspaces\.gaming\.sessions'/);
    assert.match(page, /id="gaming-sessions"/);
    assert.match(page, /روش دریافت وجه و حساب مقصد/);
    assert.match(page, /financialAccountTypeLabel\[\s*account\s*\.type\s*\]/);
    assert.match(page, /payment\.paymentMethod/);
    assert.match(
        page,
        /session\.status === 'completed'[\s\S]*?payBill\(session\)/,
    );
    assert.match(service, /\$recentCompletedSessions/);
    assert.match(service, /'paymentMethod' => \$paymentAccount\?->type/);
    assert.match(service, /'financialAccountName' => \$paymentAccount\?->name/);
});

void test('gaming session payments use a server-fixed rent category from both session entry points', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const sessionsPage = read(
        'resources/js/pages/verticals/gaming/sessions/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const settlementStart = controller.indexOf(
        'public function settleSession(',
    );
    const settlementEnd = controller.indexOf(
        'public function endSession(',
        settlementStart,
    );
    const paymentStart = controller.indexOf('public function paySessionBill(');
    const settlementAction = controller.slice(settlementStart, settlementEnd);
    const paymentAction = controller.slice(paymentStart);

    assert.match(sessionsPage, /export \{ default \} from '\.\.\/live\/index'/);
    assert.doesNotMatch(
        page,
        /incomeCategories|paymentCategories|selectedPaymentCategoryId|دسته درآمد|دستهٔ درآمد/,
    );
    assert.match(page, /financial_account_id: Number\(accountId\)/);
    assert.doesNotMatch(settlementAction, /category_id/);
    assert.doesNotMatch(paymentAction, /category_id/);
    assert.match(
        service,
        /public function settleSession\([\s\S]*?int \$financialAccountId,\s*string \$idempotencyKey/,
    );
    assert.match(
        service,
        /public function paySessionBill\([\s\S]*?\?int \$financialAccountId,\s*string \$amount/,
    );
    assert.match(service, /resolveRentIncomeCategoryId/);
    assert.match(service, /EnsureDefaultFinancialCategories/);
    assert.match(service, /defaultFinancialCategories->execute\(\$workspace\)/);
    assert.doesNotMatch(service, /incomeCategories/);
    assert.match(service, /'name', 'اجاره دریافتی'/);
    assert.match(
        service,
        /\$incomeCategoryId = \$this->resolveRentIncomeCategoryId\(\$workspace\)/,
    );
});
