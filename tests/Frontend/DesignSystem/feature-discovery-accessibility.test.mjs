import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');

void test('feature discovery announces the currently filtered result count', () => {
    const page = read('resources/js/pages/features/index.tsx');

    assert.ok(page.includes('const visibleItemCount = visibleGroups.reduce('));
    assert.ok(page.includes('total + group.items.length'));
    assert.ok(page.includes('[groups, locale, searchTerm, selectedGroup]'));
    assert.ok(
        page.includes("translate(locale, 'featureDiscovery.visibleCount'"),
    );
    assert.ok(page.includes('count: formattedVisibleItemCount'));
    assert.ok(page.includes('role="status"'));
    assert.ok(page.includes('aria-live="polite"'));
    assert.ok(page.includes('aria-atomic="true"'));
});

void test('feature discovery result count is localized in all supported languages', () => {
    const locale = read('resources/js/lib/locale.ts');
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const expectedMessages = {
        fa: '{count} قابلیت در نتایج',
        en: '{count} features found',
        zh: '找到 {count} 项功能',
        fr: '{count} fonctionnalités trouvées',
        ru: 'Найдено функций: {count}',
    };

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

        assert.ok(
            dictionary.includes("'featureDiscovery.visibleCount':"),
            language + ' must define the feature discovery result count',
        );
        assert.ok(
            dictionary.includes(expectedMessages[language]),
            language + ' must use its localized result count message',
        );
    }
});
