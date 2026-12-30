import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import * as ts from 'typescript';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const form = readFileSync(
    fromRoot('../../../resources/js/components/ai/form-draft-card.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const smartFormHook = readFileSync(
    fromRoot('../../../resources/js/hooks/use-smart-form-validation.ts'),
    'utf8',
);
const smartFormTypes = readFileSync(
    fromRoot('../../../resources/js/lib/smart-form-validation.ts'),
    'utf8',
);
const smartFormDependencies = readFileSync(
    fromRoot('../../../resources/js/lib/smart-form-dependencies.ts'),
    'utf8',
);
const appTopNavigation = readFileSync(
    fromRoot('../../../resources/js/components/app-top-navigation.tsx'),
    'utf8',
);
const featureDiscoveryPage = readFileSync(
    fromRoot('../../../resources/js/pages/features/index.tsx'),
    'utf8',
);
const budgetsPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/budgets/index.tsx'),
    'utf8',
);
const financialAccountsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/financial-accounts/index.tsx',
    ),
    'utf8',
);
const projectsPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/projects/index.tsx'),
    'utf8',
);
const packageJson = JSON.parse(
    readFileSync(fromRoot('../../../package.json'), 'utf8'),
);

void test('AI form fields and primary actions meet the 44px touch-target baseline', () => {
    assert.equal(
        (form.match(/min-h-11/g) ?? []).length,
        7,
        'Text, select, Undo/Redo controls and primary actions must be at least 44px high',
    );
    assert.ok(
        form.includes('<textarea') && form.includes('className="min-h-20'),
        'Textarea must retain a touch-safe minimum height',
    );
});

void test('required AI form fields are validated before a preview request', () => {
    assert.match(form, /if \(showPreview && missingFields\.length > 0\)/);
    assert.match(form, /translate\(locale, 'ai\.requiredField'\)/);
    assert.match(form, /translate\(locale, 'ai\.reviewRequiredFields'/);
    assert.match(
        form,
        /document[\s\S]*?getElementById\([\s\S]*?missingFields\[0\]\.key[\s\S]*?\.focus\(\)/,
    );
    assert.match(form, /aria-invalid=\{Boolean\(fieldError\)\}/);
    assert.match(form, /aria-describedby=\{describedBy\}/);
    assert.equal(
        (form.match(/aria-required=\{Boolean\(field\.required\)\}/g) ?? [])
            .length,
        4,
    );
});

void test('preview remains actionable so client validation can focus the first missing field', () => {
    const start = form.indexOf('onClick={() => void saveDraft(true)}');
    const end = form.indexOf('</button>', start);
    assert.ok(start >= 0 && end > start, 'preview button should exist');
    const previewButton = form.slice(start, end);
    assert.ok(!previewButton.includes('missingFields.length'));
    const disabledStart =
        previewButton.indexOf('disabled={') + 'disabled={'.length;
    const disabledEnd = previewButton.indexOf('}', disabledStart);
    const disabledExpression = previewButton.slice(disabledStart, disabledEnd);
    assert.ok(
        !disabledExpression.trimEnd().endsWith('||'),
        'preview button disabled expression must not end with a logical OR',
    );
    assert.match(form, /role="alert"[\s\S]*?aria-live="assertive"/);
});

void test('AI form messages and direction are sourced from the five-locale engine', () => {
    assert.match(form, /localeDirection\(locale\)/);
    assert.match(form, /dir=\{direction\}/);
    const keys = [
        'ai.formInteractive',
        'ai.selectOption',
        'ai.requiredField',
        'ai.requiredFieldsSummary',
        'ai.reviewRequiredFields',
        'ai.saveDraft',
        'ai.preview',
        'ai.savingDraft',
        'ai.preparingPreview',
        'ai.previewReceived',
        'ai.draftSaved',
        'ai.previewFallbackTitle',
        'ai.previewResult',
        'ai.previewFallbackDetails',
        'ai.previewStatus',
        'ai.serverMissingFields',
        'ai.previewNotExecution',
        'ai.saveFailed',
    ];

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

        for (const key of keys) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }

    assert.ok(
        packageJson.scripts['test:frontend:contracts'].includes(
            'tests/Frontend/AI/form-draft-validation.test.mjs',
        ),
    );
});

void test('shared Smart Form validation safely accepts runtime field paths', () => {
    assert.match(smartFormHook, /const isKnownField = useCallback/);
    assert.match(smartFormHook, /\(field: string\): boolean/);
    assert.match(
        smartFormHook,
        /hasOwnProperty\.call\(schema, field\)[\s\S]*?hasOwnProperty\.call\(values, field\)/,
    );
    assert.match(
        smartFormHook,
        /getSmartFormFieldsAffectedByChange\s*\(\s*schema,\s*field,?\s*\)/,
    );
    assert.match(
        smartFormHook,
        /for \(const affectedField of affectedFields\)/,
    );
    assert.match(
        smartFormHook,
        /validateSmartForm\(values, schema, locale, affectedField\)/,
    );
    assert.match(
        smartFormHook,
        /const clearFieldError = useCallback\(\(field: string\)/,
    );
    assert.match(smartFormTypes, /Record<string, string \| undefined>/);
});

void test('Smart Form field changes revalidate only their cross-field dependants', async () => {
    const transpiled = ts.transpileModule(smartFormDependencies, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(transpiled.outputText).toString('base64');
    const { getSmartFormFieldsAffectedByChange } = await import(moduleUrl);
    const schema = {
        startDate: { type: 'date' },
        endDate: { type: 'date', afterOrEqual: 'startDate' },
        password: { required: true },
        passwordConfirmation: { equals: 'password' },
        email: { type: 'email' },
        recoveryEmail: { type: 'email', differentFrom: 'email' },
        description: { type: 'string', maxLength: 120 },
    };

    assert.deepEqual(getSmartFormFieldsAffectedByChange(schema, 'startDate'), [
        'startDate',
        'endDate',
    ]);
    assert.deepEqual(getSmartFormFieldsAffectedByChange(schema, 'password'), [
        'password',
        'passwordConfirmation',
    ]);
    assert.deepEqual(getSmartFormFieldsAffectedByChange(schema, 'email'), [
        'email',
        'recoveryEmail',
    ]);
    assert.deepEqual(getSmartFormFieldsAffectedByChange(schema, 'endDate'), [
        'endDate',
    ]);
    assert.deepEqual(
        getSmartFormFieldsAffectedByChange(schema, 'description'),
        ['description'],
    );
});

void test('AI form edits dismiss initial server errors and preview requests lock field values', () => {
    assert.match(form, /dismissedServerFieldErrors\.has\(\s*field\.key,?\s*\)/);
    assert.match(form, /setDismissedServerFieldErrors\(\(current\) =>/);
    assert.match(form, /setDismissedServerFieldErrors\(new Set\(\)\)/);
    const previewLockedFields =
        form.match(
            /disabled=\{\s*busy === 'preview'\s*\|\|\s*Boolean\(preview\?\.actionPreview\)\s*\|\|\s*field\.readOnly\s*\}/g,
        ) ?? [];
    assert.equal(
        previewLockedFields.length,
        4,
        'textarea, select, checkbox and input must lock while a preview is generated',
    );
    assert.match(
        form,
        /validationErrors\[field\.key\] \?\? initialServerError/,
    );
});

void test('generic workspace form setters preserve key/value types with functional updates', () => {
    for (const [page, name] of [
        [financialAccountsPage, 'account'],
        [financialAccountsPage, 'edit account'],
        [projectsPage, 'project'],
    ]) {
        assert.match(
            page,
            /setData\(\(current\) => \{\s*const next = \{ \.\.\.current \};\s*next\[field\] = value;\s*return next;\s*\}\)/,
            name + ' setter must preserve its typed field/value pairing',
        );
    }
});

void test('budget undo and redo restores a typed full-form snapshot and clears dependent date errors', () => {
    assert.match(budgetsPage, /const applyBudgetFormValues = useCallback\(/);
    assert.match(
        budgetsPage,
        /Object\.keys\(nextValues\) as \(keyof BudgetForm\)\[\]/,
    );
    assert.match(budgetsPage, /form\.setData\(nextValues\)/);
    assert.match(
        budgetsPage,
        /const budgetUndoRedo = useUndoRedo\(\s*form\.data,\s*applyBudgetFormValues,\s*cloneBudgetForm,\s*20,?\s*\)/,
    );
    assert.match(
        budgetsPage,
        /changedFields\.includes\('starts_on'\)[\s\S]*?clearErrors\('ends_on'\)/,
    );
});

void test('feature discovery uses only supported Inertia reload options', () => {
    const start = featureDiscoveryPage.indexOf('router.reload({');
    const end = featureDiscoveryPage.indexOf('});', start);
    assert.ok(start >= 0 && end > start, 'the preferences reload should exist');

    const options = featureDiscoveryPage.slice(start, end);
    assert.ok(options.includes("only: ['uxPreferences']"));
    assert.ok(!options.includes('preserveState'));
});

void test('shared Smart Form errors and schema use string-only keys', () => {
    assert.match(
        smartFormTypes,
        /const errors: Record<string, string \| undefined> = \{\}/,
    );
    assert.match(smartFormTypes, /hasOwnProperty\.call\(values, field\)/);
    assert.ok(smartFormTypes.includes('keyof T,\n    string'));
    assert.ok(
        smartFormTypes.includes(
            'Record<SmartFormFieldKey<T>, SmartFormFieldRule>',
        ),
    );
    assert.ok(smartFormTypes.includes('Record<SmartFormFieldKey<T>, string>'));
});

void test('command-center shortcut preferences use supported Inertia reload options', () => {
    const start = appTopNavigation.indexOf('async function toggleShortcutPin');
    const end = appTopNavigation.indexOf('function renderShortcutCard', start);
    assert.ok(start >= 0 && end > start, 'shortcut pin handler should exist');
    const handler = appTopNavigation.slice(start, end);
    assert.ok(
        handler.includes(
            "router.reload({\n            only: ['uxPreferences'],\n        });",
        ),
    );
    assert.ok(!handler.includes('preserveState'));
});

void test('AI form changes are debounced and autosaved to the server without browser storage', () => {
    assert.ok(form.includes('window.setTimeout'));
    assert.ok(form.includes('window.clearTimeout'));
    assert.ok(form.includes('saveDraft(false, true)'));
    assert.ok(form.includes('aiClient.updateFormDraft'));
    assert.ok(form.includes('autoSaveBlockedSignature'));
    assert.ok(form.includes("busy === 'autosave'"));
    assert.ok(form.includes('hasUnsavedChanges'));
    assert.doesNotMatch(form, /\b(?:localStorage|sessionStorage)\b/);

    const backendModel = readFileSync(
        fromRoot('../../../app/Ai/Forms/Models/AiFormDraft.php'),
        'utf8',
    );
    const backendService = readFileSync(
        fromRoot('../../../app/Ai/Forms/FormDraftService.php'),
        'utf8',
    );

    assert.match(backendModel, /'draft_data' => 'encrypted:array'/);
    assert.match(backendService, /where\('user_id', \$actor->getKey\(\)\)/);
    assert.match(backendService, /where\('tenant_id', \$tenant->getKey\(\)\)/);
    assert.match(
        backendService,
        /where\('workspace_id', \$workspace->getKey\(\)\)/,
    );

    const keys = [
        'ai.autoSavingDraft',
        'ai.autoSavedDraft',
        'ai.unsavedDraftChanges',
        'ai.autoSaveFailed',
    ];

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        assert.notEqual(start, -1, language + ' dictionary must exist');

        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        for (const key of keys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' must define ' + key,
            );
        }
    }
});

void test('AI form drafts support bounded undo and redo with safe keyboard shortcuts', () => {
    assert.ok(
        form.includes("import { useUndoRedo } from '@/hooks/use-undo-redo'"),
    );
    assert.match(
        form,
        /useUndoRedo\(\s*values,\s*applyHistoryValues,\s*cloneFormValues,\s*20,?\s*\)/,
    );
    assert.ok(form.includes('undoRedo.reset()'));
    assert.ok(form.includes('undoRedo.commit({ ...values, [key]: value })'));
    assert.ok(
        form.includes(
            "editor.addEventListener('keydown', handleHistoryShortcut)",
        ),
    );
    assert.ok(form.includes('event.isComposing'));
    assert.ok(form.includes('event.repeat'));
    assert.match(
        form,
        /target\.closest\(\s*'input, textarea, select, \[contenteditable="true"\]'/,
    );
    assert.ok(form.includes('aria-keyshortcuts="Control+Z Meta+Z"'));
    assert.ok(
        form.includes(
            'aria-keyshortcuts="Control+Shift+Z Meta+Shift+Z Control+Y"',
        ),
    );
    assert.ok(form.includes("translate(locale, 'dashboard.layout.undo')"));
    assert.ok(form.includes("translate(locale, 'dashboard.layout.redo')"));
    assert.ok(form.includes('!undoRedo.canUndo'));
    assert.ok(form.includes('!undoRedo.canRedo'));
});

void test('a preview requested during autosave is queued and replayed after persistence settles', () => {
    assert.match(form, /const pendingPreview = useRef\(false\)/);
    assert.match(
        form,
        /if \(showPreview && busy === 'autosave'\)\s*\{\s*pendingPreview\.current = true;/,
    );
    assert.match(
        form,
        /if \(busy !== null \|\| !pendingPreview\.current\)\s*\{\s*return;/,
    );
    assert.match(
        form,
        /pendingPreview\.current = false;\s*void saveDraft\(true\);/,
    );
    assert.match(form, /aiClient\.previewFormDraft/);
    assert.match(
        form,
        /disabled=\{\s*\(busy !== null && busy !== 'autosave'\)\s*\|\|\s*Boolean\(preview\?\.actionPreview\)\s*\}/,
    );
});


void test('shared field errors announce server and client validation changes politely', () => {
    const inputError = readFileSync(
        fromRoot('../../../resources/js/components/input-error.tsx'),
        'utf8',
    );

    assert.match(inputError, /role="status"/);
    assert.match(inputError, /aria-live="polite"/);
    assert.match(inputError, /aria-atomic="true"/);
    assert.match(
        inputError,
        /aria-atomic="true"[\s\S]*?\{\.\.\.props\}/,
        'callers must be able to override announcement semantics when a form needs a different strategy',
    );
    assert.match(inputError, /\{\.\.\.props\}[\s\S]*?className=/);
    assert.match(inputError, /\{message\}/);
});
