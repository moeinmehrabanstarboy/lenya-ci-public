import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');
const component = read(
    'resources/js/components/workspaces/core/BulkActionConfirmDialog.tsx',
);
const locale = read('resources/js/lib/locale.ts');
const toolbarSource = read(
    'resources/js/components/workspaces/core/BulkActionToolbar.tsx',
);
const selectionHook = read('resources/js/hooks/use-bulk-selection.ts');
const announcementsPage = read('resources/js/pages/announcements/index.tsx');
const branchMembersPage = read(
    'resources/js/pages/workspaces/branches/members/index.tsx',
);
const workspaceMembersPage = read(
    'resources/js/pages/workspaces/members/index.tsx',
);
const projectsPage = read('resources/js/pages/workspaces/projects/index.tsx');

void test('bulk confirmation summaries are localized and announce pending state', () => {
    assert.match(component, /usePage<\{ locale\?: string \}>\(\)/);
    assert.match(component, /normalizeLocale\(/);
    assert.match(component, /bulkAction\.preview\.selectedCount/);
    assert.match(component, /bulkAction\.preview\.moreItems/);
    assert.match(component, /bulkAction\.preview\.processing/);
    assert.match(component, /aria-busy=\{pending\}/);
    assert.match(component, /items\.slice\(0, 8\)/);
    assert.match(component, /toLocaleString\(resolvedNumberLocale\)/);

    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = [
        'bulkAction.preview.selectedCount',
        'bulkAction.preview.moreItems',
        'bulkAction.preview.processing',
    ];

    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale =
            languages
                .map((candidate) =>
                    locale.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        assert.notEqual(start, -1, language + ' dictionary must exist');
        for (const key of keys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});

void test('bulk selection count is announced to assistive technology', () => {
    const toolbar = read(
        'resources/js/components/workspaces/core/BulkActionToolbar.tsx',
    );

    assert.ok(toolbar.includes('role="status"'));
    assert.ok(toolbar.includes('aria-live="polite"'));
    assert.ok(toolbar.includes('aria-atomic="true"'));
    assert.ok(toolbar.includes('{selectionLabel}'));
});

void test('projects support permission-aware selection and a reviewed CSV export', () => {
    assert.ok(projectsPage.includes('useBulkSelection'));
    assert.ok(projectsPage.includes('BulkActionToolbar'));
    assert.ok(projectsPage.includes('BulkActionConfirmDialog'));
    assert.ok(projectsPage.includes('projects.bulk.export.title'));
    assert.ok(projectsPage.includes("document.createElement('a')"));
    assert.ok(projectsPage.includes('downloadLink.href = exportUrl'));
    assert.ok(projectsPage.includes("downloadLink.download = ''"));
    assert.ok(projectsPage.includes('downloadLink.click()'));
    assert.ok(projectsPage.includes('downloadLink.remove()'));
    assert.ok(!projectsPage.includes('window.location.assign(exportUrl)'));
    assert.ok(projectsPage.includes('projects.bulk.selectAll'));
    assert.ok(projectsPage.includes('projects.bulk.selectItem'));

    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    const keys = [
        'projects.bulk.selection',
        'projects.bulk.total',
        'projects.bulk.clear',
        'projects.bulk.aria',
        'projects.bulk.selectAll',
        'projects.bulk.selectItem',
        'projects.bulk.export',
        'projects.bulk.export.title',
        'projects.bulk.export.description',
        'projects.bulk.export.confirm',
        'projects.bulk.export.cancel',
        'projects.bulk.tableAria',
    ];

    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale =
            languages
                .map((candidate) =>
                    locale.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        assert.notEqual(start, -1, language + ' dictionary must exist');
        for (const key of keys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});

void test('bulk selection limit is exposed and announced only when eligible items remain', () => {
    assert.ok(selectionHook.includes('maxSelection: number;'));
    assert.ok(selectionHook.includes('maxSelection,'));
    assert.ok(toolbarSource.includes('limitReached?: boolean;'));
    assert.ok(toolbarSource.includes('limitReachedLabel?: string;'));
    assert.ok(toolbarSource.includes('{limitReached && limitReachedLabel ? ('));
    assert.ok(toolbarSource.includes('role="status"'));
    assert.ok(toolbarSource.includes('aria-live="polite"'));
    assert.ok(toolbarSource.includes('aria-atomic="true"'));

    assert.ok(
        announcementsPage.includes(
            'bulkSelectableAnnouncementIds.length > selectedCount',
        ),
    );
    assert.ok(
        branchMembersPage.includes(
            'selectableMemberIds.length > selectedCount',
        ),
    );
    assert.ok(
        workspaceMembersPage.includes('selectableInvitationIds.length >'),
    );
    assert.ok(
        workspaceMembersPage.includes(
            'selectableMemberIds.length > selectedCount',
        ),
    );

    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale =
            languages
                .map((candidate) =>
                    locale.indexOf('    ' + candidate + ': {', start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        assert.ok(
            dictionary.includes("'bulkAction.selection.limitReached':"),
            language + ' must explain the bulk selection cap',
        );
    }
});

void test('bulk toolbar select-all and clear controls meet 44px touch targets', () => {
    const checkboxStart = toolbarSource.indexOf('<Checkbox');
    const checkboxEnd = toolbarSource.indexOf('/>', checkboxStart);
    const checkbox = toolbarSource.slice(checkboxStart, checkboxEnd + 2);
    assert.ok(checkboxStart >= 0 && checkboxEnd > checkboxStart);
    assert.match(checkbox, /className="min-h-11 min-w-11"/);

    const clearStart = toolbarSource.lastIndexOf('<Button');
    const clearEnd = toolbarSource.indexOf('</Button>', clearStart);
    const clearButton = toolbarSource.slice(clearStart, clearEnd + 9);
    assert.ok(clearStart >= 0 && clearEnd > clearStart);
    assert.match(clearButton, /size="sm"/);
    assert.match(clearButton, /className="min-h-11"/);
});

void test('bulk confirmation footer actions meet 44px touch targets', () => {
    const footerStart = component.indexOf('<DialogFooter>');
    const footerEnd = component.indexOf('</DialogFooter>', footerStart);
    const footer = component.slice(footerStart, footerEnd);

    assert.ok(footerStart >= 0 && footerEnd > footerStart);
    const buttons = [...footer.matchAll(/<Button\b[\s\S]*?<\/Button>/g)].map(
        (match) => match[0],
    );
    assert.equal(buttons.length, 2);
    for (const button of buttons) {
        assert.match(button, /className="min-h-11"/);
    }
});
