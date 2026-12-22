import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { resolve } from 'node:path';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');
const builder = read(
    'resources/js/components/dashboard/dashboard-layout-builder.tsx',
);
const undoRedo = read('resources/js/hooks/use-undo-redo.ts');
const locale = read('resources/js/lib/locale.ts');

void test('dashboard widgets can be reordered without drag and drop', () => {
    assert.match(
        builder,
        /const moveBy = \(id: DashboardWidgetId, offset: -1 \| 1\)/,
    );
    assert.match(builder, /onClick=\{\(\) => moveBy\(id, -1\)\}/);
    assert.match(builder, /onClick=\{\(\) => moveBy\(id, 1\)\}/);
    assert.match(
        builder,
        /aria-label=\{translate\(\s*locale,\s*'dashboard\.layout\.moveUp'/,
    );
    assert.match(
        builder,
        /aria-label=\{translate\(\s*locale,\s*'dashboard\.layout\.moveDown'/,
    );
    assert.match(builder, /disabled=\{index === 0 \|\| saving\}/);
});

void test('drag feedback remains paired with a live keyboard-accessible status', () => {
    assert.match(builder, /draggable=\{!saving\}/);
    assert.match(builder, /dashboard-layout-item--drop-target/);
    assert.match(builder, /role="status"/);
    assert.match(builder, /aria-live="polite"/);
    assert.match(builder, /aria-atomic="true"/);
    assert.match(builder, /dashboard\.layout\.widgetMoved/);
});

void test('layout changes expose undo and redo controls and shortcuts', () => {
    assert.match(builder, /aria-keyshortcuts="Control\+Z Meta\+Z"/);
    assert.match(
        builder,
        /aria-keyshortcuts="Control\+Shift\+Z Meta\+Shift\+Z"/,
    );
    assert.match(builder, /event\.shiftKey/);
    assert.match(builder, /event\.defaultPrevented/);
    assert.match(builder, /target\.closest\(/);
    assert.match(undoRedo, /maxHistory = 20/);
    assert.match(undoRedo, /const undo = useCallback/);
    assert.match(undoRedo, /const redo = useCallback/);
});

void test('keyboard movement labels are translated in all supported locales', () => {
    for (const key of [
        'dashboard.layout.moveUp',
        'dashboard.layout.moveDown',
        'dashboard.layout.undo',
        'dashboard.layout.redo',
    ]) {
        assert.equal(
            locale.split("'" + key + "':").length - 1,
            5,
            key + ' must exist in all five locales',
        );
    }
});
