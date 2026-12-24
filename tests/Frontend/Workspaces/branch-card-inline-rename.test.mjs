import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const card = readFileSync(
    fromRoot('../../../resources/js/components/workspaces/core/BranchCard.tsx'),
    'utf8',
);
const controller = readFileSync(
    fromRoot(
        '../../../app/Http/Controllers/Workspaces/UpdateBranchController.php',
    ),
    'utf8',
);
const service = readFileSync(
    fromRoot('../../../app/Services/Workspaces/UpdateBranch.php'),
    'utf8',
);
const route = readFileSync(fromRoot('../../../routes/web.php'), 'utf8');
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const feature = readFileSync(
    fromRoot('../../../tests/Feature/Workspaces/BranchLifecycleTest.php'),
    'utf8',
);

void test('branch inline rename uses the existing permission-gated update route', () => {
    const source = card.replace(/\s+/g, ' ');

    assert.match(source, /canManageBranches &&/);
    assert.match(
        source,
        /router\.put\( '\/branches\/' \+ branch\.id, \{ name \}/,
    );
    assert.match(source, /renameProcessing/);
    assert.match(source, /renameDraft\.trim\(\)/);
    assert.match(source, /maxLength=\{150\}/);
    assert.match(source, /disabled=\{isRenaming\}/);
    assert.match(
        route,
        /Route::put\('\/branches\/\{branch\}', UpdateBranchController::class\)/,
    );
    assert.ok(
        controller.indexOf('$authorization->assertCanManage') <
            controller.indexOf('$request->validate'),
        'the update controller must authorize before validating or mutating',
    );
    assert.match(
        controller,
        /'name' => \['sometimes', 'required', 'string', 'max:150'\]/,
    );
    assert.match(service, /where\('tenant_id', \$tenant->getKey\(\)\)/);
    assert.match(service, /'workspace\.branch\.updated'/);
    assert.match(
        feature,
        /test_workspace_owner_can_rename_a_branch_through_the_existing_update_route/,
    );
    assert.match(
        feature,
        /test_workspace_branch_rename_rejects_an_empty_name_without_mutating_the_branch/,
    );
});

void test('branch inline rename provides accessible pending and result feedback', () => {
    const source = card.replace(/\s+/g, ' ');

    assert.match(
        source,
        /aria-label=\{translate\( locale, 'branch\.card\.renameAria'/,
    );
    assert.match(
        source,
        /role=\{ renameFeedback\.type === 'alert' \? 'alert' : 'status' \}/,
    );
    assert.match(
        source,
        /aria-live=\{ renameFeedback\.type === 'alert' \? 'assertive' : 'polite' \}/,
    );
    assert.match(source, /branch\.card\.renameSaving/);
    assert.match(source, /branch\.card\.renameSuccess/);
    assert.match(source, /branch\.card\.renameCancel/);
});

void test('branch inline rename explains its limited effect to assistive technology', () => {
    const source = card.replace(/\s+/g, ' ');

    assert.ok(source.includes('id={`branch-${branch.id}-rename-hint`}'));
    assert.ok(
        source.includes(
            'aria-describedby={[ `branch-${branch.id}-rename-hint`,',
        ),
    );
    assert.match(card, /translate\(\s*locale,\s*'branch\.card\.renameHint'/);
});

void test('all branch inline rename messages exist exactly once in each supported locale', () => {
    const keys = [
        'rename',
        'renameAria',
        'renameLabel',
        'renameSave',
        'renameCancel',
        'renameSaving',
        'renameSuccess',
        'renameFailed',
        'renameRequired',
        'renameTooLong',
        'renameHint',
    ];

    for (const suffix of keys) {
        const key = 'branch.card.' + suffix;
        const count = locale.split("'" + key + "':").length - 1;
        assert.equal(
            count,
            5,
            key + ' must exist once in each supported locale',
        );
        assert.ok(
            card.includes("'" + key + "'"),
            key + ' must be used by BranchCard',
        );
    }
});

void test('branch card actions meet minimum mobile touch target sizing', () => {
    const smallActions = card.match(/size="sm"/g) ?? [];
    const standardTargets = card.match(/className="min-h-11"/g) ?? [];
    const iconTargets = card.match(/h-11 min-w-11 px-2/g) ?? [];

    assert.equal(smallActions.length, 10);
    assert.equal(standardTargets.length, 9);
    assert.equal(iconTargets.length, 1);
});
