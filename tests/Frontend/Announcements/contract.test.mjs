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
    assert.match(controller, /'setupRequired' => ! \$tablesReady/);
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
    assert.match(bell, /router\.reload\(\{ only: \['announcements'\] \}\)/);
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

    assert.match(inboxController, /'inbox' =>/);
    assert.doesNotMatch(inboxController, /'announcements' =>/);
    assert.match(inboxPage, /inbox:\s*\{\s*data:/);
    assert.match(inboxPage, /function AnnouncementsIndex\(\s*\{\s*inbox,/);

    assert.match(adminController, /'announcementHistory' => \$tablesReady/);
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
