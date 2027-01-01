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
    'projects.guide.eyebrow',
    'projects.guide.title',
    'projects.guide.steps',
    'projects.guide.step1',
    'projects.guide.step1Description',
    'projects.guide.step2',
    'projects.guide.step3',
    'projects.guide.step3Description',
    'projects.guide.privacy',
    'projects.guide.back',
    'projects.guide.refresh',
    'projects.guide.refreshing',
    'projects.guide.refreshFailed',
    'projects.guide.clientTitle',
    'projects.guide.contractorTitle',
    'projects.guide.costCenterTitle',
    'projects.guide.partiesDestination',
    'projects.guide.partiesAction',
    'projects.guide.ledgerDestination',
    'projects.guide.ledgerAction',
    'projects.guide.clientIntro',
    'projects.guide.contractorIntro',
    'projects.guide.costCenterIntro',
    'projects.guide.clientCreate',
    'projects.guide.contractorCreate',
    'projects.guide.costCenterCreate',
    'projects.guide.partnerPermission',
    'projects.guide.financePermission',
    'projects.guide.number1',
    'projects.guide.number2',
    'projects.guide.number3',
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

void test('project reference guide is localized and preserves workspace permission boundaries', () => {
    const source = page.replace(/\s+/g, ' ');
    for (const key of [
        'projects.guide.refreshFailed',
        'projects.guide.title',
        'projects.guide.step1Description',
        'projects.guide.privacy',
        'projects.guide.partnerPermission',
        'projects.guide.financePermission',
    ]) {
        assert.ok(source.includes("'" + key + "'"), 'guide must use ' + key);
    }
    assert.ok(source.includes("only: ['parties', 'costCenters']"));
    assert.ok(source.includes('target="_blank"'));
    assert.ok(source.includes('rel="noopener noreferrer"'));
    assert.ok(source.includes('!props.canViewPartnerDirectory'));
    assert.ok(
        source.includes('!props.canManageFinance || !props.canViewFinance'),
    );
    assert.ok(!source.includes('راهنمای تکمیل اطلاعات پروژه'));
    assert.ok(!source.includes('ثبت کارفرما'));
    assert.ok(!source.includes('ثبت پیمانکار اصلی'));
    assert.ok(!source.includes('ثبت مرکز هزینه'));
});

const directoryKeys = [
    'projects.directory.title',
    'projects.directory.backToWorkspaces',
    'projects.directory.heading',
    'projects.directory.manageAccess',
    'projects.directory.viewOnly',
    'projects.directory.summary',
    'projects.directory.periodReport',
    'projects.directory.listTitle',
    'projects.directory.listDescription',
    'projects.directory.empty',
    'projects.directory.details',
    'projects.directory.dateRange',
    'projects.directory.pagination',
    'projects.directory.status.active',
    'projects.directory.status.completed',
    'projects.directory.status.paused',
    'projects.directory.status.cancelled',
];

void test('project directory is localized across five languages and uses locale-aware dates', () => {
    const source = page.replace(/\s+/g, ' ');

    for (const key of directoryKeys) {
        assert.ok(
            source.includes("'" + key + "'"),
            'directory must use ' + key,
        );
    }

    assert.ok(source.includes("'projects.directory.column.' + column"));

    const columnListStart = page.indexOf("'code',");
    const columnListEnd = page.indexOf('].map((column) =>', columnListStart);
    assert.ok(columnListStart >= 0 && columnListEnd > columnListStart);
    const columnList = page.slice(columnListStart, columnListEnd);
    for (const column of [
        'code',
        'title',
        'client',
        'contractor',
        'dateRange',
        'budget',
        'status',
        'actions',
    ]) {
        assert.ok(
            columnList.includes("'" + column + "'"),
            'missing directory column: ' + column,
        );
    }

    assert.ok(source.includes('const numberLocale = locale ==='));
    assert.match(
        page,
        /formatLocaleDate\(\s*project\.starts_on,\s*locale,?\s*\)/,
    );
    assert.match(
        page,
        /formatLocaleDate\(\s*project\.ends_on,\s*locale,?\s*\)/,
    );
    assert.match(page, /projectStatusLabel\(\s*project\.status,\s*locale\s*\)/);
    assert.ok(source.includes('text-start text-sm'));
    assert.doesNotMatch(page, /formatPersianDate/);
});

void test('project directory locale keys exist exactly once in fa/en/zh/fr/ru', () => {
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

        for (const key of directoryKeys) {
            assert.equal(
                dictionary.split("'" + key + "':").length - 1,
                1,
                language + ' must define ' + key + ' exactly once',
            );
        }
    }
});

void test('project directory provides a compact mobile card layout without losing bulk selection or access guards', () => {
    const source = page.replace(/\s+/g, ' ');

    assert.ok(source.includes('lg:block'));
    assert.ok(source.includes('lg:hidden'));
    assert.match(page, /<ul\s+className="space-y-3 lg:hidden"/);
    assert.ok(source.includes('projectSelection.toggle('));
    assert.match(
        page,
        /translate\(\s*locale,\s*'projects\.directory\.column\.client'/,
    );
    assert.match(
        page,
        /translate\(\s*locale,\s*'projects\.directory\.column\.contractor'/,
    );
    assert.match(page, /projectDateRange\(\s*project,\s*locale,?\s*\)/);
    assert.match(page, /props\.canViewFinance\s*&&\s*\(/);
    assert.match(
        page,
        /translate\(\s*locale,\s*'projects\.directory\.details'/,
    );
});

void test('mobile project cards and desktop table use the same permission-aware project details', () => {
    const source = page.replace(/\s+/g, ' ');

    assert.equal(
        [...page.matchAll(/projectDateRange\(\s*project,\s*locale,?\s*\)/g)]
            .length,
        2,
        'the shared date formatter must be used by the desktop table and mobile cards',
    );
    assert.match(
        page,
        /projectSelection\.validSelectedIds\.includes\(\s*project\.id,?\s*\)/,
    );
    assert.ok(source.includes('projectSelection.toggle('));
    assert.ok(source.includes('props.canViewFinance && ('));
});

void test('project directory small actions meet 44px touch targets', () => {
    const smallActions = [...page.matchAll(/size="sm"/g)];
    assert.equal(smallActions.length, 3);

    for (const match of smallActions) {
        const nextButton = page.indexOf('<Button', (match.index ?? 0) + 1);
        const classStart = page.indexOf('className="', match.index ?? 0);
        assert.ok(
            classStart >= 0 && (nextButton < 0 || classStart < nextButton),
        );

        const valueStart = classStart + 'className="'.length;
        const valueEnd = page.indexOf('"', valueStart);
        const classes = page.slice(valueStart, valueEnd).split(/\s+/);
        assert.ok(classes.includes('min-h-11'));
    }
});
