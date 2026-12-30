import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const read = (path) => readFile(new URL(path, import.meta.url), 'utf8');

void test('announcement pages rely on the global app layout exactly once', async () => {
    const [app, inbox, admin] = await Promise.all([
        read('../../../resources/js/app.tsx'),
        read('../../../resources/js/pages/announcements/index.tsx'),
        read(
            '../../../resources/js/pages/admin/growth/announcements/index.tsx',
        ),
    ]);
    assert.match(app, /default:\s*return \[AppLayout, AssistantShell\]/);
    assert.doesNotMatch(inbox, /import AppLayout|<AppLayout/);
    assert.doesNotMatch(admin, /import AppLayout|<AppLayout/);
});

void test('platform announcement publishing is admin-gated and batched', async () => {
    const [routes, controller, middleware, migration, inertia, page] =
        await Promise.all([
            read('../../../routes/growth.php'),
            read(
                '../../../app/Http/Controllers/Growth/PlatformAnnouncementController.php',
            ),
            read('../../../app/Http/Middleware/EnsureGrowthPlatformAdmin.php'),
            read(
                '../../../database/migrations/2026_12_18_010000_create_platform_announcements_tables.php',
            ),
            read('../../../app/Http/Middleware/HandleInertiaRequests.php'),
            read(
                '../../../resources/js/pages/admin/growth/announcements/index.tsx',
            ),
        ]);
    assert.match(routes, /PlatformAnnouncementController::class, 'index'/);
    assert.match(routes, /PlatformAnnouncementController::class, 'store'/);
    assert.match(routes, /EnsureGrowthPlatformAdmin::class/);
    assert.match(middleware, /growth\.platform_admin_ids/);
    assert.match(controller, /chunkById\(500/);
    assert.match(controller, /platform_announcement_user/);
    assert.match(migration, /unique\(\['announcement_id', 'user_id'\]\)/);
    assert.match(inertia, /Schema::hasTable\('platform_announcement_user'\)/);
    assert.match(controller, /'setupRequired' => ! \$ready/);
    assert.match(page, /php artisan migrate/);
});

void test('user inbox exposes per-user read state and navigation indicators', async () => {
    const [routes, controller, inertia, bell, sidebar, inbox] =
        await Promise.all([
            read('../../../routes/web.php'),
            read(
                '../../../app/Http/Controllers/Announcements/AnnouncementInboxController.php',
            ),
            read('../../../app/Http/Middleware/HandleInertiaRequests.php'),
            read('../../../resources/js/components/notification-center.tsx'),
            read(
                '../../../resources/js/components/app-workspace-navigation.tsx',
            ),
            read('../../../resources/js/pages/announcements/index.tsx'),
        ]);
    assert.match(routes, /announcements\/read-all/);
    assert.match(controller, /where\('recipient\.user_id', \$userId\)/);
    assert.match(controller, /whereNull\('read_at'\)/);
    assert.match(controller, /Schema::hasTable\('platform_announcements'\)/);
    assert.match(
        controller,
        /Schema::hasTable\('platform_announcement_user'\)/,
    );
    assert.match(controller, /'setupRequired' => true/);
    assert.match(inbox, /setupRequired/);
    assert.match(inbox, /php artisan migrate/);
    assert.match(inertia, /'unreadCount'/);
    assert.match(bell, /router\.reload\(\s*\{\s*only:\s*\['announcements'\]/);
    assert.doesNotMatch(bell, /router\.reload\([^\n]*preserveScroll/);
    assert.match(bell, /router\.patch\([\s\S]{0,300}preserveScroll: true/);
    assert.match(bell, /lenya-notification-badge/);
    assert.match(sidebar, /lenya-workspace-announcement-count/);
    assert.match(inbox, /is-unread/);
    assert.match(inbox, /is-read/);
});

void test('announcement page payloads do not shadow the global notification prop', async () => {
    const [
        inertia,
        notificationCenter,
        inboxController,
        inboxPage,
        adminController,
        adminPage,
    ] = await Promise.all([
        read('../../../app/Http/Middleware/HandleInertiaRequests.php'),
        read('../../../resources/js/components/notification-center.tsx'),
        read(
            '../../../app/Http/Controllers/Announcements/AnnouncementInboxController.php',
        ),
        read('../../../resources/js/pages/announcements/index.tsx'),
        read(
            '../../../app/Http/Controllers/Growth/PlatformAnnouncementController.php',
        ),
        read(
            '../../../resources/js/pages/admin/growth/announcements/index.tsx',
        ),
    ]);

    assert.match(inertia, /'announcements' => fn \(\) =>/);
    assert.match(notificationCenter, /announcements\.unreadCount/);
    assert.match(notificationCenter, /announcements\.recent/);

    assert.match(
        inboxController,
        /Inertia::render\('announcements\/index',\s*\[\s*'inbox'\s*=>/,
    );
    assert.doesNotMatch(
        inboxController,
        /Inertia::render\('announcements\/index',\s*\[\s*'announcements'\s*=>/,
    );
    assert.match(inboxPage, /inbox:\s*\{\s*data:/);
    assert.match(
        inboxPage,
        /function AnnouncementsIndex\(\s*\{[\s\S]{0,80}\binbox,/,
    );

    assert.match(adminController, /'announcementHistory' => \$ready/);
    assert.doesNotMatch(adminController, /^\s{12}'announcements'\s*=>/m);
    assert.match(adminPage, /announcementHistory:\s*\{\s*data:/);
    assert.match(
        adminPage,
        /function AdminAnnouncementsIndex\(\s*\{\s*announcementHistory,/,
    );
});

void test('individual and bulk announcement reads are guarded and tracked after success', async () => {
    const [inbox, locale, catalog] = await Promise.all([
        read('../../../resources/js/pages/announcements/index.tsx'),
        read('../../../resources/js/lib/locale.ts'),
        read(
            '../../../app/Support/PlatformIntelligence/PlatformFeatureCatalog.php',
        ),
    ]);

    assert.match(
        inbox,
        /function markAnnouncementRead\(item: Announcement\): void/,
    );
    assert.match(inbox, /function markAllRead\(\): void/);
    assert.match(inbox, /markingAnnouncementId !== null/);
    assert.match(inbox, /aria-busy=\{markingAllRead\}/);
    assert.match(inbox, /workspace\.announcement\.mark_read/);
    assert.match(inbox, /workspace\.announcement\.bulk_mark_read/);
    assert.match(inbox, /notifications\.markRead\.success/);
    assert.match(inbox, /notifications\.markRead\.error/);

    assert.equal(
        (locale.match(/'notifications\.markRead\.success'/g) ?? []).length,
        5,
    );
    assert.equal(
        (locale.match(/'notifications\.markRead\.error'/g) ?? []).length,
        5,
    );
    assert.match(catalog, /'key' => 'workspace\.announcement\.mark_read'/);
});

void test('announcement inbox search and archive remain recipient-scoped and localized', async () => {
    const [inbox, controller, routes, migration, locale] = await Promise.all([
        read('../../../resources/js/pages/announcements/index.tsx'),
        read(
            '../../../app/Http/Controllers/Announcements/AnnouncementInboxController.php',
        ),
        read('../../../routes/web.php'),
        read(
            '../../../database/migrations/2026_12_23_100000_add_archived_at_to_platform_announcement_user.php',
        ),
        read('../../../resources/js/lib/locale.ts'),
    ]);

    assert.match(controller, /'q' => \['nullable', 'string', 'max:120'\]/);
    assert.match(
        controller,
        /'category' => \['nullable', 'in:all,product,workspace,billing,security'\]/,
    );
    assert.match(controller, /orWhere\('announcement\.category', 'security'\)/);
    assert.match(controller, /where\('recipient\.user_id', \$userId\)/);
    assert.match(controller, /whereNotNull\('recipient\.archived_at'\)/);
    assert.match(controller, /whereNull\('recipient\.archived_at'\)/);
    assert.match(controller, /public function archive\(/);
    assert.match(controller, /public function archiveSelected\(/);
    assert.match(controller, /security_required/);
    assert.match(controller, /announcement\.category/);
    assert.match(routes, /announcements\/archive-selected/);
    assert.match(controller, /public function restore\(/);
    assert.match(
        controller,
        /where\('user_id', \$request->user\(\)->getKey\(\)\)/,
    );
    assert.match(routes, /announcements\/\{announcement\}\/archive/);
    assert.match(routes, /announcements\/\{announcement\}\/restore/);
    assert.match(migration, /archived_at/);

    assert.match(inbox, /function submitSearch\(/);
    assert.match(inbox, /router\.get\('\/announcements', data/);
    assert.match(inbox, /\['all', 'unread', 'archived'\]/);
    assert.match(inbox, /announcement-category-filter/);
    assert.match(inbox, /function updateCategory\(/);
    assert.match(inbox, /function prepareBulkArchive\(/);
    assert.match(inbox, /function confirmBulkArchive\(/);
    assert.match(inbox, /bulkSelectableAnnouncementIds/);
    assert.match(inbox, /bulkArchivePreview/);
    assert.match(inbox, /category: AnnouncementCategoryFilter/);
    assert.match(inbox, /updateAnnouncementArchive/);
    assert.match(inbox, /announcements\.page\.action\.restore/);
    assert.match(inbox, /announcements\.page\.action\.archive/);

    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = [
        'announcements.page.search.label',
        'announcements.page.search.placeholder',
        'announcements.page.search.submit',
        'announcements.page.view.aria',
        'announcements.page.category.label',
        'announcements.page.category.all',
        'announcements.page.bulk.archiveSelected',
        'announcements.page.bulk.archiveConfirmTitle',
        'announcements.page.bulk.archiveConfirmDescription',
        'announcements.page.bulk.archiveConfirmAction',
        'announcements.page.bulk.archiveWarning',
        'announcements.page.bulk.archived',
        'announcements.page.view.all',
        'announcements.page.view.unread',
        'announcements.page.view.archived',
        'announcements.page.action.archive',
        'announcements.page.action.restore',
        'announcements.page.archive.success',
        'announcements.page.archive.error',
        'announcements.page.restore.success',
        'announcements.page.restore.error',
        'announcements.page.empty.search.title',
        'announcements.page.empty.search.description',
        'announcements.page.empty.archive.title',
        'announcements.page.empty.archive.description',
    ];

    for (let index = 0; index < languages.length; index += 1) {
        const language = languages[index];
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale =
            languages
                .map((candidate) =>
                    locale.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((position) => position > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        assert.notEqual(start, -1, language + ' locale must exist');
        for (const key of keys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});


void test('announcement inbox cards keep stable geometry while filters load', async () => {
    const inbox = await read(
        '../../../resources/js/pages/announcements/index.tsx',
    );

    assert.match(inbox, /const \[isFilterLoading, setIsFilterLoading\] = useState\(false\)/);
    assert.match(inbox, /onFinish: \(\) => setIsFilterLoading\(false\)/);
    assert.match(
        inbox,
        /data-lenya-tour-target="announcements-inbox"[\s\S]{0,180}aria-busy=\{isFilterLoading\}/,
    );
    assert.match(inbox, /min-h-\[16rem\] items-stretch sm:min-h-\[15rem\]/);
    assert.match(inbox, /min-h-\[6\.25rem\]/);
    assert.match(inbox, /flex min-h-\[3rem\] flex-wrap items-center gap-2/);
    assert.doesNotMatch(inbox, /line-clamp-[23]/);
    assert.match(inbox, /flex w-11 shrink-0 flex-col gap-1 sm:w-32/);
    assert.match(
        inbox,
        /aria-hidden="true"[\s\S]{0,120}h-11 w-full shrink-0/,
    );
    assert.match(inbox, /disabled=\{isFilterLoading\}/);
});
