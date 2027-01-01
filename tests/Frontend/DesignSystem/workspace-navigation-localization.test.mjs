import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const read = (path) => readFileSync(fromRoot('../../../' + path), 'utf8');
const topNav = readFileSync(
    fromRoot('../../../resources/js/components/app-top-navigation.tsx'),
    'utf8',
);
const appSidebar = read('resources/js/components/app-sidebar.tsx');
const appNavMain = read('resources/js/components/nav-main.tsx');
const appNavFooter = read('resources/js/components/nav-footer.tsx');
const workspaceNav = readFileSync(
    fromRoot('../../../resources/js/components/app-workspace-navigation.tsx'),
    'utf8',
);
const appNavigationCss = read('resources/css/app-navigation.css');
const workspaceSidebarCss = read('resources/css/app-workspace-sidebar.css');
const workspaceSidebarGlassCss = read(
    'resources/css/app-workspace-sidebar-glass.css',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

void test('all workspace shortcut and group titles exist in all supported locales', () => {
    assert.match(
        topNav,
        /function shortcut\([\s\S]*?locale: unknown,[\s\S]*?titleKey: string/,
    );
    assert.equal((topNav.match(/shortcut\(\s*locale,/g) ?? []).length, 106);
    assert.match(
        topNav,
        /buildShortcutGroups\(activeWorkspace, canCreateWorkspace, locale\)/,
    );
    assert.match(
        workspaceNav,
        /buildShortcutGroups\(activeWorkspace, canCreateWorkspace, locale\)/,
    );
    assert.match(topNav, /title: translate\(locale, titleKey\)/);
    assert.match(topNav, /descriptionKey\?: string/);
    assert.match(
        topNav,
        /description: descriptionKey[\s\S]*?translate\(locale, descriptionKey\)/,
    );
    assert.match(
        topNav,
        /businessType === 'cafe'[\s\S]*?workspace\.group\.cafe\.title/,
    );
    assert.match(topNav, /direction === 'rtl' \? 'right' : 'left'/);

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

        for (let index = 1; index <= 103; index += 1) {
            const number = String(index).padStart(3, '0');
            assert.ok(
                dictionary.includes(`'workspace.item.${number}.title':`),
                `${language} is missing shortcut title ${number}`,
            );
        }

        for (let index = 1; index <= 14; index += 1) {
            const number = String(index).padStart(2, '0');
            assert.ok(
                dictionary.includes(`'workspace.group.${number}.title':`),
                `${language} is missing workspace group title ${number}`,
            );
        }

        for (const key of [
            'workspace.group.01.description',
            'workspace.group.02.description',
            'workspace.item.001.description',
            'workspace.item.002.description',
            'workspace.item.003.description',
            'workspace.item.004.description',
            'workspace.item.005.description',
            'workspace.item.006.description',
            'workspace.item.007.description',
            'workspace.item.008.description',
            'workspace.item.009.description',
            'workspace.item.010.description',
            'workspace.group.03.description',
            'workspace.group.04.description',
            'workspace.item.011.description',
            'workspace.item.012.description',
            'workspace.item.013.description',
            'workspace.item.014.description',
            'workspace.item.015.description',
            'workspace.item.016.description',
            'workspace.item.017.description',
            'workspace.item.018.description',
            'workspace.item.019.description',
            'workspace.item.020.description',
            'workspace.item.021.description',
            'workspace.item.022.description',
            'workspace.item.023.description',
            'workspace.item.024.description',
            'workspace.item.025.description',
            'workspace.item.026.description',
            'workspace.group.05.description',
            'workspace.group.06.description',
            'workspace.group.07.description',
            'workspace.group.08.description',
            'workspace.group.09.description',
            'workspace.item.027.description',
            'workspace.item.028.description',
            'workspace.item.029.description',
            'workspace.item.030.description',
            'workspace.item.031.description',
            'workspace.item.032.description',
            'workspace.item.033.description',
            'workspace.item.034.description',
            'workspace.item.035.description',
            'workspace.item.036.description',
            'workspace.item.037.description',
            'workspace.item.038.description',
            'workspace.item.039.description',
            'workspace.item.040.description',
            'workspace.item.041.description',
            'workspace.item.042.description',
            'workspace.item.043.description',
            'workspace.item.044.description',
            'workspace.item.045.description',
            'workspace.item.046.description',
            'workspace.item.047.description',
            'workspace.item.048.description',
            'workspace.item.049.description',
            'workspace.item.050.description',
            'workspace.item.051.description',
            'workspace.item.052.description',
            'workspace.item.053.description',
            'workspace.item.054.description',
            'workspace.item.055.description',
            'workspace.item.056.description',
            'workspace.item.057.description',
            'workspace.item.058.description',
            'workspace.item.059.description',
            'workspace.group.10.description',
            'workspace.group.11.description',
            'workspace.item.060.description',
            'workspace.item.061.description',
            'workspace.item.062.description',
            'workspace.item.063.description',
            'workspace.item.064.description',
            'workspace.item.065.description',
            'workspace.item.066.description',
            'workspace.item.067.description',
            'workspace.item.068.description',
            'workspace.item.069.description',
            'workspace.item.070.description',
            'workspace.item.071.description',
            'workspace.item.072.description',
            'workspace.item.073.description',
            'workspace.item.074.description',
            'workspace.item.075.description',
            'workspace.item.076.description',
            'workspace.item.077.description',
            'workspace.item.078.description',
            'workspace.item.079.description',
            'workspace.item.080.description',
            'workspace.group.14.description',
            'workspace.group.rental.description',
            'workspace.item.081.description',
            'workspace.item.082.description',
            'workspace.item.083.description',
            'workspace.item.084.description',
            'workspace.item.085.description',
            'workspace.item.086.description',
            'workspace.item.087.description',
            'workspace.item.088.description',
            'workspace.item.089.description',
            'workspace.item.090.description',
            'workspace.item.091.description',
            'workspace.item.092.description',
            'workspace.item.093.description',
            'workspace.item.094.description',
            'workspace.item.095.description',
            'workspace.item.096.description',
            'workspace.item.097.description',
            'workspace.item.098.description',
            'workspace.item.099.description',
            'workspace.item.100.description',
            'workspace.item.101.description',
            'workspace.item.102.description',
            'workspace.item.103.description',
            'workspace.group.cafe.title',
            'workspace.group.restaurant.title',
            'workspace.group.restaurant.description',
            'workspace.group.gaming.description',
            'workspace.group.hospitality.description',
            'navigation.skipToMain',
            'navigation.goDashboard',
            'navigation.commandCenter',
            'navigation.switchTenant',
            'navigation.selectTenant',
            'navigation.commandCenterEyebrow',
            'navigation.commandCenterTitle',
            'navigation.commandCenterDescription',
            'navigation.shortcutsActive',
            'navigation.searchPlaceholder',
            'navigation.searchShortcuts',
            'navigation.emptySearchTitle',
            'navigation.emptySearchDescription',
            'navigation.clearSearch',
            'navigation.permissionScope',
            'navigation.keyboardShortcut',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('command center controls inherit locale, direction and keyboard-safe labels', () => {
    assert.match(topNav, /const locale = normalizeLocale\(localePreference\)/);
    assert.match(topNav, /const direction = localeDirection\(locale\)/);
    assert.match(topNav, /<header[\s\S]*?dir=\{direction\}/);
    assert.match(topNav, /side=\{direction === 'rtl' \? 'right' : 'left'\}/);
    assert.match(topNav, /toLocaleLowerCase\(locale\)/);
    assert.doesNotMatch(topNav, /toLocaleLowerCase\('fa-IR'\)/);
    assert.match(
        topNav,
        /translate\(\s*locale,\s*'navigation\.searchPlaceholder',?\s*\)/,
    );
    assert.match(
        topNav,
        /translate\(\s*locale,\s*'navigation\.keyboardShortcut',?\s*\)/,
    );
    assert.match(
        topNav,
        /direction ===\s*'rtl'\s*\?\s*\([\s\S]*?ArrowUpLeft[\s\S]*?:\s*\([\s\S]*?ArrowUpRight/,
    );
    assert.match(topNav, /group\.description \? \(/);
    assert.match(topNav, /item\.description \? \(/);
});

void test('pinned, recent and frequently used shortcuts stay permission-aware and account-scoped', () => {
    const preferences = read('resources/js/lib/navigation-preferences.ts');
    const service = read(
        'app/Services/UserPreferences/UserPreferenceService.php',
    );
    const pinController = read(
        'app/Http/Controllers/Settings/UpdateNavigationShortcutPinController.php',
    );
    const usageController = read(
        'app/Http/Controllers/Settings/RecordNavigationShortcutUseController.php',
    );
    const routes = read('routes/settings.php');

    assert.match(topNav, /navigationPreferences\.pinned/);
    assert.match(topNav, /navigationPreferences\.recent/);
    assert.match(topNav, /navigationPreferences\.usage/);
    assert.match(topNav, /shortcutItemsByHref\.get\(href\)/);
    assert.match(
        topNav,
        /recordNavigationShortcutUse\(currentShortcut\.href\)/,
    );
    assert.match(topNav, /lastObservedNavigationPath\.current !== currentUrl/);

    const shortcutClickStart = topNav.indexOf('function handleShortcutClick');
    const shortcutClickEnd = topNav.indexOf(
        '\n    return (',
        shortcutClickStart,
    );
    assert.ok(shortcutClickStart >= 0 && shortcutClickEnd > shortcutClickStart);
    assert.doesNotMatch(
        topNav.slice(shortcutClickStart, shortcutClickEnd),
        /recordNavigationShortcutUse/,
    );
    assert.match(topNav, /setNavigationShortcutPinned\(item\.href/);
    assert.match(topNav, /navigation\.frequentShortcuts/);

    assert.match(workspaceNav, /availableShortcutsByHref\.get\(href\)/);
    assert.match(workspaceNav, /pinnedShortcuts\.map/);
    assert.match(workspaceNav, /recentShortcuts\.map/);
    assert.match(workspaceNav, /navigation\.recentShortcuts/);
    assert.match(workspaceNav, /lenya-workspace-recent-section/);
    assert.match(
        workspaceNav,
        /const pinnedHrefs = new Set\(navigationPreferences\.pinned\)/,
    );
    assert.match(
        workspaceNav,
        /\.filter\(\(href\) => !pinnedHrefs\.has\(href\)\)/,
    );
    assert.match(
        workspaceNav,
        /\.filter\(\(item\) => !isActive\(item\.href\)\)/,
    );
    const regularNavigationStart = workspaceNav.indexOf(
        'function handleShortcutNavigation',
    );
    const pinnedNavigationStart = workspaceNav.indexOf(
        'function handlePinnedShortcutClick',
        regularNavigationStart,
    );
    const toggleGroupStart = workspaceNav.indexOf(
        'function toggleGroup',
        pinnedNavigationStart,
    );
    assert.ok(
        regularNavigationStart >= 0 &&
            pinnedNavigationStart > regularNavigationStart &&
            toggleGroupStart > pinnedNavigationStart,
    );
    assert.doesNotMatch(
        workspaceNav.slice(regularNavigationStart, pinnedNavigationStart),
        /recordNavigationShortcutUse/,
    );
    assert.match(
        workspaceNav.slice(pinnedNavigationStart, toggleGroupStart),
        /recordNavigationShortcutUse\(item\.href\)/,
    );

    assert.match(service, /NAVIGATION_MAX_PINNED = 12/);
    assert.match(service, /NAVIGATION_MAX_RECENT = 8/);
    assert.match(service, /NAVIGATION_MAX_USAGE_KEYS = 40/);
    assert.match(service, /isAllowedNavigationHref/);
    assert.match(service, /DB::transaction/);
    assert.match(service, /lockForUpdate\(\)/);
    assert.match(service, /isValidNavigationPreference/);
    assert.match(pinController, /setNavigationShortcutPinned/);
    assert.match(usageController, /recordNavigationShortcutUse/);
    assert.match(routes, /settings\/preferences\/navigation-pin/);
    assert.match(routes, /settings\/preferences\/navigation-use/);
    assert.match(preferences, /credentials: 'same-origin'/);
    assert.match(preferences, /meta\[name="csrf-token"\]/);
    assert.match(preferences, /keepalive: true/);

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
            'navigation.pinnedShortcuts',
            'navigation.recentShortcuts',
            'navigation.frequentShortcuts',
            'navigation.pinShortcut',
            'navigation.unpinShortcut',
            'navigation.shortcutPinned',
            'navigation.shortcutUnpinned',
            'navigation.pinError',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('legacy sidebar and footer use account locale with internal SPA navigation', () => {
    assert.ok(appSidebar.includes('normalizeLocale(localePreference)'));
    assert.ok(appSidebar.includes("translate(locale, 'header.dashboard')"));
    assert.ok(
        appSidebar.includes("translate(locale, 'navigation.activeWorkspace')"),
    );
    assert.ok(
        appSidebar.includes("translate(locale, 'navigation.selectTenant')"),
    );
    assert.ok(
        appSidebar.includes("translate(locale, 'navigation.adminMissions')"),
    );
    assert.ok(
        appSidebar.includes(
            "translate(locale, 'navigation.adminMissionManagement')",
        ),
    );
    assert.ok(
        appSidebar.includes(
            "translate(locale, 'navigation.adminClubManagement')",
        ),
    );
    assert.ok(
        appSidebar.includes(
            "translate(locale, 'contextualHelp.learningCenter')",
        ),
    );
    assert.ok(appSidebar.includes("href: '/docs'"));
    assert.ok(appSidebar.includes('growth.isPlatformAdmin'));
    assert.ok(appSidebar.includes("router.post('/tenant/switch'"));
    assert.ok(appNavMain.includes("translate(locale, 'navigation.primary')"));
    assert.ok(appNavFooter.includes('const href = toUrl(item.href);'));
    assert.ok(appNavFooter.includes('href={href}'));
    assert.ok(!appNavFooter.includes('String(item.href)'));
    assert.ok(appNavFooter.includes('isExternal ?'));
    assert.ok(appNavFooter.includes('<Link href={item.href} prefetch>'));
    assert.ok(appNavFooter.includes('target="_blank"'));

    for (const component of [appSidebar, appNavMain]) {
        assert.ok(!/[؀-ۿ]/.test(component));
    }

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
            'navigation.primary',
            'navigation.adminClubManagement',
            'navigation.adminMissionManagement',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('workspace sidebar navigation controls meet minimum touch target sizing', () => {
    const toggle =
        appNavigationCss.match(
            /\.lenya-workspace-sidebar-toggle\s*\{([^}]*)\}/,
        )?.[1] ?? '';
    assert.match(toggle, /width:\s*2\.75rem/);
    assert.match(toggle, /height:\s*2\.75rem/);

    const appNavItem =
        appNavigationCss.match(
            /^\.lenya-workspace-nav-item\s*\{([^}]*)\}/m,
        )?.[1] ?? '';
    assert.match(appNavItem, /min-height:\s*2\.75rem/);

    const commandPin =
        appNavigationCss.match(/^\.lenya-command-pin\s*\{([^}]*)\}/m)?.[1] ??
        '';
    assert.match(commandPin, /width:\s*2\.75rem/);
    assert.match(commandPin, /min-width:\s*2\.75rem/);
    assert.match(commandPin, /height:\s*2\.75rem/);

    const appNavLink =
        appNavigationCss.match(/^\.lenya-app-nav-link\s*\{([^}]*)\}/m)?.[1] ??
        '';
    assert.match(appNavLink, /min-height:\s*2\.75rem/);

    const navUser =
        appNavigationCss.match(/^\.lenya-nav-user\s*\{([^}]*)\}/m)?.[1] ?? '';
    assert.match(navUser, /min-height:\s*2\.75rem/);

    const skipLink =
        appNavigationCss.match(/^\.lenya-app-skip-link\s*\{([^}]*)\}/m)?.[1] ??
        '';
    assert.match(skipLink, /min-height:\s*2\.75rem/);

    const commandTrigger =
        workspaceSidebarCss.match(
            /\.lenya-workspace-command-trigger\s*\{([^}]*)\}/,
        )?.[1] ?? '';
    assert.match(commandTrigger, /min-height:\s*2\.75rem/);

    const navItemRules = [
        ...workspaceSidebarCss.matchAll(
            /^\.lenya-workspace-nav-item\s*\{([^}]*)\}/gm,
        ),
    ];
    assert.equal(navItemRules.length, 2);
    for (const match of navItemRules) {
        assert.match(match[1], /min-height:\s*2\.75rem/);
    }

    const adminItem =
        workspaceSidebarCss.match(
            /\.lenya-workspace-admin-nav-item\s*\{([^}]*)\}/,
        )?.[1] ?? '';
    assert.match(adminItem, /min-height:\s*2\.75rem/);

    const groupTrigger = [
        ...workspaceSidebarCss.matchAll(
            /^\.lenya-workspace-nav-group-trigger\s*\{([^}]*)\}/gm,
        ),
    ].map((match) => match[1]);
    assert.ok(groupTrigger.length >= 1);
    assert.ok(
        groupTrigger.every((rule) =>
            /min-height:\s*(?:3\.15|2\.85)rem/.test(rule),
        ),
        'workspace group triggers must retain at least a 44px target',
    );

    const dockItem =
        appNavigationCss.match(/\.lenya-mobile-dock-item\s*\{([^}]*)\}/)?.[1] ??
        '';
    assert.match(dockItem, /min-height:\s*3\.45rem/);

    const accessItem =
        workspaceSidebarCss.match(
            /\.lenya-workspace-access-item\s*\{([^}]*)\}/,
        )?.[1] ?? '';
    assert.match(accessItem, /min-height:\s*3\.2rem/);
});

void test('command center clear-search action meets the 44px touch target', () => {
    const actionIndex = topNav.indexOf("onClick={() => setSearch('')}");
    const buttonStart = topNav.lastIndexOf('<Button', actionIndex);
    const buttonEnd = topNav.indexOf('</Button>', actionIndex);
    const button = topNav.slice(buttonStart, buttonEnd);

    assert.ok(buttonStart >= 0 && buttonEnd > actionIndex);
    assert.match(button, /className="mt-4 min-h-11"/);
});

void test('desktop workspace sidebar remains viewport-pinned and scrolls without smooth-wheel lag', () => {
    assert.match(
        workspaceSidebarCss,
        /@media \(min-width: 1280px\)[\s\S]*?\.lenya-workspace-sidebar\s*\{[\s\S]*?position:\s*fixed/,
    );
    assert.match(
        workspaceSidebarCss,
        /\.lenya-workspace-sidebar\s*\{[\s\S]*?inset-block:\s*0[\s\S]*?height:\s*100dvh/,
    );
    assert.match(
        workspaceSidebarCss,
        /\.lenya-workspace-sidebar-nav\s*\{[\s\S]*?overflow-y:\s*auto[\s\S]*?scroll-behavior:\s*auto !important/,
    );
    assert.match(
        workspaceSidebarCss,
        /--lenya-workspace-sidebar-width:\s*17\.5rem/,
    );
    assert.match(
        workspaceSidebarCss,
        /transition:\s*clip-path 440ms cubic-bezier\(0\.22, 1, 0\.36, 1\)/,
    );
    assert.match(
        workspaceSidebarCss,
        /clip-path:\s*inset\(0 calc\(100% - 4\.75rem\) 0 0 round 12px\)/,
    );
    assert.match(
        workspaceSidebarCss,
        /\.lenya-workspace-nav-item-label[\s\S]*?opacity:\s*0/,
    );
    assert.match(
        workspaceSidebarCss,
        /\.lenya-workspace-nav-item:not\(\.is-active\)[\s\S]*?color:\s*rgba\(255, 255, 255, 0\.96\)/,
    );
    assert.match(
        workspaceSidebarCss,
        /\.lenya-workspace-nav-group-label strong[\s\S]*?color:\s*rgba\(255, 255, 255, 0\.96\)/,
    );
});

void test('top navigation and page-context surfaces use independent SVG distortion profiles', () => {
    assert.match(topNav, /id="lenya-nav-distortion"/);
    assert.match(topNav, /baseFrequency="0\.008 0\.008"/);
    assert.match(topNav, /scale="150"/);
    assert.match(topNav, /id="lenya-context-distortion"/);
    assert.match(topNav, /baseFrequency="0\.015 0\.015"/);
    assert.match(topNav, /scale="95"/);
    assert.match(
        appNavigationCss,
        /\.lenya-app-nav-main::after[\s\S]*?backdrop-filter:\s*blur\(15px\)[\s\S]*?filter:\s*url\(#lenya-nav-distortion\)/,
    );
    assert.match(
        appNavigationCss,
        /\.lenya-app-nav-context > div::after[\s\S]*?backdrop-filter:\s*blur\(10px\)[\s\S]*?filter:\s*url\(#lenya-context-distortion\)/,
    );
    assert.match(appNavigationCss, /prefers-reduced-transparency:\s*reduce/);
});

void test('workspace navigation uses a transparent Liquid Glass surface while preserving its existing capabilities', () => {
    assert.match(
        workspaceNav,
        /buildShortcutGroups\(activeWorkspace, canCreateWorkspace, locale\)/,
    );
    assert.match(workspaceNav, /navigationPreferences\.pinned/);
    assert.match(workspaceNav, /navigationPreferences\.recent/);
    assert.match(workspaceNav, /availableWorkspaces\.map/);
    assert.match(workspaceNav, /PLATFORM_ADMIN_LINKS\.map/);
    assert.match(workspaceNav, /WorkspaceBranchSetupDialog/);
    assert.match(workspaceNav, /onOpenCommandCenter/);
    assert.match(workspaceSidebarGlassCss, /backdrop-filter:\s*blur\(6px\)/);
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-nav-item:not\(\.is-active\):not\(\[aria-current='page'\]\)[\s\S]*?rgba\(255, 255, 255, 0\.055\)/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-nav-item\.is-active/,
    );
    assert.match(workspaceSidebarGlassCss, /scrollbar-width:\s*none/);
    assert.match(
        workspaceSidebarGlassCss,
        /prefers-reduced-transparency:\s*reduce/,
    );
    assert.match(workspaceSidebarGlassCss, /prefers-contrast:\s*more/);
    assert.match(workspaceSidebarGlassCss, /prefers-reduced-motion:\s*reduce/);
    assert.doesNotMatch(workspaceSidebarGlassCss, /position:\s*sticky/);
    assert.match(
        workspaceSidebarCss,
        /@media \(min-width: 1280px\)[\s\S]*?\.lenya-workspace-sidebar\s*\{[\s\S]*?position:\s*fixed/,
    );
});

void test('workspace sidebar distortion filter uses the approved SVG noise profile', () => {
    assert.match(workspaceNav, /id="lenya-glass-distortion"/);
    assert.match(workspaceNav, /baseFrequency="0\.012 0\.012"/);
    assert.match(workspaceNav, /numOctaves="1"/);
    assert.match(workspaceNav, /seed="92"/);
    assert.match(workspaceNav, /stdDeviation="1.25"/);
    assert.match(workspaceNav, /scale="28"/);
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-sidebar::before\s*\{[\s\S]*?inset 0 0 12px -2px rgba\(255, 255, 255, 0\.7\)/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-sidebar::after\s*\{[\s\S]*?backdrop-filter:\s*blur\(6px\)[\s\S]*?filter:\s*none/,
    );
    assert.doesNotMatch(
        workspaceSidebarGlassCss,
        /filter:\s*url\(#lenya-glass-distortion\)/,
    );
});

void test('floating navigation surfaces keep spacing, rounded edges and clean separators', () => {
    assert.match(
        appNavigationCss,
        /\.lenya-app-nav > \.lenya-app-nav-main\s*\{[\s\S]*?width:\s*calc\(100% - clamp\([\s\S]*?margin:\s*0\.7rem auto 0[\s\S]*?border-radius:\s*26px/,
    );
    assert.match(
        appNavigationCss,
        /\.lenya-app-nav-context > div\s*\{[\s\S]*?margin:\s*0\.3rem auto 0\.55rem[\s\S]*?border-block-color:\s*transparent !important[\s\S]*?border-radius:\s*24px/,
    );
    assert.match(topNav, /'lenya-app-nav-context' \+/);
    assert.doesNotMatch(
        topNav,
        /lenya-app-nav-context border-t border-border\/50/,
    );
    assert.match(appNavigationCss, /prefers-reduced-motion:\s*reduce/);
    assert.match(appNavigationCss, /position: fixed !important/);
    assert.match(
        appNavigationCss,
        /inset-inline-start: var\(--lenya-workspace-sidebar-width/,
    );
    assert.match(appNavigationCss, /lenya-app-nav-spacer/);
    assert.match(appNavigationCss, /backdrop-filter: none !important/);
});

void test('collapsed workspace sidebar keeps controls inside its compact glass rail', () => {
    assert.ok(
        workspaceSidebarCss.includes(
            'transition: clip-path 1240ms cubic-bezier(0.2, 0.72, 0.25, 1)',
        ),
    );
    assert.ok(
        workspaceSidebarCss.includes(
            'clip-path: inset(0 calc(100% - 4.75rem) 0 0 round 12px)',
        ),
    );
    assert.ok(workspaceSidebarGlassCss.includes('border-radius: 12px;'));
    assert.ok(workspaceSidebarGlassCss.includes('box-sizing: border-box;'));
    assert.ok(workspaceSidebarGlassCss.includes('margin-inline: 0;'));
    assert.ok(workspaceSidebarGlassCss.includes('width: 100%;'));
});

void test('expanded workspace sidebar transitions to a centered white layout with reduced-motion support', () => {
    assert.ok(workspaceSidebarGlassCss.includes('background: #fff;'));
    assert.ok(workspaceSidebarGlassCss.includes('justify-content: center;'));
    assert.ok(workspaceSidebarGlassCss.includes('text-align: center;'));
    assert.ok(
        workspaceSidebarGlassCss.includes(
            'animation: lenya-sidebar-open-content 1240ms',
        ),
    );
    assert.ok(
        workspaceSidebarGlassCss.includes(
            '@media (prefers-reduced-motion: reduce)',
        ),
    );
    assert.ok(
        workspaceSidebarGlassCss.includes('transition: none !important;'),
    );
});

void test('collapsed workspace group shortcuts navigate to their active or first accessible destination', () => {
    assert.match(
        workspaceNav,
        /function handleGroupTriggerClick\(group: \(typeof groups\)\[number\]\)/,
    );
    assert.match(
        workspaceNav,
        /group\.items\.find\(\(item\) => isActive\(item\.href\)\)/,
    );
    assert.match(
        workspaceNav,
        /group\.items\.find\(\(item\) => !needsBranchSetup\(item\)\)/,
    );
    assert.match(
        workspaceNav,
        /if \(needsBranchSetup\(destination\)\)[\s\S]*?setBranchGuideOpen\(true\)/,
    );
    assert.match(workspaceNav, /router\.visit\(destination\.href\)/);
    assert.match(
        workspaceNav,
        /onClick=\{\(\) => handleGroupTriggerClick\(group\)\}/,
    );
});

void test('sidebar expansion respects edge radii, collapsed edge spacing, compact group controls, and palette selection', () => {
    const finalClosedRailRule = workspaceSidebarGlassCss.slice(
        workspaceSidebarGlassCss.lastIndexOf(
            '/* Closed rail alignment: match the first sticky navbar',
        ),
    );
    assert.match(finalClosedRailRule, /inset-block: 0;/);
    assert.match(
        finalClosedRailRule,
        /transform:\s*translate3d\(-0\.75rem, 0\.7rem, 0\)[\s\S]*?scale3d\(1, calc\(\(100dvh - 1\.4rem\) \/ 100dvh\), 1\)/,
    );
    assert.match(
        finalClosedRailRule,
        /transform:\s*translate3d\(0\.75rem, 0\.7rem, 0\)[\s\S]*?scale3d\(1, calc\(\(100dvh - 1\.4rem\) \/ 100dvh\), 1\)/,
    );
    assert.doesNotMatch(finalClosedRailRule, /scale3d\(1, 0\.98, 1\)/);
    assert.match(
        appNavigationCss,
        /\.lenya-app-nav\s*\{[\s\S]*?position:\s*sticky;[\s\S]*?top:\s*0;/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell:not\(\.is-sidebar-collapsed\)[\s\S]*?border-radius:\s*12px 0 0 12px/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-nav-group-trigger[\s\S]*?justify-content:\s*center[\s\S]*?gap:\s*0\.46rem/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-nav-group-label[\s\S]*?flex:\s*0 0 auto/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-nav-item\.is-active[\s\S]*?var\(--lenya-color-interactive\)/,
    );
    assert.ok(
        !workspaceSidebarGlassCss.includes('#3b82f6'),
        'Active sidebar styling must use the selected accent token.',
    );
    assert.match(
        workspaceSidebarGlassCss,
        /clip-path 1240ms cubic-bezier\(0\.2, 0\.72, 0\.25, 1\)/,
    );
});

void test('collapsed rail has a slightly tighter top gap and a roomier bottom gap', () => {
    const finalClosedRailRule = workspaceSidebarGlassCss.slice(
        workspaceSidebarGlassCss.lastIndexOf(
            '/* Closed rail alignment: the first Liquid Glass navbar surface',
        ),
    );
    assert.match(
        appNavigationCss,
        /\.lenya-app-nav\s*\{[\s\S]*?inset-block-start:\s*0;[\s\S]*?padding-block-start:\s*0\.7rem;/,
    );
    assert.match(finalClosedRailRule, /inset-block: 0;/);
    assert.match(finalClosedRailRule, /translate3d\(-0\.75rem, -0\.15rem, 0\)/);
    assert.match(finalClosedRailRule, /calc\(\(100dvh - 1\.4rem\) \/ 100dvh\)/);
    assert.match(finalClosedRailRule, /0\.55rem above, 0\.85rem below/);
    assert.match(
        finalClosedRailRule,
        /translate3d\(-0\.75rem, -0\.15rem, 0\)[\s\S]*?calc\(\(100dvh - 1\.4rem\) \/ 100dvh\)/,
    );
    assert.match(
        finalClosedRailRule,
        /translate3d\(0\.75rem, -0\.15rem, 0\)[\s\S]*?calc\(\(100dvh - 1\.4rem\) \/ 100dvh\)/,
    );
    assert.match(
        finalClosedRailRule,
        /--lenya-workspace-sidebar-width:\s*calc\(4\.75rem \+ 0\.75rem\)/,
    );
    assert.match(
        finalClosedRailRule,
        /grid-template-columns:\s*var\(--lenya-workspace-sidebar-width\) minmax\(0, 1fr\)/,
    );
});

void test('active group, route, admin and workspace selection use the current system accent', () => {
    for (const selector of [
        '.lenya-workspace-nav-group.is-current .lenya-workspace-nav-group-icon',
        '.lenya-workspace-nav-item.is-active',
        '.lenya-workspace-nav-item-current',
        '.lenya-workspace-admin-nav-item.is-active',
        ".lenya-workspace-access-item[data-active='true']",
    ]) {
        assert.ok(
            workspaceSidebarGlassCss.includes(selector),
            'Missing active selector: ' + selector,
        );
    }
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell:not\(\.is-sidebar-collapsed\)[\s\S]*?\.lenya-workspace-nav-group-trigger[\s\S]*?gap:\s*0\.46rem/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /@keyframes lenya-sidebar-open-content\s*\{\s*0%[\s\S]*?12\.5%[\s\S]*?25%[\s\S]*?37\.5%[\s\S]*?50%[\s\S]*?62\.5%[\s\S]*?75%[\s\S]*?87\.5%[\s\S]*?100%/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell\[dir='ltr'\]:not\(\.is-sidebar-collapsed\)[\s\S]*?border-radius:\s*0 12px 12px 0/,
    );
});

void test('collapsed workspace group panels are hidden from assistive technology and keyboard focus', () => {
    assert.match(workspaceNav, /aria-expanded=\{!collapsed && expanded\}/);
    assert.match(workspaceNav, /aria-hidden=\{collapsed \|\| !expanded\}/);
    assert.match(workspaceNav, /tabIndex=\{!collapsed && expanded \? 0 : -1\}/);
});

void test('collapsed rail has breathing room between centered icon controls', () => {
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell\.is-sidebar-collapsed[\s\S]*?\.lenya-workspace-sidebar-nav[\s\S]*?gap:\s*0\.36rem/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell\.is-sidebar-collapsed[\s\S]*?\.lenya-workspace-nav-group-trigger[\s\S]*?min-height:\s*3\.2rem/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell\.is-sidebar-collapsed[\s\S]*?\.lenya-workspace-nav-group-icon[\s\S]*?margin-inline:\s*auto/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell\.is-sidebar-collapsed[\s\S]*?\.lenya-workspace-nav-item-icon[\s\S]*?margin-inline:\s*auto/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell\.is-sidebar-collapsed[\s\S]*?\.lenya-workspace-sidebar-footer[\s\S]*?margin-inline:\s*auto/,
    );
});

void test('sidebar animation uses compositor transforms and removes the SVG displacement filter', () => {
    assert.match(
        workspaceSidebarGlassCss,
        /clip-path 1240ms cubic-bezier\(0\.2, 0\.72, 0\.25, 1\)/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /transform 1240ms cubic-bezier\(0\.2, 0\.72, 0\.25, 1\)/,
    );
    const finalClosedRailRule = workspaceSidebarGlassCss.slice(
        workspaceSidebarGlassCss.lastIndexOf(
            '/* Closed rail alignment: match the first sticky navbar',
        ),
    );
    assert.match(
        finalClosedRailRule,
        /transform:\s*translate3d\(-0\.75rem, 0\.7rem, 0\)[\s\S]*?scale3d\(1, calc\(\(100dvh - 1\.4rem\) \/ 100dvh\), 1\)/,
    );
    assert.doesNotMatch(
        workspaceSidebarGlassCss,
        /filter:\s*url\(#lenya-glass-distortion\)/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /@keyframes lenya-sidebar-open-content[\s\S]*?12\.5%[\s\S]*?25%[\s\S]*?37\.5%[\s\S]*?50%[\s\S]*?62\.5%[\s\S]*?75%[\s\S]*?87\.5%[\s\S]*?100%/,
    );
});

void test('recent workspace shortcuts are capped at three and shown as a ranked activity stack', () => {
    assert.match(
        workspaceNav,
        /const recentShortcuts = navigationPreferences\.recent[\s\S]*?\.filter\(\(item\) => !isActive\(item\.href\)\)[\s\S]*?\.slice\(0, 3\)/,
    );
    assert.match(workspaceNav, /recentShortcuts\.map\(\(item, index\) => \{/);
    assert.match(workspaceNav, /lenya-workspace-recent-rank/);
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-recent-section[\s\S]*?background:\s*linear-gradient/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-recent-rank\s*\{[\s\S]*?font-variant-numeric:\s*tabular-nums/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell\.is-sidebar-collapsed\s+\.lenya-workspace-recent-rank\s*\{\s*display:\s*none;/,
    );
});

void test('expanded workspace submenu icons have dark resting contrast and blue active contrast', () => {
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell:not\(\.is-sidebar-collapsed\)[\s\S]*?\.lenya-workspace-nav-panel[\s\S]*?\.lenya-workspace-nav-item:not\(\.is-active\):not\(\[aria-current='page'\]\)[\s\S]*?\.lenya-workspace-nav-item-icon[\s\S]*?color: #0f172a !important/,
    );
    assert.match(
        workspaceSidebarGlassCss,
        /\.lenya-workspace-shell:not\(\.is-sidebar-collapsed\)[\s\S]*?\.lenya-workspace-nav-panel[\s\S]*?\.lenya-workspace-nav-item\.is-active[\s\S]*?\.lenya-workspace-nav-item-icon[\s\S]*?color: #1d4ed8 !important/,
    );
});

void test('Lenya Club is a standalone top-level workspace sidebar destination', () => {
    const coreStart = topNav.indexOf("id: 'core'");
    const coreEnd = topNav.indexOf('\n    ];', coreStart);
    const clubStart = topNav.indexOf("id: 'club'");
    const accountStart = topNav.indexOf("id: 'account'");
    const coreGroup = topNav.slice(coreStart, coreEnd);
    const clubGroup = topNav.slice(clubStart, accountStart);
    const clubBranchStart = workspaceNav.indexOf("if (group.id === 'club')");
    const generalGroupStart = workspaceNav.indexOf(
        '\n                    return (\n                        <section',
        clubBranchStart,
    );
    const clubBranch = workspaceNav.slice(clubBranchStart, generalGroupStart);

    assert.ok(coreStart >= 0 && coreEnd > coreStart);
    assert.doesNotMatch(coreGroup, /'\/club'/);
    assert.ok(clubStart > coreEnd && accountStart > clubStart);
    assert.ok(
        clubGroup.includes("title: translate(locale, 'club.navigation.title')"),
    );
    assert.ok(clubGroup.includes("'/club'"));
    assert.ok(clubBranch.includes('lenya-workspace-nav-group--standalone'));
    assert.ok(clubBranch.includes('lenya-workspace-nav-group-standalone-link'));
    assert.ok(clubBranch.includes('<Link'));
    assert.ok(clubBranch.includes('href={item.href}'));
    assert.ok(clubBranch.includes('aria-current='));
    assert.ok(!clubBranch.includes('ChevronDown'));
    assert.ok(!clubBranch.includes('aria-expanded'));
});
