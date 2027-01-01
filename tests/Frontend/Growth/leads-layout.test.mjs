import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const page = readFileSync(
    'resources/js/pages/admin/growth/leads/index.tsx',
    'utf8',
);

void test('Growth leads Kanban keeps lanes consistently wide and scrollable', () => {
    assert.match(page, /auto-cols-\[minmax\(18rem,20rem\)\]/);
    assert.match(page, /grid-flow-col gap-4/);
    assert.doesNotMatch(page, /grid-cols-4 gap-3 xl:grid-cols-8/);
    assert.match(page, /min-h-\[28rem\]/);
});

void test('lead cards and controls use comfortable spacing and motion safety', () => {
    assert.match(
        page,
        /rounded-2xl border border-border\/70 bg-card p-4 shadow-sm/,
    );
    assert.match(page, /mt-4 h-11 w-full rounded-xl/);
    assert.match(page, /h-11 min-w-0 rounded-xl/);
    assert.match(page, /motion-reduce:transition-none/);
});

void test('list view retains RTL layout with readable table density', () => {
    assert.match(page, /dir="rtl"/);
    assert.match(page, /min-w-\[1360px\]/);
    assert.match(page, /className="px-5 py-5"/);
    assert.match(page, /sticky top-0 z-10/);
});

void test('visual refinement preserves existing lead workflow endpoints', () => {
    assert.match(page, /\/admin\/growth\/leads\/'.*\/stage/);
    assert.match(page, /\/assignment/);
    assert.match(page, /\/follow-up/);
    assert.match(page, /\/conversions/);
    assert.match(page, /ledgerIdempotencyKey/);
});
