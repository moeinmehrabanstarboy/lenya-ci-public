import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const page = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/projects/index.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const keys = [
    'projects.create.cardTitle',
    'projects.create.description',
    'projects.create.directoryRestricted',
    'projects.create.field.title',
    'projects.create.field.branch',
    'projects.create.field.client',
    'projects.create.field.contractor',
    'projects.create.field.costCenter',
    'projects.create.field.location',
    'projects.create.field.startsOn',
    'projects.create.field.endsOn',
    'projects.create.field.budget',
    'projects.create.budgetPermission',
    'projects.create.unselected',
    'projects.create.guideLabel',
    'projects.create.empty.client',
    'projects.create.empty.contractor',
    'projects.create.empty.costCenter',
    'projects.create.submit',
    'projects.create.submitting',
];

void test('project creation copy is translated and follows the selected locale direction', () => {
    const source = page.replace(/\s+/g, ' ');
    for (const key of keys)
        assert.ok(source.includes("'" + key + "'"), 'page must use ' + key);
    assert.ok(source.includes('const direction = localeDirection(locale);'));
    assert.ok(source.includes('dir={direction}'));
    assert.ok(
        source.includes("aria-label={label + ' — ' + (guideLabel ?? label)}"),
    );
    assert.ok(!source.includes('label="عنوان پروژه"'));
    assert.ok(!source.includes('emptyLabel="کارفرمایی ثبت نشده'));
});

void test('project creation retains existing role, finance, validation and persistence guards', () => {
    const source = page.replace(/\s+/g, ' ');
    assert.ok(source.includes('props.canManage &&'));
    assert.ok(source.includes('!props.canViewPartnerDirectory'));
    assert.ok(source.includes('props.canManageFinance'));
    assert.ok(source.includes('smartValidation.validate()'));
    assert.ok(source.includes('form.post(base'));
    assert.ok(source.includes('idempotency_key'));
});

void test('project creation strings exist exactly once in all five dictionaries', () => {
    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
        assert.notEqual(start, -1, 'missing locale dictionary: ' + language);
        const later = languages
            .map((candidate) =>
                locale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start);
        const end = later.length
            ? Math.min(...later)
            : locale.indexOf('\n};', start);
        const dictionary = locale.slice(start, end);
        for (const key of keys)
            assert.equal(
                dictionary.split("'" + key + "':").length - 1,
                1,
                language + ' must define ' + key + ' exactly once',
            );
    }
});
