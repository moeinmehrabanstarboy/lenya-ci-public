import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const branchSwitcher = readFileSync(
    fromRoot(
        '../../../resources/js/components/workspaces/core/WorkspaceBranchSwitcher.tsx',
    ),
    'utf8',
);
const stepper = readFileSync(
    fromRoot(
        '../../../resources/js/components/workspaces/core/WorkspaceOnboardingStepper.tsx',
    ),
    'utf8',
);
const branchCard = readFileSync(
    fromRoot('../../../resources/js/components/workspaces/core/BranchCard.tsx'),
    'utf8',
);
const branchDirectory = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/branches/index.tsx'),
    'utf8',
);
const branchReport = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/branches/reports/index.tsx',
    ),
    'utf8',
);
const branchTransfers = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/branches/transfers/index.tsx',
    ),
    'utf8',
);
const branchMembers = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/branches/members/index.tsx',
    ),
    'utf8',
);
const locale = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);

void test('branch controls and branch cards use all supported locale dictionaries', () => {
    assert.match(branchSwitcher, /localeDirection\(locale\)/);
    assert.match(
        branchSwitcher,
        /translate\(locale, 'branch\.switcher\.label'\)/,
    );
    assert.match(
        branchSwitcher,
        /translate\(locale, 'branch\.switcher\.aria'\)/,
    );
    assert.match(
        branchSwitcher,
        /translate\(locale, 'branch\.switcher\.main'\)/,
    );
    assert.match(
        stepper,
        /translate\(locale, 'workspace\.onboardingStepper\.announce'/,
    );
    assert.match(stepper, /numberFormatter\.format\(activeStep \+ 1\)/);
    assert.match(stepper, /dir=\{direction\}/);
    assert.match(stepper, /text-start/);
    assert.doesNotMatch(stepper, /text-right/);
    assert.match(
        branchCard,
        /translate\(\s*locale,\s*branch\.status === 'active'\s*\?\s*'branch\.card\.status\.active'\s*:\s*'branch\.card\.status\.inactive'/,
    );
    assert.match(
        branchCard,
        /translate\(\s*locale,\s*'branch\.card\.deleteMainTitle',?\s*\)/,
    );
    assert.match(branchCard, /dir=\{direction\}/);
    assert.match(branchCard, /businessType/);
    assert.match(branchCard, /restaurantEnabled/);
    assert.match(branchCard, /gamingEnabled/);
    assert.match(branchCard, /hospitalityEnabled/);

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
        for (const key of [
            'branch.switcher.label',
            'branch.switcher.aria',
            'branch.switcher.main',
            'workspace.onboardingStepper.aria',
            'workspace.onboardingStepper.position',
            'workspace.onboardingStepper.announce',
            'branch.card.main',
            'branch.card.status.active',
            'branch.card.status.inactive',
            'branch.card.code',
            'branch.card.postalCode',
            'branch.card.staff',
            'branch.card.transfers',
            'branch.card.operations.restaurant',
            'branch.card.operations.gaming',
            'branch.card.operations.hospitality',
            'branch.card.edit',
            'branch.card.delete',
            'branch.card.deleteMainTitle',
            'branch.card.staffAria',
            'branch.card.transfersAria',
            'branch.card.editAria',
            'branch.card.deleteAria',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

void test('branch cards keep the existing permission gates on actions', () => {
    assert.match(branchCard, /branch\.can_view_staff/);
    assert.match(branchCard, /branch\.can_view_transfers/);
    assert.match(branchCard, /branch\.can_view_operations/);
    assert.match(branchCard, /canManageBranches/);
    assert.match(branchCard, /onDelete\(branch\)/);
});

void test('branch management page is localized across all five supported locales', () => {
    const managementKeys = [
        'branch.management.pageTitle',
        'branch.management.backToDashboard',
        'branch.management.reports',
        'branch.management.closeForm',
        'branch.management.addBranch',
        'branch.management.activeBranches',
        'branch.management.quotaUsed',
        'branch.management.unlimited',
        'branch.management.capacityFull',
        'branch.management.capacityNear',
        'branch.management.readOnly',
        'branch.management.formSavingEdit',
        'branch.management.formSavingCreate',
        'branch.management.formSaved',
        'branch.management.formFailed',
        'branch.management.deleteMainNeedsReplacement',
        'branch.management.deleteMainSuccess',
        'branch.management.deleteSuccess',
        'branch.management.deleteFailed',
        'branch.management.createdToast',
        'branch.management.formEditTitle',
        'branch.management.formCreateTitle',
        'branch.management.formDescription',
        'branch.management.mainBranch',
        'branch.management.status',
        'branch.management.active',
        'branch.management.inactive',
        'branch.management.saving',
        'branch.management.saveChanges',
        'branch.management.create',
        'branch.management.listTitle',
        'branch.management.mainFirst',
        'branch.management.resultsRange',
        'branch.management.searchLabel',
        'branch.management.searchPlaceholder',
        'branch.management.statusFilter',
        'branch.management.allStatuses',
        'branch.management.applyFilters',
        'branch.management.emptyTitle',
        'branch.management.emptyDescription',
        'branch.management.noResults',
        'branch.management.noResultsDescription',
        'branch.management.clearFilters',
        'branch.management.pagination',
        'branch.management.previous',
        'branch.management.next',
        'branch.management.deleteTitle',
        'branch.management.deleteConfirm',
        'branch.management.deleteMainDescription',
        'branch.management.deleteRecordsDescription',
        'branch.management.replacementLabel',
        'branch.management.replacementPlaceholder',
        'branch.management.replacementEmpty',
        'branch.management.deleting',
        'branch.management.delete',
        'branch.management.cancel',
        'branch.management.deletingBranch',
    ];

    assert.match(branchDirectory, /localeDirection\(locale\)/);
    assert.match(branchDirectory, /dir=\{direction\}/);
    assert.match(
        branchDirectory,
        /const numberLocale = locale === 'fa' \? 'fa-IR' : locale/,
    );
    assert.match(branchDirectory, /toLocaleString\(numberLocale\)/);
    assert.doesNotMatch(branchDirectory, /[\u0600-\u06FF]/);

    for (const key of managementKeys) {
        assert.ok(
            branchDirectory.includes("'" + key + "'"),
            'page must use ' + key,
        );
    }

    assert.match(
        branchDirectory,
        /translate\(\s*locale,\s*'branch\.management\.deleteConfirm'/,
    );
    assert.match(branchDirectory, /replacement_branch_id/);
    assert.match(branchDirectory, /canManageBranches/);
    assert.match(branchDirectory, /isReadOnly/);

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        assert.notEqual(start, -1, 'missing locale ' + language);
        const later = ['fa', 'en', 'zh', 'fr', 'ru']
            .map((candidate) =>
                locale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start);
        const end = later.length
            ? Math.min(...later)
            : locale.indexOf('\n};', start);
        const dictionary = locale.slice(start, end);

        for (const key of managementKeys) {
            assert.equal(
                dictionary.split("'" + key + "':").length - 1,
                1,
                language + ' must define ' + key + ' exactly once',
            );
        }
    }
});

void test('branch localization preserves existing route and operation guard contracts', () => {
    assert.match(branchDirectory, /form\.put\('\/branches\/' \+ editing\.id/);
    assert.match(
        branchDirectory,
        /form\.post\('\/workspaces\/' \+ workspace\.id \+ '\/branches'/,
    );
    assert.match(
        branchDirectory,
        /router\.delete\('\/branches\/' \+ pendingDelete\.id/,
    );
    assert.match(
        branchDirectory,
        /pendingDelete\.is_main && replacementBranchId === ''/,
    );
    assert.match(
        branchDirectory,
        /branchQuota\.remaining === 0 \|\| isReadOnly/,
    );
    assert.match(branchDirectory, /canManageBranches &&/);
});

void test('branch report shell uses five locale dictionaries, locale dates and number formatting', () => {
    const keys = [
        'branch.report.pageTitle',
        'branch.report.back',
        'branch.report.heading',
        'branch.report.description',
        'branch.report.filterTitle',
        'branch.report.filterDescription',
        'branch.report.fromDate',
        'branch.report.toDate',
        'branch.report.branches',
        'branch.report.branchHelp',
        'branch.report.search',
        'branch.report.searchPlaceholder',
        'branch.report.status',
        'branch.report.all',
        'branch.report.active',
        'branch.report.inactive',
        'branch.report.pageSize',
        'branch.report.apply',
        'branch.report.clear',
    ];

    assert.match(branchReport, /localeDirection\(locale\)/);
    assert.match(branchReport, /dir=\{direction\}/);
    assert.match(
        branchReport,
        /const formatNumber = \(value: number\) =>\s+value\.toLocaleString\(locale === 'fa' \? 'fa-IR' : locale\)/,
    );
    assert.doesNotMatch(
        branchReport,
        /const formatNumber = \(value: number\) =>\s+formatNumber\(/,
    );
    assert.match(
        branchReport,
        /toLocaleString\(locale === 'fa' \? 'fa-IR' : locale\)/,
    );
    assert.ok(branchReport.includes("locale === 'fa' ? ("));
    assert.ok(branchReport.includes('type="date"'));

    for (const key of keys) {
        assert.ok(
            branchReport.includes("'" + key + "'"),
            'report page must use ' + key,
        );
    }

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        const later = ['fa', 'en', 'zh', 'fr', 'ru']
            .map((candidate) =>
                locale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start);
        const end = later.length
            ? Math.min(...later)
            : locale.indexOf('\n};', start);
        const dictionary = locale.slice(start, end);

        for (const key of keys) {
            assert.equal(
                dictionary.split("'" + key + "':").length - 1,
                1,
                language + ' defines ' + key,
            );
        }
    }
});

void test('branch report retains the existing financial and staff permission gates', () => {
    assert.match(branchReport, /canViewFinancials &&/);
    assert.match(branchReport, /summary\.salesByCurrency/);
    assert.match(branchReport, /summary\.financialByCurrency/);
    assert.match(branchReport, /canManageStaff &&/);
});

void test('branch transfers page localizes workflow actions, inventory form, history and dates in five locales', () => {
    const keys = [
        'branchTransferPage.pageTitle',
        'branchTransferPage.back',
        'branchTransferPage.branchCode',
        'branchTransferPage.heading',
        'branchTransferPage.subtitle',
        'branchTransferPage.branches',
        'branchTransferPage.createTitle',
        'branchTransferPage.createDescription',
        'branchTransferPage.statusDraft',
        'branchTransferPage.statusRequested',
        'branchTransferPage.statusApproved',
        'branchTransferPage.statusInTransit',
        'branchTransferPage.statusReceived',
        'branchTransferPage.statusCompleted',
        'branchTransferPage.statusRejected',
        'branchTransferPage.statusCancelled',
        'branchTransferPage.confirmRequest',
        'branchTransferPage.confirmApprove',
        'branchTransferPage.promptReject',
        'branchTransferPage.confirmShip',
        'branchTransferPage.confirmReceive',
        'branchTransferPage.confirmComplete',
        'branchTransferPage.promptCancel',
        'branchTransferPage.noticeDraftSaved',
        'branchTransferPage.noticeCreateFailed',
        'branchTransferPage.noticeActionUpdated',
        'branchTransferPage.noticeActionFailed',
        'branchTransferPage.actionRequest',
        'branchTransferPage.actionCancel',
        'branchTransferPage.actionApprove',
        'branchTransferPage.actionReject',
        'branchTransferPage.actionShip',
        'branchTransferPage.actionReceive',
        'branchTransferPage.actionComplete',
        'branchTransferPage.addItem',
        'branchTransferPage.removeItem',
        'branchTransferPage.itemLabel',
        'branchTransferPage.itemAriaLabel',
        'branchTransferPage.selectDestination',
        'branchTransferPage.selectProduct',
        'branchTransferPage.selectWarehouse',
        'branchTransferPage.quantityPlaceholder',
        'branchTransferPage.submitting',
        'branchTransferPage.submitDraft',
        'branchTransferPage.historyTitle',
        'branchTransferPage.historyDescription',
        'branchTransferPage.searchLabel',
        'branchTransferPage.searchPlaceholder',
        'branchTransferPage.statusLabel',
        'branchTransferPage.allStatuses',
        'branchTransferPage.applyFilters',
        'branchTransferPage.emptyTitle',
        'branchTransferPage.emptyDescription',
        'branchTransferPage.tableProduct',
        'branchTransferPage.tableSource',
        'branchTransferPage.tableDestination',
        'branchTransferPage.tableQuantity',
        'branchTransferPage.pagination',
        'branchTransferPage.previous',
        'branchTransferPage.next',
        'branchTransferPage.scan.title',
        'branchTransferPage.scan.entityLabel',
        'branchTransferPage.scan.addItems',
        'branchTransferPage.scan.notice.traceabilitySelected',
        'branchTransferPage.scan.notice.empty',
        'branchTransferPage.scan.notice.added',
        'branchTransferPage.scan.notice.merged',
        'branchTransferPage.scan.notice.skipped',
        'branchTransferPage.scan.notice.warehouseReminder',
    ];

    assert.match(branchTransfers, /localeDirection\(locale\)/);
    assert.match(branchTransfers, /dir=\{direction\}/);
    assert.match(branchTransfers, /toLocaleString\(numberLocale\)/);
    assert.match(branchTransfers, /new Intl\.DateTimeFormat\(locale/);
    assert.match(branchTransfers, /formatPersianDateTime\(value\)/);
    assert.doesNotMatch(branchTransfers, /[\u0600-\u06FF]/);

    for (const key of keys) {
        assert.ok(
            branchTransfers.includes("'" + key + "'"),
            'transfers page must use ' + key,
        );
    }

    assert.match(branchTransfers, /crypto\.randomUUID\(\)/);
    assert.match(branchTransfers, /canCreate &&/);
    assert.match(branchTransfers, /if \(!canManage\) return null/);
    assert.match(branchTransfers, /if \(canAdvance\)/);
    assert.match(branchTransfers, /form\.data\.items\.length > 100/);
    assert.match(branchTransfers, /duplicateItemIndex >= 0/);
    assert.match(branchTransfers, /window\.prompt/);
    assert.match(branchTransfers, /window\.confirm/);

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        const later = ['fa', 'en', 'zh', 'fr', 'ru']
            .map((candidate) =>
                locale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start);
        const end = later.length
            ? Math.min(...later)
            : locale.indexOf('\n};', start);
        const dictionary = locale.slice(start, end);

        for (const key of keys) {
            assert.equal(
                dictionary.split("'" + key + "':").length - 1,
                1,
                language + ' defines ' + key,
            );
        }
    }
});

void test('branch members page localizes roles, membership operations and bulk controls in five locales', () => {
    const keys = [
        'branchMembers.pageTitle',
        'branchMembers.backDashboard',
        'branchMembers.branchCode',
        'branchMembers.heading',
        'branchMembers.description',
        'branchMembers.backBranches',
        'branchMembers.addTitle',
        'branchMembers.addDescription',
        'branchMembers.workspaceUser',
        'branchMembers.selectUser',
        'branchMembers.noEligibleUsers',
        'branchMembers.branchRole',
        'branchMembers.adding',
        'branchMembers.addMember',
        'branchMembers.addError',
        'branchMembers.roleOrganizationManager',
        'branchMembers.roleBranchManager',
        'branchMembers.roleSupervisor',
        'branchMembers.roleEmployee',
        'branchMembers.roleViewer',
        'branchMembers.noticeBulkDone',
        'branchMembers.noticeBulkFailed',
        'branchMembers.noticeAddSuccess',
        'branchMembers.noticeRoleUpdated',
        'branchMembers.noticeRoleFailed',
        'branchMembers.noticeActivated',
        'branchMembers.noticeDeactivated',
        'branchMembers.noticeStatusFailed',
        'branchMembers.noticeDefaultChanged',
        'branchMembers.noticeDefaultFailed',
        'branchMembers.confirmDeactivate',
        'branchMembers.noticeDeactivateSuccess',
        'branchMembers.noticeDeactivateFailed',
        'branchMembers.confirmTransfer',
        'branchMembers.noticeTransferSuccess',
        'branchMembers.noticeTransferFailed',
        'branchMembers.listTitle',
        'branchMembers.listDescription',
        'branchMembers.searchLabel',
        'branchMembers.searchPlaceholder',
        'branchMembers.statusLabel',
        'branchMembers.active',
        'branchMembers.inactive',
        'branchMembers.all',
        'branchMembers.applyFilter',
        'branchMembers.transferDestinationLabel',
        'branchMembers.selectDestination',
        'branchMembers.selectionLabel',
        'branchMembers.selectionTotal',
        'branchMembers.clearSelection',
        'branchMembers.bulkActivate',
        'branchMembers.bulkDeactivate',
        'branchMembers.bulkResultTitle',
        'branchMembers.reviewedCount',
        'branchMembers.success',
        'branchMembers.unchanged',
        'branchMembers.failed',
        'branchMembers.emptyTitle',
        'branchMembers.emptyDescription',
        'branchMembers.selectMember',
        'branchMembers.defaultBranch',
        'branchMembers.memberRole',
        'branchMembers.actionTransfer',
        'branchMembers.actionDeactivate',
        'branchMembers.actionActivate',
        'branchMembers.permissionRequired',
        'branchMembers.pagination',
        'branchMembers.previous',
        'branchMembers.next',
        'branchMembers.bulkConfirmActivateTitle',
        'branchMembers.bulkConfirmDeactivateTitle',
        'branchMembers.bulkConfirmDescription',
        'branchMembers.bulkConfirmActivateLabel',
        'branchMembers.bulkConfirmDeactivateLabel',
        'branchMembers.bulkConfirmCancel',
        'branchMembers.bulkRoleDefault',
        'branchMembers.bulkRoleRegular',
        'branchMembers.bulkWarningDeactivate',
        'branchMembers.bulkWarningActivate',
    ];

    assert.match(branchMembers, /localeDirection\(locale\)/);
    assert.match(branchMembers, /dir=\{direction\}/);
    assert.match(branchMembers, /numberFormatter\.format\(value\)/);
    assert.doesNotMatch(branchMembers, /branchMembers\.addMember'\}\}\}/);
    assert.match(
        branchMembers,
        /selectionLabel=\{translate\(\s*locale,\s*'branchMembers\.selectionLabel'/,
    );
    assert.doesNotMatch(branchMembers, /[\u0600-\u06FF]/);
    assert.match(branchMembers, /canManageMember/);
    assert.match(branchMembers, /canAssignElevatedRoles/);
    assert.match(branchMembers, /validSelectedIds/);
    assert.match(branchMembers, /bulk-status/);
    assert.match(branchMembers, /destination_branch_id/);
    assert.match(branchMembers, /window\.confirm/);
    assert.match(branchMembers, /recordPlatformFeatureUse/);

    for (const key of keys) {
        assert.ok(
            branchMembers.includes("'" + key + "'"),
            'members page must use ' + key,
        );
    }

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        const later = ['fa', 'en', 'zh', 'fr', 'ru']
            .map((candidate) =>
                locale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start);
        const end = later.length
            ? Math.min(...later)
            : locale.indexOf('\n};', start);
        const dictionary = locale.slice(start, end);

        for (const key of keys) {
            assert.equal(
                dictionary.split("'" + key + "':").length - 1,
                1,
                language + ' defines ' + key,
            );
        }
    }
});

void test('branch report overview, transfer status, financial ledger and branch cards are localized', () => {
    const keys = [
        'branch.report.manageBranches',
        'branch.report.organizationSummary',
        'branch.report.metricTotalBranches',
        'branch.report.metricActiveBranches',
        'branch.report.metricInactiveBranches',
        'branch.report.metricUniqueStaff',
        'branch.report.metricSalesOrders',
        'branch.report.metricPurchaseOrders',
        'branch.report.metricRestaurantOrders',
        'branch.report.metricGamingSessions',
        'branch.report.metricInventoryMovements',
        'branch.report.metricOutgoingTransfers',
        'branch.report.metricIncomingTransfers',
        'branch.report.metricCompletedTransfers',
        'branch.report.transferStatus',
        'branch.report.total',
        'branch.report.inProgress',
        'branch.report.completed',
        'branch.report.rejected',
        'branch.report.cancelled',
        'branch.report.grossSalesByCurrency',
        'branch.report.noFinalizedSales',
        'branch.report.recordedDocument',
        'branch.report.ledgerByCurrency',
        'branch.report.noBranchFinancials',
        'branch.report.income',
        'branch.report.expense',
        'branch.report.net',
        'branch.report.comparePerformance',
        'branch.report.resultsRange',
        'branch.report.noBranchResults',
        'branch.report.checkFiltersAccess',
        'branch.report.mainBranch',
        'branch.report.branchCode',
        'branch.report.branchStaff',
        'branch.report.branchTransfers',
        'branch.report.activeStaff',
        'branch.report.activeMemberships',
        'branch.report.grossSalesBeforeReturns',
        'branch.report.purchaseOrder',
        'branch.report.restaurantOrder',
        'branch.report.gamingSession',
        'branch.report.recordedDuration',
        'branch.report.seconds',
        'branch.report.inventoryMovements',
        'branch.report.outgoingTransfer',
        'branch.report.incomingTransfer',
        'branch.report.branchLedger',
        'branch.report.pagination',
        'branch.report.previous',
        'branch.report.next',
        'branch.report.paginationNavigation',
        'branch.report.financeDisclaimer',
    ];

    assert.doesNotMatch(branchReport, /[\u0600-\u06FF]/);
    assert.match(branchReport, /canViewFinancials &&/);
    assert.match(branchReport, /canManageStaff &&/);
    assert.match(branchReport, /branch\.report\.resultsRange/);
    assert.match(branchReport, /branch\.report\.financeDisclaimer/);

    assert.match(
        branchReport,
        /<nav[\s\S]*?aria-label=\{translate\(\s*locale,\s*'branch\.report\.paginationNavigation'/,
    );
    assert.match(branchReport, /rel="prev"/);
    assert.match(branchReport, /rel="next"/);
    assert.match(branchReport, /min-h-11/);

    for (const key of keys) {
        assert.ok(
            branchReport.includes("'" + key + "'"),
            'report page must use ' + key,
        );
    }

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf('    ' + language + ': {');
        const later = ['fa', 'en', 'zh', 'fr', 'ru']
            .map((candidate) =>
                locale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start);
        const end = later.length
            ? Math.min(...later)
            : locale.indexOf('\n};', start);
        const dictionary = locale.slice(start, end);

        for (const key of keys) {
            assert.equal(
                dictionary.split("'" + key + "':").length - 1,
                1,
                language + ' defines ' + key,
            );
        }
    }
});

void test('branch page inline actions meet the 44px touch target', () => {
    for (const [label, page, expectedCount] of [
        ['members', branchMembers, 3],
        ['transfers', branchTransfers, 10],
        ['reports', branchReport, 2],
    ]) {
        const smallActionIndices = [...page.matchAll(/size="sm"/g)].map(
            (match) => match.index ?? -1,
        );
        assert.equal(
            smallActionIndices.length,
            expectedCount,
            label + ' page small action count',
        );

        for (const index of smallActionIndices) {
            const buttonStart = page.lastIndexOf('<Button', index);
            const buttonEnd = page.indexOf('>', buttonStart);
            assert.ok(buttonStart >= 0 && buttonEnd > buttonStart);
            assert.match(
                page.slice(buttonStart, buttonEnd + 1),
                /className="min-h-11"/,
                label + ' small action must meet the touch target minimum',
            );
        }
    }
});

void test('branch member email and transfer tables honor locale-aware text direction', () => {
    assert.match(
        branchMembers,
        /dir="ltr"[\s\S]*className="mt-1 text-start text-sm text-muted-foreground"/,
    );
    assert.match(
        branchTransfers,
        /<table className="w-full min-w-\[36rem\] text-start text-sm">/,
    );
    assert.match(
        branchTransfers,
        /<th className="px-3 py-2 text-end font-medium">[\s\S]*'branchTransferPage\.tableQuantity'/,
    );
    assert.match(
        branchTransfers,
        /<td className="px-3 py-2 text-end tabular-nums">[\s\S]*\{item\.quantity\}/,
    );
    assert.doesNotMatch(branchMembers, /text-right/);
    assert.doesNotMatch(branchTransfers, /min-w-\[36rem\] text-right/);
});

void test('branch transfer item details use mobile cards and a desktop table', () => {
    assert.match(
        branchTransfers,
        /className="space-y-2 lg:hidden"[\s\S]*<dl[\s\S]*'branchTransferPage\.tableProduct'/,
    );
    assert.match(
        branchTransfers,
        /'branchTransferPage\.tableSource'[\s\S]*'branchTransferPage\.tableDestination'/,
    );
    assert.match(
        branchTransfers,
        /'branchTransferPage\.tableQuantity'[\s\S]*className="text-end font-semibold tabular-nums"/,
    );
    assert.match(
        branchTransfers,
        /className="hidden overflow-x-auto rounded-lg border lg:block"[\s\S]*<table/,
    );
});
