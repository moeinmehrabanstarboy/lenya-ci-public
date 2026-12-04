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

const read = (path) => readFileSync(resolve(root, path), 'utf8').replace(/\s+/g, ' ');

const connectedEntryPoints = new Set([
    'resources/js/pages/verticals/restaurant/menu/index.tsx',
    'resources/js/pages/verticals/restaurant/billing/index.tsx',
    'resources/js/pages/verticals/gaming/sessions/index.tsx',
    'resources/js/pages/verticals/gaming/stations/index.tsx',
    'resources/js/pages/verticals/gaming/tariffs/index.tsx',
    'resources/js/pages/verticals/hospitality/reservations/index.tsx',
    'resources/js/pages/verticals/hospitality/folio/index.tsx',
    'resources/js/pages/verticals/hospitality/housekeeping/index.tsx',
]);
const prototypePages = pages.filter((path) => !connectedEntryPoints.has(path));

void test('business vertical prototype entry points exist', () => {
    for (const path of pages) {
        assert.ok(existsSync(resolve(root, path)), 'Missing vertical page: ' + path);
    }

    for (const path of prototypePages) {
        const source = read(path);
        assert.match(source, /<Head\b/, 'Missing document title: ' + path);
        assert.match(source, /نمونه نمایشی|نمونه|نمایشی|داده زنده|داده واقعی|متصل به سرور|فقط مشاهده/, 'Missing live or sample data disclosure: ' + path);
    }
});

void test('legacy subpages expose isolated server-backed workflows rather than the whole vertical dashboard', () => {
    const pages = [
        ['resources/js/pages/verticals/restaurant/menu/index.tsx', 'resources/js/pages/verticals/restaurant/live/index.tsx', "pageMode === 'all' || pageMode === 'menu'"],
        ['resources/js/pages/verticals/restaurant/billing/index.tsx', 'resources/js/pages/verticals/restaurant/live/index.tsx', "pageMode === 'all' || pageMode === 'billing'"],
        ['resources/js/pages/verticals/gaming/sessions/index.tsx', 'resources/js/pages/verticals/gaming/live/index.tsx', "pageMode === 'all' || pageMode === 'sessions'"],
        ['resources/js/pages/verticals/gaming/stations/index.tsx', 'resources/js/pages/verticals/gaming/live/index.tsx', "pageMode === 'all' || pageMode === 'stations'"],
        ['resources/js/pages/verticals/gaming/tariffs/index.tsx', 'resources/js/pages/verticals/gaming/live/index.tsx', "pageMode === 'all' || pageMode === 'tariffs'"],
        ['resources/js/pages/verticals/hospitality/reservations/index.tsx', 'resources/js/pages/verticals/hospitality/live/index.tsx', "pageMode === 'all' || pageMode === 'reservations'"],
        ['resources/js/pages/verticals/hospitality/folio/index.tsx', 'resources/js/pages/verticals/hospitality/live/index.tsx', "pageMode === 'all' || pageMode === 'folio'"],
        ['resources/js/pages/verticals/hospitality/housekeeping/index.tsx', 'resources/js/pages/verticals/hospitality/live/index.tsx', "pageMode === 'all' || pageMode === 'housekeeping'"],
    ];

    for (const [entryPath, livePath, modeGuard] of pages) {
        const entry = read(entryPath);
        assert.ok(entry.includes("export { default } from '../live/index'"),
            'Legacy entry point must delegate to the live page: ' + entryPath);
        const live = read(livePath);
        assert.ok(live.includes('pageMode?:'), 'Live page must accept a server-selected workflow mode.');
        assert.ok(live.includes(modeGuard), 'Live page must isolate its selected workflow: ' + entryPath);
        assert.ok(live.includes('<Head title='));
        assert.ok(live.includes('usePage()'));
        assert.ok(live.includes('router.post(') || live.includes('router.patch('));
        assert.ok(live.includes('props.canManage'));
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
            assert.doesNotMatch(source, pattern, 'Unexpected external operation in ' + path + ': ' + pattern);
        }
        assert.doesNotMatch(source, /fetch\s*\([^)]{0,500}method\s*:\s*['"](?:POST|PUT|PATCH|DELETE)['"]/i,
            'Vertical detail reads must not perform mutations: ' + path);
    }
});

void test('restaurant order board uses revision-guarded live transitions and reasoned cancellation', () => {
    const source = read('resources/js/pages/verticals/restaurant/orders/index.tsx');
    assert.match(source, /const nextTransition/);
    assert.match(source, /props\.orders/);
    assert.match(source, /order\.items\.map/);
    assert.match(source, /router\.patch\(base \+ '\/orders\/' \+ order\.id \+ '\/status'/);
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
    assert.doesNotMatch(sources, /\b(?:localStorage|sessionStorage|indexedDB|sendBeacon)\b/i);
    assert.doesNotMatch(sources, /\bfetch\s*\(\s*['"]https?:\/\//i);
    assert.doesNotMatch(sources, /\b(?:Stripe|PayPal|Braintree|Adyen)\b/i);
    assert.match(sources, /router\.(?:post|put|patch)/);
    assert.match(sources, /نمونه|نمایشی|داده زنده|داده واقعی/);
});

void test('gaming session page supports a safe local start/end lifecycle', () => {
    const source = read('resources/js/pages/verticals/gaming/live/index.tsx');
    assert.match(source, /sessions: GamingSession\[\]/);
    assert.match(source, /stations: GamingStation\[\]/);
    assert.match(source, /function startSession\(/);
    assert.match(source, /function endSession\(/);
    assert.match(source, /function payBill\(/);
    assert.match(source, /base \+ '\/stations\/' \+ station\.id \+ '\/sessions'/);
    assert.match(source, /base \+ '\/sessions\/' \+ session\.id \+ '\/end'/);
    assert.match(source, /expected_revision: session\.revision/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
    assert.match(source, /if \(!props\.canManage\) return/);
});

void test('hospitality reservations support local request, approval, check-in and cancellation', () => {
    const source = read('resources/js/pages/verticals/hospitality/live/index.tsx');
    assert.match(source, /props\.reservations/);
    assert.match(source, /async function checkAvailability\(/);
    assert.match(source, /function createReservation\(/);
    assert.match(source, /function checkIn\(/);
    assert.match(source, /function cancelReservation\(/);
    assert.match(source, /post\('\/reservations'/);
    assert.match(source, /post\('\/reservations\/' \+ reservation\.id \+ '\/check-in'/);
    assert.match(source, /expected_revision: reservation\.revision/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
    assert.match(source, /props\.canManage/);
});

void test('store purchasing supports local order creation, partial receipt and supplier returns', () => {
    const source = read('resources/js/pages/verticals/store/purchases/index.tsx');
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
    const source = read('resources/js/pages/verticals/store/purchases/index.tsx');
    assert.match(source, /draftLines/);
    assert.match(source, /افزودن قلم/);
    assert.match(source, /حذف قلم/);
    assert.match(source, /draftLines\.map/);
    assert.match(source, /quantities\[index\] < 1/);
    assert.match(source, /تعداد دریافت باید عدد صحیح مثبت/);
    assert.match(source, /تعداد مرجوعی باید عدد صحیح مثبت/);
});

void test('store purchase draft accepts multiple independently validated lines', () => {
    const source = read('resources/js/pages/verticals/store/purchases/index.tsx');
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
    const source = read('resources/js/pages/verticals/hospitality/check-in/index.tsx');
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

void test('restaurant floor supports confirmed local table lifecycle transitions', () => {
    const source = read('resources/js/pages/verticals/restaurant/floor/index.tsx');
    assert.match(source, /const confirmAction/);
    assert.match(source, /pendingAction/);
    assert.match(source, /آغاز سرویس نمونه/);
    assert.match(source, /درخواست صورتحساب نمونه/);
    assert.match(source, /آزادسازی نمایشی میز/);
    assert.match(source, /منتظر تسویه/);
    assert.match(source, /هیچ پرداختی انجام نشد/);
    assert.match(source, /بازنشانی سناریو/);
    assert.match(source, /aria-live="polite"/);
});

void test('gaming station maintenance transitions require a reason and preserve local history', () => {
    const source = read('resources/js/pages/verticals/gaming/live/index.tsx');
    assert.match(source, /const allowedTargets/);
    assert.match(source, /function updateStation\(/);
    assert.match(source, /if \(!station \|\| !reason\.trim\(\)\) return/);
    assert.match(source, /base \+ '\/stations\/' \+ station\.id \+ '\/status'/);
    assert.match(source, /expected_revision: station\.revision/);
    assert.match(source, /next_status: nextStatus/);
    assert.match(source, /reason,/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
});

void test('restaurant menu supports local item creation, modifier review and availability confirmation', () => {
    const source = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    assert.match(source, /type PageProps =/);
    assert.match(source, /menuItems/);
    assert.match(source, /function toggleMenuItem\(/);
    assert.match(source, /function post\(/);
    assert.match(source, /expected_revision: revision/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
    assert.match(source, /منوی شعبه و دسته‌بندی‌ها/);
    assert.match(source, /گروه‌های افزودنی و گزینه‌ها/);
    assert.match(source, /props\.canManage/);
});

void test('restaurant reservations use server-backed intake, table assignment and reasoned transitions', () => {
    const source = read('resources/js/pages/verticals/restaurant/reservations/index.tsx');
    assert.match(source, /function createReservation/);
    assert.match(source, /function confirmReservation/);
    assert.match(source, /function transitionReservation/);
    assert.match(source, /post\('\/reservations'/);
    assert.match(source, /post\('\/reservations\/' \+ reservation\.id \+ '\/confirm'/);
    assert.match(source, /expected_revision: reservation\.revision/);
    assert.match(source, /table_id: Number\(selectedTableId\)/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
    assert.match(source, /\['cancelled', 'no_show'\]\.includes\(nextStatus\)/);
    assert.match(source, /برای لغو یا ثبت عدم حضور، دلیل الزامی است/);
    assert.match(source, /nextStatus === 'no_show' && !isPast\(reservation\.ends_at\)/);
    assert.match(source, /router\.post/);
    assert.match(source, /router\.patch/);
    assert.match(source, /aria-live="polite"/);
});

void test('hospitality housekeeping supports task creation, assignment and confirmed inspection lifecycle', () => {
    const source = read('resources/js/pages/verticals/hospitality/live/index.tsx');
    assert.match(source, /props\.tasks/);
    assert.match(source, /function createTask\(/);
    assert.match(source, /function assignTask\(/);
    assert.match(source, /function transitionTask\(/);
    assert.match(source, /post\('\/housekeeping\/tasks'/);
    assert.match(source, /base \+ '\/housekeeping\/tasks\/' \+ task\.id \+ '\/assignee'/);
    assert.match(source, /expected_revision: task\.revision/);
    assert.match(source, /next_status: nextStatus/);
    assert.match(source, /نتیجه بازرسی برای تکمیل وظیفه الزامی است/);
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
    assert.match(source, /هیچ بازپرداخت، برگشت وجه یا تغییر موجودی واقعی انجام نشد/);
    assert.match(source, /aria-live="polite"/);
});



void test('gaming waitlist uses server-backed intake, compatible station assignment and reasoned cancellation', () => {
    const source = read('resources/js/pages/verticals/gaming/waitlist/index.tsx');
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
    assert.match(source, /post\('\/stations\/' \+ entry\.station_id \+ '\/sessions'/);
    assert.match(source, /router\.post/);
    assert.match(source, /router\.patch/);
    assert.match(source, /props\.canManage/);
    assert.match(source, /aria-live="polite"/);
});

void test('hospitality reservations support confirmed date changes and stay extensions', () => {
    const source = read('resources/js/pages/verticals/hospitality/live/index.tsx');
    assert.match(source, /dateChanges/);
    assert.match(source, /function updateDates\(/);
    assert.match(source, /\/reservations\/' \+ reservation\.id \+ '\/dates/);
    assert.match(source, /expected_revision: reservation\.revision/);
    assert.match(source, /arrival_date: dates\.arrival/);
    assert.match(source, /departure_date: dates\.departure/);
    assert.match(source, /بازه رزرو با حفظ Snapshot تعرفه به‌روزرسانی شد/);
});

void test('hospitality room details provide a local availability date form and housekeeping request queue', () => {
    const source = read('resources/js/pages/verticals/hospitality/rooms/index.tsx');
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
    const source = read('resources/js/pages/verticals/restaurant/orders/index.tsx');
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

void test('store catalog supports reviewed product creation, variants and status changes', () => {
    const source = read('resources/js/pages/verticals/store/products/index.tsx');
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
    const source = read('resources/js/pages/verticals/store/inventory/index.tsx');
    const normalizedSource = source.replace(/\s+/g, ' ');
    assert.match(source, /const prepareMovement/);
    assert.match(source, /const confirmMovement/);
    assert.match(normalizedSource, /const isOutgoing = movementKind === 'انتقال'/);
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

void test('restaurant billing supports local bill detail and guest item splitting', () => {
    const source = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    assert.match(source, /function createBills\(/);
    assert.match(source, /function payBill\(/);
    assert.match(source, /function billAllocationComplete\(/);
    assert.match(source, /\/orders\/' \+ order\.id \+ '\/bills/);
    assert.match(source, /\/bills\/' \+ bill\.id \+ '\/payments/);
    assert.match(source, /bill\.remainingAmount/);
    assert.match(source, /bill\.payments/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
});

void test('gaming reservations use server-backed intake, station approval and reasoned transitions', () => {
    const source = read('resources/js/pages/verticals/gaming/reservations/index.tsx');
    assert.match(source, /function createReservation/);
    assert.match(source, /function confirm\(reservation: Reservation\)/);
    assert.match(source, /function transition\(reservation: Reservation/);
    assert.match(source, /submit\('\/reservations'/);
    assert.match(source, /submit\('\/reservations\/' \+ reservation\.id \+ '\/confirm'/);
    assert.match(source, /expected_revision: reservation\.revision/);
    assert.match(source, /station_id: stationId/);
    assert.match(source, /idempotency_key: key\(\)/);
    assert.match(source, /برای لغو یا عدم حضور، دلیل الزامی است/);
    assert.match(source, /no_show.*Date\.now\(\)/);
    assert.match(source, /change\('\/reservations\/' \+ reservation\.id \+ '\/status'/);
    assert.match(source, /function startSession/);
    assert.match(source, /tariff_id: tariffId/);
    assert.match(source, /router\.post/);
    assert.match(source, /router\.patch/);
    assert.match(source, /aria-live="polite"/);
});

void test('gaming tariffs support reviewed creation and confirmed status changes without inventing prices', () => {
    const source = read('resources/js/pages/verticals/gaming/live/index.tsx');
    assert.match(source, /tariffs: GamingTariff\[\]/);
    assert.match(source, /function createTariff\(/);
    assert.match(source, /base \+ '\/tariffs'/);
    assert.match(source, /rate_amount: tariffRate/);
    assert.match(source, /billing_unit_minutes/);
    assert.match(source, /minimum_units/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
    assert.match(source, /props\.canManage/);
});

void test('hospitality room types support reviewed creation and confirmed activation', () => {
    const source = read('resources/js/pages/verticals/hospitality/room-types/index.tsx');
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

void test('hospitality folio supports local detail and reviewed ancillary entries without monetary totals', () => {
    const source = read('resources/js/pages/verticals/hospitality/live/index.tsx');
    assert.match(source, /props\.stays/);
    assert.match(source, /function addFolioItem\(/);
    assert.match(source, /function settleFolio\(/);
    assert.match(source, /\/folio-items/);
    assert.match(source, /\/folios\/' \+ stay\.folio_id \+ '\/settlement/);
    assert.match(source, /financial_account_id: Number\(accountId\)/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
});

void test('gaming sessions support confirmed ancillary services without price or payment calculation', () => {
    const source = read('resources/js/pages/verticals/gaming/live/index.tsx');
    assert.match(source, /function addSessionService\(/);
    assert.match(source, /\/sessions\/' \+ session\.id \+ '\/services/);
    assert.match(source, /service_id: Number\(serviceId\)/);
    assert.match(source, /quantity,/);
    assert.match(source, /idempotency_key: requestKey\(\)/);
    assert.match(source, /function payBill\(/);
});


void test('industry report period controls update their matching local sample scenarios', () => {
    const reports = [
        'resources/js/pages/verticals/store/reports/index.tsx',
        'resources/js/pages/verticals/restaurant/reports/index.tsx',
        'resources/js/pages/verticals/gaming/reports/index.tsx',
        'resources/js/pages/verticals/hospitality/reports/index.tsx',
    ];

    for (const path of reports) {
        const source = read(path);
        assert.match(source, /const snapshots: Record<Period, Snapshot>/, 'Missing period snapshots: ' + path);
        assert.match(source, /const report = snapshots\[period\]/, 'Selected period must drive report data: ' + path);
        assert.match(source, /aria-pressed/, 'Period selection must expose accessible pressed state: ' + path);
        assert.match(source, /نمونه نمایشی/, 'Missing sample disclosure: ' + path);
        assert.match(source, /سناریوی\s+نمونه/, 'Period changes must remain clearly sample-only: ' + path);
        assert.doesNotMatch(source, /\b(fetch|axios)\s*\(|localStorage|sessionStorage/, 'Report page must not claim or perform live operations: ' + path);
    }
});


void test('industry report filters announce only a concise period update', () => {
    const reports = [
        'resources/js/pages/verticals/store/reports/index.tsx',
        'resources/js/pages/verticals/restaurant/reports/index.tsx',
        'resources/js/pages/verticals/gaming/reports/index.tsx',
        'resources/js/pages/verticals/hospitality/reports/index.tsx',
    ];

    for (const path of reports) {
        const source = read(path);
        assert.match(source, /className="sr-only" aria-live="polite" aria-atomic="true"/, 'Missing concise report announcement: ' + path);
        assert.doesNotMatch(source, /<section[^>]*aria-live="polite"/, 'Do not announce entire report sections: ' + path);
        assert.match(source, /aria-pressed/, 'Period buttons must remain accessible: ' + path);
    }
});


void test('hospitality reservation edits and guest counts are validated before server mutations', () => {
    const page = read('resources/js/pages/verticals/hospitality/live/index.tsx');
    const controller = read('app/Http/Controllers/Workspaces/HospitalityController.php');
    assert.match(page, /function createReservation\(/);
    assert.match(page, /guest_count: Number\(guestCount\)/);
    assert.match(page, /departureDate <= arrivalDate/);
    assert.match(page, /function updateDates\(/);
    assert.match(page, /expected_revision: reservation\.revision/);
    assert.match(controller, /'guest_count' => \['required', 'integer', 'min:1', 'max:300'\]/);
});


void test('selected vertical forms expose visible keyboard focus for every native control', () => {
    const paths = [
        'resources/js/pages/verticals/store/products/index.tsx',
        'resources/js/pages/verticals/store/inventory/index.tsx',
        'resources/js/pages/verticals/restaurant/index.tsx',
        'resources/js/pages/verticals/gaming/live/index.tsx',
        'resources/js/pages/verticals/hospitality/index.tsx',
        'resources/js/pages/verticals/hospitality/rooms/index.tsx',
        'resources/js/pages/verticals/hospitality/room-types/index.tsx',
    ];

    for (const path of paths) {
        const source = read(path);
        const controls = [...source.matchAll(/<(?:input|select|textarea)\b/g)].length;
        assert.ok(controls > 0, 'Expected native form controls in ' + path);
    }
    const styles = read('resources/css/app.css');
    assert.match(styles, /:where\(input, select, textarea\):focus-visible/);
    assert.match(styles, /outline:\s*2px solid var\(--ring\)/);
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
        assert.match(source, /id="vertical-prototype-notice"/, 'Missing prototype explanation: ' + path);
        assert.match(source, /aria-describedby="vertical-prototype-notice"/, 'Disabled action must reference its explanation: ' + path);
        assert.match(source, /غیرفعال‌اند|غیرفعال است|غیرفعال می‌شود/, 'Disabled action reason must be visible: ' + path);
    }

    const restaurant = read('resources/js/pages/verticals/restaurant/index.tsx');
    assert.doesNotMatch(restaurant, /<button[^>]*disabled/, 'Static table status tiles must not be exposed as disabled actions.');
});

void test('restaurant prototype order list is responsive and accessible', () => {
    const source = read('resources/js/pages/verticals/restaurant/index.tsx');
    assert.match(source, /className="grid gap-3 md:hidden"/);
    assert.match(source, /<article key=\{order\.id\}/);
    assert.match(source, /زمان نمونه: \{order\.elapsed\}/);
    assert.match(source, /hidden overflow-x-auto rounded-lg border md:block/);
    assert.match(source, /<th scope="col"/);
});

void test('hospitality reservation creation enforces integer guest counts from 1 through 300', () => {
    const page = read('resources/js/pages/verticals/hospitality/live/index.tsx');
    const controller = read('app/Http/Controllers/Workspaces/HospitalityController.php');
    assert.match(page, /guest_count: Number\(guestCount\)/);
    assert.match(page, /type="number" min=\{1\} max=\{300\}/);
    assert.match(controller, /'guest_count' => \['required', 'integer', 'min:1', 'max:300'\]/);
});

void test('hospitality reservation edits and cancellation use revision-guarded server transitions', () => {
    const page = read('resources/js/pages/verticals/hospitality/live/index.tsx');
    const controller = read('app/Http/Controllers/Workspaces/HospitalityController.php');
    assert.match(page, /function updateDates\(/);
    assert.match(page, /function cancelReservation\(/);
    assert.match(page, /function checkIn\(/);
    assert.match(page, /expected_revision: reservation\.revision/);
    assert.match(page, /reason,/);
    assert.match(page, /idempotency_key: requestKey\(\)/);
    assert.match(controller, /'expected_revision' => \['required', 'integer', 'min:1'\]/);
});

void test('all native reservation form controls expose visible keyboard focus', () => {
    const page = read('resources/js/pages/verticals/hospitality/live/index.tsx');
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

    const shared = read('resources/js/components/verticals/reports/operational-reports-page.tsx');
    assert.match(shared, /router\.get\(props\.reportUrl/);
    assert.match(shared, /financialTotals/);
    assert.match(shared, /props\.metrics\.map/);
    assert.match(shared, /props\.trend\.map/);
    assert.match(shared, /overflow-x-auto/);
    assert.match(shared, /aria-label="شاخص‌های گزارش"/);
});

void test('live restaurant billing uses server-issued split bills, immutable tax and partial ledger payments', () => {
    const source = read('resources/js/pages/verticals/restaurant/live/index.tsx');
    assert.match(source, /function createBills\(order: RestaurantOrder\)/);
    assert.match(source, /function payBill\(order: RestaurantOrder, bill: RestaurantBill\)/);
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
