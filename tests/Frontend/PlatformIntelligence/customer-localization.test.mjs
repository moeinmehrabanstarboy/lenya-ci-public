import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('Customer 360 follows selected locale, direction and timezone-aware calendar formatting', () => {
    const page = read('resources/js/pages/admin/intelligence/customer.tsx');

    assert.ok(
        page.includes(
            'normalizeLocale(usePage<{ locale?: string }>().props.locale)',
        ),
    );
    assert.ok(page.includes('dir={localeDirection(locale)}'));
    assert.ok(page.includes('lang={locale}'));
    assert.ok(page.includes('formatLocaleDate(value, locale)'));
    assert.ok(page.includes('formatLocaleDateTime(value, locale)'));
    assert.equal(page.includes('formatPersianDate'), false);
    assert.equal(page.includes('formatPersianDateTime'), false);
    assert.equal(page.includes('dir="rtl"'), false);
    assert.ok(page.includes("localizedValue(locale, 'event'"));
    assert.ok(page.includes("localizedValue(locale, 'module'"));
    assert.ok(page.includes("localizedValue(locale, 'role'"));
    assert.ok(page.includes("localizedValue(locale, 'subscription'"));
    assert.equal(page.includes('const eventLabels:'), false);
    assert.equal(page.includes('const moduleLabels:'), false);
    assert.equal(page.includes('const roleLabels:'), false);
    assert.equal(page.includes('const subscriptionLabels:'), false);
});

void test('Customer 360 labels and role, module, event and subscription values exist in all five central locale dictionaries', () => {
    const locale = read('resources/js/lib/locale.ts');
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = [
        'pageTitle',
        'eyebrow',
        'description',
        'featureKicker',
        'featureAdoption',
        'analyticsDisabled',
        'consentRequired',
        'featuresWithEvents',
        'trackedFeatures',
        'unknownFeatureKeys',
        'partialCoverage',
        'tableCaption',
        'feature',
        'section',
        'usageCount',
        'firstUse',
        'lastUse',
        'dataStatus',
        'usageRecorded',
        'noFeatureEvent',
        'unregisteredFeatures',
        'notAvailable',
        'platformAdmin',
        'account',
        'memberSince',
        'reportDate',
        'backToCustomers',
        'emailNotSet',
        'metric.organizationMembership',
        'metric.organizationMembershipNote',
        'metric.workspaces',
        'metric.workspacesNote',
        'metric.activeBranches',
        'metric.activeBranchesNote',
        'metric.trackedInteractions',
        'metric.trackedInteractionsNote',
        'tenantKicker',
        'connectedOrganizations',
        'noActiveOrganization',
        'rolePrefix',
        'subscriptionNotRecorded',
        'planPrefix',
        'notDefined',
        'startsAt',
        'endsAt',
        'renewalStopped',
        'activityKicker',
        'latestActivity',
        'noEvents',
        'noProductEvents',
        'noModule',
        'workspaceKicker',
        'workspaceProfile',
        'workspaceCount',
        'noActiveWorkspaces',
        'personalWorkspace',
        'businessWorkspace',
        'profilePrefix',
        'organizationRolePrefix',
        'activeBranchesPrefix',
        'baseProfileModules',
        'noStandardProfile',
        'licensedModules',
        'licensedModulesMissing',
        'privacyNote',
        'role.owner',
        'role.admin',
        'role.manager',
        'role.member',
        'role.employee',
        'subscription.active',
        'subscription.canceled',
        'subscription.expired',
        'subscription.past_due',
        'subscription.suspended',
        'event.user.registered',
        'event.workspace.created',
        'event.module.viewed',
        'event.feature.used',
        'module.auth',
        'module.dashboard',
        'module.subscriptions',
        'module.growth',
        'module.personal-finance',
        'module.workspace',
        'module.projects',
        'module.store',
        'module.operations',
        'module.manufacturing',
        'module.restaurant',
        'module.hospitality',
        'module.gaming',
        'module.payroll',
        'module.reports',
        'module.settings',
        'module.members',
        'module.integrations',
        'module.finance',
        'module.branches',
        'module.inventory',
        'module.rental',
        'module.industry_workflows',
    ];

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
                dictionary.includes(
                    "'adminIntelligence.customer." + key + "':",
                ),
                language + ' is missing ' + key,
            );
        }
    }
});

void test('every registered Platform Feature Catalog label is translated in all five locales', () => {
    const locale = read('resources/js/lib/locale.ts');
    const page = read('resources/js/pages/admin/intelligence/customer.tsx');
    const catalog = read('app/Support/PlatformIntelligence/PlatformFeatureCatalog.php');
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const featureKeys = Array.from(
        catalog.matchAll(/\['key'\s*=>\s*'([^']+)'/g),
        (match) => match[1],
    );

    assert.equal(featureKeys.length, 66);
    assert.ok(
        page.includes("localizedValue(locale, 'feature', feature.feature_key)"),
    );
    assert.equal(page.includes('{feature.label}'), false);

    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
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

        for (const featureKey of featureKeys) {
            assert.ok(
                dictionary.includes(
                    "'adminIntelligence.customer.feature." +
                        featureKey +
                        "':",
                ),
                language + ' is missing feature label ' + featureKey,
            );
        }
    }
});
