import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const root = process.cwd();
const read = (path) => readFileSync(join(root, path), 'utf8');

function sourceFiles(directory) {
    return readdirSync(join(root, directory), { withFileTypes: true }).flatMap(
        (entry) => {
            const path = join(directory, entry.name);
            if (entry.isDirectory()) return sourceFiles(path);
            return /\.(?:tsx|jsx)$/.test(entry.name) ? [path] : [];
        },
    );
}

await test('the shared Input routes every date and time field through the Persian picker', () => {
    const input = read('resources/js/components/ui/input.tsx');
    const picker = read('resources/js/components/ui/persian-date-picker.tsx');

    assert.match(input, /type === 'date'/);
    assert.match(input, /type === 'datetime-local'/);
    assert.match(input, /type === 'time'/);
    assert.match(
        picker,
        /type PersianInputType = 'date' \| 'datetime-local' \| 'time'/,
    );
    assert.match(picker, /type === 'date'/);
    assert.match(picker, /type === 'time'/);

    assert.match(input, /<PersianDateInput/);
    assert.match(picker, /فروردین/);
    assert.match(picker, /شنبه/);
    assert.match(
        picker,
        /aria-haspopup=\{readOnly \|\| disabled \? undefined : 'dialog'\}/,
    );
    assert.match(picker, /role="dialog"/);
    assert.match(picker, /type="hidden"/);
    assert.match(picker, /parsePersianDateInput/);
    assert.match(picker, /formatPersianDateInput/);
    assert.match(picker, /min=\{min\}/);
    assert.match(picker, /max=\{max\}/);
    assert.match(picker, /toPersianDigits\(day\)/);
});

await test('Data Exchange date range uses the Persian date input for both bounds', () => {
    const page = read('resources/js/pages/workspaces/data-exchange/index.tsx');

    assert.match(
        page,
        /import \{ PersianDateInput \} from '@\/components\/ui\/persian-date-picker'/,
    );
    assert.equal(
        (page.match(/<PersianDateInput\b(?=[^>]*\btype="date")[^>]*>/gs) ?? [])
            .length,
        2,
    );
    assert.match(page, /placeholder="۱۴۰۵\/۰۱\/۰۱"/);
    assert.doesNotMatch(page, /<input[^>]*type="date"/);
});

await test('application locale and document language default to Persian Iran', () => {
    const config = read('config/app.php');
    const env = read('.env.example');
    const blade = read('resources/views/app.blade.php');

    assert.match(config, /'locale' => env\('APP_LOCALE', 'fa'\)/);
    assert.match(env, /^APP_LOCALE=fa$/m);
    assert.match(blade, /\['fa' => 'fa-IR', 'zh' => 'zh-CN'/);
    assert.match(
        blade,
        /\[app\(\)->getLocale\(\)\] \?\? app\(\)->getLocale\(\)/,
    );
    assert.match(blade, /app\(\)->getLocale\(\) === 'fa' \? 'rtl' : 'ltr'/);
});

await test('Growth date and time fields use the shared Persian Input control', () => {
    const campaigns = read(
        'resources/js/pages/admin/growth/campaigns/index.tsx',
    );
    const dashboard = read('resources/js/pages/admin/growth/dashboard.tsx');
    const leads = read('resources/js/pages/admin/growth/leads/index.tsx');

    for (const page of [campaigns, dashboard, leads]) {
        assert.match(
            page,
            /import \{ Input \} from '@\/components\/ui\/input'/,
        );
    }

    assert.equal((campaigns.match(/<Input\s+type="date"/g) ?? []).length, 2);
    assert.equal(
        (campaigns.match(/<Input\s+required\s+type="date"/g) ?? []).length,
        1,
    );
    assert.equal((dashboard.match(/<Input\s+type="date"/g) ?? []).length, 2);
    assert.equal(
        (leads.match(/<Input\s+type="datetime-local"/g) ?? []).length,
        2,
    );
});

await test('all frontend page and component date/time inputs use the shared control', () => {
    const directories = [
        'resources/js/pages',
        'resources/js/components',
        'resources/js/layouts',
    ];
    const rawInput =
        /<input(?=[^>]*\btype\s*=\s*['"](?:date|datetime-local|time)['"])[^>]*>/gs;
    const matches = [];

    for (const directory of directories) {
        for (const path of sourceFiles(directory)) {
            const source = read(path);
            const found = source.match(rawInput);
            if (found) matches.push({ path, inputs: found.length });
        }
    }

    assert.deepEqual(matches, []);
});

await test('the personal finance calendar uses Persian months and ISO boundaries', () => {
    const page = read(
        'resources/js/pages/verticals/personal-finance/calendar/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/PersonalFinance/PersonalFinanceCalendarController.php',
    );
    const calendar = read('app/Support/Calendar/PersianCalendar.php');

    assert.match(page, /personalFinance\.reports\.month\./);
    assert.match(page, /calendar: locale === 'fa' \\? 'persian' : 'gregory'/);
    assert.match(page, /new Intl\.NumberFormat\('fa-IR'\)\.format\(year\)/);
    assert.match(page, /daysInPersianMonth/);
    assert.match(page, /persianToGregorianDate/);
    assert.match(
        page,
        /function shiftMonth\(month: string, offset: number, locale: Locale\)/,
    );
    assert.match(page, /navigate\(shiftMonth\(month, -1, locale\)\)/);
    assert.match(page, /navigate\(shiftMonth\(month, 1, locale\)\)/);
    assert.match(calendar, /fa_IR@calendar=persian/);
    assert.match(controller, /monthBoundsForKey/);
    assert.match(controller, /->utc\(\)/);
    assert.match(controller, /'month' => \['nullable', 'regex:/);
});

await test('high-visibility date activity uses the active locale date formatter', () => {
    const security = read('resources/js/pages/settings/security.tsx');
    const project = read('resources/js/pages/workspaces/projects/show.tsx');
    const manufacturing = read(
        'resources/js/pages/workspaces/manufacturing/order.tsx',
    );
    const loyalty = read('resources/js/pages/workspaces/loyalty/member.tsx');
    const hospitality = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );
    const gaming = read(
        'resources/js/pages/verticals/gaming/reservations/index.tsx',
    );
    const manufacturingOrder = read(
        'resources/js/pages/workspaces/manufacturing/order.tsx',
    );

    assert.match(hospitality, /getTehranTodayGregorianDate\(\)/);
    assert.match(
        hospitality,
        /formatPersianDate\(\s*reservation\.arrival_date\s*,?\s*\)/,
    );
    assert.match(
        hospitality,
        /formatPersianDateTime\(\s*stay\.checked_in_at\s*,?\s*\)/,
    );
    assert.match(gaming, /getTehranTodayGregorianDate\(\)/);
    assert.match(manufacturingOrder, /getTehranNowDateTime\(\)/);

    assert.match(
        security,
        /formatLocaleDateTime\(\s*session\.lastActiveAt,\s*locale,?\s*\)/,
    );
    assert.match(project, /formatPersianDate\(\s*project\.starts_on\s*,?\s*\)/);
    assert.match(
        project,
        /formatPersianDateTime\(\s*change\.created_at\s*,?\s*\)/,
    );
    assert.match(
        manufacturing,
        /formatPersianDateTime\(\s*event\.occurred_at\s*,?\s*\)/,
    );
    assert.match(
        loyalty,
        /formatPersianDateTime\(\s*entry\.occurred_at\s*,?\s*\)/,
    );
});

await test('read-only Persian date inputs cannot open or change the calendar', () => {
    const picker = read('resources/js/components/ui/persian-date-picker.tsx');

    assert.match(picker, /if \(!disabled && !readOnly\) setOpen\(true\)/);
    assert.match(picker, /disabled=\{disabled \|\| readOnly\}/);
    assert.match(picker, /tabIndex=\{disabled \|\| readOnly \? -1 : 0\}/);
    assert.match(
        picker,
        /aria-haspopup=\{readOnly \|\| disabled \? undefined : 'dialog'\}/,
    );
    assert.match(picker, /if \(disabled \|\| readOnly\) setOpen\(false\)/);
    assert.match(
        picker,
        /if\s*\(\s*!open\s*\|\|\s*disabled\s*\|\|\s*readOnly\s*\|\|\s*calendarPresentation === 'modal'\s*\)\s*return/,
    );
    assert.match(picker, /open && !disabled && !readOnly && \(/);
    assert.match(picker, /aria-expanded=\{open && !disabled && !readOnly\}/);
});

await test('Persian date and time inputs keep canonical ISO form values', () => {
    const picker = read('resources/js/components/ui/persian-date-picker.tsx');

    assert.match(picker, /name=\{name\}/);
    assert.match(picker, /value=\{currentValue\}/);
    assert.match(picker, /normalizeTimeInput\(currentValue\)\s*\?\?\s*''/);
    assert.match(
        picker,
        /const nextTime = pendingTime \|\| '00:00'[\s\S]*nextDate\s*\+\s*'T'\s*\+\s*nextTime/,
    );
    assert.match(picker, /const normalized = normalizeTimeInput\(next\)/);
    assert.match(picker, /onValueChange\(normalized\)/);
});

await test('shared Persian date fields open a centered, dimmed modal by default', () => {
    const picker = read('resources/js/components/ui/persian-date-picker.tsx');
    const cheques = read('resources/js/pages/workspaces/cheques/index.tsx');
    const payrollTimeEntries = read(
        'resources/js/pages/workspaces/payroll/time-entries/index.tsx',
    );

    assert.ok(picker.includes('createPortal('));
    assert.ok(picker.includes('data-slot="persian-date-calendar-overlay"'));
    assert.ok(picker.includes('fixed inset-0 z-[120]'));
    assert.ok(picker.includes('backdrop-blur-[10px]'));
    assert.ok(picker.includes('persian-date-calendar--glass'));
    assert.ok(picker.includes('persian-date-calendar-grid'));
    assert.ok(picker.includes('persian-date-calendar-footer'));
    assert.ok(
        read('resources/css/app.css').includes(
            "@import './calendar-liquid-glass.css';",
        ),
    );
    assert.ok(
        picker.includes(
            "aria-modal={presentation === 'modal' ? true : undefined}",
        ),
    );
    assert.ok(picker.includes('onTransitionEnd'));
    assert.match(
        payrollTimeEntries,
        /import \{ PersianDateInput \} from '@\/components\/ui\/persian-date-picker'/,
    );
    assert.match(
        payrollTimeEntries,
        /<PersianDateInput\s+required\s+type="date"/,
    );
    assert.doesNotMatch(payrollTimeEntries, /calendarPresentation="popover"/);
    assert.ok(picker.includes("calendarPresentation?: 'popover' | 'modal'"));
    const timeField = picker.slice(
        picker.indexOf('function PersianTimeField('),
        picker.indexOf('function PersianDateField('),
    );
    const dateField = picker.slice(
        picker.indexOf('function PersianDateField('),
        picker.indexOf('export function PersianDateInput('),
    );
    assert.doesNotMatch(timeField, /calendarPresentation/);
    assert.match(dateField, /calendarPresentation = 'modal'/);
    assert.match(picker, /calendarPresentation = 'modal',\s*onChange/);
    assert.match(
        picker,
        /window\.matchMedia\('\(prefers-reduced-motion: reduce\)'\)\.matches/,
    );
    assert.ok(picker.includes('motion-reduce:transition-none'));
    assert.match(
        picker,
        /event\.shiftKey &&\s*\(document\.activeElement === first \|\|\s*document\.activeElement === dialogRef\.current\)/,
    );
    assert.equal(
        (cheques.match(/calendarPresentation="modal"/g) ?? []).length,
        2,
    );
});

await test('date controls use Gregorian browser inputs for LTR locales and preserve the Persian picker for fa', () => {
    const picker = read('resources/js/components/ui/persian-date-picker.tsx');

    assert.ok(picker.includes("locale !== 'fa'"));
    assert.match(picker, /lang=\{locale\}/);
    assert.match(picker, /dir="ltr"/);
    assert.match(picker, /type=\{type\}/);
    assert.match(picker, /if \(type === 'date'\)/);
    assert.match(picker, /formatPersianDateInput/);
    assert.match(picker, /formatPersianTimeInput/);
});

await test('Persian locale is the only locale that receives the Solar Hijri date picker', () => {
    const picker = read('resources/js/components/ui/persian-date-picker.tsx');
    const locale = read('resources/js/lib/locale.ts');
    const calendar = read('resources/js/lib/persian-calendar.js');

    assert.match(picker, /if \(locale !== 'fa'\)/);
    assert.match(picker, /lang=\{locale\}/);
    assert.match(
        locale,
        /calendar: normalized === 'fa' \? 'persian' : 'gregory'/,
    );
    assert.match(calendar, /language === 'fa' \? 'persian' : 'gregory'/);
    assert.match(calendar, /document\.documentElement\?\.lang/);
});

await test('payroll and reservation date-time displays follow the active interface locale', () => {
    const payrollCorrections = read(
        'resources/js/pages/workspaces/payroll/corrections/index.tsx',
    );
    const payrollSlip = read(
        'resources/js/pages/workspaces/payroll/slips/show.tsx',
    );
    const restaurantReservations = read(
        'resources/js/pages/verticals/restaurant/reservations/index.tsx',
    );
    const gamingReservations = read(
        'resources/js/pages/verticals/gaming/reservations/index.tsx',
    );

    assert.match(
        payrollCorrections,
        /formatPersianDateTime\(value, props\.workspace\.timezone\)/,
    );
    assert.match(payrollSlip, /formatPersianDateTime\(value, timezone\)/);
    assert.match(
        restaurantReservations,
        /formatPersianDateTime\(date\.toISOString\(\), timezone\)/,
    );
    assert.match(
        gamingReservations,
        /formatPersianDateTime\(date\.toISOString\(\), timezone\)/,
    );

    for (const source of [
        payrollCorrections,
        payrollSlip,
        restaurantReservations,
        gamingReservations,
    ]) {
        assert.doesNotMatch(source, /new Intl\.DateTimeFormat\('fa-IR/);
    }
});

await test('operational report audit timestamps use the active locale and browser timezone', () => {
    const reports = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );

    assert.match(
        reports,
        /import \{ formatPersianDateTime \} from '@\/lib\/persian-calendar';/,
    );
    assert.match(
        reports,
        /Intl\.DateTimeFormat\(\)\.resolvedOptions\(\)\.timeZone \|\| 'UTC'/,
    );
    assert.match(reports, /formatEventDateTime\(\s*session\.endedAt,?\s*\)/);
    assert.match(reports, /formatEventDateTime\(\s*event\.occurredAt,?\s*\)/);
    assert.doesNotMatch(reports, /toLocaleString\(\s*'fa-IR'/);
});

void test('shared calendar modal uses the Liquid Glass visual layer without changing its modal contract', () => {
    const picker = read('resources/js/components/ui/persian-date-picker.tsx');
    const glass = read('resources/css/calendar-liquid-glass.css');

    assert.match(picker, /data-slot="persian-date-calendar-overlay"/);
    assert.match(
        picker,
        /data-slot="persian-date-calendar"[\s\S]*?persian-date-calendar--glass/,
    );
    assert.match(
        picker,
        /fixed inset-0 z-\[120\] flex items-center justify-center/,
    );
    assert.match(glass, /\[data-slot='persian-date-calendar-overlay'\]/);
    assert.match(glass, /backdrop-filter:\s*blur\(10px\)/);
    assert.match(glass, /persian-date-calendar--glass::before/);
    assert.match(glass, /prefers-reduced-motion:\s*reduce/);
});
