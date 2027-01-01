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
const progressiveFormFlow = read(
    'resources/js/components/workspaces/core/ProgressiveFormFlow.tsx',
);
const progressiveFormCss = read('resources/css/progressive-form-flow.css');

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


void test('workspace task cards place native forms into the progressive flow before rendering', () => {
    assert.match(taskCard, /import ProgressiveFormFlow from '@\\/components\\/workspaces\\/core\\/ProgressiveFormFlow'/);
    assert.match(taskCard, /node\\.type\\.toLowerCase\\(\\) === 'form'/);
    assert.match(taskCard, /<ProgressiveFormFlow>/);
    assert.match(taskCard, /function hasNativeForm\\(/);
    assert.match(financialSection, /<CardContent/);
    assert.match(financialAccountsPage, /<BusinessTaskSection[\\s\\S]*?<form[\\s\\S]*?onSubmit=\\{submit\\}/);
});

void test('progressive entry exposes one field at a time with a side summary and editable history', () => {
    assert.match(progressiveFormFlow, /function collectFields\\(/);
    assert.match(progressiveFormFlow, /function isFieldGroup\\(/);
    assert.match(progressiveFormFlow, /hidden=\\{step !== activeStep\\}/);
    assert.match(progressiveFormFlow, /lenya-progressive-form__summary/);
    assert.match(progressiveFormFlow, /ثبت مقدار و ادامه/);
    assert.match(progressiveFormFlow, /مرحله قبل/);
    assert.match(progressiveFormFlow, /setActiveStep\\(field\\.index\\)/);
    assert.match(progressiveFormFlow, /highestVisitedStep/);
    assert.match(progressiveFormFlow, /return current;/);
});

void test('progressive entry preserves native validation and only releases the original form submit at the final step', () => {
    assert.match(progressiveFormFlow, /form\\.addEventListener\\('submit', handleSubmit, true\\)/);
    assert.match(progressiveFormFlow, /form\\.noValidate = true/);
    assert.match(progressiveFormFlow, /nativeInvalid\\.reportValidity\\(\\)/);
    assert.match(progressiveFormFlow, /containsSubmit\\(children\\)/);
    assert.match(progressiveFormFlow, /hidden=\\{activeStep !== fieldCount - 1\\}/);
    assert.match(progressiveFormFlow, /event\\.stopPropagation\\(\\)/);
});

void test('progressive entry protects sensitive values and supports compact responsive layouts', () => {
    assert.match(progressiveFormFlow, /maskLabel/);
    assert.match(progressiveFormFlow, /••••••/);
    assert.match(progressiveFormCss, /grid-template-columns: minmax\\(0, 1\\.25fr\\) minmax\\(15rem, 0\\.75fr\\)/);
    assert.match(progressiveFormCss, /\\.lenya-progressive-form__field\\[hidden\\]/);
    assert.match(progressiveFormCss, /@media \\(max-width: 960px\\)/);
    assert.match(progressiveFormCss, /@media \\(prefers-reduced-motion: reduce\\)/);
});
