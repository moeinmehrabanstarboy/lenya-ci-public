import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const page = readFileSync(
    fromRoot('../../../resources/js/pages/announcements/index.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const controller = readFileSync(
    fromRoot(
        '../../../app/Http/Controllers/Announcements/AnnouncementInboxController.php',
    ),
    'utf8',
);
const setLocale = readFileSync(
    fromRoot('../../../app/Http/Middleware/SetUserLocale.php'),
    'utf8',
);
const keys = [
    'announcements.page.title',
    'announcements.page.eyebrow',
    'announcements.page.heading',
    'announcements.page.description',
    'announcements.page.unreadCount',
    'announcements.page.totalCount',
    'announcements.page.action.markAllRead',
    'announcements.page.setup.title',
    'announcements.page.setup.description',
    'announcements.page.status.new',
    'announcements.page.status.read',
    'announcements.page.action.markRead',
    'announcements.page.empty.title',
    'announcements.page.empty.description',
    'announcements.page.pagination.aria',
    'announcements.page.pagination.previous',
    'announcements.page.pagination.next',
];

void test('announcement inbox uses the active five-locale dictionary and document direction', () => {
    assert.match(page, /usePage<Props & \{ locale\?: string \}>\(\)/);
    assert.match(page, /normalizeLocale\(localePreference\)/);
    assert.match(page, /localeDirection\(locale\)/);
    assert.match(
        page,
        /formatLocaleDateTime\(\s*item\.created_at,\s*locale,?\s*\)/,
    );
    assert.match(page, /dir=\{direction\}[\s\S]{0,100}lang=\{locale\}/);
    assert.doesNotMatch(page, /[\u0600-\u06FF]/);
    assert.doesNotMatch(page, /toLocaleString\('fa-IR'\)/);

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

void test('announcement inbox keeps read, pagination and setup behavior intact', () => {
    assert.match(page, /router\.patch\(\s*'\/announcements\/read-all'/);
    assert.match(page, /'\/announcements\/'\s*\+\s*item\.id\s*\+\s*'\/read'/);
    assert.match(page, /router\.visit\(link\.url/);
    assert.match(page, /php artisan migrate/);
    assert.match(page, /announcements\.page\.pagination\.previous/);
    assert.match(page, /announcements\.page\.pagination\.next/);
    assert.match(controller, /where\('recipient\.user_id', \$userId\)/);
    assert.match(
        controller,
        /where\('user_id', \$request->user\(\)->getKey\(\)\)/,
    );
    assert.match(controller, /Schema::hasTable\('platform_announcements'\)/);
});

void test('mark-all-read flash copy follows the authenticated account locale', () => {
    assert.match(controller, /__\('announcements\.mark_all_read'\)/);
    assert.match(setLocale, /App::setLocale\(\$locale\)/);
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const source = readFileSync(
            fromRoot(`../../../lang/${language}/announcements.php`),
            'utf8',
        );
        assert.match(source, /'mark_all_read'\s*=>/);
    }
});

void test('Laravel pagination labels are translated for every supported language', () => {
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const source = readFileSync(
            fromRoot(`../../../lang/${language}/pagination.php`),
            'utf8',
        );
        assert.match(source, /'previous'\s*=>/);
        assert.match(source, /'next'\s*=>/);
    }
});

void test('announcement inbox small actions meet 44px touch targets', () => {
    const smallActions = [...page.matchAll(/size="sm"/g)];
    assert.equal(smallActions.length, 6);

    for (const match of smallActions) {
        const nextButton = page.indexOf('<Button', (match.index ?? 0) + 1);
        const classStart = page.indexOf('className="', match.index ?? 0);
        assert.ok(
            classStart >= 0 && (nextButton < 0 || classStart < nextButton),
        );

        const valueStart = classStart + 'className="'.length;
        const valueEnd = page.indexOf('"', valueStart);
        const classes = page.slice(valueStart, valueEnd).split(/\s+/);
        assert.ok(classes.includes('min-h-11'));
    }
});
