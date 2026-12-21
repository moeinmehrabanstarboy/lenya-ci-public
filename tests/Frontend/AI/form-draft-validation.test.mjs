import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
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
const packageJson = JSON.parse(
    readFileSync(fromRoot('../../../package.json'), 'utf8'),
);

void test('required AI form fields are validated before a preview request', () => {
    assert.match(form, /if \(showPreview && missingFields\.length > 0\)/);
    assert.match(form, /translate\(locale, 'ai\.requiredField'\)/);
    assert.match(form, /translate\(locale, 'ai\.reviewRequiredFields'/);
    assert.match(form, /document[\s\S]*?getElementById\([\s\S]*?missingFields\[0\]\.key[\s\S]*?\.focus\(\)/);
    assert.match(form, /aria-invalid=\{Boolean\(fieldError\)\}/);
    assert.match(form, /aria-describedby=\{describedBy\}/);
    assert.equal(
        (form.match(/aria-required=\{Boolean\(field\.required\)\}/g) ?? []).length,
        4,
    );
});

void test('preview remains actionable so client validation can focus the first missing field', () => {
    const start = form.indexOf('onClick={() => void saveDraft(true)}');
    const end = form.indexOf('</button>', start);
    assert.ok(start >= 0 && end > start, 'preview button should exist');
    const previewButton = form.slice(start, end);
    assert.ok(!previewButton.includes('missingFields.length'));
    const disabledStart = previewButton.indexOf('disabled={') + 'disabled={'.length;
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
        const nextLocale = ['fa', 'en', 'zh', 'fr', 'ru']
            .map((candidate) => locale.indexOf(`    ${candidate}: {`, start + 1))
            .filter((index) => index > start)
            .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        for (const key of keys) {
            assert.ok(dictionary.includes(`'${key}':`), `${language} is missing ${key}`);
        }
    }

    assert.ok(packageJson.scripts['test:frontend:contracts'].includes('tests/Frontend/AI/form-draft-validation.test.mjs'));
});
