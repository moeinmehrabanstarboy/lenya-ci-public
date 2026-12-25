import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const component = readFileSync(
    fromRoot('../../../resources/js/components/notification-center.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

void test('notification center uses locale-aware numbers, dates, labels and direction', () => {
    assert.match(component, /normalizeLocale\(localePreference\)/);
    assert.match(component, /localeDirection\(locale\)/);
    assert.match(
        component,
        /new Intl\.NumberFormat\(\s*locale === 'fa' \? 'fa-IR' : locale,?\s*\)/,
    );
    assert.match(
        component,
        /formatLocaleDateTime\(\s*item\.created_at,\s*locale,?\s*\)/,
    );
    assert.match(
        component,
        /<div\s+dir=\{direction\}[\s\S]{0,100}lang=\{locale\}[\s\S]{0,120}className="flex w-full flex-col"\s*>/,
    );
    assert.doesNotMatch(component, /[\u0600-\u06FF]/);
    assert.doesNotMatch(component, /toLocaleString\('fa-IR'\)/);
});

void test('notification polling pauses in hidden tabs and refreshes when the tab becomes visible', () => {
    assert.match(component, /document\.visibilityState === 'visible'/);
    assert.match(
        component,
        /document\.addEventListener\('visibilitychange', handleVisibilityChange\)/,
    );
    assert.match(
        component,
        /document\.removeEventListener\(\s*'visibilitychange',\s*handleVisibilityChange,?\s*\)/,
    );
    assert.match(component, /window\.clearInterval\(interval\)/);
    assert.match(component, /pollNotifications\(\);[\s\S]*interval === null/);
});

void test('notification polling and read-all action remain connected', () => {
    assert.match(
        component,
        /router\.reload\(\{[\s\S]*only: \['announcements'\],[\s\S]*onFinish: \(\) => \{[\s\S]*pollingInFlight = false/,
    );
    assert.match(component, /pollingInFlight = true/);
    assert.match(
        component,
        /document\.visibilityState !== 'visible'[\s\S]*pollingInFlight/,
    );
    assert.match(component, /setInterval\(pollNotifications, 30000\)/);
    assert.match(component, /router\.patch\(\s*'\/announcements\/read-all'/);
    assert.match(component, /href="\/announcements"/);
});

void test('notification center copy exists in every supported locale', () => {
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
        for (const key of [
            'notifications.aria.unread',
            'notifications.aria.default',
            'notifications.summary.unread',
            'notifications.summary.allRead',
            'notifications.counter.overflow',
            'notifications.title',
            'notifications.action.markAllRead',
            'notifications.empty.title',
            'notifications.empty.description',
            'notifications.action.viewAll',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('notification read-all action meets the 44px touch target', () => {
    const actionIndex = component.indexOf('onClick={markAllRead}');
    const buttonStart = component.lastIndexOf('<Button', actionIndex);
    const button = component.slice(buttonStart, actionIndex + 40);

    assert.ok(buttonStart >= 0 && actionIndex > buttonStart);
    assert.match(button, /size="sm"/);
    assert.match(button, /className="min-h-11 gap-1\.5 px-2 text-xs"/);
});
