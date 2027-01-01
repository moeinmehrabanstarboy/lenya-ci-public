import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const read = (path) => readFile(new URL(path, import.meta.url), 'utf8');

const [dashboard, profileStyles, calendar, dashboardLayoutBuilderSource] =
    await Promise.all([
        read('../../../resources/js/pages/dashboard.tsx'),
        read('../../../resources/css/dashboard-profile.css'),
        read('../../../resources/js/components/UserActivityCalendar.tsx'),
        read(
            '../../../resources/js/components/dashboard/dashboard-layout-builder.tsx',
        ),
    ]);

void test('personal dashboard combines the authenticated profile with the original activity calendar', () => {
    assert.match(dashboard, /function PersonalProfileCard/);
    assert.match(dashboard, /auth\.user/);
    assert.match(dashboard, /email_verified_at/);
    assert.match(dashboard, /settings\/profile/);
    assert.match(dashboard, /<UserActivityCalendar/);
    assert.match(dashboard, /initialTimezone=\{userActivityTimezone/);
    assert.match(dashboard, /<DashboardLayoutBuilder/);
    assert.match(
        dashboardLayoutBuilderSource,
        /className="dashboard-layout-grid"/,
    );
    assert.match(calendar, /type CalendarRange = 30 \| 90 \| 365/);
    assert.match(calendar, /currentStreak/);
    assert.match(calendar, /longestStreak/);
    assert.match(calendar, /activeDayPercentage/);
    assert.match(calendar, /dashboard\/activity\/day/);
});

void test('profile card and UAC card share dashboard ordering and visibility lifecycle', () => {
    assert.match(
        dashboard,
        /className="dashboard-profile-card"[\s\S]*?data-dashboard-reveal/,
    );
    assert.match(
        calendar,
        /className="uac-card"[\s\S]*?data-dashboard-reveal/,
    );
    assert.match(
        dashboard,
        /id: 'profile-card'[\s\S]*?<PersonalProfileCard/,
    );
    assert.match(
        dashboard,
        /id: 'activity-calendar'[\s\S]*?<UserActivityCalendar/,
    );
    assert.match(
        dashboardLayoutBuilderSource,
        /data-dashboard-layout-widget=\{item\.id\}/,
    );
    assert.match(dashboardLayoutBuilderSource, /draggable=\{!saving\}/);
    assert.match(dashboardLayoutBuilderSource, /const moveBy =/);
    assert.match(
        dashboard,
        /root\.querySelectorAll<HTMLElement>\([\s\S]*?\[data-dashboard-reveal\]:not\(\.is-dashboard-visible\)/,
    );
    assert.match(
        dashboard,
        /new MutationObserver\(scheduleObserveNewItems\)/,
    );
    assert.match(
        dashboard,
        /element\.classList\.add\('is-dashboard-visible'\)/,
    );
});

void test('dashboard insights, completed mission achievements and active workspaces use data props', () => {
    assert.match(dashboard, /mostActiveWorkspaces/);
    assert.match(dashboard, /dashboardInsights/);
    assert.match(dashboard, /achievements/);
    assert.match(dashboard, /function MostActiveWorkspaces/);
    assert.match(dashboard, /function DashboardInsights/);
    assert.match(dashboard, /buildShortcutGroups/);
    assert.match(dashboard, /function QuickAccess/);
    assert.match(dashboard, /selectedAchievementId/);
    assert.match(profileStyles, /prefers-reduced-motion:\s*reduce/);
    assert.match(profileStyles, /@media \(max-width: 480px\)/);
});

void test('dashboard excludes GitHub README, repositories and project activity content', () => {
    assert.doesNotMatch(
        dashboard,
        /github\.com\/|README\.md|repositories|GitHub Activity Feed/i,
    );
});

const [
    dashboardLayoutBuilder,
    dashboardLayoutStyles,
    dashboardPreferences,
    dashboardLayoutController,
    dashboardLayoutRoutes,
    dashboardLocale,
] = await Promise.all([
    read(
        '../../../resources/js/components/dashboard/dashboard-layout-builder.tsx',
    ),
    read('../../../resources/css/dashboard-experience.css'),
    read('../../../app/Services/UserPreferences/UserPreferenceService.php'),
    read(
        '../../../app/Http/Controllers/Settings/UpdateDashboardLayoutPreferenceController.php',
    ),
    read('../../../routes/settings.php'),
    read('../../../resources/js/lib/locale.ts'),
]);

void test('personal dashboard layout is persisted per account with keyboard alternatives', () => {
    assert.match(dashboard, /<DashboardLayoutBuilder/);
    assert.match(
        dashboard,
        /initialLayout=\{uxPreferences\?\.dashboardLayout\}/,
    );
    assert.match(dashboardLayoutBuilder, /router\.patch\(/);
    assert.match(
        dashboardLayoutBuilder,
        /settings\/preferences\/dashboard-layout/,
    );
    assert.match(dashboardLayoutBuilder, /const moveBy\s*=\s*\(/);
    assert.match(
        dashboardLayoutBuilder,
        /aria-keyshortcuts="ArrowUp ArrowDown"/,
    );
    assert.match(dashboardLayoutBuilder, /event\.key === 'ArrowUp'/);
    assert.match(dashboardLayoutBuilder, /event\.key === 'ArrowDown'/);
    assert.match(dashboardLayoutBuilder, /draggable/);
    assert.match(
        dashboardLayoutBuilder,
        /profile-card[\s\S]*?activity-calendar[\s\S]*?onboarding-checklist/,
    );
    assert.match(dashboardLayoutBuilder, /normalizeDashboardLayout/);
    assert.match(dashboardLayoutBuilder, /DEFAULT_DASHBOARD_LAYOUT/);
    assert.match(dashboardLayoutBuilder, /activeProfileId/);
    assert.match(dashboardLayoutBuilder, /addProfile/);
    assert.match(dashboardLayoutBuilder, /deleteActiveProfile/);
    assert.match(dashboardLayoutBuilder, /MAX_LAYOUT_PROFILES = 5/);
    assert.match(dashboardLayoutBuilder, /dashboard\.layout\.profileCreate/);
    assert.match(dashboardLayoutBuilder, /dashboard\.layout\.profileDelete/);
    assert.match(dashboardPreferences, /DASHBOARD_LAYOUT_MAX_PROFILES = 5/);
    assert.match(dashboardPreferences, /DASHBOARD_LAYOUT_WIDGETS/);
    assert.match(dashboardPreferences, /DASHBOARD_LAYOUT_HIDEABLE_WIDGETS/);
    assert.match(
        dashboardPreferences,
        /'dashboard_layout' => \$this->isValidDashboardLayout\(\$value\)/,
    );
    assert.match(
        dashboardLayoutController,
        /UserPreferenceService::DASHBOARD_LAYOUT_WIDGETS/,
    );
    assert.match(
        dashboardLayoutRoutes,
        /settings\/preferences\/dashboard-layout/,
    );
    assert.match(dashboardLayoutStyles, /\.dashboard-layout-grid/);
    assert.match(
        dashboardLayoutStyles,
        /@media \(prefers-reduced-motion: reduce\)/,
    );
    assert.equal(
        (dashboardLocale.match(/'dashboard\.layout\.widget\.profile':/g) ?? [])
            .length,
        5,
        'dashboard layout widget labels must exist in all supported locales',
    );
});


void test('achievement controls keep visible text in their accessible name', () => {
    const start = dashboard.indexOf('className="dashboard-achievement"');
    const end = dashboard.indexOf('</button>', start);
    assert.ok(start >= 0 && end > start);

    const control = dashboard.slice(start, end);
    assert.match(control, /<strong>\{achievement\.title\}<\/strong>/);
    assert.match(control, /aria-pressed=/);
    assert.doesNotMatch(control, /aria-label=/);
});
