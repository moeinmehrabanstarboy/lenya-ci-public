import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const component = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/members/index.tsx'),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

const permissionKeys = [
    'workspace.view',
    'members.view',
    'branches.view',
    'branches.manage',
    'finance.view',
    'finance.manage',
    'payroll.view',
    'payroll.compensation.view',
    'payroll.manage',
    'tax_invoices.view',
    'tax_invoices.manage',
    'cheques.view',
    'cheques.manage',
    'operations.view',
    'operations.manage',
    'procurement.view',
    'procurement.request',
    'procurement.approve',
    'procurement.evaluate',
    'procurement.manage',
    'manufacturing.view',
    'manufacturing.manage',
    'projects.view',
    'projects.manage',
    'restaurant.view',
    'restaurant.manage',
    'gaming.view',
    'gaming.manage',
    'gaming.configuration.manage',
    'gaming.payments.receive',
    'store.view',
    'store.manage',
    'hospitality.view',
    'hospitality.manage',
    'industry_workflows.view',
    'industry_workflows.manage',
    'rental.view',
    'rental.manage',
    'reports.view',
];

const dictionaryKeys = [
    'workspace.rbac.title',
    'workspace.rbac.description',
    'workspace.rbac.permissionsTitle',
    'workspace.rbac.permissionsDescription',
    'workspace.rbac.definitionCodeLabel',
    'workspace.rbac.definitionNameLabel',
    'workspace.rbac.definitionDescriptionLabel',
    'workspace.rbac.definitionCreate',
    'workspace.rbac.definitionCreating',
    'workspace.rbac.definitionDelete',
    'workspace.rbac.definitionDeleteTitle',
    'workspace.rbac.definitionDeleteDescription',
    'workspace.rbac.definitionCreated',
    'workspace.rbac.definitionDeleted',
    'workspace.rbac.definitionDeleteFailed',
    'workspace.rbac.roleNameLabel',
    'workspace.rbac.roleCreate',
    'workspace.rbac.roleCreating',
    'workspace.rbac.roleUpdate',
    'workspace.rbac.roleCancel',
    'workspace.rbac.roleEdit',
    'workspace.rbac.roleCopy',
    'workspace.rbac.roleDelete',
    'workspace.rbac.rolePermissionsCount',
    'workspace.rbac.roleEmpty',
    'workspace.rbac.roleCopySuffix',
    'workspace.rbac.roleCopyTitle',
    'workspace.rbac.roleCopyDescription',
    'workspace.rbac.roleCopyName',
    'workspace.rbac.roleCopySubmit',
    'workspace.rbac.roleCopied',
    'workspace.rbac.roleCopyFailed',
    'workspace.rbac.roleDeleteTitle',
    'workspace.rbac.roleDeleteDescription',
    'workspace.rbac.roleDeleted',
    'workspace.rbac.roleDeleteFailed',
    'workspace.rbac.confirmCancel',
    'workspace.rbac.role.owner',
    'workspace.rbac.role.admin',
    'workspace.rbac.role.manager',
    'workspace.rbac.role.member',
    'workspace.rbac.role.custom',
    ...[
        'workspace',
        'members',
        'branches',
        'finance',
        'payroll',
        'tax_invoices',
        'cheques',
        'operations',
        'procurement',
        'manufacturing',
        'projects',
        'restaurant',
        'gaming',
        'store',
        'hospitality',
        'industry_workflows',
        'rental',
        'reports',
        'workspace_custom',
    ].map((key) => 'workspace.rbac.group.' + key),
    ...permissionKeys.map((key) => 'workspace.rbac.permission.' + key),
];

void test('Workspace role management uses locale-aware labels, dates, numbers and dialogs', () => {
    const normalizedComponent = component
        .replace(/,\s*\)/g, ')')
        .replace(/\s+/g, ' ');

    assert.match(normalizedComponent, /normalizeLocale\(usePage/);
    assert.match(
        normalizedComponent,
        /translate\(locale, 'workspace\.rbac\.title'\)/,
    );
    assert.match(
        normalizedComponent,
        /permissionGroupLabel\s*\(\s*groupKey\s*,\s*group\.label\s*\)/,
    );
    assert.match(
        normalizedComponent,
        /permissionDisplayLabel\s*\(\s*permission\s*,\s*label\s*\)/,
    );
    assert.match(
        normalizedComponent,
        /formatLocaleDateTime\s*\(\s*invitation\.expiresAt\s*,\s*locale\s*\)/,
    );
    assert.match(
        normalizedComponent,
        /numberFormatter\.format\s*\(\s*role\.permissions\s*\.length\s*\)/,
    );
    assert.match(
        normalizedComponent,
        /<Dialog\s+open=\{copyingRole !== null\}/,
    );
    assert.match(
        normalizedComponent,
        /open=\{pendingRoleConfirmation !== null\}/,
    );
    assert.match(normalizedComponent, /onClick=\{confirmPendingRoleAction\}/);
    assert.doesNotMatch(normalizedComponent, /window\.prompt\(/);
    assert.doesNotMatch(normalizedComponent, /formatPersianDateTime/);
    assert.doesNotMatch(normalizedComponent, /toLocaleString\(/);
});

void test('all built-in Workspace groups, roles and permissions are translated in every supported locale', () => {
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

        for (const key of dictionaryKeys) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('role and permission mutations remain bound to the existing server endpoints', () => {
    const normalizedComponent = component
        .replace(/,\s*\)/g, ')')
        .replace(/\s+/g, ' ');

    assert.ok(
        normalizedComponent.includes(
            "'/workspaces/' + workspace.id + '/roles/' + role.key + '/copy'",
        ),
    );
    assert.ok(normalizedComponent.includes("'/permissions/' +"));
    assert.match(normalizedComponent, /router\.delete\(/);
    assert.match(normalizedComponent, /confirmPendingRoleAction/);
});

void test('workspace members small actions meet 44px touch targets', () => {
    const smallActions = [...component.matchAll(/size="sm"/g)];
    assert.equal(smallActions.length, 13);

    for (const match of smallActions) {
        const nextButton = component.indexOf('<Button', (match.index ?? 0) + 1);
        const classStart = component.indexOf('className="', match.index ?? 0);
        assert.ok(
            classStart >= 0 && (nextButton < 0 || classStart < nextButton),
        );

        const valueStart = classStart + 'className="'.length;
        const valueEnd = component.indexOf('"', valueStart);
        const classes = component.slice(valueStart, valueEnd).split(/\s+/);
        assert.ok(classes.includes('min-h-11'));
    }
});
