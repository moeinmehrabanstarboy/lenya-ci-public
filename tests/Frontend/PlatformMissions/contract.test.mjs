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

    assert.ok(page.includes("['.mp4', '.webm', '.mov']"));
    assert.ok(page.includes("evidenceTypes.includes('image')"));
    assert.ok(page.includes("evidenceTypes.includes('video')"));
    assert.ok(page.includes('fileAccept'));
    assert.ok(controller.includes('evidence_video_max_kilobytes'));
    assert.ok(config.includes("'evidence_video_max_kilobytes' => 20480"));
    assert.ok(config.includes("'mp4', 'webm', 'mov'"));
});

void test('admins can define clear mission steps, evidence prompts and accepted proof channels', () => {
    const page = read('resources/js/pages/admin/missions/index.tsx');
    const admin = read(
        'app/Http/Controllers/Growth/PlatformMissionsAdminController.php',
    );
    const userPage = read('resources/js/pages/missions/index.tsx');
    const userController = read(
        'app/Http/Controllers/PlatformMissionsController.php',
    );

    assert.ok(page.includes('راهنمای مرحله‌به‌مرحله برای کاربر'));
    assert.ok(page.includes('عنوان مدرکی که از کاربر می‌خواهید'));
    assert.ok(page.includes('راهنمای مدرک برای کاربر'));
    assert.ok(page.includes('EvidenceTypePicker'));
    assert.ok(admin.includes("'evidence_types.*'"));
    assert.ok(admin.includes('buildMissionRequirements'));
    assert.ok(userPage.includes('روش انجام مأموریت'));
    assert.ok(userPage.includes('mission.requirements?.evidence_title'));
    assert.ok(userPage.includes('mission.requirements?.evidence_hint'));
    assert.ok(userController.includes('$acceptedEvidenceTypes'));
    assert.ok(
        userController.includes(
            'نوع فایل انتخاب‌شده برای این مأموریت پذیرفته نمی‌شود',
        ),
    );
});

void test('reward target plan is not hardcoded to Business and is explained to administrators', () => {
    const admin = read(
        'app/Http/Controllers/Growth/PlatformMissionsAdminController.php',
    );
    const redemption = read(
        'app/Services/PlatformMissions/RewardRedemptionService.php',
    );
    const page = read('resources/js/pages/admin/missions/index.tsx');

    assert.ok(
        admin.includes("where('is_active', true)->whereHas('entitlements')"),
    );
    assert.ok(!admin.includes("where('code', 'business')"));
    assert.ok(!admin.includes("$plan->code !== 'business'"));
    assert.ok(!redemption.includes("$plan->code !== 'business'"));
    assert.ok(page.includes('پلن هدف سطح امکاناتی است'));
    assert.ok(page.includes('reward.data.target_plan_id'));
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

void test('Start Club campaign explains that the route has no deadline but points keep platform expiry policy', () => {
    const page = read('resources/js/pages/missions/index.tsx');
    const config = read('config/platform_missions.php');

    assert.ok(page.includes('این مسیر ضرب‌الاجل یا ورود روزانه اجباری ندارد'));
    assert.ok(page.includes('تاریخ هر امتیاز در کیف امتیاز دیده می‌شود'));
    assert.ok(
        config.includes(
            "'points_expire_days' => (int) env('PLATFORM_POINTS_EXPIRE_DAYS', 365)",
        ),
    );
});

void test('user portal exposes wallet, mission history, rewards and locale-aware dates', () => {
    const page = read('resources/js/pages/missions/index.tsx');
    const controller = read(
        'app/Http/Controllers/PlatformMissionsController.php',
    );

    assert.ok(page.includes('موجودی قابل استفاده'));
    assert.ok(page.includes('تاریخچه مأموریت‌های من'));
    assert.ok(page.includes('فروشگاه پاداش‌ها'));
    assert.ok(page.includes('تاریخچه امتیازها'));
    assert.ok(
        page.includes(
            "import { formatPersianDate } from '@/lib/persian-calendar';",
        ),
    );
    assert.match(page, /formatPersianDate\(value, 'Asia\/Tehran'\)/);
    assert.doesNotMatch(page, /new Intl\.DateTimeFormat\('fa-IR/);
    assert.ok(controller.includes("'missionHistory'"));
    assert.ok(controller.includes("'expired'"));
});

void test('admin mission user ledger dates use the shared active-locale date formatter', () => {
    const page = read('resources/js/pages/admin/missions/user.tsx');

    assert.ok(
        page.includes(
            "import { formatPersianDate } from '@/lib/persian-calendar';",
        ),
    );
    assert.ok(page.includes('formatPersianDate('));
    assert.ok(page.includes('entry.occurred_at,'));
    assert.ok(!page.includes("new Intl.DateTimeFormat('fa-IR'"));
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
    assert.match(purge, /\$disk = Storage::disk\('local'\)/);
    assert.match(purge, /\$disk->delete\(\$(?:storedPath|path)\)/);
    const adminController = read(
        'app/Http/Controllers/Growth/PlatformMissionsAdminController.php',
    );
    assert.ok(adminController.includes('public function downloadEvidence'));
    assert.ok(adminController.includes('inlinePreviewAllowed'));
    assert.match(
        adminController,
        /'Content-Disposition'\s*=>\s*'inline;\s*filename="/,
    );
    assert.ok(adminController.includes('mission.evidence_downloaded'));
    assert.ok(
        controller.includes('Crypt::encryptString($rawEvidence)'),
        'user-submitted evidence must remain encrypted at rest',
    );
    assert.doesNotMatch(
        controller,
        /Content-Disposition.*inline/,
        'user evidence must not be served inline from the user submission controller',
    );
    const adminPage = read('resources/js/pages/admin/missions/index.tsx');
    assert.ok(adminPage.includes('<video'));
    assert.ok(adminPage.includes('<img'));
});

void test('admin review queue is searchable and independently paginated without a fixed 30-item cap', () => {
    const controller = read(
        'app/Http/Controllers/Growth/PlatformMissionsAdminController.php',
    );
    const page = read('resources/js/pages/admin/missions/index.tsx');

    assert.ok(controller.includes("->paginate(10, ['*'], 'submission_page')"));
    assert.ok(controller.includes("input('submission_search'"));
    assert.ok(controller.includes("whereHas('user'"));
    assert.ok(controller.includes("orWhereHas('mission'"));
    assert.ok(!controller.includes('->limit(30)'));
    assert.ok(page.includes('submissions.data.map'));
    assert.ok(page.includes('submissions.links.map'));
    assert.ok(page.includes('جستجو بر اساس نام کاربر، ایمیل یا عنوان مأموریت'));
});

void test('mission and reward campaigns expose scheduling and capacity through collapsed advanced settings', () => {
    const controller = read(
        'app/Http/Controllers/Growth/PlatformMissionsAdminController.php',
    );
    const page = read('resources/js/pages/admin/missions/index.tsx');

    assert.ok(
        controller.includes(
            "'ends_at' => ['nullable', 'date', 'after:starts_at']",
        ),
    );
    assert.ok(
        controller.includes(
            "'max_total_redemptions' => ['nullable', 'integer', 'min:1']",
        ),
    );
    assert.ok(page.includes('زمان‌بندی و ظرفیت مأموریت'));
    assert.ok(page.includes('زمان‌بندی و ظرفیت پاداش'));
    assert.ok(page.includes('زمان‌بندی و ظرفیت انتشار'));
    assert.ok(page.includes('type="datetime-local"'));
    assert.ok(page.includes('max_total_redemptions'));
});

void test('admin proof review cards stay compact until the reviewer opens one', () => {
    const page = read('resources/js/pages/admin/missions/index.tsx');

    assert.ok(
        page.includes(
            '<details className="group rounded-2xl border bg-card p-4">',
        ),
    );
    assert.ok(
        page.includes(
            '<ChevronDown className="size-4 transition-transform group-open:rotate-180" />',
        ),
    );
    assert.ok(page.includes('مشاهده و بررسی'));
    assert.ok(page.includes('ثبت بررسی'));
});

void test('admin campaign search state follows navigation and a one-time mission defaults to one completion per user', () => {
    const page = read('resources/js/pages/admin/missions/index.tsx');

    assert.ok(page.includes('useEffect(() =>'));
    assert.ok(
        page.includes("setSubmissionSearch(filters.submission_search || '')"),
    );
    assert.ok(page.includes("per_user_limit: '1'"));
});

void test('mission submission cards do not create a second disclosure around their interactive form', () => {
    const card = read('resources/js/components/ui/card.tsx');
    const businessCard = read(
        'resources/js/components/workspaces/core/BusinessTaskCard.tsx',
    );
    const page = read('resources/js/pages/missions/index.tsx');

    assert.ok(card.includes('disableAutoCollapse?: boolean'));
    assert.ok(
        businessCard.includes(
            'if (disableAutoCollapse || (!forceCollapsible && !hasNativeForm(children)))',
        ),
    );
    assert.match(page, /<Card\s+disableAutoCollapse/);
    assert.ok(page.includes('aria-controls={formId}'));
    assert.ok(page.includes('id={formId}'));
    assert.ok(page.includes('form.post('));
});

void test('mission evidence form provides a usable text editor and accessible file dropzone', () => {
    const page = read('resources/js/pages/missions/index.tsx');

    assert.ok(page.includes('min-h-36 w-full resize-y'));
    assert.ok(page.includes('form.data.evidence_text.length'));
    assert.ok(page.includes('useRef<HTMLInputElement>(null)'));
    assert.ok(page.includes('UploadCloud'));
    assert.ok(page.includes('onDragOver={(event) =>'));
    assert.ok(page.includes('onDrop={(event) =>'));
    assert.ok(page.includes('حذف فایل انتخاب‌شده'));
    assert.ok(page.includes('selectedFile.name'));
    assert.ok(page.includes('submitDisabled'));
});

void test('missions page uses the single persistent application shell instead of nesting a second sidebar', () => {
    const page = read('resources/js/pages/missions/index.tsx');
    const app = read('resources/js/app.tsx');

    assert.ok(!page.includes("import AppLayout from '@/layouts/app-layout'"));
    assert.ok(!page.includes('<AppLayout'));
    assert.ok(app.includes('return [AppLayout, AssistantShell];'));
});
