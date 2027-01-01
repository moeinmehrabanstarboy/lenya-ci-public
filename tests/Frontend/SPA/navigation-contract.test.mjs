import assert from 'node:assert/strict';
import { readdir, readFile } from 'node:fs/promises';
import test from 'node:test';

async function collectTypeScriptFiles(directory) {
    const entries = await readdir(directory, { withFileTypes: true });
    const nested = await Promise.all(
        entries.map(async (entry) => {
            const path = new URL(
                entry.name + (entry.isDirectory() ? '/' : ''),
                directory,
            );

            if (entry.isDirectory()) {
                return collectTypeScriptFiles(path);
            }

            return entry.isFile() && /\.tsx?$/.test(entry.name) ? [path] : [];
        }),
    );

    return nested.flat();
}

const readSource = (path) => readFile(new URL(path, import.meta.url), 'utf8');

const localeDictionary = await readSource(
    '../../../resources/js/lib/locale.ts',
);

const [
    appContent,
    appBootstrap,
    appLayout,
    appTopNavigation,
    appHeader,
    appSidebar,
    navMain,
    dashboard,
    aiExperience,
    aiExperienceStyles,
    workspaceNavigation,
    mobileNavigation,
    branchSetupDialog,
    workspaceNavigationStyles,
    workspaceSidebarStyles,
    appNavigationStyles,
    routeTransitionStyles,
    pageMotion,
    operationsLive,
    reservationWizard,
    dataExchangeImport,
    dataExchangeIndex,
    loyaltyIndex,
    loyaltyMember,
    payrollReports,
] = await Promise.all([
    readSource('../../../resources/js/components/app-content.tsx'),
    readSource('../../../resources/js/app.tsx'),
    readSource('../../../resources/js/layouts/app/app-sidebar-layout.tsx'),
    readSource('../../../resources/js/components/app-top-navigation.tsx'),
    readSource('../../../resources/js/components/app-header.tsx'),
    readSource('../../../resources/js/components/app-sidebar.tsx'),
    readSource('../../../resources/js/components/nav-main.tsx'),
    readSource('../../../resources/js/pages/dashboard.tsx'),
    readSource('../../../resources/js/components/ai/lenya-ai-experience.tsx'),
    readSource('../../../resources/js/components/ai/lenya-ai-experience.css'),
    readSource('../../../resources/js/components/app-workspace-navigation.tsx'),
    readSource('../../../resources/js/components/app-mobile-navigation.tsx'),
    readSource(
        '../../../resources/js/components/workspaces/core/WorkspaceBranchSetupDialog.tsx',
    ),
    readSource('../../../resources/css/app-navigation.css'),
    readSource('../../../resources/css/app-workspace-sidebar.css'),
    readSource('../../../resources/css/app-navigation.css'),
    readSource('../../../resources/css/route-transition.css'),
    readSource('../../../resources/js/lib/page-motion.ts'),
    readSource(
        '../../../resources/js/components/workspaces/operations/operations-live-page.tsx',
    ),
    readSource(
        '../../../resources/js/pages/verticals/hospitality/reservations/create.tsx',
    ),
    readSource(
        '../../../resources/js/pages/workspaces/data-exchange/import.tsx',
    ),
    readSource(
        '../../../resources/js/pages/workspaces/data-exchange/index.tsx',
    ),
    readSource('../../../resources/js/pages/workspaces/loyalty/index.tsx'),
    readSource('../../../resources/js/pages/workspaces/loyalty/member.tsx'),
    readSource(
        '../../../resources/js/pages/workspaces/payroll/reports/index.tsx',
    ),
]);
const currentUrlHook = await readSource(
    '../../../resources/js/hooks/use-current-url.ts',
);
const clubPage = await readSource('../../../resources/js/pages/club/index.tsx');
const clubStyles = await readSource('../../../resources/css/lenya-club.css');

const [workspaceProfilePage, assistantHost, viewportScrollbar] =
    await Promise.all([
        readSource(
            '../../../resources/js/pages/workspaces/organization/edit.tsx',
        ),
        readSource('../../../resources/js/components/ai/assistant-host.tsx'),
        readSource('../../../resources/css/lenya-scrollbar.css'),
    ]);

void test('primary authenticated navigation uses Inertia links for internal pages', () => {
    assert.match(
        appTopNavigation,
        /import\s*\{\s*Link,\s*router,\s*usePage\s*\}\s*from '@inertiajs\/react'/,
    );
    assert.match(appTopNavigation, /<Link[\s\S]*?href=\{item\.href\}/);
    assert.match(
        appHeader,
        /import\s*\{\s*Link,\s*usePage\s*\}\s*from '@inertiajs\/react'/,
    );
    assert.match(appHeader, /<Link[\s\S]*?href=\{item\.href\}/);
    assert.match(appSidebar, /import\s*\{\s*Link,\s*router,\s*usePage\s*\}/);
    assert.match(appSidebar, /<Link href=\{dashboard\(\)\}/);
    assert.match(
        navMain,
        /import\s*\{[^}]*\bLink\b[^}]*\}\s*from '@inertiajs\/react'/,
    );
    assert.match(navMain, /<Link href=\{item\.href\} prefetch>/);
    assert.match(
        dashboard,
        /import \{ Head, Link, usePage \} from '@inertiajs\/react'/,
    );
    assert.match(dashboard, /<Link href=/);

    const externalAnchors = [...appHeader.matchAll(/<a\b[\s\S]*?<\/a>/g)]
        .map(([anchor]) => anchor)
        .filter((anchor) => !anchor.includes('href="#main-content"'));

    for (const anchor of externalAnchors) {
        assert.match(anchor, /target="_blank"/);
        assert.match(anchor, /rel="noopener noreferrer"/);
    }
});

void test('authenticated routes share the persistent app shell without global loading UI', () => {
    assert.match(appBootstrap, /progress:\s*false/);
    assert.match(appBootstrap, /case name === 'ai\/index':\s*return null;/);
    assert.match(
        appBootstrap,
        /default:\s*return \[AppLayout, AssistantShell\]/,
    );
    assert.match(appLayout, /<AppWorkspaceNavigation[\s\S]*?collapsed=/);
    assert.match(
        appLayout,
        /onOpenCommandCenter=\{\(\) => setCommandOpen\(true\)\}/,
    );
    assert.match(appLayout, /<AppMobileNavigation/);
    assert.doesNotMatch(appBootstrap, /InertiaNavigationFeedback/);
    assert.doesNotMatch(appBootstrap, /showSpinner/);
});

void test('route transitions provide feedback without remounting the shared app shell', () => {
    assert.match(appContent, /id="main-content"/);
    assert.match(appContent, /lenya-app-content/);
    assert.match(appContent, /usePage\(/);
    assert.match(appContent, /router\.on\('start'/);
    assert.match(appContent, /visitMeta\.prefetch === true/);
    assert.match(appContent, /router\.on\('finish'/);
    assert.match(appContent, /router\.on\(\s*'navigate'/);
    assert.match(appContent, /pendingVisit\.current/);
    assert.match(appContent, /destination\.pathname === currentPath/);
    assert.match(appContent, /component\.startsWith\('ai\/'\)/);
    assert.ok(appContent.includes("destination.pathname === '/ai'"));
    assert.ok(appContent.includes("destination.pathname.startsWith('/ai/')"));
    assert.match(branchSetupDialog, /router\.visit\(branchesUrl/);
    assert.match(branchSetupDialog, /onOpenChange\(false\)/);
    assert.match(
        appContent,
        /const \[contentBusy, setContentBusy\] = useState\(false\)/,
    );
    assert.equal(
        (appContent.match(/aria-busy=\{contentBusy\}/g) ?? []).length,
        3,
    );
    assert.doesNotMatch(appContent, /aria-busy=\{navigationPending\}/);
    assert.match(
        appContent,
        /pendingVisit\.current = destination\.href;\s*setContentBusy\(true\);/,
    );
    assert.match(
        appContent,
        /setContentBusy\(false\);\s*clearLoadingTimer\(\)/,
    );
    assert.match(appContent, /data-active=\{navigationPending\}/);
    assert.match(appContent, /is-page-entering/);
    assert.match(appContent, /previous\.component\.startsWith\('ai\/'\)/);
    assert.match(appContent, /setPageEntering\(true\)/);
    assert.match(appContent, /PAGE_ENTER_DURATION_MS = 2100/);
    assert.match(
        appContent,
        /setPageEntering\(false\)[\s\S]{0,80}PAGE_ENTER_DURATION_MS/,
    );
    assert.match(appContent, /animatePageElements\(mainContent\)/);
    assert.match(appContent, /requestAnimationFrame/);
    assert.match(appContent, /is-route-skeletonizing/);
    assert.match(appContent, /removeStartListener\(\)/);
    assert.doesNotMatch(appContent, /content\.animate\(/);
    assert.doesNotMatch(appContent, /filter:\s*'blur/);
    assert.doesNotMatch(appContent, /key=\{url\}/);

    assert.ok(routeTransitionStyles.includes('position: absolute;'));
    assert.match(
        routeTransitionStyles,
        /\.lenya-app-content\s*\{\s*position:\s*relative;/,
    );
    assert.match(routeTransitionStyles, /prefers-reduced-motion:\s*reduce/);
    assert.ok(routeTransitionStyles.includes('inset-inline-start: 0;'));
    assert.ok(routeTransitionStyles.includes(':dir(rtl)'));
    assert.ok(routeTransitionStyles.includes('lenya-route-progress-sweep-rtl'));
    assert.match(
        routeTransitionStyles,
        /\.lenya-route-progress\[data-active='true'\]/,
    );
    assert.match(routeTransitionStyles, /2\.6s/);
    assert.match(pageMotion, /getBoundingClientRect\(\)/);
    assert.match(pageMotion, /ROW_STAGGER_MS/);
    assert.match(pageMotion, /COLUMN_STAGGER_MS/);
    assert.match(pageMotion, /MAX_STAGGER_MS/);
    assert.match(pageMotion, /const rtl =/);
    assert.match(pageMotion, /element\.animate\(/);
    assert.match(pageMotion, /prefers-reduced-motion/);
    assert.doesNotMatch(routeTransitionStyles, /nth-child\(/);
});
void test('SPA route changes move focus to the new page heading without stealing modal or form focus', () => {
    assert.match(
        appContent,
        /mainContent\.querySelector<HTMLElement>\(\s*'h1, \[data-page-heading\]'\s*,?\s*\)/,
    );
    assert.ok(appContent.includes('mainContent.contains(focusedElement)'));
    assert.ok(
        appContent.includes('\'[role="dialog"]:not([aria-hidden="true"])\''),
    );
    assert.ok(appContent.includes('target.focus({ preventScroll: true })'));
    assert.ok(
        appContent.includes(
            "target.addEventListener('blur', restoreFocusTarget",
        ),
    );
    assert.ok(appContent.includes("target.setAttribute('tabindex', '-1')"));
    assert.ok(
        routeTransitionStyles.includes(
            '.lenya-route-focus-target:focus-visible',
        ),
    );
});

void test('assistant workspace preserves the shared shell and its home navigation', () => {
    const rootRule =
        aiExperienceStyles.match(/\.lenya-ai-experience\s*\{([^}]+)\}/)?.[1] ??
        '';

    assert.match(rootRule, /position:\s*relative/);
    assert.doesNotMatch(rootRule, /position:\s*fixed/);
    assert.doesNotMatch(
        aiExperienceStyles,
        /body:has\(\.lenya-ai-experience\)\s*\{\s*overflow:\s*hidden/,
    );
    assert.doesNotMatch(
        aiExperienceStyles,
        /:root:has\(\.lenya-ai-experience\)/,
    );
    assert.doesNotMatch(
        aiExperienceStyles,
        /body:has\(\.lenya-ai-experience\)/,
    );
    assert.match(aiExperience, /<Link\s+href="\/ai"/);
});

void test('Command Center exposes global search loading state on the result region', () => {
    assert.ok(
        appTopNavigation.includes(
            "aria-busy={globalSearchStatus === 'loading'}",
        ),
    );
    assert.ok(appTopNavigation.includes('aria-live="polite"'));
    assert.ok(appTopNavigation.includes('onOpenChange={(open) => {'));
    assert.ok(appTopNavigation.includes('autoFocus'));
});

void test('current and parent URL matching respects route segment boundaries', () => {
    assert.ok(
        currentUrlHook.includes(
            'const normalizePath = (path: string): string | null =>',
        ),
    );
    assert.ok(
        currentUrlHook.includes(
            "while (normalized.length > 1 && normalized.endsWith('/'))",
        ),
    );
    assert.ok(
        currentUrlHook.includes(
            'const pathToCompare = normalizePath(toUrl(urlToCheck));',
        ),
    );
    assert.ok(
        currentUrlHook.includes(
            'if (urlToCompare === null || pathToCompare === null)',
        ),
    );
    assert.ok(
        currentUrlHook.includes("urlToCompare.startsWith(pathToCompare + '/')"),
    );
    assert.ok(
        currentUrlHook.includes('return pathToCompare === urlToCompare;'),
    );
    assert.ok(currentUrlHook.includes("pathToCompare === '/'"));
});

void test('workspace navigation is a contextual, keyboard-accessible information architecture', () => {
    assert.match(workspaceNavigation, /buildShortcutGroups/);
    assert.match(workspaceNavigation, /onOpenCommandCenter/);
    assert.match(workspaceNavigation, /setOpenGroupId/);
    assert.match(workspaceNavigation, /aria-hidden=\{collapsed \|\| !expanded\}/);
    assert.equal(
        (workspaceNavigation.match(/tabIndex=\{!collapsed && expanded \? 0 : -1\}/g) ?? [])
            .length,
        2,
    );
    assert.match(workspaceNavigation, /data-expanded=\{expanded\}/);
    assert.match(
        workspaceNavigation,
        /setOpenGroupId\(\(current\) => \(current === groupId \? null : groupId\)\)/,
    );
    assert.match(workspaceNavigation, /aria-expanded=\{!collapsed && expanded\}/);
    assert.match(workspaceNavigation, /aria-controls=\{panelId\}/);
    assert.match(workspaceNavigation, /aria-current=\{[\s\S]*?'page'/);
    assert.match(workspaceNavigation, /active_branches_count/);
    assert.doesNotMatch(workspaceNavigation, /ناوبری هوشمند/);
    assert.match(
        workspaceNavigation,
        /aria-current=\{\s*activeGroup \? 'location' : undefined\s*\}/,
    );
    assert.match(workspaceNavigation, /data-active=\{activeGroup\}/);
    assert.match(workspaceNavigation, /currentUrl\.startsWith\(sectionPath\)/);
    assert.match(workspaceNavigation, /lenya-workspace-nav-item-current/);
    assert.match(workspaceNavigation, /WorkspaceBranchSetupDialog/);
    assert.match(workspaceNavigation, /<Link[\s\S]*?href=\{item\.href\}/);
    assert.doesNotMatch(workspaceNavigation, /prefetch=/);
    assert.match(workspaceNavigation, /PLATFORM_ADMIN_LINKS/);
    assert.ok(workspaceNavigation.includes("'/admin/growth/articles'"));
    assert.match(
        workspaceSidebarStyles,
        /\.lenya-workspace-brand-mark[\s\S]*?\.lenya-workspace-context[\s\S]*?\.lenya-workspace-command-trigger/,
    );
    assert.match(
        workspaceSidebarStyles,
        /\.lenya-workspace-nav-group\.is-current[\s\S]*?\.lenya-workspace-nav-item\.is-active::before/,
    );
    assert.match(
        workspaceSidebarStyles,
        /\.lenya-workspace-nav-panel\[data-expanded='true'\]/,
    );
    const workspaceScrollbarRule =
        workspaceSidebarStyles.match(
            /\/\* Refined native scrolling:[\s\S]*?\.lenya-workspace-sidebar-nav\s*\{([\s\S]*?)\n\}/,
        )?.[1] ?? '';
    assert.match(workspaceScrollbarRule, /scrollbar-width:\s*thin/);
    assert.match(workspaceScrollbarRule, /scrollbar-color:/);
    assert.doesNotMatch(workspaceScrollbarRule, /scrollbar-width:\s*none/);
    assert.match(
        workspaceSidebarStyles,
        /\.lenya-workspace-sidebar-nav::-webkit-scrollbar-thumb\s*\{[\s\S]*?background-clip:\s*padding-box/,
    );
    assert.match(appLayout, /dir=\{localeDirection\(locale\)\}/);
    assert.match(workspaceSidebarStyles, /prefers-reduced-motion:\s*reduce/);
    assert.match(workspaceSidebarStyles, /lenya-workspace-nav-item-current/);
    assert.match(
        workspaceSidebarStyles,
        /lenya-workspace-nav-group\.is-current/,
    );
    assert.match(
        workspaceNavigationStyles,
        /grid-template-columns:\s*17\.5rem\s+minmax\(0,\s*1fr\)/,
    );
    assert.match(
        workspaceNavigationStyles,
        /grid-template-columns:\s*4\.75rem\s+minmax\(0,\s*1fr\)/,
    );
});

void test('workspace shortcut catalog includes branch-scoped pages only for the active authorized branch', () => {
    assert.match(appTopNavigation, /defaultBranchId/);
    assert.match(
        appTopNavigation,
        /workspace\.canReadGaming && businessType === 'gaming_center'/,
    );
    assert.match(appTopNavigation, /workspace\.canReadHospitality/);
    for (const path of [
        '/restaurant/menu',
        '/restaurant/floor',
        '/restaurant/billing',
        '/restaurant/kitchen/queue',
        '/restaurant/orders',
        '/restaurant/reservations',
        '/restaurant/reports',
        '/gaming/sessions',
        '/gaming/stations',
        '/gaming/tariffs',
        '/gaming/reservations',
        '/gaming/waitlist',
        '/gaming/reports',
        '/hospitality/availability',
        '/hospitality/availability/calendar',
        '/hospitality/reservations',
        '/hospitality/reservations/new',
        '/hospitality/rooms',
        '/hospitality/room-types',
        '/hospitality/rates',
        '/hospitality/check-in',
        '/hospitality/folio',
        '/hospitality/housekeeping',
        '/hospitality/reports',
        '/store/purchase-payments',
        '/store/reports',
    ]) {
        assert.ok(
            appTopNavigation.includes(path),
            `Missing shortcut path: ${path}`,
        );
    }
    assert.ok(appTopNavigation.includes("'/announcements'"));
    assert.ok(appTopNavigation.includes("'/missions'"));
    for (const path of [
        '/payroll',
        '/payroll/components',
        '/payroll/time-entries',
        '/payroll/reports',
        '/payroll/corrections',
        '/payroll/contract-revisions',
        '/loyalty',
        '/tax-invoices/fiscal-memories',
    ]) {
        assert.ok(
            appTopNavigation.includes(path),
            `Missing shortcut path: ${path}`,
        );
    }
});

void test('public pricing comparison is reachable from the authenticated core navigation', () => {
    assert.ok(appTopNavigation.includes("'/pricing'"));
    assert.ok(appTopNavigation.includes("'workspace.item.005.title'"));
});

void test('global account shortcuts remain available with or without an active workspace', () => {
    for (const path of [
        "'/settings/profile'",
        "'/settings/security'",
        "'/settings/appearance'",
        "'/ai'",
    ]) {
        assert.ok(appTopNavigation.includes(path));
    }
    assert.ok(appTopNavigation.includes("id: 'account'"));
});

void test('global AI and workspace-wide integration pages are correctly grouped and permission-filtered', () => {
    assert.ok(appTopNavigation.includes("'/ai'"));
    assert.ok(appTopNavigation.includes("'workspace.item.002.title'"));
    assert.match(
        appTopNavigation,
        /if \(workspace\.canUseWorkspaceWideOperations\)/,
    );
    for (const path of ['/api-tokens', '/webhooks', '/data-exchange', '/sms']) {
        assert.ok(
            appTopNavigation.includes('workspaceBase + ' + "'" + path + "'"),
        );
    }
    assert.ok(appTopNavigation.includes("id: 'integrations'"));
    assert.ok(appTopNavigation.includes("'workspace.group.05.title'"));
});

void test('workspace sidebar lists only membership-approved workspaces and switches them through the guarded route', () => {
    assert.match(workspaceNavigation, /availableWorkspaces/);
    assert.match(workspaceNavigation, /lenya-workspace-access-section/);
    assert.match(
        workspaceNavigation,
        /aria-current=\{\s*selected \? 'page' : undefined\s*\}/,
    );
    assert.match(workspaceNavigation, /aria-pressed=\{selected\}/);
    assert.match(workspaceNavigation, /aria-busy=\{switching\}/);
    assert.match(workspaceNavigation, /router\.post\(/);
    assert.ok(workspaceNavigation.includes("'/workspace/switch'"));
    assert.match(
        workspaceSidebarStyles,
        /\.lenya-workspace-access-item\[data-active='true'\]/,
    );
    assert.match(workspaceSidebarStyles, /lenya-workspace-access-items/);
});

void test('workspace status and command triggers keep valid accessible names in expanded and collapsed modes', () => {
    assert.match(
        workspaceNavigation,
        /className="lenya-workspace-context-state"[\s\S]*?role="img"[\s\S]*?aria-label=\{translate\(\s*locale,\s*'navigation\.selectedWorkspace',\s*\)\}/,
    );
    assert.match(
        workspaceNavigation,
        /aria-label=\{\s*collapsed\s*\?\s*translate\(locale,\s*'navigation\.commandSearch'\)\s*:\s*undefined\s*\}/,
    );
    assert.ok(
        localeDictionary.includes(
            "'navigation.selectedWorkspace': 'فضای کاری انتخاب‌شده'",
        ),
    );
    assert.ok(
        localeDictionary.includes(
            "'navigation.commandSearch': 'جست‌وجو و فرمان‌ها'",
        ),
    );
});

void test('mobile dock prioritizes per-user pins and recent authorized shortcuts', () => {
    assert.match(mobileNavigation, /uxPreferences\?/);
    assert.match(mobileNavigation, /DEFAULT_NAVIGATION_PREFERENCES/);
    assert.match(mobileNavigation, /navigationPreferences\.pinned/);
    assert.match(mobileNavigation, /navigationPreferences\.recent/);
    assert.match(mobileNavigation, /availableShortcutsByHref\.get\(href\)/);
    assert.match(
        mobileNavigation,
        /filter\(\(item\) => !isCurrentOrParentUrl\(item\.href\)\)/,
    );
    assert.match(
        mobileNavigation,
        /coreGroup\?\.items\.find\(\(item\) => item\.href === '\/dashboard'\)[\s\S]*?\.\.\.pinnedShortcuts[\s\S]*?activeShortcut[\s\S]*?\.\.\.recentShortcuts/,
    );
    assert.match(mobileNavigation, /\.slice\(0, 3\)/);
    assert.match(
        mobileNavigation,
        /buildShortcutGroups\(activeWorkspace, canCreateWorkspace, locale\)/,
    );
});

void test('mobile dock reuses authorized shortcuts and opens the shared command center', () => {
    assert.match(mobileNavigation, /buildShortcutGroups/);
    assert.match(mobileNavigation, /onOpenCommandCenter/);
    assert.match(mobileNavigation, /WorkspaceBranchSetupDialog/);
    assert.match(mobileNavigation, /prefetch/);
    assert.match(appTopNavigation, /onCommandOpenChange/);
    assert.match(appTopNavigation, /controlledCommandOpen/);
    assert.match(
        workspaceNavigationStyles,
        /@media \(max-width: 1279px\)[\s\S]*?\.lenya-mobile-dock\s*\{[\s\S]*?display:\s*grid/,
    );
    assert.match(workspaceNavigationStyles, /prefers-reduced-motion:\s*reduce/);
});

void test('secondary workspace and assistant navigation stay inside the Inertia router', () => {
    assert.ok(aiExperience.includes('href={item.href}'));
    assert.ok(aiExperience.includes('href="/settings/profile"'));
    assert.doesNotMatch(aiExperience, /<a\b/);

    assert.ok(operationsLive.includes('href={link.url}'));
    assert.ok(operationsLive.includes('workspaceId'));

    assert.match(
        reservationWizard,
        /router\.visit\(\s*base \+ '\/reservations\/new'\s*,?\s*\)/,
    );
    assert.match(
        reservationWizard,
        /router\.visit\(\s*base \+ '\/reservations'\s*,?\s*\)/,
    );
    assert.doesNotMatch(
        reservationWizard,
        /window\.location\.(assign|href|replace)/,
    );

    assert.ok(dataExchangeImport.includes('/data-exchange'));
    assert.ok(dataExchangeIndex.includes('href={link.url}'));
    assert.ok(dataExchangeIndex.includes('/data-exchange/imports/'));

    assert.ok(loyaltyIndex.includes('/loyalty/members/'));
    assert.ok(loyaltyIndex.includes('href={link.url}'));
    assert.ok(loyaltyMember.includes('/loyalty'));
    assert.ok(loyaltyMember.includes('href={link.url}'));
});

void test('page and component modules do not use native anchors for internal navigation', async () => {
    const roots = [
        new URL('../../../resources/js/pages/', import.meta.url),
        new URL('../../../resources/js/components/', import.meta.url),
    ];
    const files = (await Promise.all(roots.map(collectTypeScriptFiles))).flat();

    for (const file of files) {
        const source = await readFile(file, 'utf8');
        const anchors = [...source.matchAll(/<a\b[^>]*>/gs)].map(
            ([tag]) => tag,
        );

        for (const anchor of anchors) {
            if (!/\bhref\s*=/.test(anchor)) {
                continue;
            }

            const isFragment =
                /\bhref\s*=\s*(?:"#|'#|\{\s*["']#)/.test(anchor) ||
                (file.pathname.endsWith('/landing/header.tsx') &&
                    /const links = \[[\s\S]*?href: '#/.test(source));
            const isDownload = /\bdownload(?:\s|=|>)/.test(anchor);
            const opensExternal = /\btarget\s*=\s*["']_blank["']/.test(anchor);
            const explicitExternal =
                /\bhref\s*=\s*["'](?:https?:|mailto:|tel:)/.test(anchor);

            assert.ok(
                isFragment || isDownload || opensExternal || explicitExternal,
                file.pathname +
                    ' contains a native anchor for a possible internal route: ' +
                    anchor,
            );
        }

        assert.doesNotMatch(
            source,
            /window\.location\.(?:assign|replace)/,
            file.pathname +
                ' must use the Inertia router for internal navigation.',
        );
    }
});

void test('payroll report GET filters use the Inertia Form component', () => {
    assert.match(
        payrollReports,
        /import\s*\{\s*Form,\s*Head,\s*Link\s*\}\s*from '@inertiajs\/react'/,
    );
    assert.match(
        payrollReports,
        /<Form[\s\S]*?method="get"[\s\S]*?preserveScroll: true/,
    );
    assert.doesNotMatch(payrollReports, /<form[\s\S]*?method="get"/);
});

void test('recent navigation preferences record successful rendered routes across navigation surfaces', () => {
    assert.ok(
        appTopNavigation.includes(
            'const { currentUrl, isCurrentUrl } = useCurrentUrl();',
        ),
    );
    assert.match(
        appTopNavigation,
        /const lastObservedNavigationPath = useRef<string \| null>\(null\)/,
    );
    assert.match(
        appTopNavigation,
        /const lastRecordedNavigationPath = useRef<string \| null>\(null\)/,
    );
    assert.match(
        appTopNavigation,
        /lastObservedNavigationPath\.current !== currentUrl/,
    );
    assert.match(
        appTopNavigation,
        /recordNavigationShortcutUse\(currentShortcut\.href\)/,
    );

    const start = appTopNavigation.indexOf('function handleShortcutClick');
    const end = appTopNavigation.indexOf('\n    return (', start);
    assert.ok(start >= 0 && end > start);
    assert.doesNotMatch(
        appTopNavigation.slice(start, end),
        /recordNavigationShortcutUse/,
    );
});

void test('workspace profile contains brand and industry management instead of sidebar shortcuts', () => {
    assert.match(workspaceProfilePage, /id="workspace-profile-management"/);
    assert.ok(workspaceProfilePage.includes('title={<>پروفایل فضای کاری</>}'));
    assert.ok(
        workspaceProfilePage.includes(
            'href={`/workspaces/${workspace.id}/branding`}',
        ),
    );
    assert.ok(
        workspaceProfilePage.includes(
            'href={`/workspaces/${workspace.id}/industry-pack`}',
        ),
    );
    assert.doesNotMatch(workspaceNavigation, /\/industry-pack|\/branding/);
});

void test('Flame launcher defaults to the right-middle edge and resets legacy left-side coordinates', () => {
    assert.match(
        assistantHost,
        /className="flame-assistant-launcher fixed right-2 top-1\/2 sm:right-4"/,
    );
    assert.match(assistantHost, /lenya\.ai\.flame-launcher\.position\.v2/);
    assert.match(assistantHost, /transform: 'translateY\(-50%\)'/);
    assert.match(assistantHost, /transform: 'none'/);
});

void test('RTL viewport scrollbar is explicitly anchored to the left-side reading direction', () => {
    assert.match(
        viewportScrollbar,
        /html\[dir='rtl'\],[\s\S]*?html\[dir='rtl'\] body\s*\{\s*direction:\s*rtl;/,
    );
});

void test('sidebar identity is consolidated in the top navbar and the collapse control is explicit', () => {
    assert.doesNotMatch(workspaceNavigation, /lenya-workspace-brand-lockup/);
    assert.match(workspaceNavigation, /lenya-workspace-sidebar-toggle-label/);
    assert.match(
        workspaceNavigation,
        /data-collapsed=\{collapsed \? 'true' : 'false'\}/,
    );
    assert.match(workspaceSidebarStyles, /@keyframes lenya-sidebar-item-enter/);
    assert.match(
        workspaceSidebarStyles,
        /lenya-workspace-sidebar-toggle-label/,
    );
    assert.match(workspaceSidebarStyles, /prefers-reduced-motion:\s*reduce/);
});

void test('Lenya Club is a global liquid-glass destination across sidebar, mobile and dashboard entry points', () => {
    const clubShortcutIndex = appTopNavigation.indexOf("'/club'");
    const workspaceGateIndex = appTopNavigation.indexOf(
        'if (!workspace || workspace.isArchived)',
    );

    assert.ok(clubShortcutIndex >= 0);
    assert.ok(
        workspaceGateIndex > clubShortcutIndex,
        'The Club shortcut must be built before workspace-specific navigation is gated.',
    );
    assert.ok(appTopNavigation.includes('club.navigation.title'));
    assert.ok(appTopNavigation.includes('featured: featured || undefined'));
    assert.match(workspaceNavigation, /item\.featured\s*\?\s*' is-featured'/);
    assert.ok(
        mobileNavigation.includes(
            "coreGroup?.items.find((item) => item.href === '/club')",
        ),
    );
    assert.ok(mobileNavigation.includes("item.featured ? ' is-featured'"));
    assert.ok(dashboard.includes('href="/club"'));
    assert.ok(dashboard.includes('club.dashboard.title'));
    assert.ok(workspaceNavigationStyles.includes('.dashboard-club-entry'));
    assert.ok(
        workspaceNavigationStyles.includes('backdrop-filter: blur(26px)'),
    );
    assert.ok(
        workspaceNavigationStyles.includes('prefers-reduced-motion: reduce'),
    );
    assert.ok(
        workspaceSidebarStyles.includes(
            '.lenya-workspace-nav-item.is-featured',
        ),
    );
    assert.ok(
        workspaceNavigationStyles.includes(
            '.lenya-mobile-dock-item.is-featured',
        ),
    );

    for (const key of [
        'club.navigation.title',
        'club.navigation.description',
        'club.dashboard.eyebrow',
        'club.dashboard.title',
        'club.dashboard.description',
        'club.dashboard.access',
        'club.dashboard.action',
    ]) {
        assert.equal(
            localeDictionary.split("'" + key + "':").length - 1,
            5,
            key + ' must be translated in all five supported locales.',
        );
    }
});

void test('Lenya Club sections share the responsive Liquid Glass surface system', () => {
    assert.ok(clubPage.includes("import '../../../css/lenya-club.css';"));
    assert.ok(clubPage.includes('className="lenya-club-page'));
    assert.ok(clubPage.includes('lenya-club-hero'));
    assert.ok(clubPage.includes('lenya-club-progress-card'));
    assert.ok(clubPage.includes('lenya-club-stat-card'));
    assert.ok(clubPage.includes('lenya-club-level-card'));
    assert.ok(clubPage.includes('lenya-club-section-card'));
    assert.ok(clubPage.includes('lenya-club-mission'));
    assert.ok(clubPage.includes('lenya-club-activity'));
    assert.ok(clubPage.includes('lenya-club-tool-link'));
    assert.ok(clubPage.includes('lenya-club-badge-card'));
    assert.ok(clubPage.includes('lenya-club-history-card'));
    assert.ok(clubPage.includes('profile.totalXp'));
    assert.ok(clubStyles.includes(".lenya-club-page [data-slot='card']"));
    assert.ok(
        clubStyles.includes('backdrop-filter: blur(28px) saturate(1.35)'),
    );
    assert.ok(clubStyles.includes('prefers-reduced-motion: reduce'));
    assert.ok(clubStyles.includes('@media (max-width: 639px)'));
});

void test('Club routes mount exactly one breadcrumb-aware app layout', async () => {
    assert.match(
        appBootstrap,
        /case name === 'club' \|\| name\.startsWith\('club\/'\):[\s\S]*?return \[AssistantShell\];\s*default:/,
    );

    const clubPages = await collectTypeScriptFiles(
        new URL('../../../resources/js/pages/club/', import.meta.url),
    );
    assert.ok(clubPages.length > 0, 'Expected Lenya Club page components.');

    for (const page of clubPages) {
        const source = await readFile(page, 'utf8');
        const pageName = page.pathname.split('/').pop() ?? String(page);

        assert.match(
            source,
            /import AppLayout from '@\/layouts\/app-layout';/,
            'Expected ' +
                pageName +
                ' to provide its breadcrumb-aware AppLayout.',
        );
        assert.equal(
            (source.match(/<AppLayout\b/g) ?? []).length,
            1,
            'Expected exactly one AppLayout in ' + pageName + '.',
        );
        assert.equal(
            (source.match(/<\/AppLayout>/g) ?? []).length,
            1,
            'Expected exactly one AppLayout closing tag in ' + pageName + '.',
        );
    }
});

void test('dual navbar glass surfaces obscure scrolling content while keeping the outer header transparent', () => {
    const fixedHeaderRule =
        appNavigationStyles.match(
            /\/\* Fixed dual-navbar shell[\s\S]*?\.lenya-app-nav\s*\{([^}]+)\}/,
        )?.[1] ?? '';

    assert.match(fixedHeaderRule, /background:\s*transparent !important/);
    assert.match(fixedHeaderRule, /backdrop-filter:\s*none !important/);
    assert.match(
        appNavigationStyles,
        /\.lenya-app-nav-main::before\s*\{[\s\S]*?color-mix\(in srgb, var\(--lenya-color-canvas\) 92%, transparent\)/,
    );
    assert.match(
        appNavigationStyles,
        /\.lenya-app-nav-context > div::before\s*\{[\s\S]*?color-mix\(in srgb, var\(--lenya-color-canvas\) 94%, transparent\)/,
    );
    assert.match(
        appNavigationStyles,
        /\.lenya-app-nav-main::after\s*\{[\s\S]*?backdrop-filter:\s*blur\(22px\) saturate\(1\.25\)/,
    );
    assert.match(
        appNavigationStyles,
        /\.lenya-app-nav-context > div::after\s*\{[\s\S]*?backdrop-filter:\s*blur\(18px\) saturate\(1\.2\)/,
    );
    assert.match(
        appNavigationStyles,
        /@media \(prefers-reduced-transparency:\s*reduce\)[\s\S]*?\.lenya-app-nav-main::before,[\s\S]*?background:\s*var\(--lenya-color-canvas\)/,
    );
});


void test('the sidebar contains no workspace identity or footer cards and the outer header adds no third glass layer', () => {
    assert.doesNotMatch(workspaceNavigation, /lenya-workspace-context/);
    assert.doesNotMatch(workspaceNavigation, /lenya-workspace-sidebar-footer/);
    assert.doesNotMatch(workspaceNavigation, /navigation\.activeBranches/);
    assert.match(
        appNavigationStyles,
        /\.lenya-app-nav-context\s*\{[^}]*background:\s*transparent !important;[^}]*box-shadow:\s*none !important;/,
    );
    assert.match(
        appNavigationStyles,
        /\.lenya-app-nav-context::before,[\s\S]*?\.lenya-app-nav-context::after\s*\{[^}]*display:\s*none !important;/,
    );
    assert.match(appNavigationStyles, /\.lenya-app-nav-main::after[\s\S]*?backdrop-filter:\s*blur\(22px\)/);
    assert.match(appNavigationStyles, /\.lenya-app-nav-context > div::after[\s\S]*?backdrop-filter:\s*blur\(18px\)/);
});
