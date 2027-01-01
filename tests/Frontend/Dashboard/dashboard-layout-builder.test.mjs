import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import * as ts from 'typescript';
import { resolve } from 'node:path';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');
const builder = read(
    'resources/js/components/dashboard/dashboard-layout-builder.tsx',
);
const dashboard = read('resources/js/pages/dashboard.tsx');
const undoRedo = read('resources/js/hooks/use-undo-redo.ts');
const undoRedoHistory = read('resources/js/lib/undo-redo-history.ts');
const locale = read('resources/js/lib/locale.ts');
const dashboardStyles = read('resources/css/dashboard-experience.css');
const profileStyles = read('resources/css/dashboard-profile.css');
const activityCalendarStyles = read('resources/css/user-activity-calendar.css');
const onboardingChecklist = read(
    'resources/js/components/progressive-onboarding-checklist.tsx',
);

void test('dashboard widgets can be reordered with keyboard or the drag handle', () => {
    assert.match(
        builder,
        /const moveBy = \(id: DashboardWidgetId, offset: -1 \| 1\)/,
    );
    assert.match(builder, /onKeyDown=\{\(event\) =>/);
    assert.match(builder, /moveBy\(item\.id, -1\)/);
    assert.match(builder, /moveBy\(item\.id, 1\)/);
    assert.match(builder, /draggable=\{!saving\}/);
});

void test('dashboard drag and resize controls do not require an edit-mode toggle', () => {
    assert.doesNotMatch(builder, /\bediting\b/);
    assert.doesNotMatch(builder, /dashboard-layout-editor/);
    assert.doesNotMatch(builder, /dashboard\.layout\.customize/);
    assert.doesNotMatch(builder, /!editing/);
    assert.match(builder, /if \(saving\) \{/);
    assert.match(builder, /if \(saving \|\| !draggingId\) return;/);
    assert.match(builder, /data-dashboard-layout-control/);
});

void test('drag feedback remains paired with a live keyboard-accessible status', () => {
    assert.match(builder, /draggable=\{!saving\}/);
    assert.match(builder, /dashboard-layout-item--drop-target/);
    assert.match(builder, /role="status"/);
    assert.match(builder, /aria-live="polite"/);
    assert.match(builder, /aria-atomic="true"/);
    assert.match(builder, /dashboard\.layout\.widgetMoved/);
});

void test('undo and redo shortcuts remain available without an editor panel', () => {
    assert.match(
        builder,
        /window\.addEventListener\('keydown', handleHistoryShortcut\)/,
    );
    assert.match(builder, /event\.shiftKey/);
    assert.match(builder, /key === 'y'/);
    assert.match(builder, /event\.repeat/);
    assert.match(builder, /event\.isComposing/);
    assert.match(builder, /event\.defaultPrevented/);
    assert.match(builder, /target\.closest\(/);
    assert.match(undoRedo, /maxHistory = 20/);
    assert.match(undoRedo, /const undo = useCallback/);
    assert.match(undoRedo, /const redo = useCallback/);
    assert.equal(
        undoRedo.split('appendUndoRedoHistory(').length - 1,
        3,
        'commit, undo and redo must share the same bounded-history helper',
    );
});

void test('undo and redo history stays bounded for minimum, default and invalid capacities', async () => {
    const transpiled = ts.transpileModule(undoRedoHistory, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(transpiled.outputText).toString('base64');
    const { appendUndoRedoHistory } = await import(moduleUrl);

    assert.deepEqual(appendUndoRedoHistory([], 'first', 1), ['first']);
    assert.deepEqual(
        appendUndoRedoHistory(['first'], 'second', 1),
        ['second'],
        'a one-entry history must discard the previous entry',
    );
    assert.deepEqual(appendUndoRedoHistory(['a', 'b', 'c'], 'd', 3), [
        'b',
        'c',
        'd',
    ]);
    assert.deepEqual(
        appendUndoRedoHistory(['old'], 'new', 0),
        ['new'],
        'zero capacity is normalized to the smallest safe history',
    );

    const defaultHistory = Array.from({ length: 20 }, (_, index) => index);
    assert.deepEqual(
        appendUndoRedoHistory(defaultHistory, 20),
        Array.from({ length: 20 }, (_, index) => index + 1),
    );
    assert.equal(
        appendUndoRedoHistory([1, 2], 3, Number.NaN).length,
        3,
        'non-finite capacity uses the default limit',
    );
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

void test('profile and activity calendar widgets share per-profile resizable layout controls', () => {
    assert.match(
        dashboard,
        /id: 'profile-card'[\s\S]*?content:\s*\([\s\S]*?<PersonalProfileCard/,
    );
    assert.match(
        dashboard,
        /id: 'activity-calendar'[\s\S]*?content:\s*\([\s\S]*?<UserActivityCalendar/,
    );
    assert.match(builder, /type DashboardWidgetSpan = 'half' \| 'full'/);
    assert.match(
        builder,
        /spans: Partial<Record<DashboardWidgetId, DashboardWidgetSpan>>/,
    );
    assert.match(builder, /const proposedSpans/);
    assert.match(builder, /activeProfile\.spans\[id\] \?\? item\.span/);
    assert.match(builder, /const setWidgetSpan/);
    assert.match(builder, /aria-pressed=\{item\.span === 'half'\}/);
    assert.match(builder, /'dashboard\.layout\.setFullWidth'/);
    assert.match(builder, /'dashboard\.layout\.setHalfWidth'/);
    assert.match(builder, /dashboard\.layout\.widgetWidthChanged/);
    assert.match(builder, /data-dashboard-layout-widget=\{item\.id\}/);
    assert.match(dashboard, /is-dashboard-visible/);
});

void test('dashboard widget width controls are translated in all supported locales', () => {
    for (const key of [
        'dashboard.layout.widthHalf',
        'dashboard.layout.widthFull',
        'dashboard.layout.setHalfWidth',
        'dashboard.layout.setFullWidth',
        'dashboard.layout.widgetWidthChanged',
    ]) {
        assert.equal(
            locale.split("'" + key + "':").length - 1,
            5,
            key + ' must exist in all five locales',
        );
    }
});

void test('dashboard layout handles keep accessible 44px touch targets', () => {
    assert.match(
        builder,
        /className="dashboard-layout-drag-handle min-h-11 min-w-11"/,
    );
    assert.match(
        dashboardStyles,
        /\.dashboard-layout-width-handle\s*\{[\s\S]*?width:\s*2\.75rem;[\s\S]*?height:\s*2\.75rem;[\s\S]*?min-width:\s*2\.75rem;[\s\S]*?min-height:\s*2\.75rem;/,
    );
    assert.match(builder, /aria-keyshortcuts="ArrowUp ArrowDown"/);
});

void test('dashboard cards expose separate four-dot reorder and side width drag handles', () => {
    assert.match(builder, /dashboard-layout-drag-dots/);
    assert.match(builder, /dashboard-layout-width-handle/);
    assert.match(builder, /data-dashboard-layout-resize-handle/);
    assert.match(
        builder,
        /onPointerDown=\{\(event\) =>\s*handleWidthPointerDown\(event, item\.id\)\s*\}/,
    );
    assert.match(builder, /Math\.abs\(event\.clientX - drag\.startX\) >= 28/);
    assert.match(builder, /toggleWidgetSpan\(drag\.widgetId\)/);
    assert.match(
        builder,
        /onPointerDown=\{\(event\) =>\s*handleTouchDragStart\(event, item\.id\)\s*\}/,
    );
    assert.match(builder, /event\.pointerType !== 'touch'/);
    assert.match(
        builder,
        /document\s*\.elementFromPoint\(event\.clientX, event\.clientY\)/,
    );
    assert.match(builder, /dashboard-layout-item--dragging/);
    assert.match(builder, /dashboard-layout-item--drop-target/);
});

void test('dashboard widget internals adapt to actual card width and narrow screens', () => {
    assert.match(dashboardStyles, /container-type:\s*inline-size/);
    assert.match(
        dashboardStyles,
        /@container dashboard-widget \(max-width:\s*460px\)/,
    );
    assert.match(dashboardStyles, /@media \(max-width:\s*767px\)/);
    assert.match(
        profileStyles,
        /@container dashboard-profile \(max-width:\s*460px\)/,
    );
    assert.match(
        activityCalendarStyles,
        /@container uac-card \(max-width:\s*460px\)/,
    );
    assert.match(dashboard, /dashboard-insights-grid/);
    assert.match(onboardingChecklist, /dashboard-onboarding-step-grid/);
    assert.match(dashboardStyles, /dashboard-onboarding-step-grid/);
});

void test('dashboard width drag handle keeps a 44px minimum touch target on desktop and mobile', () => {
    assert.match(
        dashboardStyles,
        /\.dashboard-layout-width-handle\s*\{[\s\S]*?width:\s*2\.75rem;[\s\S]*?height:\s*2\.75rem;[\s\S]*?min-width:\s*2\.75rem;[\s\S]*?min-height:\s*2\.75rem;/,
    );
    assert.match(
        dashboardStyles,
        /@media \(max-width:\s*767px\)[\s\S]*?\.dashboard-layout-width-handle\s*\{[\s\S]*?width:\s*2\.75rem;[\s\S]*?height:\s*2\.75rem;/,
    );
});

void test('dashboard handles reveal on desktop hover and keyboard focus', () => {
    assert.match(
        dashboardStyles,
        /@media \(hover:\s*hover\) and \(pointer:\s*fine\)/,
    );
    assert.match(
        dashboardStyles,
        /\.dashboard-layout-item:hover \.dashboard-layout-drag-handle/,
    );
    assert.match(
        dashboardStyles,
        /\.dashboard-layout-item:hover \.dashboard-layout-visibility-handle/,
    );
    assert.match(
        dashboardStyles,
        /\.dashboard-layout-item:focus-within \.dashboard-layout-width-handle/,
    );
    assert.match(builder, /tabIndex=\{0\}/);
    assert.match(builder, /role="group"/);
});

void test('mobile long press activates card handles without opening the editor', () => {
    assert.match(builder, /event\.pointerType !== 'touch'/);
    assert.match(builder, /\}, 460\)/);
    assert.match(builder, /setTouchActiveWidgetId\(id\)/);
    assert.match(builder, /handleCardPointerMove/);
    assert.match(builder, /onPointerLeave=\{handleCardPointerUp\}/);
    assert.doesNotMatch(
        builder,
        /activation\.pointerId[\s\S]*?setPointerCapture/,
    );
    assert.match(dashboardStyles, /data-dashboard-layout-touch-active='true'/);
});

void test('layout changes are saved automatically through the existing preference contract', () => {
    assert.match(builder, /router\.patch\(/);
    assert.match(builder, /settings\/preferences\/dashboard-layout/);
    assert.match(builder, /attemptedLayoutRef/);
    assert.match(builder, /setSavedLayout\(nextLayout\)/);
    assert.doesNotMatch(builder, /onClick=\{saveLayout\}/);
});

void test('reduced motion styles keep valid dashboard item selectors', () => {
    assert.match(
        dashboardStyles,
        /@media \(prefers-reduced-motion: reduce\) \{\s*\.dashboard-layout-item \{\s*transition: none;/,
    );
    assert.doesNotMatch(
        dashboardStyles,
        /\.dashboard-layout-item,\s*transition: none;/,
    );
});

void test('hideable dashboard cards remain recoverable without the editor panel', () => {
    assert.match(builder, /const toggleHidden =/);
    assert.match(builder, /activeProfile\.hidden\.filter/);
    assert.match(builder, /dashboard-layout-visibility-handle/);
    assert.match(builder, /dashboard-layout-hidden-menu/);
    assert.match(builder, /hiddenItems\.map/);
    assert.equal(
        locale.split("'dashboard.layout.hiddenWidgets':").length - 1,
        5,
        'hidden-card recovery labels must exist in all supported locales',
    );
});
