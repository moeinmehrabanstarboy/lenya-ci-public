import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const readSource = (path) =>
    readFile(new URL('../../../' + path, import.meta.url), 'utf8');

const [layout, stylesheet, catalog, controller, sidebar, index, show] =
    await Promise.all([
        readSource('resources/js/layouts/docs-layout.tsx'),
        readSource('resources/css/lenya-docs.css'),
        readSource('app/Services/Docs/DocsCatalog.php'),
        readSource('app/Http/Controllers/DocsController.php'),
        readSource('resources/js/components/docs-sidebar.tsx'),
        readSource('resources/js/pages/docs/index.tsx'),
        readSource('resources/js/pages/docs/show.tsx'),
    ]);

void test('Docs navigation feedback listens only to delayed GET visits inside /docs', () => {
    assert.match(layout, /router\.on\('start'/);
    assert.match(layout, /router\.on\('finish'/);
    assert.match(layout, /visit\.method !== 'get'/);
    assert.match(layout, /visit\.url\.pathname\.startsWith\('\/docs'\)/);
    assert.match(layout, /NAVIGATION_FEEDBACK_DELAY = 160/);
    assert.match(layout, /role="status"/);
    assert.match(layout, /aria-live="polite"/);
    assert.match(layout, /key={routeKey}/);
    assert.match(layout, /removeStartListener\(\)/);
    assert.match(layout, /removeFinishListener\(\)/);
});

void test('Docs loading feedback is non-blocking, responsive and respects reduced motion', () => {
    assert.match(stylesheet, /\.lenya-docs-navigation-progress/);
    assert.match(stylesheet, /\.lenya-docs-navigation-status/);
    assert.match(stylesheet, /pointer-events:\s*none/);
    assert.match(stylesheet, /@keyframes lenya-docs-page-enter/);
    assert.match(stylesheet, /@keyframes lenya-docs-status-pulse/);
    assert.match(stylesheet, /prefers-reduced-motion:\s*reduce/);
});

void test('article links prefetch their Inertia page before a deliberate visit', () => {
    assert.match(sidebar, /prefetch/);
    assert.match(index, /prefetch/);
    assert.match(show, /prefetch/);
});

void test('Docs catalog caches Markdown per request and separates search text from navigation metadata', () => {
    assert.match(catalog, /private array \$markdownCache = \[\]/);
    assert.match(catalog, /private \?array \$articleSummariesCache = null/);
    assert.match(catalog, /public function summaries\(\): array/);
    assert.match(catalog, /public function adjacent\(string \$slug\): array/);
    assert.match(catalog, /array_key_exists\(\$filename, \$this->markdownCache\)/);
    assert.match(controller, /'articles' => \$this->catalog->articles\(\)/);
    const showAction = controller.split('public function show', 2)[1];
    assert.ok(showAction);
    assert.doesNotMatch(showAction, /'articles'\s*=>/);
    assert.match(showAction, /\$this->catalog->adjacent\(\$slug\)/);
});
