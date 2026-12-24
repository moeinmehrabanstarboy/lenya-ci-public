import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('Customer 360 follows selected locale, direction and timezone-aware calendar formatting', () => {
    const page = read('resources/js/pages/admin/intelligence/customer.tsx');

    assert.ok(page.includes('normalizeLocale(usePage<{ locale?: string }>().props.locale)'));
    assert.ok(page.includes('dir={localeDirection(locale)}'));
    assert.ok(page.includes('lang={locale}'));
    assert.ok(page.includes('formatLocaleDate(value, locale)'));
    assert.ok(page.includes('formatLocaleDateTime(value, locale)'));
    assert.equal(page.includes('formatPersianDate'), false);
    assert.equal(page.includes('formatPersianDateTime'), false);
    assert.equal(page.includes('dir="rtl"'), false);
});

void test('Customer 360 feature adoption labels exist in all five central locale dictionaries', () => {
    const locale = read('resources/js/lib/locale.ts');
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = ["pageTitle","eyebrow","description","featureKicker","featureAdoption","analyticsDisabled","consentRequired","featuresWithEvents","trackedFeatures","unknownFeatureKeys","partialCoverage","tableCaption","feature","section","usageCount","firstUse","lastUse","dataStatus","usageRecorded","noFeatureEvent","unregisteredFeatures","notAvailable"];

    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
        assert.notEqual(start, -1, language + ' dictionary must exist');
        const nextLocale = languages
            .map((candidate) => locale.indexOf('    ' + candidate + ': {', start + 1))
            .filter((index) => index > start)
            .sort((left, right) => left - right)[0];
        const dictionary = locale.slice(start, nextLocale > 0 ? nextLocale : locale.length);

        for (const key of keys) {
            assert.ok(
                dictionary.includes("'adminIntelligence.customer." + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});
