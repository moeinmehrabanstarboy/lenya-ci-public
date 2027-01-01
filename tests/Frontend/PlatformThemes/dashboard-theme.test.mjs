import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const read = (path) => readFileSync(fromRoot(path), 'utf8');

const service = read(
    '../../../app/Services/Backgrounds/DashboardThemeService.php',
);
const controller = read(
    '../../../app/Http/Controllers/Settings/DashboardThemePreferenceController.php',
);
const routes = read('../../../routes/settings.php');
const middleware = read(
    '../../../app/Http/Middleware/HandleInertiaRequests.php',
);
const component = read(
    '../../../resources/js/components/appearance-dashboard-background.tsx',
);
const appearance = read('../../../resources/js/pages/settings/appearance.tsx');
const experience = read(
    '../../../app/Services/LenyaClub/LenyaClubExperienceService.php',
);

void test('dashboard themes are a base account appearance feature, not a workspace entitlement', () => {
    assert.match(appearance, /<AppearanceDashboardBackground\s*\/>/);
    assert.match(
        middleware,
        /'dashboardThemeStore' => fn \(\) => \$user !== null && \$request->routeIs\('appearance\.edit'\)/,
    );
    assert.match(controller, /abort_unless\(\$user instanceof User, 403\)/);
    assert.match(controller, /\$themes->unlock\(\$user, \$data\['theme'\]\)/);
    assert.match(routes, /Route::middleware\(\['auth'\]\)->group/);
    assert.match(routes, /settings\/preferences\/dashboard-background\/unlock/);
    assert.match(
        routes,
        /settings\/preferences\/dashboard-background'.*DashboardThemePreferenceController/s,
    );
    assert.doesNotMatch(
        service,
        /CurrentTenant|EntitlementService|Subscription::/,
    );
});

void test('personal themes spend the same immutable points wallet used by Platform Missions and rewards', () => {
    assert.match(service, /PointsLedgerService \$points/);
    assert.match(service, /\$this->points->balance\(\$user\)/);
    assert.match(service, /\$this->points->debit\(/);
    assert.match(service, /'dashboard-theme-unlock:'\.\$themeKey/);
    assert.match(service, /DB::transaction\(/);
    assert.match(service, /'dashboard_themes_unlocked'/);
    assert.match(service, /'dashboard_theme'/);
    assert.match(component, /dashboardThemeStore/);
    assert.match(component, /store\.balance < theme\.cost/);
    assert.match(
        component,
        /\/settings\/preferences\/dashboard-background\/unlock/,
    );
});

void test('mission XP is independent from spendable Points and cannot be inferred from it', () => {
    assert.match(experience, /\$xp = \(int\) \$mission->xp_reward;/);
    assert.match(experience, /if \(\$xp < 1\) \{\s*return null;/);
    assert.doesNotMatch(experience, /\$mission->points_reward/);
    assert.match(experience, /awardMissionCompletion/);
    assert.match(
        service,
        /\$settings = DashboardBackgroundConfiguration::current\(\)/,
    );
    assert.match(
        service,
        /if \(\$selected === 'default'\) \{\s*return \$settings;/,
    );
});

void test('points mission center and assistant club show only their own reward type', () => {
    const pointsController = read(
        '../../../app/Http/Controllers/PlatformMissionsController.php',
    );
    const clubController = read(
        '../../../app/Http/Controllers/LenyaClubController.php',
    );
    assert.match(pointsController, /where\('points_reward', '>', 0\)/);
    assert.match(clubController, /where\('xp_reward', '>', 0\)/);
});

void test('the points wallet links directly to the account theme storefront and counts theme unlock spending', () => {
    const pointsController = read(
        '../../../app/Http/Controllers/PlatformMissionsController.php',
    );
    const missionsPage = read('../../../resources/js/pages/missions/index.tsx');
    assert.match(missionsPage, /href="\/settings\/appearance"/);
    assert.match(missionsPage, /مشاهده فروشگاه پوسته‌ها/);
    assert.match(pointsController, /'dashboard_theme_unlock'/);
});

void test('theme unlock is separate from XP progression and the global admin shader controls remain intact', () => {
    assert.match(service, /'cost' => 100/);
    assert.match(service, /'cost' => 250/);
    assert.match(service, /'cost' => 500/);
    assert.match(service, /'cost' => 1000/);
    assert.match(service, /DashboardBackgroundConfiguration::current\(\)/);
    assert.doesNotMatch(component, /\/admin\/growth\/backgrounds/);
});
