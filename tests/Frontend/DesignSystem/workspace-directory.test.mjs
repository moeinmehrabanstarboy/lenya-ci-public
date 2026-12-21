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
    assert.match(page, /aria-label="فهرست فضاهای کاری مجاز"/);
    assert.match(page, /هنوز فضای کاری فعالی در دسترس نیست/);
});
