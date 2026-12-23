import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));

const page = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/members/index.tsx'),
    'utf8',
);
const controller = readFileSync(
    fromRoot('../../../app/Http/Controllers/Workspaces/WorkspaceMembersController.php'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const catalog = readFileSync(
    fromRoot('../../../app/Support/Workspaces/WorkspacePermissionCatalog.php'),
    'utf8',
);

void test('Workspace role history is visible only to role administrators', () => {
    assert.match(page, /canManageRoles && roleHistory\.length > 0/);
    assert.match(controller, /'roleHistory' => \$canManageRoles/);
    assert.match(controller, /: collect\(\)/);
    assert.match(page, /function permissionLabel\(permission: string\)/);
});

void test('role history shows the exact permission snapshots and actor reference', () => {
    for (const key of [
        'workspace.members.roleHistory.before',
        'workspace.members.roleHistory.after',
        'workspace.members.roleHistory.changedBy',
        'workspace.members.roleHistory.deletedActor',
    ]) {
        assert.match(page, new RegExp(key.replaceAll('.', '\\.'), 'u'));
        assert.match(locale, new RegExp(key.replaceAll('.', '\\.'), 'u'));
    }

    assert.match(page, /entry\.permissionsBefore\.map/);
    assert.match(page, /entry\.permissionsAfter\.map/);
    assert.match(page, /entry\.fromRoleKey/);
    assert.match(page, /entry\.toRoleKey/);
    assert.match(page, /entry\.actorName/);
});

void test('member-management dates use the selected locale calendar and timezone', () => {
    assert.match(page, /formatLocaleDateTime, normalizeLocale, translate/);
    assert.doesNotMatch(page, /formatPersianDateTime/);
    assert.equal(
        (page.match(/formatLocaleDateTime\(/g) ?? []).length,
        4,
    );
    assert.match(locale, /export function formatLocaleDateTime\(/);
    assert.match(locale, /calendar: normalized === 'fa' \? 'persian' : 'gregory'/);
    assert.match(locale, /timeZone,/);
});

void test('role history translations exist for every supported language', () => {
    const keys = [
        'workspace.members.roleHistory.title',
        'workspace.members.roleHistory.description',
        'workspace.members.roleHistory.count',
        'workspace.members.roleHistory.before',
        'workspace.members.roleHistory.after',
        'workspace.members.roleHistory.changedBy',
        'workspace.members.roleHistory.deletedActor',
    ];

    for (const key of keys) {
        const occurrences = locale.split(`'${key}'`).length - 1;
        assert.equal(
            occurrences,
            5,
            `Expected ${key} to be translated in fa/en/zh/fr/ru.`,
        );
    }
});

void test('displayed permission descriptions come from the shared assignable catalog', () => {
    assert.match(page, /group\.permissions\[permission\]/);
    assert.match(catalog, /public function groups\(\)/);
    assert.match(catalog, /public function assignableKeys\(\)/);
});
