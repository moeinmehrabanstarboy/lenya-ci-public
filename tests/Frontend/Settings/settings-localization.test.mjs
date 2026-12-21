import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const profile = readFileSync(
    fromRoot('../../../resources/js/pages/settings/profile.tsx'),
    'utf8',
);
const appearance = readFileSync(
    fromRoot('../../../resources/js/pages/settings/appearance.tsx'),
    'utf8',
);
const appearanceTabs = readFileSync(
    fromRoot('../../../resources/js/components/appearance-tabs.tsx'),
    'utf8',
);
const localeDictionary = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

void test('profile settings are Persian and preserve profile and email verification forms', () => {
    for (const copy of [
        'تنظیمات پروفایل',
        'اطلاعات پروفایل',
        'نام و نشانی ایمیل حساب خود را مدیریت کنید.',
        'نام و نام خانوادگی',
        'ایمیل',
        'رمز عبور فعلی',
        'ذخیره تغییرات',
    ]) {
        assert.ok(profile.includes(copy), `Missing profile copy: ${copy}`);
    }

    assert.match(profile, /ProfileController\.update\.form\(\)/);
    assert.match(
        profile,
        /verificationForm\.post\('\/email\/verification-notification'\)/,
    );
    assert.match(profile, /defaultValue=\{auth\.user\.name\}/);
    assert.match(profile, /defaultValue=\{auth\.user\.email\}/);
    assert.match(profile, /canDeleteAccount=\{canDeleteAccount\}/);
    assert.match(profile, /id="name"[\s\S]{0,80}dir="rtl"/);
    assert.match(profile, /id="email"[\s\S]{0,80}dir="ltr"/);
    assert.match(profile, /role="status"/);
});

void test('appearance page and theme controls are Persian, RTL and expose the selected value accessibly', () => {
    assert.match(appearance, /normalizeLocale\(props\.locale\)/);
    assert.match(appearance, /translate\(locale, 'appearance\.title'\)/);
    assert.match(appearance, /translate\(locale, 'appearance\.description'\)/);
    assert.match(appearance, /dir=\{localeDirection\(locale\)\}/);
    assert.match(
        appearance,
        /AppearanceTabs[\s\S]*aria-label=\{translate\(locale, 'appearance\.displayMode'\)\}/,
    );

    for (const copy of [
        "'appearance.title': 'تنظیمات ظاهر'",
        "'appearance.description': 'نحوه نمایش لنیا را در این حساب انتخاب کنید.'",
        "'appearance.displayMode': 'حالت نمایش'",
        "'appearance.light': 'روشن'",
        "'appearance.dark': 'تاریک'",
        "'appearance.system': 'پیروی از سیستم'",
    ]) {
        assert.ok(
            localeDictionary.includes(copy),
            `Missing Persian locale copy: ${copy}`,
        );
    }

    assert.match(appearanceTabs, /normalizeLocale\(pageProps\.locale\)/);
    assert.match(appearanceTabs, /role="group"/);
    assert.match(
        appearanceTabs,
        /aria-label=\{translate\(locale, 'appearance\.displayMode'\)\}/,
    );
    assert.match(appearanceTabs, /aria-pressed=\{appearance === value\}/);
    assert.match(appearanceTabs, /type="button"/);
    assert.match(
        appearanceTabs,
        /onClick=\{\(\) => updateAppearance\(value\)\}/,
    );
    assert.match(appearanceTabs, /aria-hidden="true"/);
});
