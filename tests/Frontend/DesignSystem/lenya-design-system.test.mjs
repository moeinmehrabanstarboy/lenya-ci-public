import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const authSimpleLayout = readFileSync(
    fromRoot('../../../resources/js/layouts/auth/auth-simple-layout.tsx'),
    'utf8',
);
const appCss = readFileSync(fromRoot('../../../resources/css/app.css'), 'utf8');
const scrollbarCss = readFileSync(
    fromRoot('../../../resources/css/lenya-scrollbar.css'),
    'utf8',
);
const designSystem = readFileSync(
    fromRoot('../../../resources/css/lenya-design-system.css'),
    'utf8',
);
const liquidGlassSystem = readFileSync(
    fromRoot('../../../resources/css/liquid-glass-system.css'),
    'utf8',
);
const liquidGlassComponents = readFileSync(
    fromRoot('../../../resources/css/liquid-glass-components.css'),
    'utf8',
);
const liquidGlassShell = readFileSync(
    fromRoot('../../../resources/css/liquid-glass-shell.css'),
    'utf8',
);
const liquidGlassDashboard = readFileSync(
    fromRoot('../../../resources/css/liquid-glass-dashboard.css'),
    'utf8',
);
const liquidGlassResponsive = readFileSync(
    fromRoot('../../../resources/css/liquid-glass-responsive.css'),
    'utf8',
);
const liquidGlassPageCoverage = readFileSync(
    fromRoot('../../../resources/css/liquid-glass-page-coverage.css'),
    'utf8',
);
const liquidGlassSpecialist = readFileSync(
    fromRoot('../../../resources/css/liquid-glass-specialist.css'),
    'utf8',
);
const liquidGlassMarketing = readFileSync(
    fromRoot('../../../resources/css/liquid-glass-marketing.css'),
    'utf8',
);
const landingHeader = readFileSync(
    fromRoot('../../../resources/js/components/landing/header.tsx'),
    'utf8',
);
const publicPlansPage = readFileSync(
    fromRoot('../../../resources/js/pages/plans/public.tsx'),
    'utf8',
);
const liquidGlassAi = readFileSync(
    fromRoot('../../../resources/js/components/ai/liquid-glass-ai.css'),
    'utf8',
);
const aiExperiencePage = readFileSync(
    fromRoot('../../../resources/js/components/ai/lenya-ai-experience.tsx'),
    'utf8',
);
const assistantFloatingPanel = readFileSync(
    fromRoot(
        '../../../resources/js/components/ai/assistant-floating-panel.tsx',
    ),
    'utf8',
);
const publicArticleLayout = readFileSync(
    fromRoot('../../../resources/js/layouts/public-article-layout.tsx'),
    'utf8',
);
const appUiSystem = readFileSync(
    fromRoot('../../../resources/css/app-ui-system.css'),
    'utf8',
);
const navigationCss = readFileSync(
    fromRoot('../../../resources/css/app-navigation.css'),
    'utf8',
);
const localeMessages = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const navigationComponent = readFileSync(
    fromRoot('../../../resources/js/components/app-top-navigation.tsx'),
    'utf8',
);
const appLogoComponent = readFileSync(
    fromRoot('../../../resources/js/components/app-logo.tsx'),
    'utf8',
);
const userInfoComponent = readFileSync(
    fromRoot('../../../resources/js/components/user-info.tsx'),
    'utf8',
);
const financialPayablesPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/financial-payables/index.tsx',
    ),
    'utf8',
);
const payrollPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/payroll/index.tsx'),
    'utf8',
);
const dashboardCss = readFileSync(
    fromRoot('../../../resources/css/dashboard-experience.css'),
    'utf8',
);
const dashboardProfileCss = readFileSync(
    fromRoot('../../../resources/css/dashboard-profile.css'),
    'utf8',
);
const dashboardPage = readFileSync(
    fromRoot('../../../resources/js/pages/dashboard.tsx'),
    'utf8',
);
const dataExchangePage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/data-exchange/index.tsx'),
    'utf8',
);
const growthPlans = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/plans/index.tsx'),
    'utf8',
);
const workspaceCard = readFileSync(
    fromRoot(
        '../../../resources/js/components/workspaces/core/WorkspaceCard.tsx',
    ),
    'utf8',
);
const skeletonComponent = readFileSync(
    fromRoot('../../../resources/js/components/ui/skeleton.tsx'),
    'utf8',
);
const appSidebar = readFileSync(
    fromRoot('../../../resources/js/components/app-sidebar.tsx'),
    'utf8',
);
const appHeader = readFileSync(
    fromRoot('../../../resources/js/components/app-header.tsx'),
    'utf8',
);
const breadcrumbsComponent = readFileSync(
    fromRoot('../../../resources/js/components/breadcrumbs.tsx'),
    'utf8',
);
const breadcrumbPrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/breadcrumb.tsx'),
    'utf8',
);
const dialogPrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/dialog.tsx'),
    'utf8',
);
const sheetPrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/sheet.tsx'),
    'utf8',
);
const localeDictionary = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const checkboxPrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/checkbox.tsx'),
    'utf8',
);
const buttonPrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/button.tsx'),
    'utf8',
);
const inputPrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/input.tsx'),
    'utf8',
);
const selectPrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/select.tsx'),
    'utf8',
);
const dropdownMenuPrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/dropdown-menu.tsx'),
    'utf8',
);
const navigationMenuPrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/navigation-menu.tsx'),
    'utf8',
);
const togglePrimitive = readFileSync(
    fromRoot('../../../resources/js/components/ui/toggle.tsx'),
    'utf8',
);
const workspaceMembersPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/members/index.tsx'),
    'utf8',
);

void test('the Lenya design-system foundation is loaded by the primary stylesheet', () => {
    assert.match(appCss, /@import\s+['"]\.\/lenya-design-system\.css['"]/);
});

void test('semantic tokens cover surfaces, content, status, typography and layout', () => {
    for (const token of [
        '--lenya-color-canvas',
        '--lenya-color-surface',
        '--lenya-color-content',
        '--lenya-color-interactive',
        '--lenya-color-success',
        '--lenya-color-warning',
        '--lenya-color-danger',
        '--lenya-font-family',
        '--lenya-line-height-body',
        '--lenya-letter-spacing-tight',
        '--lenya-opacity-muted',
        '--lenya-opacity-disabled',
        '--lenya-blur-overlay',
        '--lenya-icon-size-sm',
        '--lenya-icon-size-md',
        '--lenya-icon-size-lg',
        '--lenya-icon-size-xl',
        '--lenya-space-4',
        '--lenya-radius-card',
        '--lenya-shadow-raised',
        '--lenya-duration-standard',
        '--lenya-breakpoint-tablet',
    ]) {
        assert.ok(designSystem.includes(token), `Missing token: ${token}`);
    }
});

void test('light and dark themes define their own interactive and semantic surfaces', () => {
    assert.match(designSystem, /:root\s*\{[^}]*color-scheme:\s*light/s);
    assert.match(designSystem, /\.dark\s*\{[^}]*color-scheme:\s*dark/s);
    assert.match(designSystem, /--lenya-color-interactive-hover:/);
    assert.match(designSystem, /--lenya-color-danger:\s*var\(--destructive\)/);
});

void test('motion and skeleton styles respect reduced-motion preferences', () => {
    assert.match(designSystem, /prefers-reduced-motion:\s*no-preference/);
    assert.match(designSystem, /prefers-reduced-motion:\s*reduce/);
    assert.match(designSystem, /\.lenya-skeleton--text/);
    assert.match(designSystem, /\.lenya-skeleton--avatar/);
    assert.match(designSystem, /\.lenya-skeleton--card/);
    assert.match(designSystem, /\.lenya-skeleton--row/);
    assert.doesNotMatch(
        designSystem,
        /animation:\s*[^;]*infinite[^;]*;[^}]*prefers-reduced-motion/s,
    );
});

void test('motion utilities are opt-in and avoid global page-wide animation rules', () => {
    assert.match(designSystem, /\.lenya-motion-enter/);
    assert.match(designSystem, /\.lenya-motion-fade/);
    assert.doesNotMatch(designSystem, /(^|\n)\s*\*\s*\{[^}]*animation\s*:/s);
});

void test('the shared Skeleton primitive exposes semantic shapes and reduced-motion-safe styling', () => {
    for (const variant of ['text', 'avatar', 'card', 'row']) {
        assert.ok(
            skeletonComponent.includes(
                `${variant}: "lenya-skeleton--${variant}"`,
            ),
        );
        assert.ok(designSystem.includes(`.lenya-skeleton--${variant}`));
    }
    assert.match(skeletonComponent, /aria-hidden="true"/);
    assert.doesNotMatch(skeletonComponent, /animate-pulse/);
});

void test('legacy navigation repository links point to the canonical public Lenya repository', () => {
    const canonicalRepository =
        'https://github.com/moeinmehrabanstarboy/lenya-ci-public';
    assert.ok(appSidebar.includes(canonicalRepository));
    assert.ok(appHeader.includes(canonicalRepository));
    assert.doesNotMatch(appSidebar, /moeinmehrabanstarboy\/lenya-project/);
    assert.doesNotMatch(appHeader, /laravel\/react-starter-kit/);
});

void test('dialog and sheet close controls expose 44px targets, RTL-safe placement and visible keyboard focus', () => {
    const controls = [
        {
            name: 'Dialog',
            source: dialogPrimitive,
            slot: 'dialog-internal-close',
            endTag: '</DialogPrimitive.Close>',
        },
        {
            name: 'Sheet',
            source: sheetPrimitive,
            slot: 'sheet-internal-close',
            endTag: '</SheetPrimitive.Close>',
        },
    ];

    for (const control of controls) {
        const closeControl =
            control.source
                .split('data-slot="' + control.slot + '"')[1]
                ?.split(control.endTag)[0] ?? '';

        assert.match(
            closeControl,
            /size-11/,
            control.name + ' must have a 44px target',
        );
        assert.match(
            closeControl,
            /end-4/,
            control.name + ' must use logical inline positioning',
        );
        assert.match(closeControl, /focus-visible:ring-2/);
        assert.match(closeControl, /sr-only">\{closeLabel\}<\/span>/);
        assert.match(closeControl, /XIcon aria-hidden="true"/);
        assert.doesNotMatch(
            closeControl,
            /right-3|right-4|size-9|focus:ring-2/,
        );
        assert.ok(control.source.includes('usePage<{ locale?: string }>()'));
        assert.ok(control.source.includes('"common.close"'));
        assert.ok(control.source.includes('normalizeLocale(localePreference)'));
    }
});

void test('shared dialog and sheet close labels are translated in all supported locales', () => {
    const languages = {
        fa: 'بستن',
        en: 'Close',
        zh: '关闭',
        fr: 'Fermer',
        ru: 'Закрыть',
    };
    const source = localeDictionary;

    for (const [language, expectedLabel] of Object.entries(languages)) {
        const start = source.indexOf('    ' + language + ': {');
        assert.notEqual(start, -1, language + ' dictionary must exist');

        const nextLocale =
            Object.keys(languages)
                .map((candidate) =>
                    source.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? source.length;
        const dictionary = source.slice(start, nextLocale);

        assert.ok(
            dictionary.includes("'common.close': '" + expectedLabel + "'"),
            language,
        );
    }
});

void test('checkboxes keep a compact visual control with a minimum 24px hit area', () => {
    const checkboxClasses =
        checkboxPrimitive.match(/"([^"]*size-4[^"]*)"/)?.[1] ?? '';

    assert.match(checkboxClasses, /relative/);
    assert.match(checkboxClasses, /after:absolute/);
    assert.match(checkboxClasses, /after:-inset-1/);
    assert.match(checkboxClasses, /after:content-\[''\]/);
    assert.match(checkboxClasses, /focus-visible:ring-\[3px\]/);
});

void test('the current breadcrumb is announced as a page, not a disabled link', () => {
    const currentPage =
        breadcrumbPrimitive
            .split('function BreadcrumbPage')[1]
            ?.split('function BreadcrumbSeparator')[0] ?? '';

    assert.match(currentPage, /aria-current="page"/);
    assert.doesNotMatch(currentPage, /role="link"|aria-disabled/);
});

void test('breadcrumbs expose a localized RTL trail and direction-aware separators', () => {
    assert.match(breadcrumbsComponent, /dir=\{direction\}/);
    assert.match(
        breadcrumbsComponent,
        /aria-label=\{translate\(locale,\s*'navigation\.breadcrumbs'\)\}/,
    );
    assert.match(
        breadcrumbsComponent,
        /const SeparatorIcon = direction === 'rtl' \? ChevronLeft : ChevronRight/,
    );
    assert.match(
        breadcrumbsComponent,
        /<BreadcrumbSeparator>\s*<SeparatorIcon aria-hidden="true" \/>\s*<\/BreadcrumbSeparator>/,
    );
});

void test('the application navigation uses restrained semantic surfaces and motion', () => {
    assert.match(navigationCss, /\.lenya-app-nav\s*\{/);
    assert.match(
        navigationCss,
        /background-color:\s*var\(--lenya-color-canvas\)/,
    );
    assert.match(navigationCss, /\.lenya-app-nav-link\.is-active/);
    assert.match(navigationCss, /\.lenya-command-card:hover/);
    assert.match(navigationCss, /prefers-reduced-motion:\s*reduce/);
    const mobileDockRule =
        navigationCss.match(
            /\.lenya-mobile-dock\s*\{\s*position:\s*fixed;[\s\S]*?\n\s*\}/,
        )?.[0] ?? '';
    assert.ok(mobileDockRule.includes('backdrop-filter: blur(22px)'));

    const pageEnterAnimation =
        navigationCss.match(
            /@keyframes lenya-page-enter\s*\{[\s\S]*?\n\}\s*\.lenya-app-content\.is-page-entering\s*\{[^}]*\}/,
        )?.[0] ?? '';
    assert.ok(pageEnterAnimation.includes('animation: lenya-page-enter'));
    assert.match(pageEnterAnimation, /transform: translate3d/);
    assert.match(
        navigationCss,
        /@media \(prefers-reduced-motion: reduce\)\s*\{\s*\.lenya-app-content\.is-page-entering\s*\{\s*animation: none !important;/,
    );

    const pageActionsSurface =
        navigationCss.match(
            /\.lenya-page-actions-panel-inner\s*\{[^}]*\}/,
        )?.[0] ?? '';
    assert.ok(
        pageActionsSurface.includes('backdrop-filter: blur(18px)'),
        'The floating page-actions surface keeps its dedicated glass material.',
    );
    assert.match(
        navigationCss,
        /\.lenya-mobile-dock-item\.is-featured\s*\{[\s\S]*?backdrop-filter:\s*blur\(16px\) saturate\(1\.25\)/,
    );
    const appNavigationSurface =
        navigationCss.match(/\.lenya-app-nav\s*\{[^}]*\}/)?.[0] ?? '';
    assert.doesNotMatch(
        appNavigationSurface,
        /backdrop-filter|filter:\s*blur/,
        'The global navigation container stays optically clear while floating controls use glass.',
    );
    assert.match(
        navigationCss,
        /\.lenya-app-skip-link\s*\{[^}]*transform:\s*translateY\(-160%\)/s,
    );
    assert.match(
        navigationCss,
        /\.lenya-app-skip-link:focus\s*\{[^}]*transform:\s*translateY\(0\)/s,
    );
});

void test('navigation retains permission-aware shortcuts and branch setup', () => {
    assert.match(
        navigationComponent,
        /buildShortcutGroups\(activeWorkspace,\s*canCreateWorkspace,\s*locale\)/,
    );
    assert.match(navigationComponent, /workspace\.canViewFinancialAccounts/);
    assert.match(navigationComponent, /workspace\.canViewReports/);
    assert.match(navigationComponent, /requiresActiveBranch/);
    assert.match(navigationComponent, /WorkspaceBranchSetupDialog/);
    assert.match(navigationComponent, /router\.post\('\/tenant\/switch'/);
});

void test('the central dashboard uses semantic surfaces and restrained reveal motion', () => {
    assert.match(dashboardCss, /\.dashboard-hero\s*\{/);
    assert.match(
        dashboardCss,
        /background-color:\s*var\(--lenya-color-surface\)/,
    );
    assert.match(dashboardCss, /--lenya-color-interactive/);
    assert.match(dashboardCss, /prefers-reduced-motion:\s*reduce/);
    assert.match(dashboardCss, /animation:\s*none\s*!important/);
    assert.doesNotMatch(dashboardCss, /backdrop-filter|filter:\s*blur/);
    assert.match(dashboardCss, /@keyframes dashboard-layout-resize/);
    assert.match(
        liquidGlassDashboard,
        /backdrop-filter:\s*blur\(var\(--lenya-glass-blur-floating\)\)/,
    );
    assert.match(dashboardPage, /IntersectionObserver/);
    assert.match(dashboardPage, /data-dashboard-reveal/);
    assert.match(dashboardPage, /is-dashboard-visible/);
    const accountBarStart = dashboardPage.indexOf(
        'className="dashboard-account-bar"',
    );
    const accountBarEnd = dashboardPage.indexOf('>', accountBarStart);
    const accountBar = dashboardPage.slice(accountBarStart, accountBarEnd);
    assert.ok(accountBar.includes('data-dashboard-reveal'));
    assert.match(dashboardCss, /transition: transform 760ms/);
    assert.match(dashboardCss, /opacity: 1/);
});

void test('dashboard filters, personal entry, shared workspaces, quota and archive remain available', () => {
    assert.match(
        dashboardPage,
        /personal:\s*filteredPersonal\.length\s*>\s*0\s*\|\|\s*!hasActiveWorkspaceFilters/,
    );
    for (const contract of [
        'type WorkspaceFilter',
        "'commercial'",
        "'industrial'",
        "'contracting'",
        "'shared'",
        "workspaceSort === 'branches'",
        'WorkspaceQuotaNotice',
        'WorkspaceOwnershipRequests',
        'WorkspaceEmptyState',
        'archivedWorkspaces',
    ]) {
        assert.ok(
            dashboardPage.includes(contract),
            `Missing dashboard contract: ${contract}`,
        );
    }
});

void test('workspace cards preserve financial, branch, vertical and read-only access gates', () => {
    for (const contract of [
        'workspace.canViewFinancialAccounts',
        'workspace.canManageBranches',
        'workspace.canReadOperations',
        'workspace.canReadStore',
        'workspace.canReadRestaurant',
        'workspace.canReadGaming',
        'workspace.canReadHospitality',
        'workspace.isReadOnly',
        'WorkspaceBranchSetupDialog',
        '/restore',
    ]) {
        assert.ok(
            workspaceCard.includes(contract),
            `Missing workspace-card contract: ${contract}`,
        );
    }
});

void test('shared application surfaces and controls follow semantic HIG tokens', () => {
    for (const token of [
        '--lenya-color-canvas',
        '--lenya-color-surface',
        '--lenya-color-content',
        '--lenya-color-interactive',
        '--lenya-color-danger',
        '--lenya-radius-control',
        '--lenya-radius-card',
        '--lenya-duration-fast',
        '--lenya-easing-standard',
    ]) {
        assert.ok(
            appUiSystem.includes(token),
            `Missing shared UI token: ${token}`,
        );
    }

    for (const slot of [
        'card',
        'input',
        'button',
        'select-trigger',
        'select-content',
        'dropdown-menu-content',
        'checkbox',
        'toggle',
        'toggle-group-item',
        'dialog-content',
        'sheet-content',
        'tooltip-content',
        'alert',
        'badge',
    ]) {
        assert.match(
            appUiSystem,
            new RegExp('data-slot=[\'"]' + slot + '[\'"]'),
            `Missing shared slot: ${slot}`,
        );
    }

    assert.match(appUiSystem, /:focus-visible/);
    assert.match(appUiSystem, /aria-invalid/);
    assert.match(appUiSystem, /prefers-reduced-motion:\s*reduce/);
    assert.doesNotMatch(
        appUiSystem,
        /radial-gradient|linear-gradient|translateY\(|letter-spacing:\s*-/,
    );
});

void test('shared utility classes keep their existing application contracts', () => {
    for (const utility of [
        'lenya-page-heading',
        'lenya-page-actions',
        'lenya-form-actions',
        'lenya-toolbar-actions',
        'lenya-form-grid',
        'lenya-form-field',
        'lenya-form-field--full',
        'lenya-form-section',
        'lenya-filter-bar',
        'lenya-table-shell',
        'lenya-empty-state',
        'lenya-metric-grid',
        'lenya-interactive-card',
    ]) {
        assert.ok(
            appUiSystem.includes(`.${utility}`),
            `Missing shared utility: ${utility}`,
        );
    }
});

void test('dashboard profile, activity and workspace sections use live account data', () => {
    assert.match(dashboardPage, /className="dashboard-experience/);
    assert.match(dashboardPage, /<DashboardLayoutBuilder/);
    assert.match(
        dashboardPage,
        /<DashboardLayoutBuilder[\s\S]*items=\{dashboardLayoutItems\}/,
    );
    assert.match(dashboardCss, /\.dashboard-layout-grid\s*\{/);
    assert.match(dashboardPage, /function PersonalProfileCard/);
    assert.match(dashboardPage, /auth\.user/);
    assert.match(dashboardPage, /<UserActivityCalendar/);
    assert.match(dashboardPage, /mostActiveWorkspaces/);
    assert.match(dashboardPage, /dashboardInsights/);
    assert.match(dashboardPage, /achievements/);
    assert.match(dashboardPage, /activeWorkspace/);
    assert.match(dashboardProfileCss, /\.dashboard-profile-card\s*\{/);
    assert.match(dashboardProfileCss, /\.dashboard-profile-card\s*\{/);
    assert.match(dashboardProfileCss, /\.dashboard-achievement-grid\s*\{/);
    assert.match(dashboardProfileCss, /\.dashboard-active-workspace-grid\s*\{/);
    assert.match(dashboardCss, /\.dashboard-workspace-toolbar\s*\{/);
    assert.match(dashboardCss, /@media \(max-width: 860px\)/);
    assert.match(
        dashboardCss,
        /\.dashboard-filter-button\[aria-pressed='true'\]/,
    );
    const selectedFilterStart = dashboardCss.lastIndexOf(
        ".dashboard-filter-button[aria-pressed='true'] {",
    );
    const selectedFilterStyles =
        dashboardCss.slice(selectedFilterStart).split('}')[0] ?? '';
    assert.match(
        selectedFilterStyles,
        /background-color:\s*var\(--lenya-color-interactive-soft\)/,
    );
    assert.match(
        selectedFilterStyles,
        /color:\s*var\(--lenya-color-interactive\)/,
    );
    assert.doesNotMatch(selectedFilterStyles, /color:\s*white/);
    assert.doesNotMatch(dashboardCss, /backdrop-filter|filter:\s*blur/);
});

void test('growth plan status labels use the semantic success token', () => {
    assert.ok(growthPlans.includes('text-[var(--lenya-color-success)]'));
});

void test('shared interactive primitives preserve 44px targets at every breakpoint', () => {
    assert.match(buttonPrimitive, /min-h-11/);
    assert.doesNotMatch(buttonPrimitive, /sm:min-h-0/);
    assert.match(buttonPrimitive, /icon:\s*"size-11 min-w-11"/);
    assert.doesNotMatch(buttonPrimitive, /sm:size-9|sm:min-w-0/);

    assert.match(
        inputPrimitive,
        /flex h-9 min-h-11 w-full/,
        'Shared text and date inputs must keep a 44px minimum on desktop and mobile',
    );
    assert.match(
        selectPrimitive,
        /flex min-h-11 w-fit items-center/,
        'Shared SelectTrigger must keep a 44px minimum for both size variants',
    );
    assert.doesNotMatch(selectPrimitive, /sm:min-h-0/);
    assert.match(
        selectPrimitive,
        /min-h-11 w-full cursor-default/,
        'Select menu options must retain a 44px minimum target',
    );
    assert.equal(
        (selectPrimitive.match(/min-h-11/g) ?? []).length,
        4,
        'Select triggers, options and both overflow controls must remain 44px high',
    );

    assert.equal(
        (dropdownMenuPrimitive.match(/min-h-11/g) ?? []).length,
        4,
        'Dropdown action, checkbox, radio and submenu items must remain 44px high',
    );
    assert.match(dropdownMenuPrimitive, /min-h-11 cursor-default/);
    assert.equal(
        (navigationMenuPrimitive.match(/min-h-11/g) ?? []).length,
        2,
        'Navigation triggers and links must remain 44px high',
    );
    assert.match(
        togglePrimitive,
        /min-h-11 min-w-11/,
        'Toggle and ToggleGroup items must preserve a 44px minimum hit area',
    );
    assert.equal(
        (
            workspaceMembersPage.match(
                /className="h-11 rounded-md border bg-background px-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"/g,
            ) ?? []
        ).length,
        2,
        'Workspace member role and status selectors must retain 44px targets',
    );
    assert.doesNotMatch(
        workspaceMembersPage,
        /className="h-9 rounded-md border bg-background px-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"/,
        'Workspace member selectors must not regress to a 36px target',
    );
});

void test('authentication brand link accessible name contains its visible brand text', () => {
    const accessibleName =
        authSimpleLayout.match(/aria-label="([^"]+)"/)?.[1] ?? '';
    assert.ok(
        authSimpleLayout.includes(
            '<span className="text-lg font-bold tracking-tight">',
        ) && authSimpleLayout.includes('Lenya'),
        'The authentication brand link must expose visible Lenya text.',
    );
    assert.ok(
        accessibleName.includes('Lenya'),
        'The authentication brand link accessible name must include its visible Lenya text.',
    );
});

void test('optional export errors never describe a missing fieldset element', () => {
    assert.match(
        dataExchangePage,
        /aria-describedby=\{[\s\S]*?exportForm\.errors\.columns[\s\S]*?exportValidation\.errors\.columns[\s\S]*?\?\s*'export-columns-error'\s*:\s*undefined[\s\S]*?\}/,
    );
    assert.ok(dataExchangePage.includes('id="export-columns-error"'));
});

void test('the document scrollbar is theme-aware, direction-aware and reduced-motion safe', () => {
    assert.match(appCss, /@import '\.\/lenya-scrollbar\.css';/);
    assert.match(
        scrollbarCss,
        /html,\s*body\s*\{[\s\S]*?scrollbar-width:\s*thin/,
    );
    assert.match(scrollbarCss, /scrollbar-color:\s*color-mix/);
    assert.match(
        scrollbarCss,
        /html\s*\{[\s\S]*?scrollbar-gutter:\s*stable;[\s\S]*?scroll-behavior:\s*smooth;/,
    );
    assert.match(
        scrollbarCss,
        /html::-webkit-scrollbar-thumb[\s\S]*?background-clip:\s*padding-box/,
    );
    assert.match(scrollbarCss, /::-webkit-scrollbar-thumb:hover/);
    assert.match(scrollbarCss, /prefers-reduced-motion:\s*reduce/);
    assert.match(scrollbarCss, /scroll-behavior:\s*auto\s*!important/);
});

void test('Liquid Glass foundations provide layered light and theme-aware materials', () => {
    assert.match(appCss, /@import '\.\/liquid-glass-system\.css';/);
    for (const token of [
        '--lenya-glass-blur-control',
        '--lenya-glass-blur-surface',
        '--lenya-glass-blur-floating',
        '--lenya-glass-saturation',
        '--lenya-glass-highlight',
        '--lenya-glass-reflection',
        '--lenya-glass-shadow-control',
        '--lenya-glass-shadow-surface',
        '--lenya-glass-shadow-floating',
        '--lenya-glass-ambient-cyan',
        '--lenya-glass-ambient-blue',
        '--lenya-glass-ambient-violet',
    ]) {
        assert.ok(
            liquidGlassSystem.includes(token),
            `Missing Liquid Glass token: ${token}`,
        );
    }
    assert.match(liquidGlassSystem, /\.dark\s*\{/);
    assert.match(liquidGlassSystem, /\.lenya-app-shell\s*\{/);
    assert.match(liquidGlassSystem, /\.lenya-app-content\s*\{/);
    assert.match(liquidGlassSystem, /\.lenya-glass-floating\s*\{/);
    assert.match(liquidGlassSystem, /@media \(max-width: 48rem\)/);
    assert.match(liquidGlassSystem, /prefers-reduced-motion:\s*reduce/);
    assert.match(liquidGlassSystem, /@supports not/);
});

void test('shared controls, overlays and portal surfaces use role-specific Liquid Glass materials', () => {
    assert.match(appCss, /@import '\.\/liquid-glass-components\.css';/);
    for (const selector of [
        "[data-slot='button']",
        "[data-slot='card']",
        "[data-slot='dialog-content']",
        "[data-slot='sheet-content']",
        "[data-slot='dropdown-menu-content']",
        "[data-slot='select-content']",
        "[data-slot='tooltip-content']",
        '[data-sonner-toaster] [data-sonner-toast]',
    ]) {
        assert.ok(
            liquidGlassComponents.includes(selector),
            `Missing shared glass selector: ${selector}`,
        );
    }
    assert.match(
        liquidGlassComponents,
        /:active[\s\S]*?transform:\s*translateY\(1px\) scale\(0\.985\)/,
    );
    assert.match(
        liquidGlassComponents,
        /:focus-visible[\s\S]*?outline:\s*2px solid/,
    );
    assert.match(liquidGlassComponents, /aria-invalid/);
    assert.match(liquidGlassComponents, /overflow-y:\s*auto/);
    assert.match(liquidGlassComponents, /max-height:\s*calc\([\s\S]*100dvh/);
    assert.match(liquidGlassComponents, /overscroll-behavior:\s*contain/);
    assert.match(liquidGlassComponents, /safe-area-inset-bottom/);
    const dialogAndSheetMaterialRule = liquidGlassComponents.match(
        /\[data-slot='dialog-content'],\s*\[data-slot='sheet-content']\s*\{([^}]*)\}/s,
    )?.[1];
    assert.ok(
        dialogAndSheetMaterialRule,
        'Dialog and Sheet glass materials must share a surface rule.',
    );
    assert.doesNotMatch(
        dialogAndSheetMaterialRule,
        /position:\s*relative/,
        'Liquid Glass must not override the fixed positioning owned by Dialog and Sheet primitives.',
    );
    assert.match(liquidGlassComponents, /prefers-reduced-motion:\s*reduce/);
    assert.match(
        liquidGlassComponents,
        /backdrop-filter:\s*blur\(var\(--lenya-glass-blur-floating\)\)/,
    );
});

void test('authenticated navigation, workspace rail and mobile dock use spatial glass layers', () => {
    assert.match(appCss, /@import '\.\/liquid-glass-shell\.css';/);
    for (const selector of [
        '.lenya-app-nav',
        '.lenya-app-nav-context-inner--page',
        '.lenya-workspace-sidebar',
        '.lenya-workspace-context',
        '.lenya-workspace-nav-item.is-active',
        '.lenya-command-sheet',
        '.lenya-command-hero',
        '.lenya-command-card',
        '.lenya-notification-menu',
        '.lenya-mobile-dock',
        '.lenya-mobile-dock-item.is-active',
    ]) {
        assert.ok(
            liquidGlassShell.includes(selector),
            `Missing shell glass selector: ${selector}`,
        );
    }
    assert.match(liquidGlassShell, /safe-area-inset-left/);
    assert.match(liquidGlassShell, /safe-area-inset-right/);
    assert.match(liquidGlassShell, /prefers-reduced-motion:\s*reduce/);
    assert.match(liquidGlassShell, /@supports not/);
});

void test('dashboard profile, workspace, statistics and activity use distinct Liquid Glass tiers', () => {
    assert.match(appCss, /@import '\.\/liquid-glass-dashboard\.css';/);
    for (const selector of [
        '.dashboard-experience .dashboard-hero',
        '.dashboard-experience .dashboard-stat-card',
        '.dashboard-experience .dashboard-workspace-toolbar',
        '.dashboard-experience .dashboard-workspace-item',
        '.dashboard-experience .dashboard-profile-card',
        '.dashboard-experience .dashboard-most-active',
        '.dashboard-experience .dashboard-quick-access',
        '.dashboard-experience .uac-card',
        '.dashboard-experience .uac-stat',
        '.dashboard-experience .uac-day',
    ]) {
        assert.ok(
            liquidGlassDashboard.includes(selector),
            `Missing dashboard glass selector: ${selector}`,
        );
    }
    assert.match(liquidGlassDashboard, /data-selected='true'/);
    assert.match(liquidGlassDashboard, /aria-pressed='true'/);
    assert.match(liquidGlassDashboard, /@media \(max-width: 48rem\)/);
    assert.match(liquidGlassDashboard, /prefers-reduced-motion:\s*reduce/);
    assert.match(liquidGlassDashboard, /@supports not/);
});

void test('mobile Liquid Glass surfaces honor safe areas, touch targets and narrow viewports', () => {
    assert.match(sheetPrimitive, /data-side=\{side\}/);
    assert.match(appCss, /@import '\.\/liquid-glass-responsive\.css';/);
    for (const selector of [
        "[data-slot='dialog-content']",
        "[data-slot='sheet-content'][data-side='bottom']",
        "[data-slot='sheet-content'][data-side='left']",
        "[data-slot='dropdown-menu-content']",
        '.lenya-command-sheet',
        '.lenya-mobile-dock',
        '.lenya-workspace-main',
    ]) {
        assert.ok(
            liquidGlassResponsive.includes(selector),
            `Missing responsive glass selector: ${selector}`,
        );
    }
    assert.match(liquidGlassResponsive, /100dvh/);
    assert.match(liquidGlassResponsive, /safe-area-inset-top/);
    assert.match(liquidGlassResponsive, /safe-area-inset-bottom/);
    assert.match(liquidGlassResponsive, /font-size:\s*16px/);
    assert.match(
        liquidGlassResponsive,
        /@media \(hover: none\) and \(pointer: coarse\)/,
    );
    assert.match(
        liquidGlassResponsive,
        /@media \(prefers-reduced-motion: reduce\)/,
    );
    assert.match(liquidGlassResponsive, /@supports not/);
});

void test('Liquid Glass page coverage includes standalone, public and specialist application shells', () => {
    assert.match(appCss, /@import '\.\/liquid-glass-page-coverage\.css';/);
    for (const selector of [
        '.lenya-auth-shell',
        '.lenya-auth-panel',
        '.lenya-settings-sidebar',
        '.lenya-settings-link',
        '.lenya-docs-header',
        '.lenya-docs-sidebar',
        '.lenya-public-article-shell',
        '.lenya-public-article-header',
        '.admin-console-hero',
        '.intelligence-hero',
        '.financial-command-page > header',
        '.growth-agent-thinking-panel',
    ]) {
        assert.ok(
            liquidGlassPageCoverage.includes(selector),
            `Missing page coverage selector: ${selector}`,
        );
    }
    for (const hook of [
        'lenya-public-article-shell',
        'lenya-public-article-header',
        'lenya-public-article-nav-link',
        'lenya-public-article-footer',
    ]) {
        assert.ok(
            publicArticleLayout.includes(hook),
            `Missing public article semantic hook: ${hook}`,
        );
    }
    assert.match(
        liquidGlassPageCoverage,
        /\.dark|var\(--lenya-glass-ambient-violet\)/,
    );
    assert.match(liquidGlassPageCoverage, /safe-area-inset-top/);
    assert.match(liquidGlassPageCoverage, /prefers-reduced-motion:\s*reduce/);
    assert.match(liquidGlassPageCoverage, /@supports not/);
});

void test('AI and Flame full-page and floating experiences use spatial Liquid Glass without changing runtime behavior', () => {
    assert.match(aiExperiencePage, /import '\.\/liquid-glass-ai\.css';/);
    assert.match(assistantFloatingPanel, /import '\.\/liquid-glass-ai\.css';/);
    for (const selector of [
        '.lenya-ai-experience__sidebar',
        '.lenya-ai-experience__nav-item',
        '.lenya-ai-experience__profile',
        '.lenya-ai-experience__connection',
        '.lenya-ai-experience__stage',
        '.lenya-ai-experience__assistant-bubble',
        '.lenya-ai-experience__mode-dock',
        '.lenya-ai-experience__chat-panel',
        '.flame-assistant-overlay::before',
        '.flame-assistant-panel',
        '.flame-assistant-panel__header',
        '.flame-assistant-panel__modes',
        '.flame-assistant-panel__chat form',
        '.flame-living-avatar__settings',
    ]) {
        assert.ok(
            liquidGlassAi.includes(selector),
            `Missing AI glass selector: ${selector}`,
        );
    }
    assert.match(liquidGlassAi, /safe-area-inset-bottom/);
    assert.match(
        liquidGlassAi,
        /@media \(hover: none\) and \(pointer: coarse\)/,
    );
    assert.match(liquidGlassAi, /prefers-reduced-motion:\s*reduce/);
    assert.match(liquidGlassAi, /@supports not/);
});

void test('specialist finance, operations, admin and workspace page styles share Liquid Glass materials', () => {
    assert.match(appCss, /@import '\.\/liquid-glass-specialist\.css';/);
    for (const selector of [
        '.lenya-app-content .operations-page-header',
        '.lenya-app-content .operations-live-page .operations-panel',
        '.lenya-app-content .financial-command-page > header',
        '.lenya-app-content .financial-command-page > section',
        '.lenya-app-content .personal-finance-sidebar',
        '.lenya-app-content .personal-finance-page-header',
        '.lenya-app-content .admin-console-metric',
        '.lenya-app-content .admin-console-panel',
        '.lenya-app-content .intelligence-sidebar',
        '.lenya-app-content .growth-agent-thinking-panel',
        '.lenya-app-content .workspace-profile-picker__category',
    ]) {
        assert.ok(
            liquidGlassSpecialist.includes(selector),
            `Missing specialist glass selector: ${selector}`,
        );
    }
    assert.match(liquidGlassSpecialist, /@media \(max-width: 48rem\)/);
    assert.match(liquidGlassSpecialist, /prefers-reduced-motion:\s*reduce/);
    assert.match(liquidGlassSpecialist, /@supports not/);
});

void test('landing and public pricing use role-specific Liquid Glass materials', () => {
    assert.match(appCss, /@import '\.\/liquid-glass-marketing\.css';/);
    for (const selector of [
        '.landing-site-header',
        '.landing-site-nav-link',
        '.landing-mobile-menu-trigger',
        '.landing-mobile-nav',
        '.landing-hero-eyebrow',
        '.landing-public-ecosystem .ecosystem-core',
        '.landing-public-ecosystem .ecosystem-node',
        '.landing-public-features .grid > article',
        '.lenya-public-plans',
        '.lenya-public-plans__header',
        '.lenya-public-plans__hero',
        '.lenya-public-plans__card',
        '.lenya-public-plans__comparison',
        '.lenya-public-plans__faq-item',
    ]) {
        assert.ok(
            liquidGlassMarketing.includes(selector),
            `Missing marketing glass selector: ${selector}`,
        );
    }
    for (const hook of ['landing-mobile-nav', 'landing-mobile-menu-trigger']) {
        assert.ok(
            landingHeader.includes(hook),
            `Missing landing navigation hook: ${hook}`,
        );
    }
    for (const hook of [
        'lenya-public-plans',
        'lenya-public-plans__hero',
        'lenya-public-plans__card',
        'lenya-public-plans__comparison',
        'lenya-public-plans__faq-item',
    ]) {
        assert.ok(
            publicPlansPage.includes(hook),
            `Missing public pricing semantic hook: ${hook}`,
        );
    }
    assert.match(liquidGlassMarketing, /safe-area-inset-left/);
    assert.ok(
        liquidGlassMarketing.includes(
            '@media (prefers-reduced-motion: reduce)',
        ),
    );
    assert.match(liquidGlassMarketing, /@supports not/);
});

void test('navigation, identity triggers and long tables preserve accessible names and keyboard access', () => {
    const brandLinkStart = navigationComponent.indexOf('href="/dashboard"');
    assert.notEqual(brandLinkStart, -1);
    const brandLink = navigationComponent.slice(
        brandLinkStart,
        brandLinkStart + 360,
    );
    assert.doesNotMatch(brandLink, /aria-label=/);
    assert.ok(appLogoComponent.includes('<div aria-hidden="true">'));
    assert.ok(
        appLogoComponent.includes(
            '<span className="sr-only">LENYA WORKSPACE OS</span>',
        ),
    );

    assert.match(userInfoComponent, /<Avatar\s+aria-hidden="true"/);
    assert.match(userInfoComponent, /showName = true/);
    assert.match(userInfoComponent, /showName &&/);
    assert.ok(
        userInfoComponent.includes("import { UserRound } from 'lucide-react';"),
    );
    assert.ok(
        userInfoComponent.includes(
            '<UserRound aria-hidden="true" className="size-4" />',
        ),
    );
    assert.ok(
        navigationCss
            .slice(
                navigationCss.indexOf('.lenya-page-actions-trigger {'),
                navigationCss.indexOf('.lenya-page-actions-trigger:hover'),
            )
            .includes('color: var(--lenya-color-content);'),
    );
    assert.match(
        navigationComponent,
        /<UserInfo\s+user=\{auth\.user\}\s+showName=\{false\}\s*\/>/,
    );
    assert.match(
        navigationComponent,
        /aria-label\s*=\s*\{\s*translate\(\s*locale,\s*'navigation\.accountMenu'\s*\)\s*\}/,
    );
    assert.ok(navigationComponent.includes('className="lenya-nav-user-label"'));
    assert.match(navigationCss, /\.lenya-nav-user--labelled/);
    assert.match(navigationCss, /:root\.dark \.lenya-page-actions-trigger/);
    assert.equal(
        (localeMessages.match(/'navigation\.accountMenu'\s*:/g) ?? []).length,
        5,
        'The visible account menu name must be localized in all five locales.',
    );

    assert.ok(
        dataExchangePage.includes('className="font-medium text-foreground"'),
    );
    assert.ok(
        dataExchangePage.includes(
            'className="text-left text-sm text-foreground"',
        ),
    );

    for (const [page, titleId] of [
        [financialPayablesPage, 'payables-aging-title'],
        [payrollPage, 'payroll-employee-list-title'],
    ]) {
        assert.ok(page.includes('role="region"'));
        assert.ok(page.includes(`aria-labelledby="${titleId}"`));
        assert.ok(page.includes('tabIndex={0}'));
        assert.ok(page.includes(`id="${titleId}"`));
    }
});
