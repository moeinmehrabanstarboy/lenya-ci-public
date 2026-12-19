import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (...parts) => readFileSync(join(root, ...parts), 'utf8');

void test(
    'dashboard mounts a private activity calendar near its account overview',
    () => {
        const dashboard = read('resources/js/pages/dashboard.tsx');
        const component = read(
            'resources/js/components/UserActivityCalendar.tsx',
        );

        assert.match(dashboard, /<UserActivityCalendar/);
        assert.match(
            dashboard,
            /key=\{tenancy\.currentTenant\?\.id \?\? 'none'\}/,
        );
        assert.match(
            dashboard,
            /initialTimezone=\{userActivityTimezone/,
        );
        assert.ok(
            dashboard.indexOf('<UserActivityCalendar') <
                dashboard.indexOf('aria-label="خلاصه فضاهای کاری"'),
        );
        assert.match(component, /fetch\('\/dashboard\/activity\?/);
        assert.match(
            component,
            /fetch\('\/dashboard\/activity\/day\?/,
        );
        assert.match(
            component,
            /router\.patch\('\/dashboard\/activity\/timezone'/,
        );
    },
);

void test(
    'activity graph renders accessible Persian five-level calendar controls',
    () => {
        const component = read(
            'resources/js/components/UserActivityCalendar.tsx',
        );
        const controller = read(
            'app/Http/Controllers/UserActivity/UserActivityController.php',
        );
        const css = read('resources/css/user-activity-calendar.css');

        for (const level of [0, 1, 2, 3, 4]) {
            assert.match(component, /data-level=\{day\.level\}/);
            assert.match(
                css,
                new RegExp("data-level='" + level + "'"),
            );
        }

        assert.match(component, /fa-IR-u-ca-persian/);
        assert.match(component, /activityIntensityLabel/);
        assert.match(
            component,
            /function calendarLevel\(count: number, thresholds:/,
        );
        assert.ok(
            component.includes(
                'Math.floor((activeCounts.length - 1) * position)',
            ),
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
        assert.match(component, /en-u-ca-persian/);
        assert.match(component, /title=\{day\.inRange/);
        assert.match(component, /dir="ltr"/);
        assert.match(
            component,
            /aria-pressed=\{selectedDate === day\.date\}/,
        );
        assert.match(
            component,
            /onClick=\{\(\) => setSelectedDate\(day\.date\)\}/,
        );
        assert.match(css, /overflow-x: auto/);
        assert.match(css, /prefers-reduced-motion: reduce/);
    },
);

void test(
    'activity details omit audit IDs, metadata and financial fields',
    () => {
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

        assert.match(
            controller,
            /where\('user_id', \$user->getKey\(\)\)/,
        );
        assert.match(controller, /currentTenant->id\(\)/);
        assert.match(
            controller,
            /showDay\(Request \$request, CurrentTenant \$currentTenant\)/,
        );
        assert.match(controller, /where\('tenant_id', \$tenantId\)/);
        assert.match(
            calendarService,
            /where\('tenant_id', \$tenantId\)/,
        );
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
        assert.match(
            timezoneController,
            /\\DateTimeZone::ALL_WITH_BC/,
        );
        assert.match(
            streakCalculator,
            /new \\DateTimeImmutable\(\$today\)/,
        );
    },
);
