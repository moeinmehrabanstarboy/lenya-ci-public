import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const dashboard = readFileSync(
    fromRoot('../../../resources/js/pages/dashboard.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const dashboardStyles = readFileSync(
    fromRoot('../../../resources/css/dashboard-experience.css'),
    'utf8',
);
const layoutBuilder = readFileSync(
    fromRoot(
        '../../../resources/js/components/dashboard/dashboard-layout-builder.tsx',
    ),
    'utf8',
);
const activityCalendar = readFileSync(
    fromRoot('../../../resources/js/components/UserActivityCalendar.tsx'),
    'utf8',
);
const featureCatalog = readFileSync(
    fromRoot(
        '../../../app/Support/PlatformIntelligence/PlatformFeatureCatalog.php',
    ),
    'utf8',
);

void test('the complete dashboard chrome has translated messages for every supported locale', () => {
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
            'dashboard.title',
            'dashboard.breadcrumb',
            'dashboard.profile.kicker',
            'dashboard.profile.account',
            'dashboard.profile.subtitle',
            'dashboard.profile.email',
            'dashboard.profile.emailUnverified',
            'dashboard.profile.joined',
            'dashboard.profile.localTime',
            'dashboard.profile.edit',
            'dashboard.achievements.title',
            'dashboard.achievements.all',
            'dashboard.achievements.award',
            'dashboard.achievements.points',
            'dashboard.achievements.completed',
            'dashboard.achievements.fallback',
            'dashboard.achievements.completedAt',
            'dashboard.achievements.empty',
            'dashboard.active.kicker',
            'dashboard.active.title',
            'dashboard.active.description',
            'dashboard.active.range',
            'dashboard.active.count',
            'dashboard.active.days',
            'dashboard.active.lastActivity',
            'dashboard.active.enter',
            'dashboard.active.emptyTitle',
            'dashboard.active.emptyDescription',
            'dashboard.insights.kicker',
            'dashboard.insights.title',
            'dashboard.insights.period',
            'dashboard.insights.workspaces.title',
            'dashboard.insights.workspaces.caption',
            'dashboard.insights.activities.title',
            'dashboard.insights.activities.caption',
            'dashboard.insights.days.title',
            'dashboard.insights.days.caption',
            'dashboard.insights.missions.title',
            'dashboard.insights.missions.caption',
            'dashboard.quick.kicker',
            'dashboard.quick.title',
            'dashboard.quick.description',
            'dashboard.workspace.groupEmpty',
            'dashboard.workspace.accountLabel',
            'dashboard.workspace.subscriptionLabel',
            'dashboard.workspace.subscriptionSummary',
            'dashboard.workspace.subscriptionUnavailable',
            'dashboard.workspace.plans',
            'dashboard.workspace.emptyTitle',
            'dashboard.workspace.archivedDescription',
            'dashboard.workspace.createDescription',
            'dashboard.workspace.plansDescription',
            'dashboard.workspace.createFirst',
            'dashboard.workspace.viewPlans',
            'dashboard.workspace.sectionLabel',
            'dashboard.workspace.sectionTitle',
            'dashboard.workspace.sectionDescription',
            'dashboard.workspace.resultPrefix',
            'dashboard.workspace.unit',
            'dashboard.workspace.searchPlaceholder',
            'dashboard.workspace.searchAria',
            'dashboard.workspace.sortLabel',
            'dashboard.workspace.sortAria',
            'dashboard.workspace.sortName',
            'dashboard.workspace.sortBranches',
            'dashboard.workspace.resetFilters',
            'dashboard.workspace.filterAria',
            'dashboard.workspace.filterAll',
            'dashboard.workspace.filterCommercial',
            'dashboard.workspace.filterIndustrial',
            'dashboard.workspace.filterContracting',
            'dashboard.workspace.filterShared',
            'dashboard.workspace.noResultsTitle',
            'dashboard.workspace.noResultsDescription',
            'dashboard.workspace.showAll',
            'dashboard.workspace.personal.title',
            'dashboard.workspace.personal.description',
            'dashboard.workspace.commercial.title',
            'dashboard.workspace.commercial.description',
            'dashboard.workspace.industrial.title',
            'dashboard.workspace.industrial.description',
            'dashboard.workspace.contracting.title',
            'dashboard.workspace.contracting.description',
            'dashboard.workspace.shared.title',
            'dashboard.workspace.shared.description',
            'dashboard.workspace.archived.title',
            'dashboard.workspace.archived.description',
            'dashboard.security.title',
            'dashboard.security.description',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('dashboard exposes account-pinned operations and navigation progress', () => {
    assert.match(dashboard, /navigation\?: NavigationShortcutPreferences/);
    assert.match(
        dashboard,
        /pinnedHrefs=\{uxPreferences\?\.navigation\?\.pinned \?\? \[\]\}/,
    );
    assert.match(dashboard, /const pinnedItems = pinnedHrefs/);
    assert.match(
        dashboard,
        /filter\(\(item\) => !pinnedHrefs\.includes\(item\.href\)\)/,
    );
    assert.match(
        dashboard,
        /aria-labelledby="dashboard-pinned-operations-title"/,
    );
    assert.match(
        dashboard,
        /data-lenya-tour-target="dashboard-pinned-operations"/,
    );
    assert.match(dashboard, /dashboard\.pinned\.title/);
    assert.match(dashboard, /dashboard\.pinned\.description/);
    assert.match(dashboard, /dashboard\.pinned\.manage/);
    assert.match(dashboard, /onStart=\{\(\) => \{/);
    assert.match(dashboard, /recordNavigationShortcutUse\(item\.href\)/);
    assert.match(dashboard, /LoaderCircle[\s\S]{0,100}animate-spin/);
    assert.match(dashboard, /aria-busy=\{navigating\}/);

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
            'dashboard.pinned.title',
            'dashboard.pinned.description',
            'dashboard.pinned.manage',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
        assert.ok(dictionary.includes("'featureDiscovery.navigating':"));
    }
});

void test('dashboard uses the selected locale for labels, direction, numbers, search and dates', () => {
    assert.match(dashboard, /locale: localePreference/);
    assert.match(
        dashboard,
        /const locale = normalizeLocale\(localePreference\)/,
    );
    assert.match(dashboard, /const direction = localeDirection\(locale\)/);
    assert.match(
        dashboard,
        /<div\s+dir=\{direction\}\s+className="dashboard-experience/,
    );
    assert.match(dashboard, /formatLocaleDate\(date, locale, timezone\)/);
    assert.match(
        dashboard,
        /new Intl\.NumberFormat\(\s*locale === 'fa' \? 'fa-IR' : locale,?\s*\)/,
    );
    assert.match(
        dashboard,
        /buildShortcutGroups\(workspace, canCreateWorkspace, locale\)/,
    );
    assert.doesNotMatch(dashboard, /toLocaleLowerCase\('fa-IR'\)/);
    assert.doesNotMatch(dashboard, /dir="rtl"/);
    assert.match(dashboard, /dashboard\.workspace\.filterAll/);
    assert.match(dashboard, /dashboard\.workspace\.filterCommercial/);
    assert.match(activityCalendar, /activity\.calendar\.aria/);
    assert.doesNotMatch(dashboard, /label: '[\u0600-\u06FF]/);
});

void test('dashboard layout controls announce reorder actions and identify widget visibility targets', () => {
    assert.match(layoutBuilder, /aria-live="polite"/);
    assert.match(
        layoutBuilder,
        /document\.querySelector<HTMLElement>\(\s*'\.dashboard-layout-editor',?\s*\)/,
    );
    assert.match(
        layoutBuilder,
        /editor\.addEventListener\('keydown', handleHistoryShortcut\)/,
    );
    assert.match(
        layoutBuilder,
        /editor\.removeEventListener\('keydown', handleHistoryShortcut\)/,
    );
    assert.match(layoutBuilder, /!event\.altKey/);
    assert.match(layoutBuilder, /event\.defaultPrevented/);
    assert.match(
        layoutBuilder,
        /target\.closest\(\s*'input, textarea, select, \[contenteditable="true"\]'/,
    );
    assert.doesNotMatch(
        layoutBuilder,
        /window\.addEventListener\('keydown', handleHistoryShortcut\)/,
    );
    assert.match(layoutBuilder, /dashboard\.layout\.moveUp/);
    assert.match(layoutBuilder, /dashboard\.layout\.moveDown/);
    assert.match(layoutBuilder, /dashboard\.layout\.hideWidget/);
    assert.match(layoutBuilder, /dashboard\.layout\.showWidget/);
    assert.match(layoutBuilder, /title: item\.label/);
    assert.match(
        layoutBuilder,
        /recordPlatformFeatureUse\([\s\S]{0,100}'dashboard',\s*'dashboard\.layout\.save'/,
    );
    assert.match(
        featureCatalog,
        /'key' => 'dashboard\.layout\.save', 'module' => 'dashboard'/,
    );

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

        assert.ok(
            dictionary.includes("'dashboard.layout.hideWidget':"),
            `${language} is missing the hide widget accessible label`,
        );
        assert.ok(
            dictionary.includes("'dashboard.layout.showWidget':"),
            `${language} is missing the show widget accessible label`,
        );
    }
});

void test('workspace directory filters use stable family counts and resilient Persian search', () => {
    assert.match(dashboard, /function normalizeWorkspaceSearchText/);
    assert.match(dashboard, /\.normalize\('NFKC'\)/);
    assert.match(dashboard, /function workspaceFamily/);
    assert.match(dashboard, /const familyCounts = useMemo/);
    assert.match(dashboard, /industrial: business\.filter/);
    assert.match(dashboard, /count: familyCounts\.industrial/);
    assert.doesNotMatch(
        dashboard,
        /count: familyWorkspaces\.industrial\.length/,
    );
    assert.match(dashboard, /workspace\.isCollaborative !== true/);
    assert.match(dashboard, /key="industrial"/);
    assert.match(dashboard, /key="commercial"/);
    assert.match(dashboard, /key="contracting"/);
});

void test('workspace cards use FLIP transitions while respecting reduced-motion preferences', () => {
    assert.match(dashboard, /useLayoutEffect\(/);
    assert.match(dashboard, /previousCardPositions/);
    assert.match(dashboard, /getBoundingClientRect\(\)/);
    assert.match(dashboard, /card\.animate\(keyframes/);
    assert.match(dashboard, /duration: 380/);
    assert.match(dashboard, /prefers-reduced-motion: reduce/);
    assert.match(dashboard, /data-workspace-card-id=\{workspace\.id\}/);
    assert.match(dashboard, /dashboard-workspace-grid/);
    assert.match(dashboardStyles, /\.dashboard-filter-button:active/);
    assert.match(
        dashboardStyles,
        /\.dashboard-filter-button\[aria-pressed='true'\] span/,
    );
    assert.match(dashboardStyles, /@media \(prefers-reduced-motion: reduce\)/);
});
