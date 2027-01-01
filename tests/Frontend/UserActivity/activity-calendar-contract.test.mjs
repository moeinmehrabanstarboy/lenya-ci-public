import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import * as ts from 'typescript';

const root = process.cwd();
const read = (...parts) => readFileSync(join(root, ...parts), 'utf8');

void test('dashboard mounts a private activity calendar near its account overview', () => {
    const dashboard = read('resources/js/pages/dashboard.tsx');
    const component = read('resources/js/components/UserActivityCalendar.tsx');

    assert.match(dashboard, /<UserActivityCalendar/);
    assert.match(dashboard, /key=\{tenancy\.currentTenant\?\.id \?\? 'none'\}/);
    assert.match(dashboard, /initialTimezone=\{userActivityTimezone/);
    assert.ok(
        dashboard.lastIndexOf('<UserActivityCalendar') <
            dashboard.lastIndexOf('<MostActiveWorkspaces'),
    );
    assert.match(component, /fetch\('\/dashboard\/activity\?/);
    assert.match(component, /fetch\(\s*'\/dashboard\/activity\/day\?/);
    assert.match(
        component,
        /router\.patch\(\s*'\/dashboard\/activity\/timezone'/,
    );
});

void test('activity graph renders accessible locale-aware five-level calendar controls', () => {
    const component = read('resources/js/components/UserActivityCalendar.tsx');
    const controller = read(
        'app/Http/Controllers/UserActivity/UserActivityController.php',
    );
    const css = read('resources/css/user-activity-calendar.css');
    const locale = read('resources/js/lib/locale.ts');

    for (const level of [0, 1, 2, 3, 4]) {
        assert.match(component, /data-level=\{day\.level\}/);
        assert.match(css, new RegExp("data-level='" + level + "'"));
    }

    assert.match(component, /calendarDateLabel/);
    assert.match(
        locale,
        /calendar: normalized === 'fa' \? 'persian' : 'gregory'/,
    );
    assert.match(component, /activityIntensityLabel/);
    assert.match(
        component,
        /className="uac-stats"\s+role="group"\s+aria-label=\{translate\(locale, 'activity\.stats\.aria'\)\}/,
    );
    assert.match(
        css,
        /\.uac-week-days\s*\{[\s\S]*?grid-template-rows:\s*repeat\(7, 24px\)/,
    );
    assert.match(
        css,
        /\.uac-day\s*\{[\s\S]*?width:\s*24px;[\s\S]*?height:\s*24px;/,
    );
    assert.match(
        component,
        /function calendarLevel\(\s*count:\s*number,\s*thresholds:/,
    );
    assert.ok(
        component.includes('Math.floor((activeCounts.length - 1) * position)'),
    );
    assert.ok(
        component.includes('quartile(0.25)') &&
            component.includes('quartile(0.5)') &&
            component.includes('quartile(0.75)'),
    );
    assert.match(component, /timeZone: event\.timezone/);
    assert.match(controller, /'timezone' => \$eventTimezone/);
    assert.match(controller, /limit\(100\)/);
    assert.match(controller, /private, no-store/);
    assert.match(component, /weekdayLabels\(locale\)/);
    assert.match(component, /localeDirection\(locale\)/);
    assert.match(component, /title=\{\s*day\.inRange/);
    assert.match(component, /dir="ltr"/);
    assert.match(component, /dir=\{direction\}/);
    assert.match(
        component,
        /aria-pressed=\{\s*selectedDate\s*===\s*day\.date\s*\}/,
    );
    assert.match(
        component,
        /onClick=\{\(\)\s*=>\s*\{\s*setFocusedDate\(day\.date\);\s*setSelectedDate\(day\.date\);\s*\}\}/,
    );
    assert.match(css, /overflow-x: auto/);
    assert.match(css, /prefers-reduced-motion: reduce/);
});

void test('activity details omit audit IDs, metadata and financial fields', () => {
    const controller = read(
        'app/Http/Controllers/UserActivity/UserActivityController.php',
    );
    const timezoneController = read(
        'app/Http/Controllers/UserActivity',
        'UpdateUserActivityTimezoneController.php',
    );
    const streakCalculator = read(
        'app/Services/UserActivity/ActivityStreakCalculator.php',
    );
    const calendarService = read(
        'app/Services/UserActivity/BuildUserActivityCalendar.php',
    );
    const activityRecorder = read(
        'app/Services/UserActivity/RecordUserActivityEvent.php',
    );
    const migration = read(
        'database/migrations',
        '2026_12_19_010000_create_user_activity_events_table.php',
    );

    assert.match(controller, /where\('user_id', \$user->getKey\(\)\)/);
    assert.match(controller, /currentTenant->id\(\)/);
    assert.match(
        controller,
        /showDay\(Request \$request, CurrentTenant \$currentTenant\)/,
    );
    assert.match(controller, /where\('tenant_id', \$tenantId\)/);
    assert.match(calendarService, /where\('tenant_id', \$tenantId\)/);
    assert.match(activityRecorder, /'tenant_id' => \$tenantId/);
    assert.match(migration, /foreignId\('tenant_id'\)/);
    assert.match(
        controller,
        /get\(\['event_key', 'occurred_at', 'timezone'\]\)/,
    );
    assert.doesNotMatch(
        controller,
        /subject_id|metadata|amount|customer|email/,
    );
    assert.match(timezoneController, /\\DateTimeZone::ALL_WITH_BC/);
    assert.match(streakCalculator, /new \\DateTimeImmutable\(\$today\)/);
});

void test('activity calendar messages and event labels exist in all supported locales', () => {
    const locale = read('resources/js/lib/locale.ts');
    const keys = [
        'activity.title',
        'activity.heading',
        'activity.description',
        'activity.stats.aria',
        'activity.stats.activeDays',
        'activity.stats.totalActivities',
        'activity.stats.currentStreak',
        'activity.stats.longestStreak',
        'activity.stats.currentMonth',
        'activity.stats.activePercentage',
        'activity.unit.days',
        'activity.calendar.title',
        'activity.calendar.totalCount',
        'activity.calendar.range.30',
        'activity.calendar.range.90',
        'activity.calendar.range.365',
        'activity.calendar.range.aria',
        'activity.calendar.aria',
        'activity.calendar.keyboardInstructions',
        'activity.calendar.loading',
        'activity.calendar.error',
        'activity.calendar.retry',
        'activity.calendar.setupRequired',
        'activity.calendar.outsideRange',
        'activity.calendar.intensity',
        'activity.calendar.noActivity',
        'activity.calendar.dayDescription',
        'activity.legend.less',
        'activity.legend.more',
        'activity.empty',
        'activity.details.title',
        'activity.details.close',
        'activity.details.loading',
        'activity.details.error',
        'activity.details.none',
        'activity.footnote.validActions',
        'activity.footnote.excludesViews',
        'activity.intensity.none',
        'activity.intensity.low',
        'activity.intensity.medium',
        'activity.intensity.high',
        'activity.intensity.veryHigh',
        'activity.category.finance',
        'activity.category.workspace',
        'activity.category.restaurant',
        'activity.category.gaming',
        'activity.category.manufacturing',
        'activity.category.projects',
        'activity.category.general',
        'activity.event.workspace.updated',
        'activity.event.workspace.archived',
        'activity.event.workspace.restored',
        'activity.event.workspace.organization.updated',
        'activity.event.workspace.role.created',
        'activity.event.workspace.role.deleted',
        'activity.event.workspace.member.added',
        'activity.event.workspace.member.updated',
        'activity.event.workspace.member.reactivated',
        'activity.event.workspace.member.removed',
        'activity.event.workspace.invitation.created',
        'activity.event.workspace.invitation.accepted',
        'activity.event.workspace.invitation.revoked',
        'activity.event.workspace.branch.created',
        'activity.event.workspace.branch.updated',
        'activity.event.workspace.branch.deleted',
        'activity.event.financial.transaction.recorded',
        'activity.event.financial.transaction.reversed',
        'activity.event.financial.account.created',
        'activity.event.financial.account.updated',
        'activity.event.financial.budget.created',
        'activity.event.financial.saving_goal.created',
        'activity.event.payroll.employee.created',
        'activity.event.payroll.contract.created',
        'activity.event.payroll.run.approved',
        'activity.event.tax_invoice.profile.saved',
        'activity.event.restaurant.order.created',
        'activity.event.restaurant.order.status_changed',
        'activity.event.restaurant.reservation.created',
        'activity.event.gaming.session.started',
        'activity.event.gaming.session.ended',
        'activity.event.manufacturing.production_order.created',
        'activity.event.manufacturing.production_order.status_changed',
        'activity.event.projects.project.created',
        'activity.event.projects.progress.submitted',
        'activity.event.projects.valuation.created',
    ];
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf(`    ${language}: {`);
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`    ${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of keys) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('activity calendar removes hard-coded Persian user-facing copy', () => {
    const component = read('resources/js/components/UserActivityCalendar.tsx');
    assert.doesNotMatch(component, /[\u0600-\u06FF]/);
    assert.doesNotMatch(
        component,
        /persianDateLabel|new Intl\.NumberFormat\('fa-IR'\)/,
    );
});

void test('legacy date formatters follow the application lang attribute globally', () => {
    const calendar = read('resources/js/lib/persian-calendar.js');
    const declarations = read('resources/js/lib/persian-calendar.d.ts');
    const blade = read('resources/views/app.blade.php');

    assert.ok(calendar.includes('document.documentElement?.lang'));
    assert.ok(calendar.includes("language === 'fa' ? 'persian' : 'gregory'"));
    assert.ok(
        calendar.includes(
            "export function formatPersianDate(value, timeZone = 'Asia/Tehran', locale)",
        ),
    );
    assert.ok(calendar.includes('export function formatPersianDateTime('));
    assert.ok(calendar.includes('locale,'));
    assert.ok(declarations.includes('locale?: string'));
    assert.ok(blade.includes("app()->getLocale() === 'fa' ? 'rtl' : 'ltr'"));
});

void test('activity calendar uses a single tab stop and announces its keyboard controls', () => {
    const component = read('resources/js/components/UserActivityCalendar.tsx');

    assert.match(component, /role="group"/);
    assert.match(component, /aria-describedby="uac-calendar-keyboard-help"/);
    assert.match(component, /activity\.calendar\.keyboardInstructions/);
    const dayButtonStart = component.indexOf('className="uac-day"');
    const dayButtonEnd = component.indexOf(
        'data-level={day.level}',
        dayButtonStart,
    );
    const dayButton = component.slice(dayButtonStart, dayButtonEnd);

    assert.notEqual(dayButtonStart, -1);
    assert.notEqual(dayButtonEnd, -1);
    assert.match(
        dayButton,
        /tabIndex=\{[\s\S]*calendarTabStopDate\s*===\s*day\.date[\s\S]*\?\s*0[\s\S]*:\s*-1/,
    );
    assert.match(
        dayButton,
        /onFocus=\{\(\)\s*=>\s*setFocusedDate\(day\.date\)\s*\}/,
    );
    assert.match(
        dayButton,
        /handleCalendarDayKeyDown\([\s\S]*event,[\s\S]*day\.date[\s\S]*\)/,
    );
    assert.match(
        component,
        /if \(event\.altKey \|\| event\.ctrlKey \|\| event\.metaKey\) return;/,
    );
    assert.match(
        component,
        /aria-keyshortcuts="ArrowLeft ArrowRight ArrowUp ArrowDown Home End"/,
    );
});

void test('UX131 keyboard fixture isolates the dashboard guide and preserves actionable Axe diagnostics', () => {
    const browserHarness = read('tests/Browser/UX131/ux131.browser.test.mjs');

    assert.ok(browserHarness.includes('lenya-contextual-guide-seen:dashboard'));
    assert.ok(browserHarness.includes('failure_summary: node.failureSummary'));
    assert.ok(
        browserHarness.includes(
            '.sort((left, right) => left.localeCompare(right))',
        ),
    );
});

void test('activity calendar keyboard movement respects locale weeks and date boundaries', async () => {
    const helperSource = read('resources/js/lib/activity-calendar-keyboard.ts');
    const transpiled = ts.transpileModule(helperSource, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(transpiled.outputText).toString('base64');
    const { getActivityCalendarKeyboardTarget } = await import(moduleUrl);
    const from = '2026-01-01';
    const to = '2027-12-31';
    const move = (key, locale = 'en', date = '2026-12-29') =>
        getActivityCalendarKeyboardTarget(date, key, locale, from, to);

    assert.equal(move('ArrowLeft'), '2026-12-22');
    assert.equal(move('ArrowRight'), '2027-01-05');
    assert.equal(move('ArrowUp'), '2026-12-28');
    assert.equal(move('ArrowDown'), '2026-12-30');
    assert.equal(move('Home'), '2026-12-28');
    assert.equal(move('End'), '2027-01-03');
    assert.equal(move('Home', 'fa'), '2026-12-26');
    assert.equal(move('End', 'fa'), '2027-01-01');
    assert.equal(
        getActivityCalendarKeyboardTarget(from, 'ArrowLeft', 'en', from, to),
        from,
    );
    assert.equal(
        getActivityCalendarKeyboardTarget(to, 'ArrowRight', 'en', from, to),
        to,
    );
    assert.equal(move('Escape'), null);
});

void test('dashboard activity calendar shares the Liquid Glass calendar surface', () => {
    const component = read('resources/js/components/UserActivityCalendar.tsx');
    const glass = read('resources/css/calendar-liquid-glass.css');

    assert.match(component, /className="uac-card"/);
    assert.match(glass, /\.uac-card\s*\{/);
    assert.match(glass, /\.uac-stat\s*\{/);
    assert.match(glass, /\.uac-range-picker/);
    assert.match(glass, /\.uac-day\[data-selected='true'\]/);
    assert.match(glass, /prefers-reduced-motion:\s*reduce/);
});

void test('activity metrics wrapper is neutral while each individual statistic remains glass', () => {
    const unifiedGlass = read('resources/css/liquid-glass-unified-surfaces.css');
    const dashboardGlass = read('resources/css/liquid-glass-dashboard.css');
    const genericStatSelector = "div[class*='-stat']:not([class*='-card'])";
    const excludedStatSelector = genericStatSelector + ':not(.uac-stats)';
    const selectorCount = unifiedGlass.split(genericStatSelector).length - 1;
    const excludedCount = unifiedGlass.split(excludedStatSelector).length - 1;

    assert.equal(selectorCount, 6, 'review each generic stat selector if the set changes');
    assert.equal(excludedCount, selectorCount, 'all generic stat surfaces must exclude the layout wrapper');

    const wrapperLayer = unifiedGlass.slice(
        unifiedGlass.lastIndexOf('/* Activity statistics wrapper is layout-only'),
    );
    for (const declaration of [
        '.dashboard-experience .uac-card > .uac-stats',
        'border: 0 !important;',
        'border-radius: 0 !important;',
        'background: transparent !important;',
        'background-image: none !important;',
        'box-shadow: none !important;',
        'backdrop-filter: none !important;',
        '.uac-stats::before',
        '.uac-stats::after',
        'content: none !important;',
        'display: none !important;',
    ]) {
        assert.ok(wrapperLayer.includes(declaration), 'missing neutral stats wrapper rule: ' + declaration);
    }

    const metricStart = dashboardGlass.indexOf('.dashboard-experience .uac-stat {');
    const metricEnd = dashboardGlass.indexOf('\\n}', metricStart);
    const metricRule = dashboardGlass.slice(metricStart, metricEnd);
    assert.ok(metricStart >= 0, 'individual activity metrics must retain their own glass rule');
    assert.match(metricRule, /background:\\s*linear-gradient/);
    assert.match(metricRule, /box-shadow:/);
    assert.match(metricRule, /backdrop-filter:\\s*blur/);
});

void test('activity days are arranged vertically within fixed-width week columns', () => {
    const css = read('resources/css/user-activity-calendar.css');
    const component = read('resources/js/components/UserActivityCalendar.tsx');
    const weekRule = css.match(/\\.uac-week\\s*\\{([\\s\\S]*?)\\}/)?.[1] ?? '';
    const daysRule = css.match(/\\.uac-week-days\\s*\\{([\\s\\S]*?)\\}/)?.[1] ?? '';
    const weeksRule = css.match(/\\.uac-weeks\\s*\\{([\\s\\S]*?)\\}/)?.[1] ?? '';

    assert.match(weekRule, /min-width:\\s*24px/);
    assert.match(weekRule, /grid-template-columns:\\s*24px/);
    assert.match(daysRule, /width:\\s*24px/);
    assert.match(daysRule, /grid-template-columns:\\s*24px/);
    assert.match(daysRule, /grid-template-rows:\\s*repeat\\(7, 24px\\)/);
    assert.match(daysRule, /grid-auto-flow:\\s*row/);
    assert.match(weeksRule, /grid-auto-columns:\\s*24px/);
    assert.match(weeksRule, /grid-auto-flow:\\s*column/);
    assert.match(component, /Array\\.from\\(\\{ length: 7 \\}, \\(_, row\\) =>/);
    assert.match(component, /className="uac-week-days"/);
    assert.match(component, /className="uac-day"/);
    assert.match(css, /\\.uac-calendar-scroll\\s*\\{[\\s\\S]*?overflow-x:\\s*auto/);
});

