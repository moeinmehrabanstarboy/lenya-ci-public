import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('public solution pages register the dedicated lead form assets', () => {
    const view = read('resources/views/growth/landing-page.blade.php');
    const vite = read('vite.config.ts');

    assert.ok(view.includes("'resources/css/growth-landing.css'"));
    assert.ok(view.includes("'resources/js/growth-landing-form.ts'"));
    assert.ok(vite.includes("'resources/css/growth-landing.css'"));
    assert.ok(vite.includes("'resources/js/growth-landing-form.ts'"));
});

void test('solution lead form keeps all existing lead fields and anti-spam metadata', () => {
    const view = read('resources/views/growth/landing-page.blade.php');

    assert.ok(view.includes('data-growth-lead-form'));
    assert.ok(view.includes('@csrf'));
    assert.ok(view.includes('name="industry_id"'));
    assert.ok(view.includes('name="campaign"'));
    assert.ok(view.includes('name="website"'));
    assert.ok(view.includes('name="name"'));
    assert.ok(view.includes('name="email"'));
    assert.ok(view.includes('name="phone"'));
    assert.ok(view.includes('name="company"'));
    assert.ok(view.includes('name="message"'));
    assert.ok(view.includes('data-growth-field'));
    assert.ok(view.includes('data-error-for="email"'));
    assert.ok(view.includes('data-error-for="phone"'));
    assert.ok(
        view.includes(
            'اطلاعات تماس شما فقط برای پیگیری همین درخواست استفاده می‌شود.',
        ),
    );
});

void test('successful submission uses an accessible thank-you dialog instead of an inline-only notice', () => {
    const view = read('resources/views/growth/landing-page.blade.php');
    const script = read('resources/js/growth-landing-form.ts');
    const styles = read('resources/css/growth-landing.css');

    assert.ok(view.includes('<dialog'));
    assert.ok(view.includes('data-growth-success-dialog'));
    assert.ok(view.includes('aria-labelledby="growth-success-title"'));
    assert.ok(view.includes('data-growth-success-title'));
    assert.ok(view.includes('سپاس از اعتمادتان'));
    assert.ok(view.includes('data-growth-dialog-close'));
    assert.ok(script.includes('dialog.showModal()'));
    assert.ok(script.includes("dialog.addEventListener('close'"));
    assert.ok(script.includes('closeButton?.focus({ preventScroll: true })'));
    assert.ok(styles.includes('.growth-success-dialog::backdrop'));
    const dialogStart = styles.indexOf('.growth-success-dialog {');
    const dialogEnd = styles.indexOf('\n}', dialogStart);
    const dialogRule = styles.slice(dialogStart, dialogEnd);

    assert.ok(dialogRule.includes('position: fixed;'));
    assert.ok(dialogRule.includes('inset: 0;'));
    assert.ok(dialogRule.includes('margin: auto;'));
    assert.ok(styles.includes('.growth-success-dialog__card'));
    assert.ok(styles.includes('.growth-success-dialog__close:focus-visible'));
});

void test('lead submission is asynchronous, preserves the current page and handles validation failures accessibly', () => {
    const script = read('resources/js/growth-landing-form.ts');

    assert.ok(script.includes("form.addEventListener('submit'"));
    assert.ok(script.includes('event.preventDefault()'));
    assert.ok(script.includes('new FormData(form)'));
    assert.ok(script.includes("Accept: 'application/json'"));
    assert.ok(script.includes('response.status === 422'));
    assert.ok(script.includes('showValidationErrors(payload.errors)'));
    assert.ok(script.includes("setAttribute('aria-invalid', 'true')"));
    assert.ok(script.includes("new CustomEvent('growth:submitted'"));
    assert.ok(script.includes('form.dispatchEvent('));
    assert.ok(!script.includes('window.location.href'));
    assert.ok(!script.includes('window.location.assign'));
});

void test('solution form has responsive layout, visible keyboard focus and reduced-motion support', () => {
    const styles = read('resources/css/growth-landing.css');

    assert.ok(styles.includes('.growth-lead-form {'));
    assert.ok(styles.includes('.growth-lead-field__control:focus-visible'));
    assert.ok(styles.includes('.growth-lead-form__submit:hover'));
    assert.ok(styles.includes('@media (min-width: 44rem)'));
    assert.ok(styles.includes('@media (max-width: 40rem)'));
    assert.ok(styles.includes('@media (prefers-reduced-motion: reduce)'));
});

void test('Growth dashboard is localized, validates report ranges and exposes a text alternative for trends', () => {
    const dashboard = read('resources/js/pages/admin/growth/dashboard.tsx');
    const localeSource = read('resources/js/lib/locale.ts');
    const keys = [
        'growth.dashboard.title',
        'growth.dashboard.eyebrow',
        'growth.dashboard.heading',
        'growth.dashboard.description',
        'growth.dashboard.liveStatus',
        'growth.dashboard.plansLink',
        'growth.dashboard.filters.title',
        'growth.dashboard.filters.from',
        'growth.dashboard.filters.to',
        'growth.dashboard.filters.industry',
        'growth.dashboard.filters.allIndustries',
        'growth.dashboard.filters.campaign',
        'growth.dashboard.filters.allCampaigns',
        'growth.dashboard.filters.apply',
        'growth.dashboard.filters.applying',
        'growth.dashboard.filters.invalidRange',
        'growth.dashboard.filters.maximumRange',
        'growth.dashboard.filters.serverError',
        'growth.dashboard.metric.visitors',
        'growth.dashboard.metric.leads',
        'growth.dashboard.metric.qualifiedLeads',
        'growth.dashboard.metric.demoRequests',
        'growth.dashboard.metric.trialActivations',
        'growth.dashboard.metric.paidConversions',
        'growth.dashboard.metric.conversionRate',
        'growth.dashboard.metric.cac',
        'growth.dashboard.metric.ltv',
        'growth.dashboard.metric.retention',
        'growth.dashboard.metric.churn',
        'growth.dashboard.metric.revenue',
        'growth.dashboard.metric.unavailable',
        'growth.dashboard.metric.noComparison',
        'growth.dashboard.metric.change',
        'growth.dashboard.metric.cacNote',
        'growth.dashboard.metric.ltvNote',
        'growth.dashboard.metric.retentionNote',
        'growth.dashboard.metric.churnNote',
        'growth.dashboard.metric.currencyNote',
        'growth.dashboard.trend.title',
        'growth.dashboard.trend.description',
        'growth.dashboard.trend.visitors',
        'growth.dashboard.trend.leads',
        'growth.dashboard.trend.region',
        'growth.dashboard.trend.days',
        'growth.dashboard.trend.daySummary',
        'growth.dashboard.table.industries',
        'growth.dashboard.table.channels',
        'growth.dashboard.table.campaigns',
        'growth.dashboard.table.industry',
        'growth.dashboard.table.leads',
        'growth.dashboard.table.channel',
        'growth.dashboard.table.campaign',
        'growth.dashboard.table.campaignChannel',
        'growth.dashboard.table.views',
        'growth.dashboard.table.customers',
        'growth.dashboard.table.emptyIndustries',
        'growth.dashboard.table.emptyChannels',
        'growth.dashboard.table.emptyCampaigns',
    ];

    assert.ok(dashboard.includes('localeDirection(locale)'));
    assert.ok(dashboard.includes('dir={direction}'));
    assert.ok(dashboard.includes('router.get('));
    assert.ok(dashboard.includes('onError:'));
    assert.ok(
        dashboard.includes('toTimestamp - fromTimestamp >= 366 * 86400000'),
    );
    assert.ok(dashboard.includes('id="admin-growth-trend-data"'));
    assert.ok(dashboard.includes('formatLocaleDate(point.date, locale)'));

    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    for (const language of languages) {
        const start = localeSource.indexOf('    ' + language + ': {');
        const nextLocaleStarts = languages
            .map((candidate) =>
                localeSource.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start);
        const end =
            nextLocaleStarts.length > 0
                ? Math.min(...nextLocaleStarts)
                : localeSource.indexOf(
                      '\n};\n\nexport function normalizeLocale',
                      start,
                  );
        const dictionary = localeSource.slice(start, end);
        assert.notEqual(start, -1, language + ' dictionary must exist');

        for (const key of keys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});
