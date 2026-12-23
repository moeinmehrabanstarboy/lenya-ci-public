import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));

const page = readFileSync(
    fromRoot('../../../resources/js/pages/settings/notifications.tsx'),
    'utf8',
);
const layout = readFileSync(
    fromRoot('../../../resources/js/layouts/settings/layout.tsx'),
    'utf8',
);
const controller = readFileSync(
    fromRoot(
        '../../../app/Http/Controllers/Settings/NotificationSettingsController.php',
    ),
    'utf8',
);
const service = readFileSync(
    fromRoot('../../../app/Services/UserPreferences/UserPreferenceService.php'),
    'utf8',
);
const routes = readFileSync(fromRoot('../../../routes/settings.php'), 'utf8');
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

void test('notification preferences offer account-scoped categories and locked security', () => {
    assert.ok(page.includes('notification_preferences'));
    assert.ok(page.includes('checked'));
    assert.ok(page.includes('disabled'));
    assert.ok(page.includes('notificationsSettings.mandatory'));
    assert.ok(page.includes("'/settings/preferences/notifications'"));
    assert.ok(layout.includes('settings.nav.notifications'));
    assert.ok(layout.includes("'/settings/notifications'"));
    assert.ok(controller.includes('array:product,workspace,billing'));
    assert.ok(service.includes('NOTIFICATION_PREFERENCE_CATEGORIES'));
    assert.ok(service.includes('isValidNotificationPreferences'));
    assert.ok(routes.includes("'/settings/preferences/notifications'"));
});

void test('all five locales have complete notification settings and category copy', () => {
    const langs = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = [
        'settings.nav.notifications',
        'notificationsSettings.page.title',
        'notificationsSettings.page.description',
        'notificationsSettings.section.title',
        'notificationsSettings.section.description',
        'notificationsSettings.category.product.title',
        'notificationsSettings.category.product.description',
        'notificationsSettings.category.workspace.title',
        'notificationsSettings.category.workspace.description',
        'notificationsSettings.category.billing.title',
        'notificationsSettings.category.billing.description',
        'notificationsSettings.category.security.title',
        'notificationsSettings.category.security.description',
        'notificationsSettings.action.save',
        'notificationsSettings.action.saving',
        'notificationsSettings.action.saved',
        'notificationsSettings.action.failed',
        'notificationsSettings.mandatory',
        'notifications.category.product',
        'notifications.category.workspace',
        'notifications.category.billing',
        'notifications.category.security',
    ];

    for (const [index, lang] of langs.entries()) {
        const start = locale.indexOf('    ' + lang + ': {');
        const nextLocale = langs
            .slice(index + 1)
            .map((item) => locale.indexOf('    ' + item + ': {', start + 1))
            .find((position) => position > start);
        const part = locale.slice(start, nextLocale ?? locale.length);

        assert.notEqual(start, -1, lang);

        for (const key of keys) {
            assert.ok(
                part.includes("'" + key + "':"),
                lang + ' missing ' + key,
            );
        }
    }
});

void test('announcement category is shown in inbox and dropdown', () => {
    const inbox = readFileSync(
        fromRoot('../../../resources/js/pages/announcements/index.tsx'),
        'utf8',
    );
    const bell = readFileSync(
        fromRoot('../../../resources/js/components/notification-center.tsx'),
        'utf8',
    );

    assert.ok(inbox.includes('AnnouncementCategory'));
    assert.ok(inbox.includes('notifications.category.'));
    assert.ok(bell.includes("'security'"));
    assert.ok(bell.includes('notifications.category.'));
});
