import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const layout = readFileSync(
    fromRoot('../../../resources/js/layouts/app/app-sidebar-layout.tsx'),
    'utf8',
);
const navigationCss = readFileSync(
    fromRoot('../../../resources/css/app-navigation.css'),
    'utf8',
);
const breadcrumbs = readFileSync(
    fromRoot('../../../resources/js/components/breadcrumbs.tsx'),
    'utf8',
);
const switcher = readFileSync(
    fromRoot(
        '../../../resources/js/components/workspaces/core/WorkspaceSwitcher.tsx',
    ),
    'utf8',
);
const workspaceNavigation = readFileSync(
    fromRoot('../../../resources/js/components/app-workspace-navigation.tsx'),
    'utf8',
);
const topNavigation = readFileSync(
    fromRoot('../../../resources/js/components/app-top-navigation.tsx'),
    'utf8',
);
const mobileNavigation = readFileSync(
    fromRoot('../../../resources/js/components/app-mobile-navigation.tsx'),
    'utf8',
);
const legacyHeader = readFileSync(
    fromRoot('../../../resources/js/components/app-header.tsx'),
    'utf8',
);
const appContent = readFileSync(
    fromRoot('../../../resources/js/components/app-content.tsx'),
    'utf8',
);
const userMenu = readFileSync(
    fromRoot('../../../resources/js/components/user-menu-content.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

void test('the workspace shell inherits the selected locale direction instead of forcing RTL', () => {
    assert.match(layout, /dir=\{localeDirection\(locale\)\}/);
    assert.doesNotMatch(
        navigationCss,
        /\.lenya-workspace-shell\s*\{[^}]*direction:\s*rtl/s,
    );
    assert.match(breadcrumbs, /dir=\{direction\}/);
    assert.match(breadcrumbs, /ChevronLeft : ChevronRight/);
    assert.match(legacyHeader, /<header dir=\{direction\}/);
    assert.match(legacyHeader, /direction === 'rtl' \? 'right' : 'left'/);
});

void test('skip-to-content links use the logical inline start in both workspace navigation shells', () => {
    const skipLinkRule =
        navigationCss.match(/\.lenya-app-skip-link\s*\{([^}]*)\}/s)?.[1] ?? '';

    assert.match(skipLinkRule, /inset-inline-start:\s*0\.75rem/);
    assert.doesNotMatch(skipLinkRule, /\bright\s*:/);
    assert.match(topNavigation, /<header\s+dir=\{direction\}/);
    assert.match(
        topNavigation,
        /<a className="lenya-app-skip-link" href="#main-content">/,
    );
    assert.match(legacyHeader, /<header dir=\{direction\}/);
    assert.match(
        legacyHeader,
        /<a className="lenya-app-skip-link" href="#main-content">/,
    );
});

void test('skip-to-content targets are focusable and keep a visible keyboard focus indicator', () => {
    const focusableTargets =
        appContent.match(/id="main-content"\s+tabIndex=\{-1\}/g) ?? [];

    assert.equal(
        focusableTargets.length,
        3,
        'Sidebar, header and standalone content variants must all expose a focusable main target.',
    );
    assert.match(
        navigationCss,
        /#main-content:focus\s*\{[^}]*outline:\s*2px solid var\(--lenya-color-interactive\)/s,
    );
    assert.match(
        navigationCss,
        /#main-content:focus\s*\{[^}]*outline-offset:\s*4px/s,
    );
});

void test('workspace controls and mobile navigation use logical spacing and localized accessible labels', () => {
    assert.match(switcher, /ps-3 pe-8/);
    assert.match(switcher, /end-2/);
    assert.match(switcher, /translate\(locale, 'workspace\.active'\)/);
    assert.match(workspaceNavigation, /navigation\.availableWorkspaces/);
    assert.match(workspaceNavigation, /navigation\.unreadAnnouncements/);
    assert.match(mobileNavigation, /navigation\.quick/);
    assert.match(mobileNavigation, /navigation\.openAll/);
    assert.match(userMenu, /user\.settings/);
    assert.match(userMenu, /user\.logout/);
});

void test('all five locale dictionaries include navigation labels and support count interpolation', () => {
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        assert.ok(locale.includes(`${language}: {`));
        const start = locale.indexOf(`${language}: {`);
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        assert.match(dictionary, /'navigation\.quick'/);
        assert.match(dictionary, /'workspace\.active'/);
    }

    assert.match(
        locale,
        /replacements\?: Readonly<Record<string, string \| number>>/,
    );
    assert.match(locale, /message\.replace/);
    assert.ok(locale.includes('{count}'));
});

void test('rental shortcuts use translated labels in every supported locale', () => {
    const rentalKeys = [
        'workspace.item.100.title',
        'workspace.item.101.title',
        'workspace.item.102.title',
        'workspace.item.103.title',
    ];

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf(`${language}: {`);
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        for (const key of rentalKeys) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
            assert.ok(topNavigation.includes(`'${key}'`));
        }
    }
});

void test('platform administrator navigation is translated in all supported locales', () => {
    const adminKeys = [
        'navigation.adminOverview',
        'navigation.adminGrowth',
        'navigation.adminMissions',
        'navigation.adminArticles',
        'navigation.adminContent',
        'navigation.adminMedia',
        'navigation.adminPlans',
        'navigation.adminLeads',
        'navigation.adminCampaigns',
        'navigation.adminExperiments',
        'navigation.adminDemos',
        'navigation.adminMarketingAssistant',
        'navigation.adminIndustries',
        'navigation.industryPackManagement',
        'navigation.brandIdentity',
        'navigation.current',
        'navigation.currentLocation',
    ];

    assert.ok(
        workspaceNavigation.includes(
            'const title = translate(locale, item.title);',
        ),
    );
    assert.ok(
        workspaceNavigation.includes('title={collapsed ? title : undefined}'),
    );
    assert.match(
        workspaceNavigation,
        /translate\(\s*locale,\s*'navigation\.currentLocation',?\s*\)/,
    );
    assert.ok(workspaceNavigation.includes('workspaceBrand?.displayName'));
    assert.ok(workspaceNavigation.includes('workspaceBrand?.slogan'));
    assert.ok(workspaceNavigation.includes('/industry-pack'));
    assert.ok(workspaceNavigation.includes('/branding'));

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf(`${language}: {`);
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        for (const key of adminKeys) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }

    for (const legacyLabel of [
        'نمای کلی مدیریت',
        'مرکز رشد و بازاریابی',
        'مأموریت‌ها و پاداش‌ها',
        'انتشار مقاله',
        'محتوای صفحات سایت',
        'کتابخانه رسانه',
        'پلن‌ها و اشتراک‌ها',
        'سرنخ‌های فروش',
        'کمپین‌ها',
        'آزمایش‌ها',
        'سناریوهای نمایشی',
        'دستیار بازاریابی',
        'صنایع و دسته‌ها',
    ]) {
        assert.ok(!workspaceNavigation.includes(`title: '${legacyLabel}'`));
    }
});

void test('command center announces filtered shortcut result counts to assistive technology', () => {
    assert.ok(
        topNavigation.includes(
            'const visibleShortcutCount = visibleGroups.reduce(',
        ),
    );
    assert.ok(topNavigation.includes('total + group.items.length'));
    assert.ok(topNavigation.includes('formattedVisibleShortcutCount'));
    assert.ok(topNavigation.includes("'navigation.searchResultCount'"));
    assert.ok(topNavigation.includes('role="status"'));
    assert.ok(topNavigation.includes('aria-live="polite"'));
    assert.ok(topNavigation.includes('aria-atomic="true"'));

    const messages = {
        fa: '{count} نتیجه در میانبرها',
        en: '{count} shortcut results',
        zh: '找到 {count} 个快捷入口',
        fr: '{count} raccourcis trouvés',
        ru: 'Найдено ярлыков: {count}',
    };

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
            dictionary.includes("'navigation.searchResultCount':"),
            language + ' must define the shortcut search result count',
        );
        assert.ok(
            dictionary.includes(messages[language]),
            language + ' must provide the localized result count message',
        );
    }
});

void test('command-center keyboard shortcut does not hijack editing, IME or other browser shortcuts', () => {
    assert.match(topNavigation, /event\.isComposing/);
    assert.match(topNavigation, /event\.repeat/);
    assert.match(topNavigation, /event\.defaultPrevented/);
    assert.match(topNavigation, /target\.isContentEditable/);
    assert.match(
        topNavigation,
        /input, textarea, select, \[contenteditable="true"\], \[role="textbox"\]/,
    );
    assert.match(
        topNavigation,
        /!event\.altKey[\s\S]*!event\.shiftKey[\s\S]*event\.key\.toLowerCase\(\) === 'k'/,
    );
    assert.match(topNavigation, /aria-keyshortcuts="Control\+K Meta\+K"/);
    assert.match(topNavigation, /\}, \[setCommandOpen\]\);/);
});

void test('branch setup shortcuts identify their controlled dialog to assistive technology', () => {
    const branchSetupDialog = readFileSync(
        fromRoot(
            '../../../resources/js/components/workspaces/core/WorkspaceBranchSetupDialog.tsx',
        ),
        'utf8',
    );

    assert.match(mobileNavigation, /aria-haspopup="dialog"/);
    assert.match(mobileNavigation, /aria-expanded=\{branchGuideOpen\}/);
    assert.match(mobileNavigation, /aria-controls=\{branchGuideDialogId\}/);
    assert.match(mobileNavigation, /dialogId=\{branchGuideDialogId\}/);
    assert.match(workspaceNavigation, /aria-haspopup="dialog"/);
    assert.match(workspaceNavigation, /aria-controls=\{branchGuideDialogId\}/);
    assert.equal(
        (
            workspaceNavigation.match(
                /aria-controls=\{\s*needsBranchSetup\(item\)\s*\?\s*branchGuideDialogId/g,
            ) ?? []
        ).length,
        2,
        'Pinned and recent shortcuts must reference the same instance-scoped branch setup dialog.',
    );
    assert.match(workspaceNavigation, /dialogId=\{branchGuideDialogId\}/);
    assert.equal(
        (
            workspaceNavigation.match(
                /aria-haspopup=\{\s*needsBranchSetup\(item\)\s*\?\s*'dialog'/g,
            ) ?? []
        ).length,
        2,
        'Pinned and recent shortcuts must describe the branch setup dialog they open.',
    );
    assert.match(workspaceNavigation, /aria-expanded=\{branchGuideOpen\}/);
    assert.equal(
        (
            workspaceNavigation.match(
                /aria-expanded=\{\s*needsBranchSetup\(item\)/g,
            ) ?? []
        ).length,
        2,
        'Pinned and recent shortcut expanded states must follow the controlled dialog.',
    );
    assert.match(branchSetupDialog, /dialogId: string/);
    assert.match(branchSetupDialog, /id=\{dialogId\}/);
    assert.match(branchSetupDialog, /<DialogTitle/);
    assert.match(branchSetupDialog, /<DialogDescription/);
});

void test('dual navigation bars hide on downward scroll and return on upward scroll', () => {
    assert.match(
        topNavigation,
        /window\\.addEventListener\\('scroll', handleNavigationScroll, \\{\\s*passive:\\s*true,\\s*\\}\\)/,
    );
    assert.match(
        topNavigation,
        /window\\.requestAnimationFrame\\(\\s*updateNavigationVisibility/,
    );
    assert.match(topNavigation, /accumulatedDelta >= 14/);
    assert.match(topNavigation, /accumulatedDelta <= -10/);
    assert.match(topNavigation, /currentScrollY <= 48/);
    assert.match(topNavigation, /header\\.inert = true/);
    assert.match(topNavigation, /header\\.inert = false/);
    assert.match(topNavigation, /header\\.contains\\(document\\.activeElement\\)/);
    assert.match(topNavigation, /header\\.querySelector\\('\\[aria-expanded="true"\\]'\\)/);
    assert.match(topNavigation, /motionPreference\\.matches/);
    assert.match(topNavigation, /\\}, \\[currentUrl\\]\\);/);

    assert.match(
        navigationCss,
        /\\.lenya-app-nav\\[data-scroll-hidden='true'\\]\\s*\\{[\\s\\S]*?transform:\\s*translate3d\\(0, calc\\(-100% - 1\\.5rem\\), 0\\);[\\s\\S]*?opacity:\\s*0;[\\s\\S]*?pointer-events:\\s*none;/,
    );
    assert.match(
        navigationCss,
        /transform 520ms cubic-bezier\\(0\\.16, 1, 0\\.3, 1\\)/,
    );
    assert.match(
        navigationCss,
        /@media \\(prefers-reduced-motion: reduce\\)[\\s\\S]*?\\.lenya-app-nav\\[data-scroll-hidden='true'\\][\\s\\S]*?opacity:\\s*1 !important/,
    );
});

