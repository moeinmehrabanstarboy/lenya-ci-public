import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';
import * as ts from 'typescript';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');
const searchNormalization = read('resources/js/lib/search-normalization.ts');

void test('feature discovery announces the currently filtered result count', () => {
    const page = read('resources/js/pages/features/index.tsx');

    assert.ok(
        page.includes(
            "import { normalizeSearchText } from '@/lib/search-normalization'",
        ),
    );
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

void test('feature discovery copies only same-origin internal links and announces clipboard outcomes', () => {
    const page = read('resources/js/pages/features/index.tsx');
    const locale = read('resources/js/lib/locale.ts');

    assert.ok(page.includes("!href.startsWith('/')"));
    assert.ok(page.includes("href.startsWith('//')"));
    assert.ok(page.includes("href.includes('\\\\')"));
    assert.ok(page.includes('new URL(href, origin)'));
    assert.ok(page.includes('url.origin === origin'));
    assert.ok(page.includes('useClipboard'));
    assert.ok(page.includes('copyText(shareUrl)'));
    assert.ok(page.includes("'featureDiscovery.copyLink'"));
    assert.ok(page.includes("'featureDiscovery.linkCopied'"));
    assert.ok(page.includes("'featureDiscovery.copyFailed'"));
    assert.ok(page.includes('aria-label={translate('));

    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const expected = {
        fa: ['کپی پیوند داخلی', 'پیوند داخلی کپی شد.'],
        en: ['Copy internal link', 'Internal link copied.'],
        zh: ['复制内部链接', '内部链接已复制。'],
        fr: ['Copier le lien interne', 'Lien interne copié.'],
        ru: ['Скопировать внутреннюю ссылку', 'Внутренняя ссылка скопирована.'],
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

        for (const key of [
            'featureDiscovery.copyLink',
            'featureDiscovery.linkCopied',
            'featureDiscovery.copyFailed',
        ]) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' must define ' + key,
            );
        }

        assert.ok(dictionary.includes(expected[language][0]), language);
        assert.ok(dictionary.includes(expected[language][1]), language);
    }
});

void test('shared clipboard hook is SSR-safe and ignores stale concurrent completions', () => {
    const clipboardHook = read('resources/js/hooks/use-clipboard.ts');

    assert.ok(clipboardHook.includes("typeof navigator === 'undefined'"));
    assert.ok(
        clipboardHook.includes(
            "typeof navigator.clipboard?.writeText !== 'function'",
        ),
    );
    assert.ok(clipboardHook.includes('latestRequest'));
    assert.ok(clipboardHook.includes('requestId === latestRequest.current'));
    assert.ok(!clipboardHook.includes('console.warn'));
});

void test('feature discovery interactive elements meet 44px touch targets and retain keyboard focus', () => {
    const page = read('resources/js/pages/features/index.tsx');

    assert.ok(page.includes('className="inline-flex min-h-11 items-center'));
    assert.ok(page.includes('className="size-11"'));
    assert.ok(page.includes('className="size-11 shrink-0"'));
    assert.equal(
        (page.match(/className="min-h-11"/g) ?? []).length,
        2,
        'Both group filter controls must expose 44px minimum height',
    );
    assert.ok(page.includes('focus-visible:ring-2'));
});

void test('feature discovery async pin and copy controls expose busy state', () => {
    const page = read('resources/js/pages/features/index.tsx');

    assert.ok(page.includes('aria-busy={copyingHref === item.href}'));
    assert.ok(page.includes('aria-busy={pinPending}'));
    assert.ok(page.includes('aria-pressed={pinned}'));
    assert.ok(page.includes("aria-pressed={selectedGroup === 'all'}"));
    assert.ok(page.includes('aria-pressed={selectedGroup === group.id}'));
});

void test('feature discovery keeps the selected destination visibly busy until Inertia navigation finishes', () => {
    const page = read('resources/js/pages/features/index.tsx');

    assert.ok(page.includes('const [navigatingHref, setNavigatingHref]'));
    assert.ok(page.includes('onStart={() => setNavigatingHref(item.href)}'));
    assert.ok(page.includes('onFinish={() =>'));
    assert.ok(page.includes('data-navigating={navigating ?'));
    assert.ok(page.includes('aria-busy={navigating}'));
    assert.ok(page.includes('<LoaderCircle'));
    assert.ok(page.includes('className="size-5 animate-spin"'));
    assert.ok(page.includes("'featureDiscovery.navigating'"));
    assert.ok(page.includes('ring-1 ring-primary/20'));
});

void test('featureDiscovery search normalizes Persian keyboard variants and diacritics', async () => {
    const module = ts.transpileModule(searchNormalization, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(module.outputText).toString('base64');
    const { normalizeSearchText } = await import(moduleUrl);

    assert.equal(
        normalizeSearchText('ي کالا', 'fa'),
        normalizeSearchText('ی کالا', 'fa'),
        'Arabic Yeh and Persian Yeh should produce the same search term',
    );
    assert.equal(
        normalizeSearchText('كالا', 'fa'),
        normalizeSearchText('کالا', 'fa'),
        'Arabic Kaf and Persian Keheh should produce the same search term',
    );
    assert.equal(
        normalizeSearchText('کسب‌وکار', 'fa'),
        normalizeSearchText('کسبوکار', 'fa'),
        'Zero-width formatting characters should not split search terms',
    );
    assert.equal(
        normalizeSearchText('قیمتٌ', 'fa'),
        normalizeSearchText('قیمت', 'fa'),
        'Arabic vowel marks should not block an otherwise matching query',
    );
    assert.equal(
        normalizeSearchText('ÉTÉ', 'fr'),
        normalizeSearchText('ete', 'fr'),
        'Latin diacritics should normalize consistently for localized search',
    );
});
