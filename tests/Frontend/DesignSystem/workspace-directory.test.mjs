import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const page = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/index.tsx'),
    'utf8',
);
const route = readFileSync(fromRoot('../../../routes/web.php'), 'utf8');
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const switchService = readFileSync(
    fromRoot('../../../app/Services/Workspaces/SwitchCurrentWorkspace.php'),
    'utf8',
);

void test('the workspace directory is registered and backed by authorized memberships', () => {
    assert.match(route, /workspaces\.index/);
    assert.match(route, /Inertia::render\('workspaces\/index'\)/);
    assert.match(page, /availableWorkspaces/);
    assert.match(page, /router\.post\(/);
    assert.match(page, /workspace_id: workspaceId/);
    assert.match(switchService, /workspace_membership\.status/);
    assert.match(switchService, /tenant_membership\.status/);
    assert.match(switchService, /whereNull\('workspaces\.archived_at'\)/);
});

void test('the workspace switch action rejects invalid identifiers and prevents duplicate requests', () => {
    assert.match(page, /Number\.isSafeInteger\(workspaceId\)/);
    assert.match(page, /workspaceId === currentWorkspaceId/);
    assert.match(page, /switchingId !== null/);
    assert.match(page, /disabled=\{\s*active \|\| switchingId !== null\s*\}/);
});

void test('the directory exposes selected state and an empty state without relying on hover', () => {
    assert.match(page, /aria-pressed=\{active\}/);
    assert.match(
        page,
        /aria-label=\{translate\(locale, 'workspace\.directory\.listLabel'\)\}/,
    );
    assert.match(page, /'workspace\.directory\.emptyTitle'/);
});

void test('the workspace directory localizes its content and follows the selected locale direction', () => {
    assert.match(page, /localeDirection\(locale\)/);
    assert.match(page, /dir=\{direction\}/);
    assert.doesNotMatch(page, /dir="rtl"/);
    assert.match(page, /workspace\.card\.role\.\$\{workspace\.role\}/);

    const keys = [
        'pageTitle',
        'brand',
        'heading',
        'description',
        'available',
        'listLabel',
        'active',
        'switching',
        'current',
        'switch',
        'emptyTitle',
        'emptyDescription',
        'backToDashboard',
    ];

    for (const suffix of keys) {
        const key = 'workspace.directory.' + suffix;
        const occurrences = locale.split("'" + key + "':").length - 1;
        assert.equal(
            occurrences,
            5,
            key + ' must exist in all five locale dictionaries',
        );
        assert.ok(
            page.includes("'" + key + "'"),
            key + ' must be used by the page',
        );
    }
});

void test('workspace directory actions meet the 44px touch target', () => {
    const buttons = [...page.matchAll(/<Button\b[^>]*>/g)].map(
        (match) => match[0],
    );

    assert.equal(buttons.length, 3);
    for (const button of buttons) {
        assert.match(button, /min-h-11/);
    }

    assert.match(
        page,
        /if \(workspaces\.length > 0\)[\s\S]*markOnboardingStepCompleted\('workspace'\)/,
    );
});
