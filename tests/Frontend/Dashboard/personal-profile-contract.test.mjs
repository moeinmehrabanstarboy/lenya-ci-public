import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const read = (path) => readFile(new URL(path, import.meta.url), 'utf8');

const [dashboard, profileStyles, calendar] = await Promise.all([
    read('../../../resources/js/pages/dashboard.tsx'),
    read('../../../resources/css/dashboard-profile.css'),
    read('../../../resources/js/components/UserActivityCalendar.tsx'),
]);

void test('personal dashboard combines the authenticated profile with the original activity calendar', () => {
    assert.match(dashboard, /function PersonalProfileCard/);
    assert.match(dashboard, /auth\.user/);
    assert.match(dashboard, /email_verified_at/);
    assert.match(dashboard, /settings\/profile/);
    assert.match(dashboard, /<UserActivityCalendar/);
    assert.match(dashboard, /initialTimezone=\{userActivityTimezone/);
    assert.match(dashboard, /dashboard-profile-activity-grid/);
    assert.match(calendar, /const CalendarRange = 30 \| 90 \| 365/);
    assert.match(calendar, /currentStreak/);
    assert.match(calendar, /longestStreak/);
    assert.match(calendar, /activeDayPercentage/);
    assert.match(calendar, /dashboard\/activity\/day/);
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
