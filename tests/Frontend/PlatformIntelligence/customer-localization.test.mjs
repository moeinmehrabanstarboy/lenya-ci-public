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
        'profile.commercial.retail',
        'profile.commercial.restaurant',
        'profile.commercial.cafe',
        'profile.commercial.gaming_center',
        'profile.commercial.hotel',
        'profile.commercial.guest_house',
        'profile.commercial.rental_goods',
        'profile.commercial.auto_service',
        'profile.commercial.sports_facility',
        'profile.commercial.medical_practice',
        'profile.commercial.beauty_clinic',
        'profile.commercial.insurance_agency',
        'profile.commercial.distribution',
        'profile.commercial.property_agency',
        'profile.commercial.hair_salon',
        'profile.commercial.car_wash',
        'profile.commercial.after_sales',
        'profile.commercial.confectionery',
        'profile.commercial.supermarket',
        'profile.commercial.iron',
        'profile.commercial.tile_ceramic',
        'profile.commercial.glass',
        'profile.commercial.paint_tools',
        'profile.commercial.building_materials',
        'profile.commercial.clothing',
        'profile.commercial.bags_shoes',
        'profile.commercial.eyewear',
        'profile.commercial.textile_trade',
        'profile.commercial.cosmetics',
        'profile.commercial.auto_parts',
        'profile.commercial.tire',
        'profile.commercial.battery',
        'profile.commercial.computer_mobile',
        'profile.commercial.home_appliances',
        'profile.commercial.electronics',
        'profile.commercial.watch',
        'profile.commercial.gold_jewelry',
        'profile.industrial.bakery_grains',
        'profile.industrial.recycling',
        'profile.industrial.wood_mdf',
        'profile.industrial.stone_processing',
        'profile.commercial.currency_exchange',
        'profile.commercial.other_services',
        'profile.industrial.other_manufacturing',
        'profile.commercial.stationery',
        'profile.commercial.bedding',
        'profile.commercial.carpet',
        'profile.commercial.protein_foods',
        'profile.commercial.safety_equipment',
        'profile.commercial.haberdashery',
        'profile.commercial.medical_supplies',
        'profile.commercial.trading_company',
        'profile.commercial.china_crystal',
        'profile.commercial.kitchenware',
        'profile.commercial.baby_goods',
        'profile.commercial.sporting_goods',
        'profile.commercial.handicrafts',
        'profile.commercial.disposable_goods',
        'profile.commercial.animal_feed',
        'profile.commercial.butcher',
        'profile.commercial.print_copy_center',
        'profile.commercial.heating_cooling',
        'profile.industrial.tannery',
        'profile.commercial.produce_market',
        'profile.commercial.catering',
        'profile.commercial.legacy',
        'profile.industrial.factory',
        'profile.industrial.workshop',
        'profile.industrial.production_unit',
        'profile.industrial.assembly_unit',
        'profile.contracting.independent',
        'profile.contracting.company',
        'profile.contracting.project_team',
        'module.project_accounting',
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

void test('every registered platform feature, workspace profile and module label is translated in all five locales', () => {
    const locale = read('resources/js/lib/locale.ts');
    const page = read('resources/js/pages/admin/intelligence/customer.tsx');
    const catalog = read(
        'app/Support/PlatformIntelligence/PlatformFeatureCatalog.php',
    );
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

    const workspaceCatalog = read(
        'app/Support/Workspaces/WorkspaceProfileCatalog.php',
    );
    const profileStart = workspaceCatalog.indexOf('private const PROFILES = [');
    const profileEnd = workspaceCatalog.indexOf(
        'private const MODULE_LABELS = [',
        profileStart,
    );
    const profileCatalog = workspaceCatalog.slice(profileStart, profileEnd);
    const profileIds = Array.from(
        profileCatalog.matchAll(/^[ \t]{8}'([^']+)' => \[$/gm),
        (match) => match[1],
    );
    const moduleStart = workspaceCatalog.indexOf(
        'private const MODULE_LABELS = [',
    );
    const moduleEnd = workspaceCatalog.indexOf('    ];', moduleStart);
    const moduleKeys = Array.from(
        workspaceCatalog
            .slice(moduleStart, moduleEnd)
            .matchAll(/^\s*'([^']+)'\s*=>/gm),
        (match) => match[1],
    );

    assert.equal(profileIds.length, 73);
    assert.equal(moduleKeys.length, 15);
    assert.ok(page.includes('workspace.profile_module_keys.map('));
    assert.ok(page.includes('workspace.licensed_module_keys?.map('));
    assert.ok(page.includes('localizedProfileName(locale, workspace)'));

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
                    "'adminIntelligence.customer.feature." + featureKey + "':",
                ),
                language + ' is missing feature label ' + featureKey,
            );
        }

        for (const profileId of profileIds) {
            assert.ok(
                dictionary.includes(
                    "'adminIntelligence.customer.profile." + profileId + "':",
                ),
                language + ' is missing workspace profile ' + profileId,
            );
        }

        for (const moduleKey of moduleKeys) {
            assert.ok(
                dictionary.includes(
                    "'adminIntelligence.customer.module." + moduleKey + "':",
                ),
                language + ' is missing workspace module ' + moduleKey,
            );
        }
    }
});
