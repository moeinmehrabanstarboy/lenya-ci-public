import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');

const pageContext = read('resources/js/components/page-context-header.tsx');
const appLogo = read('resources/js/components/app-logo.tsx');
const userInfo = read('resources/js/components/user-info.tsx');
const topNavigation = read('resources/js/components/app-top-navigation.tsx');
const sidebarLayout = read('resources/js/layouts/app/app-sidebar-layout.tsx');
const navigationCss = read('resources/css/app-navigation.css');
const financialBalances = read(
    'resources/js/pages/workspaces/financial-balances/index.tsx',
);
const fixedAssets = read(
    'resources/js/pages/workspaces/fixed-assets/index.tsx',
);
const settingsAppearance = read('resources/js/pages/settings/appearance.tsx');
const settingsAvatar = read('resources/js/pages/settings/avatar.tsx');
const settingsFeedback = read('resources/js/pages/settings/feedback.tsx');
const settingsNotifications = read(
    'resources/js/pages/settings/notifications.tsx',
);
const settingsPrivacy = read('resources/js/pages/settings/privacy.tsx');
const settingsProfile = read('resources/js/pages/settings/profile.tsx');
const settingsSecurity = read('resources/js/pages/settings/security.tsx');
const adminGrowthAnnouncements = read(
    'resources/js/pages/admin/growth/announcements/index.tsx',
);
const announcementsPage = read('resources/js/pages/announcements/index.tsx');
const clubPage = read('resources/js/pages/club/index.tsx');
const invitationPage = read('resources/js/pages/invitations/show.tsx');
const financialAccounts = read(
    'resources/js/pages/workspaces/financial-accounts/index.tsx',
);
const financialAnalytics = read(
    'resources/js/pages/workspaces/financial-analytics/index.tsx',
);
const financialReceivables = read(
    'resources/js/pages/workspaces/financial-receivables/index.tsx',
);
const financialReports = read(
    'resources/js/pages/workspaces/financial-reports/index.tsx',
);
const financialPayables = read(
    'resources/js/pages/workspaces/financial-payables/index.tsx',
);

void test('page context registration compares JSX structure without rerender loops', () => {
    assert.match(pageContext, /function areValuesEquivalent\(/);
    assert.match(
        pageContext,
        /isValidElement\(left\) && isValidElement\(right\)/,
    );
    assert.match(
        pageContext,
        /areValuesEquivalent\(current\.header\.title, header\.title\)/,
    );
    assert.match(
        pageContext,
        /areValuesEquivalent\(current\.header\.actions, header\.actions\)/,
    );
});

void test('page context header registration is scoped to its mounted page and cleans up safely', () => {
    assert.match(
        pageContext,
        /createContext<PageContextHeaderContextValue \| null>\(null\)/,
    );
    assert.match(pageContext, /const owner = useId\(\)/);
    assert.match(pageContext, /return \(\) => register\(owner, null\)/);
    assert.match(pageContext, /current\?\.owner === owner \? null : current/);
    assert.match(pageContext, /export function usePageContextHeader/);
    assert.match(pageContext, /dataTourTarget/);
});

void test('the shared navbar reserves balanced start, centered title and end action zones', () => {
    assert.match(sidebarLayout, /<PageContextHeaderProvider>/);
    assert.match(topNavigation, /usePageContextHeader\(\)/);
    assert.match(topNavigation, /lenya-app-nav-context-inner--page/);
    assert.match(topNavigation, /lenya-nav-page-actions-column/);
    assert.match(topNavigation, /lenya-nav-page-heading-title/);
    assert.match(topNavigation, /lenya-nav-page-back-column/);
    assert.match(topNavigation, /pageContextHeader\.actions/);
    const actionsColumn = topNavigation.indexOf(
        'lenya-nav-page-actions-column',
    );
    const headingColumn = topNavigation.indexOf(
        'lenya-nav-page-heading min-w-0',
    );
    const backColumn = topNavigation.indexOf('lenya-nav-page-back-column');
    assert.ok(
        actionsColumn >= 0 &&
            actionsColumn < headingColumn &&
            headingColumn < backColumn,
    );
    assert.match(topNavigation, /breadcrumbs\.slice\(/);
    assert.match(topNavigation, /WorkspaceSwitcher/);
});

void test('compact context layout adapts to mobile and respects reduced-motion preferences', () => {
    const contextLayout = navigationCss.slice(
        navigationCss.lastIndexOf('/* Navigation shell polish:'),
    );
    assert.match(
        contextLayout,
        /grid-template-areas:\s*'actions heading back';[\s\S]*?grid-template-columns:\s*repeat\(3,\s*minmax\(0,\s*1fr\)\)/,
    );
    assert.match(
        contextLayout,
        /grid-template-areas:\s*'heading heading'\s+'actions back'/,
    );
    assert.match(navigationCss, /@media\s*\(max-width:\s*767px\)/);
    assert.match(
        navigationCss,
        /@media\s*\(prefers-reduced-motion:\s*reduce\)[\s\S]*?\.lenya-nav-page-back/,
    );
});

void test('financial balance header moves to shared navigation without changing its back destination', () => {
    assert.match(financialBalances, /<PageContextHeader/);
    assert.match(financialBalances, /title="دارایی‌های غیرنقدی و بدهی‌ها"/);
    assert.match(financialBalances, /backLabel="بازگشت به دفترکل"/);
    assert.match(
        financialBalances,
        /'\/workspaces\/' \+ props\.workspace\.id \+ '\/ledger'/,
    );
    assert.doesNotMatch(financialBalances, /<header className="space-y-2">/);
});

void test('fixed asset actions move into the context row while the accounting policy notice stays in page content', () => {
    assert.match(fixedAssets, /<PageContextHeader/);
    assert.match(fixedAssets, /actions=\{/);
    assert.match(fixedAssets, /openAssetScanner\('lookup'\)/);
    assert.match(fixedAssets, /بازگشت به گزارش مالی/);
    assert.match(fixedAssets, /این نسخه دفتر ثبت و کنترل عملیاتی دارایی است/);
    assert.doesNotMatch(
        fixedAssets,
        /<header className="relative isolate overflow-hidden rounded-3xl/,
    );
});

void test('financial overview headers use the shared navigation while preserving tour anchors and primary links', () => {
    assert.match(financialAccounts, /<PageContextHeader/);
    assert.match(
        financialAccounts,
        /dataTourTarget="financial-accounts-overview"/,
    );
    assert.match(
        financialAccounts,
        /href={'\/workspaces\/' \+ workspace\.id \+ '\/ledger'}/,
    );
    assert.match(financialAnalytics, /<PageContextHeader/);
    assert.match(financialAnalytics, /مدیریت نرخ‌های تبدیل ارز/);
    assert.match(financialReceivables, /<PageContextHeader/);
    assert.match(
        financialReceivables,
        /dataTourTarget="financial-receivables-overview"/,
    );
    assert.match(financialReports, /<PageContextHeader/);
    assert.match(
        financialReports,
        /dataTourTarget="financial-reports-overview"/,
    );
    assert.match(financialReports, /workspace\.financialReport\.manageBudgets/);
});

void test('payables navigation and refresh action are relocated without losing the page tour anchor', () => {
    assert.match(financialPayables, /<PageContextHeader/);
    assert.match(
        financialPayables,
        /dataTourTarget="financial-payables-overview"/,
    );
    assert.match(financialPayables, /router\.reload\(\)/);
    assert.match(financialPayables, /financial-receivables/);
    assert.match(financialPayables, /bank-reconciliation/);
    assert.match(financialPayables, /financial-analytics/);
    assert.match(financialPayables, /financial-balances/);
    assert.doesNotMatch(
        financialPayables,
        /data-lenya-tour-target="financial-payables-overview"/,
    );
});

void test('shared header supports preserved back actions, eyebrow metadata and remaining page content', () => {
    assert.match(pageContext, /backAction\?: ReactNode/);
    assert.match(pageContext, /eyebrow\?: ReactNode/);
    assert.match(pageContext, /children\?: ReactNode/);
    assert.match(pageContext, /\{children\}/);
    assert.match(topNavigation, /pageContextHeader\.backAction/);
    assert.match(topNavigation, /pageContextHeader\.eyebrow/);
});

void test('all authenticated settings pages publish their page heading in the shared navigation', () => {
    for (const page of [
        settingsAppearance,
        settingsAvatar,
        settingsFeedback,
        settingsNotifications,
        settingsPrivacy,
        settingsProfile,
        settingsSecurity,
    ]) {
        assert.match(page, /<PageContextHeader/);
    }
    assert.doesNotMatch(settingsAppearance, /<h1 className="sr-only">/);
    assert.doesNotMatch(settingsAvatar, /<h1 className="sr-only">/);
    assert.doesNotMatch(settingsProfile, /<h1 className="sr-only">/);
    assert.doesNotMatch(settingsSecurity, /<h1 className="sr-only">/);
});

void test('settings content retains its section headings after moving the page heading', () => {
    assert.match(settingsNotifications, /notification-settings-options/);
    assert.match(settingsPrivacy, /account-privacy-consent/);
    assert.match(settingsProfile, /email-verification-heading/);
    assert.match(settingsSecurity, /security-password-form/);
    assert.match(settingsAvatar, /lenya-avatar-gallery-heading/);
});

void test('remaining account pages preserve hero and invitation content outside navbar actions', () => {
    assert.match(adminGrowthAnnouncements, /<PageContextHeader/);
    assert.match(adminGrowthAnnouncements, /سوابق ارسال/);
    assert.match(
        announcementsPage,
        /<PageContextHeader[\s\S]*?<section className="relative overflow-hidden rounded-\[1.7rem\]/,
    );
    assert.match(
        clubPage,
        /<PageContextHeader[\s\S]*?<section className="relative overflow-hidden rounded-\[2rem\]/,
    );
    assert.match(
        invitationPage,
        /<PageContextHeader[\s\S]*?<section className="w-full space-y-6 rounded-xl/,
    );
    assert.match(invitationPage, /پذیرش دعوت و عضویت/);
});

const pageActionDropdown = read(
    'resources/js/components/page-context-actions-dropdown.tsx',
);
const featureDiscoveryPage = read('resources/js/pages/features/index.tsx');

void test('shared page actions are rendered through the accessible hover and click disclosure', () => {
    assert.match(
        topNavigation,
        /import\s*\{\s*PageContextActionsDropdown\s*\}\s*from\s*['"]@\/components\/page-context-actions-dropdown['"]/,
    );
    assert.match(topNavigation, /<PageContextActionsDropdown/);
    assert.match(topNavigation, /key=\{currentUrl\}/);
    assert.match(
        pageActionDropdown,
        /aria-expanded=\{isOpen\}[\s\S]*?aria-controls=\{panelId\}/,
    );
    assert.match(pageActionDropdown, /onPointerEnter=\{handlePointerEnter\}/);
    assert.ok(pageActionDropdown.includes('createPortal('));
    assert.ok(pageActionDropdown.includes('setPortalHost(document.body)'));
    assert.ok(pageActionDropdown.includes('handlePanelPointerLeave'));
    assert.match(pageActionDropdown, /onPointerLeave=\{handlePointerLeave\}/);
    assert.match(pageActionDropdown, /setPinned\(\(current\) => !current\)/);
    assert.match(
        pageActionDropdown,
        /document\.addEventListener\('pointerdown', closeFromOutside\)/,
    );
    assert.match(pageActionDropdown, /event\.key !== 'Escape'/);
    assert.match(
        pageActionDropdown,
        /aria-hidden=\{!isOpen \|\| !panelPosition\}/,
    );

    assert.ok(pageActionDropdown.includes('useLayoutEffect(() => {'));
    assert.ok(!pageActionDropdown.includes('setPanelPosition(null)'));
    assert.ok(pageActionDropdown.includes('inert={!isOpen}'));
    assert.ok(
        pageActionDropdown.includes("data-state={isOpen ? 'open' : 'closed'}"),
    );
    assert.match(
        pageActionDropdown,
        /target\.closest\('a, button, \[role="button"\]'\)/,
    );
});

void test('the page-action panel keeps registered controls in one horizontal strip with graceful dismissal', () => {
    assert.match(
        navigationCss,
        /\.lenya-app-nav\s*\{[\s\S]*?position:\s*sticky;[\s\S]*?top:\s*0;/,
    );
    const panelStyles = navigationCss.slice(
        navigationCss.lastIndexOf('.lenya-page-actions-panel {'),
    );
    const panelInnerStyles = navigationCss.slice(
        navigationCss.lastIndexOf('.lenya-page-actions-panel-inner {'),
    );
    assert.match(panelStyles, /position:\s*fixed/);
    assert.ok(panelStyles.includes('border-radius: 1.4rem'));
    assert.ok(panelStyles.includes('box-shadow:'));
    assert.ok(panelStyles.includes('opacity 180ms'));
    assert.ok(panelStyles.includes('transform 240ms'));
    assert.ok(panelStyles.includes('visibility 240ms'));
    assert.ok(panelStyles.includes('inset-inline-start: auto'));
    assert.ok(panelStyles.includes('inset-inline-end: auto'));
    assert.match(
        pageActionDropdown,
        /const maxWidth = Math\.max\(0, window\.innerWidth - margin \* 2\)/,
    );
    assert.match(
        pageActionDropdown,
        /Math\.max\(preferredLeft, margin\)[\s\S]*?window\.innerWidth - width - margin/,
    );
    assert.match(
        pageActionDropdown,
        /window\.innerHeight - triggerRect\.bottom - margin/,
    );

    assert.match(
        navigationCss,
        /\\n\\.lenya-page-actions-panel\\s*\\{\\s*position:\\s*fixed;/,
    );
    assert.match(
        navigationCss,
        /\\.lenya-page-actions-panel\\[dir='rtl'\\]\\s*\\{\\s*transform-origin:\\s*top right;/,
    );
    assert.match(panelStyles, /max-height:/);
    assert.match(panelInnerStyles, /flex-flow:\s*row wrap/);
    assert.match(panelInnerStyles, /overflow:\s*visible/);
    assert.match(
        pageActionDropdown,
        /window\.addEventListener\('scroll', updatePanelPosition, true\)/,
    );
    assert.match(
        pageActionDropdown,
        /data-positioned=\{panelPosition \? 'true' : 'false'\}/,
    );
    assert.match(
        pageActionDropdown,
        /aria-hidden=\{!isOpen \|\| !panelPosition\}/,
    );
    assert.match(pageActionDropdown, /triggerRect\.bottom - 1/);
    assert.match(
        navigationCss,
        /\.lenya-page-actions-panel\[data-open='true'\]\s*\{[\s\S]*?opacity:\s*1;[\s\S]*?visibility:\s*visible;/,
    );
    assert.match(
        navigationCss,
        /@media\s*\(prefers-reduced-motion:\s*reduce\)[\s\S]*?\.lenya-page-actions-panel/,
    );
    assert.match(
        featureDiscoveryPage,
        /data-lenya-tour-target="general-search"/,
    );
    assert.match(featureDiscoveryPage, /setSelectedGroup\(group\.id\)/);
    assert.match(featureDiscoveryPage, /setSearch\(event\.target\.value\)/);
});

void test('workspace switching lives in the primary sticky navbar without a duplicate context label', () => {
    const mainNavStart = topNavigation.indexOf(
        '<div className="lenya-app-nav-main',
    );
    const contextStart = topNavigation.indexOf(
        'lenya-app-nav-context border-t',
        mainNavStart,
    );
    const mainNav = topNavigation.slice(mainNavStart, contextStart);
    const pageContext = topNavigation.slice(contextStart);

    assert.ok(mainNavStart >= 0);
    assert.match(
        mainNav,
        /lenya-app-nav-workspace-switcher[\s\S]*?<WorkspaceSwitcher/,
    );
    assert.equal((topNavigation.match(/<WorkspaceSwitcher/g) ?? []).length, 1);
    assert.doesNotMatch(pageContext, /<WorkspaceSwitcher/);
    assert.doesNotMatch(topNavigation, /lenya-nav-active-workspace/);
    assert.doesNotMatch(topNavigation, /lenya-nav-live-dot/);
    assert.match(
        navigationCss,
        /\.lenya-app-nav-workspace-switcher[\s\S]*?max-width:\s*13rem/,
    );
    assert.match(
        navigationCss,
        /@media \(max-width:\s*639px\)[\s\S]*?lenya-app-nav-workspace-switcher/,
    );
});

void test('workspace selector and primary controls remain compact on narrow phone widths', () => {
    assert.match(
        navigationCss,
        /@media \(max-width:\s*479px\)[\s\S]*?\.lenya-app-nav-brand \.lenya-app-logo-name\s*\{\s*display:\s*none;/,
    );
    assert.match(
        navigationCss,
        /\.lenya-app-nav-workspace-switcher\s*\{[\s\S]*?width:\s*5\.5rem;[\s\S]*?flex-basis:\s*5\.5rem;/,
    );
    assert.match(
        navigationCss,
        /\.lenya-app-nav-main\s*>\s*\.ms-auto\s*\{[\s\S]*?gap:\s*0\.35rem;/,
    );
});

void test('the main-navbar workspace selector is rendered only when a workspace can be selected', () => {
    assert.ok(topNavigation.includes('const hasWorkspaceSwitcher ='));
    assert.ok(
        topNavigation.includes(
            'tenancy.currentWorkspaceId !== null && tenancy.workspaces.length > 0;',
        ),
    );
    assert.ok(topNavigation.includes('{hasWorkspaceSwitcher ? ('));
    assert.ok(
        topNavigation.includes('lenya-app-nav-workspace-switcher min-w-0'),
    );
});

void test('top navbar brand and profile controls expose the Lenya identity and a visible localized account menu', () => {
    assert.match(appLogo, /className="lenya-app-logo-title">LENYA/);
    assert.match(
        appLogo,
        /className="lenya-app-logo-subtitle">\s*WORKSPACE OS\s*</,
    );
    assert.ok(
        appLogo.includes('<span className="sr-only">LENYA WORKSPACE OS</span>'),
    );
    assert.doesNotMatch(appLogo, /usePage|\{name\}/);
    assert.match(topNavigation, /href="\/dashboard"/);
    assert.match(
        topNavigation,
        /aria-label=\{\s*translate\(locale,\s*'navigation\.accountMenu'\)\s*\}/,
    );
    const profileIndex = topNavigation.indexOf('className="lenya-nav-user');
    const notificationIndex = topNavigation.indexOf('<NotificationCenter />');
    assert.ok(profileIndex >= 0 && notificationIndex > profileIndex);
    const profileTrigger = topNavigation.slice(
        profileIndex,
        topNavigation.indexOf('</DropdownMenuTrigger>', profileIndex),
    );
    assert.doesNotMatch(profileTrigger, /ChevronsUpDown/);
    assert.ok(profileTrigger.includes('className="lenya-nav-user-label"'));
    assert.match(userInfo, /AvatarFallback className="rounded-full/);
    assert.match(
        navigationCss,
        /\.lenya-nav-user > \.grid\s*\{\s*display:\s*none/,
    );
    assert.match(navigationCss, /\.lenya-nav-user-label\s*\{/);
});
