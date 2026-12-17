import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('user mission routes follow the dashboard verification policy and expose only user actions', () => {
    const routes = read('routes/web.php');
    const controller = read(
        'app/Http/Controllers/PlatformMissionsController.php',
    );

    assert.ok(routes.includes("$dashboardMiddleware = ['auth'];"));
    assert.ok(routes.includes("$dashboardMiddleware[] = 'verified';"));
    assert.ok(
        routes.includes(
            'Route::middleware($dashboardMiddleware)->group(function () {',
        ),
    );
    assert.ok(
        routes.includes(
            "Route::get('/missions', [PlatformMissionsController::class, 'index'])",
        ),
    );
    assert.ok(
        routes.includes(
            "Route::post('/missions/{mission}/submissions', [PlatformMissionsController::class, 'submit'])",
        ),
    );
    assert.ok(
        routes.includes(
            "Route::post('/rewards/{reward}/redemptions', [PlatformMissionsController::class, 'redeem'])",
        ),
    );
    assert.ok(controller.includes('$request->user()'));
    assert.ok(controller.includes('Str::uuid()'));
    assert.ok(controller.includes('Crypt::encryptString'));
    assert.ok(controller.includes("Storage::disk('local')->put"));
});

void test('manual mission evidence accepts bounded encrypted video formats', () => {
    const page = read('resources/js/pages/missions/index.tsx');
    const controller = read(
        'app/Http/Controllers/PlatformMissionsController.php',
    );
    const config = read('config/platform_missions.php');

    assert.ok(page.includes('.mp4,.webm,.mov'));
    assert.ok(controller.includes('evidence_video_max_kilobytes'));
    assert.ok(config.includes("'evidence_video_max_kilobytes' => 20480"));
    assert.ok(config.includes("'mp4', 'webm', 'mov'"));
});

void test('admin mission management remains behind the platform admin middleware', () => {
    const routes = read('routes/growth.php');
    const controller = read(
        'app/Http/Controllers/Growth/PlatformMissionsAdminController.php',
    );
    const submission = read(
        'app/Services/PlatformMissions/MissionSubmissionService.php',
    );

    assert.ok(
        routes.includes(
            "->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])",
        ),
    );
    assert.ok(
        routes.includes("[PlatformMissionsAdminController::class, 'review']"),
    );
    assert.ok(
        routes.includes(
            "[PlatformMissionsAdminController::class, 'adjustPoints']",
        ),
    );
    assert.ok(
        routes.includes(
            "[PlatformMissionsAdminController::class, 'downloadEvidence']",
        ),
    );
    assert.ok(submission.includes('mission.approved'));
    assert.ok(controller.includes('points.manually_adjusted'));
    assert.ok(controller.includes('mission.evidence_downloaded'));
});

void test('user portal exposes wallet, mission history, rewards and Jalali date formatting', () => {
    const page = read('resources/js/pages/missions/index.tsx');
    const controller = read(
        'app/Http/Controllers/PlatformMissionsController.php',
    );

    assert.ok(page.includes('موجودی قابل استفاده'));
    assert.ok(page.includes('تاریخچه مأموریت‌های من'));
    assert.ok(page.includes('فروشگاه پاداش‌ها'));
    assert.ok(page.includes('تاریخچه امتیازها'));
    assert.ok(page.includes("new Intl.DateTimeFormat('fa-IR-u-ca-persian'"));
    assert.ok(controller.includes("'missionHistory'"));
    assert.ok(controller.includes("'expired'"));
});

void test('points and evidence retention are scheduled and evidence is stored on the private local disk', () => {
    const provider = read('app/Providers/PlatformMissionsServiceProvider.php');
    const controller = read(
        'app/Http/Controllers/PlatformMissionsController.php',
    );
    const purge = read(
        'app/Console/Commands/PurgeExpiredPlatformMissionEvidence.php',
    );

    assert.ok(provider.includes('platform-missions:expire-points'));
    assert.ok(provider.includes('platform-missions:expire-reward-grants'));
    assert.ok(provider.includes('platform-missions:purge-expired-evidence'));
    assert.ok(controller.includes('platform-missions/evidence/'));
    assert.ok(controller.includes('Crypt::encryptString'));
    assert.ok(controller.includes("Storage::disk('local')->put"));
    assert.ok(
        read(
            'app/Http/Controllers/Growth/PlatformMissionsAdminController.php',
        ).includes('Crypt::decryptString'),
    );
    assert.ok(purge.includes("Storage::disk('local')->delete"));
});
