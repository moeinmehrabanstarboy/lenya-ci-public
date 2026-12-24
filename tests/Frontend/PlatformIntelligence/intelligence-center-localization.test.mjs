import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('Intelligence Center overview and customers use the selected account locale', () => {
    const page = read('resources/js/pages/admin/intelligence/index.tsx');

    assert.ok(page.includes('normalizeLocale(usePage<{ locale?: string }>().props.locale)'));
    assert.ok(page.includes("section === 'customers'"));
    assert.ok(page.includes('dir={localeDirection(locale)}'));
    assert.ok(page.includes('lang={locale}'));
    assert.ok(page.includes('localizedSectionLabel'));
    assert.ok(page.includes('formatLocaleDate(value, locale)'));
    assert.ok(page.includes('formatLocaleDateTime(value, locale)'));
    assert.ok(page.includes('new Intl.NumberFormat(locale ==='));
    assert.ok(page.includes("localizedCenterValue(locale, 'module'"));
    assert.ok(page.includes("localizedCenterValue(locale, 'event'"));
    assert.ok(page.includes("localizedCenterValue(locale, 'section'"));
    assert.equal(page.includes('dir="rtl"'), false);
    assert.equal(page.includes('toLocaleString(\'fa-IR\')'), false);
    assert.equal(page.includes('formatPersianDate'), false);
    assert.equal(page.includes('formatPersianDateTime'), false);
});

void test('Intelligence Center keeps a Persian fallback for sections not yet localized', () => {
    const page = read('resources/js/pages/admin/intelligence/index.tsx');

    assert.ok(page.includes("const locale = localizedSection ? selectedLocale : 'fa'"));
    assert.ok(page.includes('const legacy = scope === \'module\''));
    assert.ok(page.includes('labels[value]'));
    assert.ok(page.includes('eventLabels[value]'));
});

void test('Intelligence Center shell, overview, customers and event labels exist in all five central dictionaries', () => {
    const locale = read('resources/js/lib/locale.ts');
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = ["title","description","platformAccess","updatedAt","navigationLabel","analyticsNavigation","privacyNotice","customerSearch","fromDate","toDate","applyFilters","downloadCsv","csvPrivacy","section.overview","section.customers","section.behavior","section.needs","section.products","section.growth","section.flame","section.health","section.opportunities","section.personalization","section.feedback","section.trends","section.experiments","section.privacy","section.reports","status.available","status.insufficient","empty.noSyntheticData","overview.noEvents","overview.trendAria","overview.noModuleData","overview.views","overview.users","overview.registeredUsers","overview.registeredUsersNote","overview.activeWorkspaces","overview.activeWorkspacesNote","overview.organizations","overview.organizationsNote","overview.behaviorEvents","overview.selectedRange","overview.subscriptions","overview.subscriptionsNote","overview.activityTrend","overview.activeUsersCaption","overview.topModules","overview.latestEvents","overview.noModule","overview.subscriptionHealth","overview.noSubscriptionData","customers.totalUsers","customers.totalUsersNote","customers.usersWithEvents","customers.usersWithEventsNote","customers.accountWorkspaceView","customers.maxResults","customers.noSearchResults","customers.customer","customers.workspaces","customers.organizations","customers.events","customers.lastActivity","customers.emailNotSet","customers.openCustomerProfile","customers.insufficientActivity","event.page_view","event.cta_click","event.lead_submit","event.demo_request","event.trial_activation","event.purchase","event.module.viewed","event.feature.used","event.workflow.started","event.workflow.completed","event.workflow.failed","event.plan.comparison.viewed","event.checkout.started","event.subscription.activated","event.subscription.upgraded","event.subscription.cancelled","event.flame.action.completed","event.search.no_results","event.support.requested"];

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
                dictionary.includes("'adminIntelligence.index." + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});
