import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (path) => readFileSync(path, 'utf8');

const wizard = read(
    'resources/js/pages/verticals/hospitality/reservations/create.tsx',
);
const controller = read(
    'app/Http/Controllers/Workspaces/HospitalityController.php',
);
const routes = read('routes/hospitality.php');
const operations = read(
    'resources/js/pages/verticals/hospitality/live/index.tsx',
);

await test('Hospitality exposes a dedicated wizard page under the existing workspace and branch middleware', () => {
    assert.match(
        routes,
        /Route::get\('\/reservations\/new', \[HospitalityController::class, 'reservationWizardPage'\]\)/,
    );
    assert.match(
        controller,
        /function reservationWizardPage\([\s\S]*?HospitalityService \$hospitality[\s\S]*?\$hospitality->reservationWizardData\(\$workspace, \$branch, \$request->user\(\)\)/,
    );
    assert.match(controller, /'verticals\/hospitality\/reservations\/create'/);
});

await test('wizard provides the five expected booking stages and a Persian date range calendar', () => {
    for (const label of [
        'تاریخ اقامت',
        'جزئیات اقامت',
        'رزروکننده',
        'بازبینی',
        'ثبت نهایی',
    ]) {
        assert.ok(wizard.includes(label), 'missing stage: ' + label);
    }

    assert.match(wizard, /PersianDateRangeCalendar/);
    assert.match(wizard, /persianToGregorianDate/);
    assert.match(wizard, /daysInPersianMonth/);
    assert.match(wizard, /date < today/);
    assert.match(wizard, /date > arrival/);
    assert.match(wizard, /nightsBetween/);
});

await test('capacity and rates come from the existing server availability endpoint', () => {
    assert.match(wizard, /fetch\([\s\S]*?base \+ '\/availability\?'/);
    assert.match(wizard, /arrival_date: arrivalDate/);
    assert.match(wizard, /departure_date: departureDate/);
    assert.match(wizard, /guest_count: String\(nextGuestCount\)/);
    assert.match(wizard, /bookableRooms\.map/);
    assert.match(wizard, /room\.rates\.map/);
});

await test('final creation reuses the existing reservation store contract and idempotency key', () => {
    assert.match(wizard, /router\.post\([\s\S]*?base \+ '\/reservations'/);
    assert.match(wizard, /idempotency_key: key/);
    assert.match(wizard, /deposit_financial_account_id/);
    assert.match(wizard, /onError: \(errors\)/);
    assert.match(wizard, /onSuccess: \(\) =>/);
    assert.doesNotMatch(wizard, /localStorage|sessionStorage/);
});

await test('primary reservations entry point opens the wizard and preserves the old form as a secondary fallback', () => {
    assert.match(operations, /href=\{base \+ '\/reservations\/new'\}/);
    assert.match(operations, /شروع رزرو مرحله‌ای/);
    assert.match(operations, /<details[\s\S]*?فرم تک‌صفحه‌ای قدیمی/);
});

await test('changing dates or guest count invalidates stale availability and loading state', () => {
    assert.match(
        wizard,
        /function chooseDate[\s\S]*?availabilitySequence\.current \+= 1;\s+setCheckingAvailability\(false\)/,
    );
    assert.match(
        wizard,
        /function changeGuestCount[\s\S]*?availabilitySequence\.current \+= 1;\s+setCheckingAvailability\(false\)/,
    );
});

await test('review presents the price estimate on all viewports and defers the final amount to the server', () => {
    assert.match(wizard, /جزئیات مبلغ اقامت/);
    assert.match(wizard, /مبلغ تخمینی کل/);
    assert.match(
        wizard,
        /مبلغ نهایی، مالیات و قواعد\\s+گردکردن ارز هنگام ثبت رزرو\\s+دوباره در سرور محاسبه و\\s+اعتبارسنجی می‌شوند/,
    );
    assert.match(wizard, /این مبلغ برآورد رابط کاربری است/);
    assert.match(
        wizard,
        /مبلغ قطعی هنگام\\s+ثبت دوباره در سرور محاسبه می‌شوند/,
    );
});

await test('the idempotency key is reused only for an identical submission payload', () => {
    assert.match(
        wizard,
        /idempotencyAttempt\.current\?\.fingerprint === fingerprint/,
    );
    assert.match(
        wizard,
        /idempotencyAttempt\.current = \{ fingerprint, key \}/,
    );
});

await test('only rooms with at least one valid rate for the selected stay are selectable', () => {
    assert.match(
        wizard,
        /availability\?\.rooms\.filter\(\(room\) => room\.rates\.length > 0\)/,
    );
    assert.match(wizard, /bookableRooms\.find/);
    assert.match(wizard, /bookableRooms\.map/);
});

await test('calendar controls announce selection and the current day accessibly', () => {
    assert.match(wizard, /aria-current/);
    assert.match(wizard, /aria-pressed/);
    assert.match(wizard, /aria-label="مراحل ثبت رزرو"/);
});

await test('Jalali calendar reads blocked nights from the branch-scoped calendar endpoint', () => {
    assert.match(
        routes,
        /Route::get\('\/availability\/calendar', \[HospitalityController::class, 'availabilityCalendar'\]\)/,
    );
    assert.match(
        wizard,
        /new URLSearchParams\(\{[\s\S]*?start_date: startDate[\s\S]*?end_date: endDate[\s\S]*?guest_count: String\(guestCount\)/,
    );
    assert.match(wizard, /fetch\(base \+ '\/availability\/calendar\?'/);
    assert.match(wizard, /setBlockedDates\(new Set\(payload\.blockedDates/);
    assert.match(wizard, /blockedDates\.has\(date\)/);
    assert.match(wizard, /blockedDate >= arrival[\s\S]*?blockedDate < date/);
    assert.match(wizard, /disabled=\{isPast \|\| isBlocked\}/);
});

await test('a blocked night may still be selected as the checkout date when prior stay nights are available', () => {
    assert.match(
        wizard,
        /const isSelectingDeparture = Boolean\([\s\S]*?date > arrival/,
    );
    assert.match(
        wizard,
        /const isBlocked = isSelectingDeparture[\s\S]*?blockedNightInCandidateStay[\s\S]*?: isNightBlocked/,
    );
});

await test('wizard receives only the minimal branch-scoped page data it needs', () => {
    const service = read('app/Services/Hospitality/HospitalityService.php');

    assert.match(
        controller,
        /reservationWizardData\(\$workspace, \$branch, \$request->user\(\)\)/,
    );
    assert.match(
        service,
        /public function reservationWizardData\([\s\S]*?'financialAccounts' => \$financialAccounts/,
    );
});

await test('the date range uses the workspace timezone rather than a fixed timezone', () => {
    assert.match(wizard, /timezone=\{workspace\.timezone\}/);
    assert.doesNotMatch(wizard, /Asia\/Tehran/);
});

await test('stage content transitions are animated and respect reduced-motion preferences', () => {
    const styles = read(
        'resources/js/pages/verticals/hospitality/reservations/create.css',
    );

    assert.match(wizard, /key=\{step\}/);
    assert.match(wizard, /hospitality-reservation-step/);
    assert.match(wizard, /stepRegionRef\.current\?\.focus\(\)/);
    assert.match(wizard, /ref=\{stepRegionRef\}/);
    assert.match(wizard, /tabIndex=\{-1\}/);
    assert.match(styles, /hospitality-reservation-step-enter/);
    assert.match(styles, /prefers-reduced-motion:\s*reduce/);
});

await test('availability is checked before entering stay details and refreshed for a changed guest count', () => {
    assert.match(
        wizard,
        /async function loadAvailability\([\s\S]*?nextGuestCount = guestCount/,
    );
    assert.match(wizard, /guest_count: String\(nextGuestCount\)/);
    assert.match(wizard, /const loaded = await loadAvailability\(\)/);
    assert.match(wizard, /void loadAvailability\(bounded\)/);
});
