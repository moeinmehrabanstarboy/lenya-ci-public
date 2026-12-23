import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');

void test('command center fetches debounced same-origin unified results and cancels stale requests', () => {
    const navigation = read('resources/js/components/app-top-navigation.tsx');

    assert.ok(navigation.includes('new AbortController()'));
    assert.ok(navigation.includes('window.setTimeout(async () =>'));
    assert.ok(navigation.includes('window.clearTimeout(timeout)'));
    assert.ok(navigation.includes('controller.abort()'));
    assert.ok(navigation.includes("credentials: 'same-origin'"));
    assert.ok(navigation.includes('fetch('));
    assert.ok(navigation.includes('/search?q='));
    assert.ok(navigation.includes('controller.signal'));
    assert.ok(navigation.includes("setGlobalSearchStatus('loading')"));
    assert.ok(navigation.includes("setGlobalSearchStatus('error')"));
    assert.ok(navigation.includes("setGlobalSearchStatus('ready')"));
    assert.ok(navigation.includes("!item.href.startsWith('/')"));
    assert.ok(navigation.includes("item.href.startsWith('//')"));
    assert.ok(navigation.includes("item.href.includes('\\\\')"));
});

void test('command center renders accessible global results while preserving local shortcuts', () => {
    const navigation = read('resources/js/components/app-top-navigation.tsx');

    assert.ok(navigation.includes('navigation.globalSearchResults'));
    assert.ok(navigation.includes('navigation.globalSearchLoading'));
    assert.ok(navigation.includes('navigation.globalSearchError'));
    assert.ok(navigation.includes('navigation.globalSearchEmpty'));
    assert.ok(navigation.includes('navigation.globalSearchType.'));
    assert.match(navigation, /onClick=\{\s*closeCommandCenter\s*\}/);
    assert.ok(navigation.includes('renderShortcutCard(item)'));
    assert.ok(
        navigation.includes('aria-labelledby="lenya-global-search-results"'),
    );
});

void test('AI page deep-links to a conversation through the existing protected selector', () => {
    const assistant = read('resources/js/components/ai/assistant-chat.tsx');

    assert.ok(assistant.includes("navigationSection !== 'assistant'"));
    assert.ok(assistant.includes("variant !== 'page'"));
    assert.ok(assistant.includes('new URL(page.url, window.location.origin)'));
    assert.ok(assistant.includes('page.url,'));
    assert.ok(assistant.includes('/^[1-9][0-9]{0,14}$/.test(conversationId)'));
    assert.ok(assistant.includes(".get('conversation')"));
    assert.ok(assistant.includes('chat.selectConversation(conversationId)'));
    assert.ok(assistant.includes('handledInitialConversationRef'));
});

void test('unified search status and result types are translated in all supported languages', () => {
    const locale = read('resources/js/lib/locale.ts');
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = [
        'navigation.globalSearchResults',
        'navigation.globalSearchLoading',
        'navigation.globalSearchError',
        'navigation.globalSearchEmpty',
        'navigation.globalSearchCount',
        'navigation.globalSearchType.documentation',
        'navigation.globalSearchType.project',
        'navigation.globalSearchType.file',
        'navigation.globalSearchType.person',
        'navigation.globalSearchType.conversation',
    ];

    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
        assert.notEqual(start, -1, language + ' dictionary must exist');

        const nextLocale =
            languages
                .map((candidate) =>
                    locale.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        for (const key of keys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' must define ' + key,
            );
        }
    }
});
