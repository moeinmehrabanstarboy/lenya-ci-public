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

void test('business vertical entry points resolve to their live or compatibility pages', () => {
    for (const path of pages) {
        assert.ok(
            existsSync(resolve(root, path)),
            'Missing vertical page: ' + path,
        );
        const source = read(path);
        const isCompatibilityEntry = source.includes(
            "export { default } from '../live/index'",
        );
        const canonicalPath = path.replace(
            /\/[^/]+\/index\.tsx$/,
            '/live/index.tsx',
        );
        const effectiveSource = isCompatibilityEntry
            ? read(canonicalPath)
            : source;
        assert.match(
            effectiveSource,
            /<Head\b/,
            'Missing document title: ' + path,
        );
        assert.match(
            effectiveSource,
            /متصل به سرور|فقط مشاهده|داده زنده|داده واقعی|نمونه نمایشی|نمونه/,
            'Missing live or sample data disclosure: ' + path,
        );
        if (isCompatibilityEntry) {
            assert.match(
                source,
                /export \{ default \} from '\.\.\/live\/index'/,
            );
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
    assert.ok(page.includes('if (!props.canManage) return'));
    assert.ok(page.includes('زمان مرجع سرور'));
    assert.ok(controller.includes('public function startSession('));
    assert.ok(controller.includes('public function endSession('));
    assert.ok(routes.includes("Route::post('/stations/{station}/sessions'"));
    assert.ok(routes.includes("Route::patch('/sessions/{session}/end'"));
    assert.ok(page.includes('stationEvents'));
    assert.ok(page.includes('sessionEvents'));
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

void test('store purchasing supports local order creation, partial receipt and supplier returns', () => {
    const source = read(
        'resources/js/pages/verticals/store/purchases/index.tsx',
    );
    assert.match(source, /const createOrder/);
    assert.match(source, /const receiveItems/);
    assert.match(source, /const returnItems/);
    assert.match(source, /getState/);
    assert.match(source, /دریافت جزئی/);
    assert.match(source, /دلیل مرجوعی/);
    assert.match(source, /selected.events/);
    assert.match(source, /موجودی تغییر نکرد/);
    assert.match(source, /بازنشانی سناریو/);
    assert.match(source, /aria-live="polite"/);
});

void test('store purchase drafts support multiple lines with bounded quantities', () => {
    const source = read(
        'resources/js/pages/verticals/store/purchases/index.tsx',
    );
    assert.match(source, /draftLines/);
    assert.match(source, /افزودن قلم/);
    assert.match(source, /حذف قلم/);
    assert.match(source, /draftLines\.map/);
    assert.match(source, /quantities\[index\] < 1/);
    assert.match(source, /تعداد دریافت باید عدد صحیح مثبت/);
    assert.match(source, /تعداد مرجوعی باید عدد صحیح مثبت/);
});

void test('store purchase draft accepts multiple independently validated lines', () => {
    const source = read(
        'resources/js/pages/verticals/store/purchases/index.tsx',
    );
    assert.match(source, /draftLines/);
    assert.match(source, /افزودن قلم/);
    assert.match(source, /حذف قلم/);
    assert.match(source, /draftLines\.map/);
    assert.match(source, /quantities\[index\] < 1/);
    assert.match(source, /activeReceiveLineIndex/);
    assert.match(source, /activeReturnLineIndex/);
    assert.match(source, /تعداد دریافت باید عدد صحیح مثبت/);
    assert.match(source, /تعداد مرجوعی باید عدد صحیح مثبت/);
});

void test('hospitality check-in and checkout require explicit local confirmation', () => {
    const source = read(
        'resources/js/pages/verticals/hospitality/check-in/index.tsx',
    );
    assert.match(source, /const confirmOperation/);
    assert.match(source, /canCheckIn/);
    assert.match(source, /canCheckOut/);
    assert.match(source, /pending/);
    assert.match(source, /خروج تکمیل‌شده/);
    assert.match(source, /تأیید نمونه/);
    assert.match(source, /بازنشانی سناریو/);
    assert.match(source, /هیچ اتاقی تخصیص واقعی نگرفت/);
    assert.match(source, /aria-live="polite"/);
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
    assert.match(controller, /public function transitionDiningTableStatus\(/);
    assert.match(routes, /Route::patch\('\/dining\/tables\/\{table\}\/status'/);
    assert.match(page, /tableStatus\[table\.status\]/);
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
    assert.ok(page.includes('stationEvents.map'));
    assert.ok(page.includes('if (!props.canManage) return'));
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
    assert.ok(
        routes.includes(
            "Route::get('/menu', [RestaurantController::class, 'menuPage'])",
        ),
    );
    assert.ok(controller.includes("'pageMode' => 'menu'"));
    assert.ok(controller.includes('verticals/restaurant/menu/index'));
    assert.ok(page.includes("pageMode === 'all' || pageMode === 'menu'"));
    assert.ok(page.includes('menuCategories.map'));
    assert.ok(page.includes('menuItems'));
    assert.ok(page.includes('modifierGroups'));
    assert.ok(page.includes("post('/menu/categories'"));
    assert.ok(page.includes("post('/menu/items'"));
    assert.ok(page.includes('expected_revision'));
    assert.ok(page.includes('idempotency_key: requestKey()'));
    assert.ok(
        read('resources/js/pages/verticals/restaurant/menu/index.tsx').includes(
            "export { default } from '../live/index'",
        ),
    );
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

void test('store sales supports cart composition, delivery transitions and reasoned line returns', () => {
    const source = read('resources/js/pages/verticals/store/sales/index.tsx');
    assert.match(source, /const addToCart/);
    assert.match(source, /const updateCartQuantity/);
    assert.match(source, /const createSale/);
    assert.match(source, /const confirmTransition/);
    assert.match(source, /const prepareReturn/);
    assert.match(source, /const confirmReturn/);
    assert.match(source, /activeReturnProductId/);
    assert.match(source, /در انتظار تحویل/);
    assert.match(source, /مرجوعی جزئی/);
    assert.match(source, /تأیید مرجوعی نمونه/);
    assert.match(
        source,
        /هیچ بازپرداخت، برگشت وجه یا تغییر موجودی واقعی انجام نشد/,
    );
    assert.match(source, /aria-live="polite"/);
});

void test('gaming waitlist uses server-backed intake, compatible station assignment and reasoned cancellation', () => {
    const source = read(
        'resources/js/pages/verticals/gaming/waitlist/index.tsx',
    );
    assert.match(source, /function createEntry/);
    assert.match(source, /function transition\(entry: Entry/);
    assert.match(source, /function startSession\(entry: Entry\)/);
    assert.match(source, /post\('\/waitlist'/);
    assert.match(source, /const stationOptions = props\.stations\.filter/);
    assert.match(source, /station\.status === 'available'/);
    assert.match(source, /station\.device_type === entry\.device_type/);
    assert.match(source, /station\.capacity >= entry\.party_size/);
    assert.match(source, /nextStatus === 'assigned' && !stationId/);
    assert.match(source, /nextStatus === 'cancelled' && !reason\.trim\(\)/);
    assert.match(source, /expected_revision: entry\.revision/);
    assert.match(source, /station_id: stationId/);
    assert.match(source, /idempotency_key: key\(\)/);
    assert.match(
        source,
        /post\('\/stations\/' \+ entry\.station_id \+ '\/sessions'/,
    );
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

void test('hospitality room details provide a local availability date form and housekeeping request queue', () => {
    const source = read(
        'resources/js/pages/verticals/hospitality/rooms/index.tsx',
    );
    assert.match(source, /const checkAvailabilityPreview/);
    assert.match(source, /const createRoomTask/);
    assert.match(source, /selectedRoomId/);
    assert.match(source, /showAvailability/);
    assert.match(source, /تاریخ ورود/);
    assert.match(source, /تاریخ خروج/);
    assert.match(source, /جزئیات اتاق/);
    assert.match(source, /درخواست کار نمونه برای اتاق/);
    assert.match(source, /درخواست‌های ثبت‌شده نمونه/);
    assert.match(source, /هیچ تخصیص یا تغییر عملیاتی واقعی انجام نمی‌شود/);
    assert.match(source, /aria-live="polite"/);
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

void test('store catalog supports reviewed product creation, variants and status changes', () => {
    const source = read(
        'resources/js/pages/verticals/store/products/index.tsx',
    );
    assert.match(source, /const prepareProduct/);
    assert.match(source, /const confirmProduct/);
    assert.match(source, /const prepareVariant/);
    assert.match(source, /const confirmVariant/);
    assert.match(source, /const confirmStatus/);
    assert.match(source, /normalizedSku/);
    assert.match(source, /normalizedBarcode/);
    assert.match(source, /variants/);
    assert.match(source, /تأیید و افزودن محلی/);
    assert.match(source, /تأیید تنوع محلی/);
    assert.match(source, /تأیید تغییر وضعیت/);
    assert.match(source, /aria-live="polite"/);
});

void test('store inventory movement drafts require a reason and explicit confirmation', () => {
    const source = read(
        'resources/js/pages/verticals/store/inventory/index.tsx',
    );
    const normalizedSource = source.replace(/\s+/g, ' ');
    assert.match(source, /const prepareMovement/);
    assert.match(source, /const confirmMovement/);
    assert.match(
        normalizedSource,
        /const isOutgoing = movementKind === 'انتقال'/,
    );
    assert.match(source, /adjustmentDirection === 'کاهش'/);
    assert.match(source, /isOutgoing \? '−' : '\+'/);
    assert.match(source, /Number\.isInteger\(amount\)/);
    assert.match(source, /source === destination/);
    assert.match(source, /adjustmentDirection/);
    assert.match(source, /دلیل گردش/);
    assert.match(source, /بازبینی گردش/);
    assert.match(source, /تأیید گردش نمونه/);
    assert.match(source, /هیچ موجودی واقعی تغییر نکرد/);
    assert.match(source, /aria-live="polite"/);
});

void test('store returns support request intake, review, reasoned rejection and history', () => {
    const source = read('resources/js/pages/verticals/store/returns/index.tsx');
    assert.match(source, /const createReturn/);
    assert.match(source, /const prepareDecision/);
    assert.match(source, /const confirmDecision/);
    assert.match(source, /decisionReason/);
    assert.match(source, /history/);
    assert.match(source, /در انتظار بررسی/);
    assert.match(source, /تأیید تصمیم نمونه/);
    assert.match(source, /بازپرداخت یا تغییر موجودی/);
    assert.match(source, /aria-live="polite"/);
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
    ).replace(/\s+/g, ' ');

    assert.ok(source.includes('function createReservation'));
    assert.ok(source.includes('function confirm( reservation: Reservation)'));
    assert.ok(source.includes('function transition( reservation: Reservation'));
    assert.ok(source.includes("submit( '/reservations'"));
    assert.ok(
        source.includes(
            "submit( '/reservations/' + reservation.id + '/confirm'",
        ),
    );
    assert.ok(source.includes('expected_revision: reservation.revision'));
    assert.ok(source.includes('station_id: stationId'));
    assert.ok(source.includes('idempotency_key: key()'));
    assert.ok(source.includes('برای لغو یا عدم حضور، دلیل الزامی است'));
    assert.ok(
        source.includes(
            "nextStatus === 'no_show' && instant(reservation.ends_at).getTime() > Date.now()",
        ),
    );
    assert.ok(
        source.includes(
            "change( '/reservations/' + reservation.id + '/status'",
        ),
    );
    assert.ok(source.includes('function startSession'));
    assert.ok(source.includes('tariff_id: tariffId'));
    assert.ok(source.includes('router.post'));
    assert.ok(source.includes('router.patch'));
    assert.ok(source.includes('aria-live="polite"'));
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

void test('hospitality room types support reviewed creation and confirmed activation', () => {
    const source = read(
        'resources/js/pages/verticals/hospitality/room-types/index.tsx',
    );
    assert.match(source, /const prepareType/);
    assert.match(source, /const confirmType/);
    assert.match(source, /const confirmStatus/);
    assert.match(source, /capacityValue/);
    assert.match(source, /amenities/);
    assert.match(source, /تأیید و افزودن محلی/);
    assert.match(source, /تأیید تغییر وضعیت/);
    assert.match(source, /اتاق واقعی ایجاد نمی‌کند/);
    assert.match(source, /aria-live="polite"/);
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

void test('selected vertical forms expose visible keyboard focus for every native control', () => {
    const paths = [
        'resources/js/pages/verticals/store/products/index.tsx',
        'resources/js/pages/verticals/store/inventory/index.tsx',
        'resources/js/pages/verticals/restaurant/index.tsx',
        'resources/js/pages/verticals/gaming/live/index.tsx',
        'resources/js/pages/verticals/hospitality/live/index.tsx',
        'resources/js/pages/verticals/hospitality/rooms/index.tsx',
        'resources/js/pages/verticals/hospitality/room-types/index.tsx',
    ];

    for (const path of paths) {
        const source = read(path);
        const controls = [...source.matchAll(/<(?:input|select|textarea)\b/g)]
            .length;
        assert.ok(controls > 0, 'Expected native form controls in ' + path);
    }

    const styles = read('resources/css/app.css');
    assert.match(styles, /:where\(input, select, textarea\):focus-visible/);
    assert.match(styles, /outline:\s*2px solid var\(--ring\)/);
    assert.match(styles, /outline-offset:\s*2px/);
});

void test('business dashboard disabled actions expose an accessible backend-dependency reason', () => {
    const paths = [
        'resources/js/pages/verticals/store/index.tsx',
        'resources/js/pages/verticals/restaurant/index.tsx',
        'resources/js/pages/verticals/gaming/index.tsx',
        'resources/js/pages/verticals/hospitality/index.tsx',
    ];

    for (const path of paths) {
        const source = read(path);
        assert.match(
            source,
            /id="vertical-prototype-notice"/,
            'Missing prototype explanation: ' + path,
        );
        assert.match(
            source,
            /aria-describedby="vertical-prototype-notice"/,
            'Disabled action must reference its explanation: ' + path,
        );
        assert.match(
            source,
            /غیرفعال‌اند|غیرفعال است|غیرفعال می‌شود/,
            'Disabled action reason must be visible: ' + path,
        );
    }

    const restaurant = read(
        'resources/js/pages/verticals/restaurant/index.tsx',
    );
    assert.doesNotMatch(
        restaurant,
        /<button[^>]*disabled/,
        'Static table status tiles must not be exposed as disabled actions.',
    );
});

void test('restaurant prototype order list is responsive and accessible', () => {
    const source = read('resources/js/pages/verticals/restaurant/index.tsx');
    assert.match(source, /className="grid gap-3 md:hidden"/);
    assert.match(source, /<article key=\{order\.id\}/);
    assert.match(source, /زمان نمونه: \{order\.elapsed\}/);
    assert.match(source, /hidden overflow-x-auto rounded-lg border md:block/);
    assert.match(source, /<th scope="col"/);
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
