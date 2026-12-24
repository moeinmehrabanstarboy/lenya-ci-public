import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('Intelligence Center overview and customers use the selected account locale', () => {
    const page = read('resources/js/pages/admin/intelligence/index.tsx');

    assert.ok(page.includes('const selectedLocale = normalizeLocale('));
    assert.ok(page.includes('usePage<{ locale?: string }>().props.locale'));
    assert.ok(
        page.includes(
            "const localizedSection = isOverview || section === 'customers'",
        ),
    );
    assert.ok(
        page.includes(
            "const locale = localizedSection ? selectedLocale : 'fa'",
        ),
    );
    assert.ok(page.includes("section === 'customers'"));
    assert.ok(page.includes('dir={localeDirection(locale)}'));
    assert.ok(page.includes('lang={locale}'));
    assert.ok(page.includes('localizedSectionLabel'));
    assert.ok(page.includes('formatLocaleDate(value, locale)'));
    assert.ok(page.includes('formatLocaleDateTime(value, locale)'));
    assert.ok(page.includes('new Intl.NumberFormat(locale ==='));
    assert.match(page, /localizedCenterValue\(\s*locale,\s*'module',/);
    assert.match(
        page,
        /localizedCenterValue\(\s*locale,\s*'event',\s*item\.event_name,/,
    );
    assert.equal(page.includes("toLocaleString('fa-IR')"), false);
    assert.equal(page.includes('formatPersianDate'), false);
    assert.equal(page.includes('formatPersianDateTime'), false);
});

void test('Intelligence Center shell, overview, customers and navigation labels exist in all five central dictionaries', () => {
    const page = read('resources/js/pages/admin/intelligence/index.tsx');
    const locale = read('resources/js/lib/locale.ts');
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const sectionKeys = [
        'overview',
        'customers',
        'behavior',
        'needs',
        'products',
        'growth',
        'flame',
        'health',
        'opportunities',
        'personalization',
        'feedback',
        'trends',
        'experiments',
        'privacy',
        'reports',
    ].map((key) => 'section.' + key);
    const referencedKeys = Array.from(
        page.matchAll(/adminIntelligence\.index\.([A-Za-z0-9_.]+)/g),
        (match) => match[1],
    );
    const keys = [...new Set([...sectionKeys, ...referencedKeys])];

    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
        assert.notEqual(start, -1, language + ' dictionary must exist');
        const nextLocale = languages
            .map((candidate) =>
                locale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start)
            .sort((left, right) => left - right)[0];
        const dictionary = locale.slice(
            start,
            nextLocale > 0 ? nextLocale : locale.length,
        );

        for (const key of keys) {
            assert.ok(
                dictionary.includes("'adminIntelligence.index." + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});

void test('Unmigrated Intelligence Center sections retain their Persian RTL fallback', () => {
    const page = read('resources/js/pages/admin/intelligence/index.tsx');

    assert.ok(
        page.includes(
            "const locale = localizedSection ? selectedLocale : 'fa'",
        ),
    );
    assert.ok(page.includes('return fallback ?? legacy ?? value'));
    assert.ok(page.includes('labels[value]'));
    assert.ok(page.includes('eventLabels[value]'));
});

void test('Customer 360 cohort filters are bounded, consent-aware and expose aggregate-only counts', () => {
    const page = read('resources/js/pages/admin/intelligence/index.tsx');
    const controller = read(
        'app/Http/Controllers/PlatformAdmin/PlatformIntelligenceController.php',
    );
    const metrics = read(
        'app/Services/PlatformIntelligence/PlatformIntelligenceMetrics.php',
    );
    const css = read('resources/css/lenya-intelligence.css');

    assert.ok(
        controller.includes(
            "'cohort' => ['nullable', 'in:all,new,active,consented']",
        ),
    );
    assert.ok(
        controller.includes(
            '$metrics->customers($search, $from, $to, $cohort)',
        ),
    );
    assert.ok(controller.includes("'cohort' => $cohort"));
    assert.ok(metrics.includes("->whereBetween('occurred_at', [$from, $to])"));
    assert.ok(metrics.includes("'cohort_counts' =>"));
    assert.ok(metrics.includes("'filtered_users' => $filteredUsers"));
    assert.ok(metrics.includes("'consented' => $consentedUsers"));
    assert.ok(page.includes('name="cohort"'));
    assert.ok(page.includes('defaultValue={filters.cohort}'));
    assert.ok(page.includes('data.cohort_counts?.active'));
    assert.ok(page.includes('data.cohort_counts?.consented'));
    assert.ok(page.includes('adminIntelligence.index.customers.cohortNote'));
    assert.ok(css.includes('.intelligence-cohort-filter'));
    assert.ok(css.includes('.intelligence-metrics-grid--four'));
    assert.ok(page.includes('type CohortTrendPoint'));
    assert.ok(page.includes('CohortTrendChart'));
    assert.ok(page.includes('data.cohort_trend'));
    assert.ok(
        page.includes('adminIntelligence.index.customers.cohortTrendTitle'),
    );
    assert.ok(
        metrics.includes(
            "'cohort_trend' => $this->dailyCohortTrend($from, $to)",
        ),
    );
    assert.ok(css.includes('.intelligence-cohort-trend-bar--active'));
});
