import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const topNav = readFileSync(
    fromRoot('../../../resources/js/components/app-top-navigation.tsx'),
    'utf8',
);
const workspaceNav = readFileSync(
    fromRoot('../../../resources/js/components/app-workspace-navigation.tsx'),
    'utf8',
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
    assert.equal((topNav.match(/shortcut\(\s*locale,/g) ?? []).length, 99);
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

        for (let index = 1; index <= 99; index += 1) {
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
        /translate\(locale, 'navigation\.searchPlaceholder'\)/,
    );
    assert.match(topNav, /translate\(locale, 'navigation\.keyboardShortcut'\)/);
    assert.match(
        topNav,
        /direction === 'rtl' \? \([\s\S]*?ArrowUpLeft[\s\S]*?: \([\s\S]*?ArrowUpRight/,
    );
    assert.match(topNav, /group\.description \? \(/);
    assert.match(topNav, /item\.description \? \(/);
});
