import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const [
    appContent,
    appTopNavigation,
    appHeader,
    appSidebar,
    navMain,
    dashboard,
] = await Promise.all([
    readFile(
        new URL('../../../resources/js/components/app-content.tsx', import.meta.url),
        'utf8',
    ),
    readFile(
        new URL('../../../resources/js/components/app-top-navigation.tsx', import.meta.url),
        'utf8',
    ),
    readFile(
        new URL('../../../resources/js/components/app-header.tsx', import.meta.url),
        'utf8',
    ),
    readFile(
        new URL('../../../resources/js/components/app-sidebar.tsx', import.meta.url),
        'utf8',
    ),
    readFile(
        new URL('../../../resources/js/components/nav-main.tsx', import.meta.url),
        'utf8',
    ),
    readFile(
        new URL('../../../resources/js/pages/dashboard.tsx', import.meta.url),
        'utf8',
    ),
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
    assert.match(navMain, /import \{ Link \} from '@inertiajs\/react'/);
    assert.match(navMain, /<Link href=\{item\.href\} prefetch>/);
    assert.match(dashboard, /import \{ Head, Link, usePage \} from '@inertiajs\/react'/);
    assert.match(dashboard, /<Link href=/);

    const externalAnchors = [...appHeader.matchAll(/<a\b[\s\S]*?<\/a>/g)]
        .map(([anchor]) => anchor)
        .filter((anchor) => !anchor.includes('href="#main-content"'));

    for (const anchor of externalAnchors) {
        assert.match(anchor, /target="_blank"/);
        assert.match(anchor, /rel="noopener noreferrer"/);
    }
});

void test('Inertia page changes animate the content area without remounting page state', () => {
    assert.match(appContent, /const \{ url \} = usePage\(\)/);
    assert.match(appContent, /previousUrl\.current === url/);
    assert.match(appContent, /content\.animate\(/);
    assert.match(appContent, /prefers-reduced-motion: reduce/);
    assert.doesNotMatch(appContent, /key=\{url\}/);
});
