import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const composer = await readFile(
    'resources/js/components/ai/assistant-composer.tsx',
    'utf8',
);
const client = await readFile('resources/js/lib/ai/client.ts', 'utf8');

void test('assistant prefetch remains silent, debounced and cancellable', () => {
    assert.match(composer, /prefetchToolCatalog/);
    assert.match(composer, /window\.setTimeout/);
    assert.match(composer, /controller\.abort\(\)/);
    assert.match(composer, /prefetchRef\.current/);
    assert.doesNotMatch(composer, /در حال آماده.?سازی اطلاعات مرتبط/);
    assert.match(client, /prefetch_id: prefetchId/);
});
