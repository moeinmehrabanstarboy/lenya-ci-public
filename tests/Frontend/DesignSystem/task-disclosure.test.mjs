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

void test('shared task disclosure toggles its controlled state and restores native visibility for open forms', () => {
    assert.match(
        disclosure,
        /<Collapsible open=\{isOpen\} onOpenChange=\{setOpen\}/,
    );
    assert.match(disclosure, /<CollapsibleTrigger asChild>/);
    assert.match(disclosure, /<button\s+type="button"/);
    assert.match(
        disclosure,
        /<CollapsibleContent\s+forceMount\s+hidden=\{!isOpen\}\s+aria-hidden=\{!isOpen\}/,
        'Closed content must remain mounted for form state but be natively hidden; opening must remove the hidden attribute.',
    );
    assert.doesNotMatch(
        disclosure,
        /inert=\{!isOpen\}/,
        'Do not leave form controls behind an inert state when the disclosure opens.',
    );
});

void test('form-aware business cards route native forms through the shared disclosure', () => {
    assert.match(taskCard, /function hasNativeForm\(/);
    assert.match(taskCard, /child\.type\.toLowerCase\(\) === 'form'/);
    assert.match(taskCard, /<TaskDisclosure/);
    assert.match(taskCard, /forceOpen=\{forceOpen \|\| hasInlineValidationError\(children\)\}/);
});
