import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const selector = readFileSync(
    fromRoot(
        '../../../resources/js/components/appearance-language-selector.tsx',
    ),
    'utf8',
);
const appearance = readFileSync(
    fromRoot('../../../resources/js/pages/settings/appearance.tsx'),
    'utf8',
);
const middleware = readFileSync(
    fromRoot('../../../app/Http/Middleware/SetUserLocale.php'),
    'utf8',
);
const bootstrap = readFileSync(fromRoot('../../../bootstrap/app.php'), 'utf8');
const blade = readFileSync(
    fromRoot('../../../resources/views/app.blade.php'),
    'utf8',
);
const preferences = readFileSync(
    fromRoot('../../../app/Services/UserPreferences/UserPreferenceService.php'),
    'utf8',
);
const datePicker = readFileSync(
    fromRoot('../../../resources/js/components/ui/persian-date-picker.tsx'),
    'utf8',
);

void test('the locale engine supports all five required languages', () => {
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        assert.ok(locale.includes(`'${language}'`));
        assert.ok(selector.includes(`value: '${language}'`));
        assert.ok(preferences.includes(`'${language}'`));
    }

    assert.match(
        locale,
        /return normalizeLocale\(value\) === 'fa' \? 'rtl' : 'ltr'/,
    );
    assert.match(
        locale,
        /calendar: normalized === 'fa' \? 'persian' : 'gregory'/,
    );
});

void test('date formatters use explicit calendars and timezone awareness', () => {
    assert.match(locale, /formatLocaleDate\(/);
    assert.match(locale, /formatLocaleDateTime\(/);
    assert.match(locale, /timeZone,/);
    assert.match(locale, /parsed\.dateOnly \? 'UTC' : timeZone/);
    assert.match(locale, /getUserTimeZone\(\)/);
    assert.match(locale, /dateStyle: 'medium'/);
    assert.match(locale, /timeStyle: 'short'/);
});

void test('language changes are account-persisted and update the root direction', () => {
    assert.match(selector, /settings\/preferences\/locale/);
    assert.match(selector, /X-CSRF-TOKEN/);
    assert.match(selector, /window\.location\.reload\(\)/);
    assert.match(appearance, /<AppearanceLanguageSelector \/>/);
    assert.match(bootstrap, /SetUserLocale::class/);
    assert.match(middleware, /UserPreferenceService::LOCALES/);
    assert.match(blade, /app\(\)->getLocale\(\) === 'fa' \? 'rtl' : 'ltr'/);
});

void test('date inputs select the application calendar and retain ISO values', () => {
    assert.match(datePicker, /locale !== 'fa'/);
    assert.match(datePicker, /type=\{type\}/);
    assert.match(datePicker, /lang=\{locale\}/);
    assert.match(datePicker, /dir="ltr"/);
    assert.match(datePicker, /type="hidden"/);
    assert.match(datePicker, /if \(type === 'date'\)/);
    assert.match(
        locale,
        /calendar: normalized === 'fa' \? 'persian' : 'gregory'/,
    );
});
