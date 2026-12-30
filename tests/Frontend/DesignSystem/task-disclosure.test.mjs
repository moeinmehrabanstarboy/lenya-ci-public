import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');

const disclosure = read(
    'resources/js/components/workspaces/core/TaskDisclosure.tsx',
);
const taskCard = read(
    'resources/js/components/workspaces/core/BusinessTaskCard.tsx',
);
const financialSection = read(
    'resources/js/components/workspaces/core/BusinessTaskSection.tsx',
);
const financialAccountsPage = read(
    'resources/js/pages/workspaces/financial-accounts/index.tsx',
);

void test('shared task disclosure trigger directly toggles its controlled state', () => {
    assert.match(
        disclosure,
        /<Collapsible open=\{isOpen\} onOpenChange=\{setOpen\}/,
    );
    assert.match(disclosure, /<button\s+type="button"/);
    assert.match(disclosure, /aria-expanded=\{isOpen\}/);
    assert.match(disclosure, /aria-controls=\{contentId\}/);
    assert.match(disclosure, /onClick=\{\(\) => setOpen\(\(current\) => !current\)\}/);
    assert.doesNotMatch(
        disclosure,
        /CollapsibleTrigger/,
        'The shared trigger must not rely on a nested primitive handler to toggle form visibility.',
    );
});

void test('closed form content stays mounted but is natively hidden and becomes available when opened', () => {
    assert.match(disclosure, /const contentId = useId\(\)/);
    assert.match(disclosure, /id=\{contentId\}/);
    assert.match(disclosure, /data-state=\{isOpen \? 'open' : 'closed'\}/);
    assert.match(
        disclosure,
        /<CollapsibleContent\s+forceMount\s+id=\{contentId\}[\s\S]*?hidden=\{!isOpen\}\s+aria-hidden=\{!isOpen\}/,
    );
    assert.doesNotMatch(
        disclosure,
        /inert=\{/,
        'Closed content must not remain blocked by an inert attribute after opening.',
    );
});

void test('form-aware business cards and workspace task sections share the disclosure path', () => {
    assert.match(taskCard, /function hasNativeForm\(/);
    assert.match(taskCard, /child\.type\.toLowerCase\(\) === 'form'/);
    assert.match(taskCard, /<TaskDisclosure/);
    assert.match(financialSection, /import\s+\{[\s\S]*Card[\s\S]*\}\s+from\s+'@\/components\/ui\/card'/);
    assert.match(financialSection, /<Card/);
});


void test('financial account creation form is expanded immediately on page load', () => {
    assert.match(
        financialSection,
        /defaultOpen = false/,
    );
    assert.match(
        financialSection,
        /<Card defaultOpen=\{defaultOpen\}/,
    );
    assert.match(
        financialAccountsPage,
        /<BusinessTaskSection\s+defaultOpen/,
    );
    assert.match(
        financialAccountsPage,
        /<form\s+data-lenya-tour-target="financial-accounts-create"/,
    );
});
