import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const branchSwitcher = readFileSync(
    fromRoot(
        '../../../resources/js/components/workspaces/core/WorkspaceBranchSwitcher.tsx',
    ),
    'utf8',
);
const stepper = readFileSync(
    fromRoot(
        '../../../resources/js/components/workspaces/core/WorkspaceOnboardingStepper.tsx',
    ),
    'utf8',
);
const branchCard = readFileSync(
    fromRoot('../../../resources/js/components/workspaces/core/BranchCard.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

void test('branch controls and branch cards use all supported locale dictionaries', () => {
    assert.match(branchSwitcher, /localeDirection\(locale\)/);
    assert.match(
        branchSwitcher,
        /translate\(locale, 'branch\.switcher\.label'\)/,
    );
    assert.match(
        branchSwitcher,
        /translate\(locale, 'branch\.switcher\.aria'\)/,
    );
    assert.match(
        branchSwitcher,
        /translate\(locale, 'branch\.switcher\.main'\)/,
    );
    assert.match(
        stepper,
        /translate\(locale, 'workspace\.onboardingStepper\.announce'/,
    );
    assert.match(stepper, /numberFormatter\.format\(activeStep \+ 1\)/);
    assert.match(stepper, /dir=\{direction\}/);
    assert.match(
        branchCard,
        /translate\(\s*locale,\s*branch\.status === 'active'\s*\?\s*'branch\.card\.status\.active'\s*:\s*'branch\.card\.status\.inactive'/,
    );
    assert.match(
        branchCard,
        /translate\(\s*locale,\s*'branch\.card\.deleteMainTitle',?\s*\)/,
    );
    assert.match(branchCard, /dir=\{direction\}/);
    assert.match(branchCard, /businessType/);
    assert.match(branchCard, /restaurantEnabled/);
    assert.match(branchCard, /gamingEnabled/);
    assert.match(branchCard, /hospitalityEnabled/);

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf(`    ${language}: {`);
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`    ${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);
        for (const key of [
            'branch.switcher.label',
            'branch.switcher.aria',
            'branch.switcher.main',
            'workspace.onboardingStepper.aria',
            'workspace.onboardingStepper.position',
            'workspace.onboardingStepper.announce',
            'branch.card.main',
            'branch.card.status.active',
            'branch.card.status.inactive',
            'branch.card.code',
            'branch.card.postalCode',
            'branch.card.staff',
            'branch.card.transfers',
            'branch.card.operations.restaurant',
            'branch.card.operations.gaming',
            'branch.card.operations.hospitality',
            'branch.card.edit',
            'branch.card.delete',
            'branch.card.deleteMainTitle',
            'branch.card.staffAria',
            'branch.card.transfersAria',
            'branch.card.editAria',
            'branch.card.deleteAria',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('branch cards keep the existing permission gates on actions', () => {
    assert.match(branchCard, /branch\.can_view_staff/);
    assert.match(branchCard, /branch\.can_view_transfers/);
    assert.match(branchCard, /branch\.can_view_operations/);
    assert.match(branchCard, /canManageBranches/);
    assert.match(branchCard, /onDelete\(branch\)/);
});
