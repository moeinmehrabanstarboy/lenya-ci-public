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

void test('shared task disclosure keeps the accessible Radix trigger and controlled state', () => {
    assert.match(
        disclosure,
        /<Collapsible open=\{isOpen\} onOpenChange=\{setOpen\}/,
    );
    assert.match(disclosure, /<CollapsibleTrigger asChild>/);
    assert.match(disclosure, /<button\s+type="button"/);
    assert.match(disclosure, /<CollapsibleTrigger asChild>[\s\S]*?<button/);
});

void test('collapsed form content remains mounted but is natively hidden and editable when opened', () => {
    assert.match(
        disclosure,
        /<CollapsibleContent\s+forceMount\s+hidden=\{!isOpen\}\s+aria-hidden=\{!isOpen\}/,
    );
    assert.doesNotMatch(
        disclosure,
        /inert=\{/,
        'Opening the disclosure must not leave its form controls inert.',
    );
});

void test('financial account creation uses the shared disclosure-aware task section', () => {
    assert.match(taskCard, /function hasNativeForm\(/);
    assert.match(taskCard, /child\.type\.toLowerCase\(\) === 'form'/);
    assert.match(taskCard, /<TaskDisclosure/);
    assert.match(
        financialSection,
        /import\s+\{[\s\S]*Card[\s\S]*\}\s+from\s+'@\/components\/ui\/card'/,
    );
    assert.match(financialSection, /<Card/);
    assert.match(financialAccountsPage, /<BusinessTaskSection/);
    assert.match(financialAccountsPage, /<form[\s\S]*onSubmit=\{submit\}/);
});
