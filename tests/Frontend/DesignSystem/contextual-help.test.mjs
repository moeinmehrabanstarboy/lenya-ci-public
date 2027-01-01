import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import * as ts from 'typescript';
import { fileURLToPath } from 'node:url';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));
const guide = readFileSync(
    fromRoot('../../../resources/js/components/contextual-help.tsx'),
    'utf8',
);
const localeMessages = readFileSync(
    fromRoot('../../../resources/js/lib/locale.ts'),
    'utf8',
);
const shell = readFileSync(
    fromRoot('../../../resources/js/components/app-shell.tsx'),
    'utf8',
);
const navigationCss = readFileSync(
    fromRoot('../../../resources/css/app-navigation.css'),
    'utf8',
);
const preferenceService = readFileSync(
    fromRoot('../../../app/Services/UserPreferences/UserPreferenceService.php'),
    'utf8',
);
const preferenceRoute = readFileSync(
    fromRoot('../../../routes/settings.php'),
    'utf8',
);
const docsCatalog = readFileSync(fromRoot('../../../config/docs.php'), 'utf8');
const contextualArticleRoutes = readFileSync(
    fromRoot('../../../resources/js/lib/contextual-article-routes.ts'),
    'utf8',
);
const contextualHelpRoutes = readFileSync(
    fromRoot('../../../resources/js/lib/contextual-help-routes.ts'),
    'utf8',
);
const bankReconciliationPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/bank-reconciliation/index.tsx',
    ),
    'utf8',
);
const budgetsPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/budgets/index.tsx'),
    'utf8',
);
const dataExchangeImportPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/data-exchange/import.tsx'),
    'utf8',
);
const dataExchangePage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/data-exchange/index.tsx'),
    'utf8',
);
const financialAnalyticsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/financial-analytics/index.tsx',
    ),
    'utf8',
);
const financialBalancesPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/financial-balances/index.tsx',
    ),
    'utf8',
);
const ledgerPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/ledger/index.tsx'),
    'utf8',
);
const organizationEditPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/organization/edit.tsx'),
    'utf8',
);
const chequeAgingPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/cheques/aging.tsx'),
    'utf8',
);
const chequeRemindersPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/cheques/reminders.tsx'),
    'utf8',
);
const payrollContractRevisionsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/payroll/contract-revisions.tsx',
    ),
    'utf8',
);
const payrollCorrectionsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/payroll/corrections/index.tsx',
    ),
    'utf8',
);
const payrollTimeEntriesPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/payroll/time-entries/index.tsx',
    ),
    'utf8',
);
const workspaceSmsPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/sms/index.tsx'),
    'utf8',
);
const fiscalMemoriesPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/tax-invoices/fiscal-memories/index.tsx',
    ),
    'utf8',
);
const taxSubmissionPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/tax-invoices/submissions/show.tsx',
    ),
    'utf8',
);
const workspaceCreatePage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/create.tsx'),
    'utf8',
);
const payrollComponentsPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/payroll/components.tsx'),
    'utf8',
);
const growthArticlesPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/articles/index.tsx'),
    'utf8',
);
const growthClubPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/club/index.tsx'),
    'utf8',
);
const adminMissionsPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/missions/index.tsx'),
    'utf8',
);
const adminUserMissionsPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/missions/user.tsx'),
    'utf8',
);
const financialAccountsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/financial-accounts/index.tsx',
    ),
    'utf8',
);
const financialReportsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/financial-reports/index.tsx',
    ),
    'utf8',
);
const financialPayablesPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/financial-payables/index.tsx',
    ),
    'utf8',
);
const financialReceivablesPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/financial-receivables/index.tsx',
    ),
    'utf8',
);
const financialChequesPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/cheques/index.tsx'),
    'utf8',
);
const financialTaxInvoicesPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/tax-invoices/index.tsx'),
    'utf8',
);
const operationsLivePage = readFileSync(
    fromRoot(
        '../../../resources/js/components/workspaces/operations/operations-live-page.tsx',
    ),
    'utf8',
);
const operationsDashboardPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/operations/index.tsx'),
    'utf8',
);
const procurementPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/procurement/index.tsx'),
    'utf8',
);
const storePurchasePaymentsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/store/live/purchase-payments/index.tsx',
    ),
    'utf8',
);
const manufacturingPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/manufacturing/index.tsx'),
    'utf8',
);
const manufacturingOrderPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/manufacturing/order.tsx'),
    'utf8',
);
const storeOverviewPage = readFileSync(
    fromRoot('../../../resources/js/pages/verticals/store/live/index.tsx'),
    'utf8',
);
const storeReportsPage = readFileSync(
    fromRoot('../../../resources/js/pages/verticals/store/reports/index.tsx'),
    'utf8',
);
const restaurantReportsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/restaurant/reports/index.tsx',
    ),
    'utf8',
);
const gamingReportsPage = readFileSync(
    fromRoot('../../../resources/js/pages/verticals/gaming/reports/index.tsx'),
    'utf8',
);
const hospitalityReportsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/hospitality/reports/index.tsx',
    ),
    'utf8',
);
const operationalReportsComponent = readFileSync(
    fromRoot(
        '../../../resources/js/components/verticals/reports/operational-reports-page.tsx',
    ),
    'utf8',
);
const restaurantOverviewPage = readFileSync(
    fromRoot('../../../resources/js/pages/verticals/restaurant/live/index.tsx'),
    'utf8',
);
const hospitalityOverviewPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/hospitality/live/index.tsx',
    ),
    'utf8',
);
const gamingOverviewPage = readFileSync(
    fromRoot('../../../resources/js/pages/verticals/gaming/live/index.tsx'),
    'utf8',
);
const gamingSessionWorkflowTests = readFileSync(
    fromRoot('../../../tests/Feature/Gaming/GamingSessionWorkflowTest.php'),
    'utf8',
);
const restaurantOrdersPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/restaurant/orders/index.tsx',
    ),
    'utf8',
);
const restaurantReservationsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/restaurant/reservations/index.tsx',
    ),
    'utf8',
);
const hospitalityReservationWizardPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/hospitality/reservations/create.tsx',
    ),
    'utf8',
);
const gamingReservationsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/gaming/reservations/index.tsx',
    ),
    'utf8',
);
const gamingWaitlistPage = readFileSync(
    fromRoot('../../../resources/js/pages/verticals/gaming/waitlist/index.tsx'),
    'utf8',
);
const loyaltyOverviewPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/loyalty/index.tsx'),
    'utf8',
);
const loyaltyMemberPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/loyalty/member.tsx'),
    'utf8',
);
const projectIndexPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/projects/index.tsx'),
    'utf8',
);
const projectDetailsPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/projects/show.tsx'),
    'utf8',
);
const payrollPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/payroll/index.tsx'),
    'utf8',
);
const payrollReportsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/payroll/reports/index.tsx',
    ),
    'utf8',
);

const dashboardPage = readFileSync(
    fromRoot('../../../resources/js/pages/dashboard.tsx'),
    'utf8',
);
const dashboardLayout = readFileSync(
    fromRoot(
        '../../../resources/js/components/dashboard/dashboard-layout-builder.tsx',
    ),
    'utf8',
);
const appearanceTabs = readFileSync(
    fromRoot('../../../resources/js/components/appearance-tabs.tsx'),
    'utf8',
);
const appearancePalette = readFileSync(
    fromRoot('../../../resources/js/components/appearance-palette.tsx'),
    'utf8',
);
const appearanceLanguage = readFileSync(
    fromRoot(
        '../../../resources/js/components/appearance-language-selector.tsx',
    ),
    'utf8',
);
const assistantChat = readFileSync(
    fromRoot('../../../resources/js/components/ai/assistant-chat.tsx'),
    'utf8',
);
const assistantComposer = readFileSync(
    fromRoot('../../../resources/js/components/ai/assistant-composer.tsx'),
    'utf8',
);
const assistantContext = readFileSync(
    fromRoot('../../../resources/js/components/ai/assistant-context-panel.tsx'),
    'utf8',
);
const financeOverview = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/personal-finance/index.tsx',
    ),
    'utf8',
);
const financeTransactions = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/personal-finance/transactions/index.tsx',
    ),
    'utf8',
);
const financeReports = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/personal-finance/reports/index.tsx',
    ),
    'utf8',
);
const financeAccounts = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/personal-finance/accounts/index.tsx',
    ),
    'utf8',
);
const financeBudgets = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/personal-finance/budgets/index.tsx',
    ),
    'utf8',
);
const financeGoals = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/personal-finance/goals/index.tsx',
    ),
    'utf8',
);
const financeRecurring = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/personal-finance/recurring/index.tsx',
    ),
    'utf8',
);
const financeCalendar = readFileSync(
    fromRoot(
        '../../../resources/js/pages/verticals/personal-finance/calendar/index.tsx',
    ),
    'utf8',
);
const growthDashboardPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/dashboard.tsx'),
    'utf8',
);
const growthLeadsPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/leads/index.tsx'),
    'utf8',
);
const growthPlansPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/plans/index.tsx'),
    'utf8',
);
const growthCampaignsPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/campaigns/index.tsx'),
    'utf8',
);
const growthContentPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/content/index.tsx'),
    'utf8',
);
const growthIndustriesPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/industries/index.tsx'),
    'utf8',
);
const growthExperimentsPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/experiments/index.tsx'),
    'utf8',
);
const growthDemosPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/demos/index.tsx'),
    'utf8',
);
const growthAgentPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/agent/index.tsx'),
    'utf8',
);
const growthMediaPage = readFileSync(
    fromRoot('../../../resources/js/pages/admin/growth/media/index.tsx'),
    'utf8',
);
const workspacePage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/index.tsx'),
    'utf8',
);
const workspaceMembersPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/members/index.tsx'),
    'utf8',
);
const tenantMembersPage = readFileSync(
    fromRoot('../../../resources/js/pages/tenancy/members/index.tsx'),
    'utf8',
);
const accountProfilePage = readFileSync(
    fromRoot('../../../resources/js/pages/settings/profile.tsx'),
    'utf8',
);
const accountSecurityPage = readFileSync(
    fromRoot('../../../resources/js/pages/settings/security.tsx'),
    'utf8',
);
const announcementInboxPage = readFileSync(
    fromRoot('../../../resources/js/pages/announcements/index.tsx'),
    'utf8',
);
const notificationSettingsPage = readFileSync(
    fromRoot('../../../resources/js/pages/settings/notifications.tsx'),
    'utf8',
);
const accountPrivacyPage = readFileSync(
    fromRoot('../../../resources/js/pages/settings/privacy.tsx'),
    'utf8',
);
const branchIndexPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/branches/index.tsx'),
    'utf8',
);
const workspaceBrandingPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/branding/edit.tsx'),
    'utf8',
);
const workspaceIndustryPacksPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/industry-packs/index.tsx'),
    'utf8',
);
const workspaceOrganizationController = readFileSync(
    fromRoot(
        '../../../app/Http/Controllers/Workspaces/ShowWorkspaceOrganizationController.php',
    ),
    'utf8',
);
const workspaceSettingsController = readFileSync(
    fromRoot(
        '../../../app/Http/Controllers/Workspaces/WorkspaceSettingsController.php',
    ),
    'utf8',
);
const workspaceSettingsPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/settings/edit.tsx'),
    'utf8',
);
const workspaceOrganizationPage = readFileSync(
    fromRoot('../../../resources/js/pages/workspaces/organization/edit.tsx'),
    'utf8',
);
const organizationSection = readFileSync(
    fromRoot(
        '../../../resources/js/components/workspaces/core/OrganizationSection.tsx',
    ),
    'utf8',
);
const branchMembersPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/branches/members/index.tsx',
    ),
    'utf8',
);
const branchTransfersPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/branches/transfers/index.tsx',
    ),
    'utf8',
);
const branchReportsPage = readFileSync(
    fromRoot(
        '../../../resources/js/pages/workspaces/branches/reports/index.tsx',
    ),
    'utf8',
);
const adminDashboard = readFileSync(
    fromRoot('../../../resources/js/pages/admin/dashboard.tsx'),
    'utf8',
);
const featureDiscovery = readFileSync(
    fromRoot('../../../resources/js/pages/features/index.tsx'),
    'utf8',
);
const webRoutes = readFileSync(fromRoot('../../../routes/web.php'), 'utf8');
const payrollRoutes = readFileSync(
    fromRoot('../../../routes/payroll.php'),
    'utf8',
);
const projectRoutes = readFileSync(
    fromRoot('../../../routes/projects.php'),
    'utf8',
);
const manufacturingRoutes = readFileSync(
    fromRoot('../../../routes/manufacturing.php'),
    'utf8',
);
const operationsRoutes = readFileSync(
    fromRoot('../../../routes/operations.php'),
    'utf8',
);
const businessFinanceRoutes = readFileSync(
    fromRoot('../../../routes/business-finance.php'),
    'utf8',
);
const verticalReportsRoutes = readFileSync(
    fromRoot('../../../routes/vertical-reports.php'),
    'utf8',
);
const sharedOperationsController = readFileSync(
    fromRoot(
        '../../../app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    ),
    'utf8',
);
const restaurantRoutes = readFileSync(
    fromRoot('../../../routes/restaurant.php'),
    'utf8',
);
const hospitalityRoutes = readFileSync(
    fromRoot('../../../routes/hospitality.php'),
    'utf8',
);
const gamingRoutes = readFileSync(
    fromRoot('../../../routes/gaming.php'),
    'utf8',
);
const loyaltyRoutes = readFileSync(
    fromRoot('../../../routes/loyalty.php'),
    'utf8',
);

const supportedLocales = ['fa', 'en', 'zh', 'fr', 'ru'];
const guideIds = [
    'dashboard',
    'appearance',
    'assistant',
    'account',
    'finance',
    'cash-register',
    'pos',
    'purchasing',
    'gaming',
    'hospitality',
    'manufacturing',
    'operations',
    'procurement',
    'restaurant',
    'store',
    'workspace',
    'admin',
    'general',
    'notifications',
    'announcements',
];

void test('guided Spotlight URLs correspond to Laravel GET index and detail routes', () => {
    for (const route of [
        "Route::get('/workspaces',",
        "Route::get('/workspaces/{workspace}/members'",
        "Route::get('/branches/{branch}/members'",
        "Route::get('/branches/{branch}/transfers'",
        "Route::get('/workspaces/{workspace}/branch-reports'",
        "Route::get('/workspaces/{workspace}/branches'",
        "Route::get('/workspaces/{workspace}/financial-accounts'",
        "Route::get('/workspaces/{workspace}/financial-reports'",
        "Route::get('/announcements'",
    ]) {
        assert.ok(
            webRoutes.includes(route),
            'Missing Laravel GET route: ' + route,
        );
    }

    assert.ok(
        payrollRoutes.includes("->prefix('/workspaces/{workspace}/payroll')") &&
            payrollRoutes.includes(
                "Route::get('/', [WorkspacePayrollController::class, 'index'])",
            ),
        'Payroll Spotlight must map to the actual index GET route',
    );
    assert.ok(
        projectRoutes.includes(
            "Route::get('/', [ProjectAccountingController::class, 'index'])",
        ) &&
            projectRoutes.includes(
                "Route::get('/{project}', [ProjectAccountingController::class, 'dashboard'])",
            ) &&
            projectRoutes.includes("->whereNumber('project')"),
        'Project directory/detail Spotlight must follow the numeric Laravel route binding',
    );
    assert.ok(
        manufacturingRoutes.includes(
            "->prefix('workspaces/{workspace}/manufacturing')",
        ) &&
            manufacturingRoutes.includes(
                "Route::get('/', [ManufacturingController::class, 'index'])",
            ) &&
            manufacturingRoutes.includes(
                "Route::get('/orders/{order}', [ManufacturingController::class, 'showOrder'])",
            ) &&
            manufacturingRoutes.includes("->whereNumber('order')"),
        'Manufacturing index and order Spotlights must match real tenant-scoped GET routes',
    );

    assert.ok(
        operationsRoutes.includes(
            "Route::post('/pos/sales/{order}/post', [SharedOperationsController::class, 'postPosSale'])",
        ),
        'POS finalization Spotlight must match the existing financial posting endpoint',
    );
    assert.ok(
        operationsRoutes.includes(
            "Route::post('/purchasing', [SharedOperationsController::class, 'createPurchase'])",
        ) &&
            operationsRoutes.includes(
                "Route::post('/purchasing/{order}/receipts', [SharedOperationsController::class, 'receivePurchase'])",
            ) &&
            operationsRoutes.includes(
                "Route::post('/purchasing/{order}/returns', [SharedOperationsController::class, 'returnPurchase'])",
            ),
        'Purchasing Spotlight must match the existing draft, receipt and return endpoints',
    );
    assert.ok(
        operationsRoutes.includes(
            "->prefix('/workspaces/{workspace}/operations')",
        ) &&
            operationsRoutes.includes("->prefix('/procurement')") &&
            operationsRoutes.includes(
                "Route::get('/', [WorkspaceProcurementController::class, 'index'])",
            ),
        'Procurement Spotlight must match the existing operations module GET page',
    );
    assert.ok(
        operationsRoutes.includes(
            "->where('section', 'catalog|inventory|purchasing|sales|cash-register|pos')",
        ),
        'Cash-register page must remain within the actual workspace route whitelist',
    );
    assert.ok(
        verticalReportsRoutes.includes(
            "->get('/workspaces/{workspace}/store/reports', [VerticalOperationalReportController::class, 'store'])",
        ) &&
            verticalReportsRoutes.includes(
                "->get('/workspaces/{workspace}/branches/{branch}/restaurant/reports', [VerticalOperationalReportController::class, 'restaurant'])",
            ) &&
            verticalReportsRoutes.includes(
                "->get('/workspaces/{workspace}/branches/{branch}/gaming/reports', [VerticalOperationalReportController::class, 'gaming'])",
            ) &&
            verticalReportsRoutes.includes(
                "->get('/workspaces/{workspace}/branches/{branch}/hospitality/reports', [VerticalOperationalReportController::class, 'hospitality'])",
            ),
        'Store, restaurant, gaming and hospitality report Spotlights must match their real tenant/branch GET routes',
    );
    assert.ok(
        businessFinanceRoutes.includes(
            "->prefix('/workspaces/{workspace}/store')",
        ) &&
            businessFinanceRoutes.includes(
                "Route::get('/purchase-payments', [BusinessFinancialIntegrationController::class, 'purchasePayments'])",
            ) &&
            businessFinanceRoutes.includes(
                "Route::post('/purchases/{order}/payments', [BusinessFinancialIntegrationController::class, 'recordPurchasePayment'])",
            ),
        'Store purchase payments Spotlight must match the existing GET page and POST payment action',
    );
    assert.ok(
        operationsRoutes.includes(
            "->prefix('/workspaces/{workspace}/store')",
        ) &&
            operationsRoutes.includes(
                "Route::get('/{page?}', [SharedOperationsController::class, 'storePage'])",
            ),
        'Store guide must map to the real workspace store GET route',
    );
    assert.ok(
        restaurantRoutes.includes(
            "->prefix('/workspaces/{workspace}/branches/{branch}/restaurant')",
        ) &&
            restaurantRoutes.includes(
                "Route::get('/', [RestaurantController::class, 'show'])",
            ),
        'Restaurant guide must map to the branch-scoped GET dashboard',
    );
    assert.ok(
        hospitalityRoutes.includes(
            "->prefix('/workspaces/{workspace}/branches/{branch}/hospitality')",
        ) &&
            hospitalityRoutes.includes(
                "Route::get('/', [HospitalityController::class, 'show'])",
            ),
        'Hospitality guide must map to the branch-scoped GET dashboard',
    );
    assert.ok(
        gamingRoutes.includes(
            "->prefix('/workspaces/{workspace}/branches/{branch}/gaming')",
        ) &&
            gamingRoutes.includes(
                "Route::get('/', [GamingCenterController::class, 'show'])",
            ),
        'Gaming guide must map to the branch-scoped GET dashboard',
    );
    assert.ok(
        restaurantRoutes.includes(
            "Route::get('/orders', [RestaurantController::class, 'ordersPage'])",
        ) &&
            restaurantRoutes.includes(
                "Route::get('/reservations', [RestaurantController::class, 'reservationsPage'])",
            ),
        'Restaurant order and reservation Spotlights must match dedicated GET routes',
    );
    assert.ok(
        hospitalityRoutes.includes(
            "Route::get('/reservations/new', [HospitalityController::class, 'reservationWizardPage'])",
        ),
        'Hospitality reservation wizard Spotlight must match its dedicated GET route',
    );
    assert.ok(
        gamingRoutes.includes(
            "Route::get('/reservations', [GamingCenterController::class, 'reservationsPage'])",
        ) &&
            gamingRoutes.includes(
                "Route::get('/waitlist', [GamingCenterController::class, 'waitlistPage'])",
            ),
        'Gaming reservations and waitlist Spotlights must match dedicated GET routes',
    );
    assert.ok(
        operationsRoutes.includes(
            "->prefix('/workspaces/{workspace}/store')",
        ) &&
            operationsRoutes.includes(
                "Route::get('/{page?}', [SharedOperationsController::class, 'storePage'])",
            ),
        'Store overview Spotlight must match the workspace store entry route',
    );
    assert.ok(
        operationsRoutes.includes(
            "->prefix('/workspaces/{workspace}/store')",
        ) &&
            operationsRoutes.includes(
                "Route::get('/{page?}', [SharedOperationsController::class, 'storePage'])",
            ) &&
            operationsRoutes.includes(
                "->where('page', 'overview|products|inventory|purchases|sales|returns|orders|customers|suppliers')",
            ),
        'Store index and section pages must match the workspace route and page whitelist',
    );
    for (const [page, component, section] of [
        ['products', 'verticals/store/live/products/index', 'catalog'],
        ['inventory', 'verticals/store/live/inventory/index', 'inventory'],
        ['purchases', 'verticals/store/live/purchases/index', 'purchasing'],
        ['sales', 'verticals/store/live/sales/index', 'pos'],
        ['returns', 'verticals/store/live/sales/index', 'sales'],
        ['orders', 'verticals/store/live/orders/index', 'sales'],
        ['customers', 'verticals/store/live/customers/index', 'parties'],
        ['suppliers', 'verticals/store/live/suppliers/index', 'parties'],
    ]) {
        assert.ok(
            sharedOperationsController.includes(
                "'" +
                    page +
                    "' => ['component' => '" +
                    component +
                    "', 'section' => '" +
                    section +
                    "']",
            ),
            'Store page ' +
                page +
                ' must resolve to its intended Operations section',
        );
    }

    assert.ok(
        restaurantRoutes.includes(
            "->prefix('/workspaces/{workspace}/branches/{branch}/restaurant')",
        ) &&
            restaurantRoutes.includes(
                "Route::get('/', [RestaurantController::class, 'show'])",
            ),
        'Restaurant overview Spotlight must match the branch entry GET route',
    );
    assert.ok(
        restaurantRoutes.includes(
            "Route::get('/menu', [RestaurantController::class, 'menuPage'])",
        ) &&
            restaurantRoutes.includes(
                "Route::get('/floor', [RestaurantController::class, 'floorPage'])",
            ) &&
            restaurantRoutes.includes(
                "Route::get('/billing', [RestaurantController::class, 'billingPage'])",
            ),
        'Restaurant menu, floor and billing Spotlights must match dedicated GET routes',
    );
    assert.ok(
        hospitalityRoutes.includes(
            "->prefix('/workspaces/{workspace}/branches/{branch}/hospitality')",
        ) &&
            hospitalityRoutes.includes(
                "Route::get('/', [HospitalityController::class, 'show'])",
            ),
        'Hospitality overview Spotlight must match the branch entry GET route',
    );
    assert.ok(
        hospitalityRoutes.includes(
            "Route::get('/reservations', [HospitalityController::class, 'reservationsPage'])",
        ) &&
            hospitalityRoutes.includes(
                "Route::get('/folio', [HospitalityController::class, 'folioPage'])",
            ) &&
            hospitalityRoutes.includes(
                "Route::get('/housekeeping', [HospitalityController::class, 'housekeepingPage'])",
            ),
        'Hospitality reservations, folio and housekeeping Spotlights must match GET routes',
    );
    assert.ok(
        gamingRoutes.includes(
            "->prefix('/workspaces/{workspace}/branches/{branch}/gaming')",
        ) &&
            gamingRoutes.includes(
                "Route::get('/', [GamingCenterController::class, 'show'])",
            ),
        'Gaming overview Spotlight must match the branch entry GET route',
    );
    assert.ok(
        gamingRoutes.includes(
            "Route::get('/tariffs', [GamingCenterController::class, 'tariffsPage'])",
        ) &&
            gamingRoutes.includes(
                "Route::get('/stations', [GamingCenterController::class, 'stationsPage'])",
            ) &&
            gamingRoutes.includes(
                "Route::get('/sessions', [GamingCenterController::class, 'sessionsPage'])",
            ),
        'Gaming tariffs, stations and sessions Spotlights must match GET routes',
    );
    assert.ok(
        loyaltyRoutes.includes("->prefix('/workspaces/{workspace}/loyalty')") &&
            loyaltyRoutes.includes(
                "Route::get('/', [LoyaltyController::class, 'index'])",
            ) &&
            loyaltyRoutes.includes(
                "Route::get('/members/{membership}', [LoyaltyController::class, 'member'])",
            ),
        'Loyalty index and member Spotlights must match the real workspace GET routes',
    );
});

void test('contextual guides cover the main Lenya workspace contexts', () => {
    for (const id of guideIds) {
        assert.ok(contextualHelpRoutes.includes("return '" + id + "'"));
        assert.ok(preferenceService.includes("'" + id + "'"));
    }

    assert.match(
        announcementInboxPage,
        /(?:data-lenya-tour-target|dataTourTarget)="announcements-overview"/,
    );
    assert.match(
        announcementInboxPage,
        /(?:data-lenya-tour-target|dataTourTarget)="announcements-inbox"/,
    );
    assert.match(guide, /canCreate:\s*props\.canCreate/);
    assert.ok(
        contextualHelpRoutes.includes(
            '/^\\/settings\\/notifications(?:\\/|$)/',
        ),
    );
    assert.ok(contextualHelpRoutes.includes('/^\\/announcements(?:\\/|$)/'));
});

void test('contextual-help guides match complete route segments and isolate account Spotlights', async () => {
    const transpiled = ts.transpileModule(contextualHelpRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(transpiled.outputText).toString('base64');
    const {
        normalizeContextualHelpPath,
        resolveContextualHelpAccountSpotlightTargets,
        resolveContextualHelpGuide,
    } = await import(moduleUrl);

    const guideCases = [
        ['/dashboard?tab=activity', 'dashboard'],
        ['/dashboard/activity', 'dashboard'],
        ['/settings/appearance', 'appearance'],
        ['/settings/appearance/palette', 'appearance'],
        ['/settings/appearance-extra', 'general'],
        ['/settings/notifications/options', 'notifications'],
        ['/settings/notification-preferences', 'general'],
        ['/announcements/42', 'announcements'],
        ['/personal-account/privacy', 'account'],
        ['/settings/profile', 'account'],
        ['/settings/security/password', 'account'],
        ['/settings/security-archive', 'general'],
        ['/settings/privacy/exports', 'account'],
        ['/settings/privacy-tools', 'general'],
        ['/ai/chat', 'assistant'],
        ['/ai-tools', 'general'],
        ['/assistant/voice', 'assistant'],
        ['/assistant-tools', 'general'],
        ['/personal-finance/transactions', 'finance'],
        ['/personal-finance-archive', 'general'],
        ['/admin/growth', 'admin'],
        ['/administrator', 'general'],
        ['/tenant/members', 'workspace'],
        ['/tenant-tools', 'general'],
        ['/workspace/ownership', 'workspace'],
        ['/workspace-ownership-transfers/7', 'workspace'],
        ['/workspaces/12/projects', 'workspace'],
        ['/workspaces/12/store', 'store'],
        ['/workspaces/12/store/products', 'store'],
        ['/workspaces/12/store/inventory', 'store'],
        ['/workspaces/12/store/reports', 'store'],
        ['/workspaces/12/store/purchase-payments', 'store'],
        ['/workspaces/12/storefront', 'workspace'],
        ['/workspaces/12/branches/3/restaurant', 'restaurant'],
        ['/workspaces/12/branches/3/restaurant/reports', 'restaurant'],
        ['/workspaces/12/branches/3/restaurant?tab=floor', 'restaurant'],
        ['/workspaces/12/branches/3/restaurant/menu', 'restaurant'],
        ['/workspaces/12/branches/3/restaurant/floor', 'restaurant'],
        ['/workspaces/12/branches/3/restaurant/billing', 'restaurant'],
        ['/workspaces/12/branches/3/restaurant/reports', 'restaurant'],
        [
            '/workspaces/12/branches/3/restaurant/menu/items/42/recipe/preview',
            'workspace',
        ],
        ['/workspaces/12/branches/3/restaurant-extra', 'workspace'],
        ['/workspaces/12/branches/3/hospitality', 'hospitality'],
        ['/workspaces/12/branches/3/hospitality/reports', 'hospitality'],
        ['/workspaces/12/branches/3/hospitality/folio', 'hospitality'],
        ['/workspaces/12/branches/3/hospitality/reservations', 'hospitality'],
        ['/workspaces/12/branches/3/hospitality/housekeeping', 'hospitality'],
        ['/workspaces/12/branches/3/hospitality/reports', 'hospitality'],
        ['/workspaces/12/branches/3/gaming', 'gaming'],
        ['/workspaces/12/branches/3/gaming/reports', 'gaming'],
        ['/workspaces/12/branches/3/gaming/sessions', 'gaming'],
        ['/workspaces/12/branches/3/gaming/reports', 'gaming'],
        ['/workspaces/12/branches/3/restaurant/orders', 'restaurant'],
        ['/workspaces/12/branches/3/restaurant/reservations', 'restaurant'],
        [
            '/workspaces/12/branches/3/hospitality/reservations/new',
            'hospitality',
        ],
        ['/workspaces/12/branches/3/gaming/reservations', 'gaming'],
        ['/workspaces/12/branches/3/gaming/waitlist', 'gaming'],
        ['/workspaces/12/branches/3/restaurant/orders/42', 'workspace'],
        ['/workspaces/12/branches/3/restaurant/reservations/42', 'workspace'],
        [
            '/workspaces/12/branches/3/hospitality/reservations/new/step/2',
            'workspace',
        ],
        ['/workspaces/12/branches/3/gaming/reservations/42', 'workspace'],
        ['/workspaces/12/branches/3/gaming/waitlist/42', 'workspace'],
        ['/workspaces/12/branches/3/gaming/tariffs', 'gaming'],
        ['/workspaces/12/branches/3/gaming/stations', 'gaming'],
        ['/workspaces/12/branches/3/gaming/sessions/42', 'workspace'],
        ['/workspaces/12/manufacturing', 'manufacturing'],
        ['/workspaces/12/manufacturing/orders/42', 'manufacturing'],
        ['/workspaces/12/manufacturing-archive', 'workspace'],
        ['/workspaces/12/operations', 'operations'],
        ['/workspaces/12/operations/purchasing', 'purchasing'],
        ['/workspaces/12/operations/purchasing/orders/42', 'operations'],
        ['/workspaces/12/operations/procurement', 'procurement'],
        ['/workspaces/12/operations/cash-register', 'cash-register'],
        ['/workspaces/12/operations/pos', 'pos'],
        ['/workspaces/12/operations/pos/sales/42', 'operations'],
        ['/workspaces/12/operations/cash-register/shifts/42', 'operations'],
        ['/workspaces/12/operations-archive', 'workspace'],
        ['/workspaces-archive', 'general'],
        ['/branches/3', 'workspace'],
        ['/branching', 'general'],
        ['/organizations/12', 'workspace'],
        ['/organization-tools', 'general'],
        ['/invitations/secure-token', 'workspace'],
        ['/invitation-tools', 'general'],
        ['/projects/12', 'workspace'],
        ['/projector', 'general'],
        ['/unmapped', 'general'],
    ];

    for (const [path, expected] of guideCases) {
        assert.equal(
            resolveContextualHelpGuide(path),
            expected,
            'Incorrect guide for ' + path,
        );
    }

    assert.equal(
        normalizeContextualHelpPath('/settings/security///?tab=sessions'),
        '/settings/security',
    );
    assert.deepEqual(
        resolveContextualHelpAccountSpotlightTargets(
            '/settings/security/sessions',
        ),
        [
            'account-security-password',
            'account-security-sessions',
            'account-security-methods',
        ],
    );
    assert.deepEqual(
        resolveContextualHelpAccountSpotlightTargets(
            '/settings/privacy/exports',
        ),
        [
            'account-privacy-consent',
            'account-privacy-export',
            'account-privacy-account-links',
        ],
    );
    assert.deepEqual(
        resolveContextualHelpAccountSpotlightTargets('/settings/security-old'),
        [
            'account-profile-form',
            'account-profile-fields',
            'account-profile-save',
        ],
        'Security-like routes must not inherit the security tour',
    );
});

void test('every contextual guide and control is translated in all supported locales', () => {
    const requiredCommonKeys = [
        'button',
        'openAria',
        'tipsHeading',
        'tourHeading',
        'progressAria',
        'stepCount',
        'previous',
        'next',
        'finish',
        'dismissAuto',
        'learningCenter',
        'relatedGuide',
        'spotlightAction',
        'spotlightStarted',
        'spotlightUnavailable',
        'saved',
        'local',
        'saving',
    ];
    const requiredGuideSuffixes = [
        'title',
        'description',
        'tips',
        'step.1.title',
        'step.1.description',
        'step.2.title',
        'step.2.description',
        'step.3.title',
        'step.3.description',
    ];

    for (const key of requiredCommonKeys) {
        const occurrences =
            localeMessages.split("'contextualHelp." + key + "':").length - 1;
        assert.equal(
            occurrences,
            supportedLocales.length,
            'Expected contextualHelp.' + key + ' in every supported locale',
        );
    }

    for (const id of guideIds) {
        for (const suffix of requiredGuideSuffixes) {
            const key = 'contextualHelp.' + id + '.' + suffix;
            const occurrences =
                localeMessages.split("'" + key + "':").length - 1;
            assert.equal(
                occurrences,
                supportedLocales.length,
                'Expected ' + key + ' in every supported locale',
            );
        }
    }

    for (const suffix of ['title', 'description']) {
        const key = 'contextualHelp.workspace.step.4.' + suffix;
        const occurrences = localeMessages.split("'" + key + "':").length - 1;
        assert.equal(
            occurrences,
            supportedLocales.length,
            'Expected ' + key + ' in every supported locale',
        );
    }

    for (const id of ['procurement', 'cash-register', 'pos', 'purchasing']) {
        for (const suffix of ['title', 'description']) {
            const key = 'contextualHelp.' + id + '.step.4.' + suffix;
            const occurrences =
                localeMessages.split("'" + key + "':").length - 1;
            assert.equal(
                occurrences,
                supportedLocales.length,
                'Expected ' + key + ' in every supported locale',
            );
        }
    }

    for (const key of [
        'operations.pos.priceListHint',
        'operations.pos.receivingAccountHint',
    ]) {
        const occurrences = localeMessages.split("'" + key + "':").length - 1;
        assert.equal(
            occurrences,
            supportedLocales.length,
            'Expected ' + key + ' in every supported locale',
        );
    }
    assert.match(
        operationsLivePage,
        /translate\(\s*locale,\s*'operations\.pos\.priceListHint',?\s*\)/,
    );
    assert.match(
        operationsLivePage,
        /translate\(\s*locale,\s*'operations\.pos\.receivingAccountHint',?\s*\)/,
        'POS price-list and receiving-account guidance must use localized inline copy',
    );

    assert.ok(
        operationsLivePage.includes('id="pos-finalization-account-hint"') &&
            operationsLivePage.includes(
                'describedBy="pos-finalization-account-hint"',
            ),
        'The POS receiving-account selector must announce its localized guidance note',
    );

    for (const key of [
        'operations.purchasing.draftHint',
        'operations.purchasing.receiptHint',
        'operations.purchasing.returnHint',
        'operations.inventory.adjustmentHint',
        'operations.inventory.transferHint',
        'operations.inventory.stocktakeHint',
        'operations.sales.draftHint',
        'operations.sales.postHint',
        'operations.sales.returnHint',
    ]) {
        assert.equal(
            localeMessages.split("'" + key + "':").length - 1,
            supportedLocales.length,
            'Expected ' + key + ' in every supported locale',
        );
        const escapedKey = key.replace(/\./g, '\\.');
        assert.match(
            operationsLivePage,
            new RegExp(
                "translate\\(\\s*locale,\\s*'" + escapedKey + "',?\\s*\\)",
            ),
            key + ' must be rendered as localized inline operations guidance',
        );
    }

    assert.match(guide, /normalizeLocale\(props\.locale\)/);
    assert.match(guide, /localeDirection\(locale\)/);
    assert.match(guide, /translate\(locale, guideKey/);
    assert.match(guide, /side=\{direction === 'rtl' \? 'right' : 'left'\}/);
    assert.doesNotMatch(guide, /[\u0600-\u06FF]/);
});

void test('Standalone weight edit forms expose localized row-scoped accessible guidance', () => {
    const key = 'operations.order.weightEditHint';

    assert.equal(
        localeMessages.split("'" + key + "':").length - 1,
        supportedLocales.length,
        key + ' must exist in every supported locale',
    );
    assert.equal(
        operationsLivePage.split("'" + key + "'").length - 1,
        1,
        key + ' must render exactly once in the reusable weight edit form',
    );
    assert.ok(
        operationsLivePage.includes('id={`weight-edit-${item.id}-guidance`}'),
        'Every weight edit card must have a row-scoped guidance note',
    );

    const references =
        operationsLivePage.match(
            /describedBy=\{\s*`weight-edit-\$\{item\.id\}-guidance`\s*\}/g,
        ) ?? [];
    assert.equal(
        references.length,
        5,
        'Method, unit, gross, tare and net controls must announce weight guidance',
    );

    for (const suffix of ['method', 'unit', 'gross', 'tare', 'net']) {
        assert.ok(
            operationsLivePage.includes(
                'id={`weight-edit-${item.id}-' + suffix + '`}',
            ),
            'Expected the row-scoped weight ' + suffix + ' control ID',
        );
    }

    for (const field of [
        'weight_method',
        'weight_unit',
        'gross_weight',
        'tare_weight',
        'net_weight',
    ]) {
        assert.ok(
            operationsLivePage.includes('weightValidation.errors.' + field),
            'Existing validation feedback must remain available for ' + field,
        );
    }

    assert.ok(
        operationsLivePage.includes('weightValidation.validate()'),
        'Weight edits must continue validating before submission',
    );
});

void test('Purchase, sales and POS order drafts provide localized accessible header and line guidance', () => {
    const keys = ['operations.order.headerHint', 'operations.order.lineHint'];

    for (const key of keys) {
        assert.equal(
            localeMessages.split("'" + key + "':").length - 1,
            supportedLocales.length,
            key + ' must exist in every supported locale',
        );
        assert.equal(
            operationsLivePage.split("'" + key + "'").length - 1,
            1,
            key + ' must be rendered exactly once in the shared order form',
        );
    }

    assert.ok(
        operationsLivePage.includes('id="operations-order-header-guidance"'),
        'Expected the order header note',
    );
    assert.equal(
        operationsLivePage.split(
            'describedBy="operations-order-header-guidance"',
        ).length - 1,
        4,
        'Party, warehouse, currency and POS price-list controls must announce the header note',
    );
    assert.ok(
        operationsLivePage.includes('id="operations-order-price-list"'),
        'The POS price-list selector must have a stable accessible ID',
    );
    assert.ok(
        operationsLivePage.includes("id={'order-' + index + '-line-guidance'}"),
        'Each dynamic line must render its own guidance note',
    );
    const lineGuidanceReferences =
        operationsLivePage.match(
            /describedBy=\{\s*'order-'\s*\+\s*index\s*\+\s*'-line-guidance'\s*\}/g,
        ) ?? [];
    assert.equal(
        lineGuidanceReferences.length,
        9,
        'Product, unit, quantity, price and all weight controls must announce line guidance',
    );
    assert.ok(
        operationsLivePage.includes('locale={locale}'),
        'The shared line editor must receive the current workspace locale',
    );
});

void test('Purchase receipt and purchase/sales returns expose accessible localized guidance', () => {
    const keys = [
        'operations.purchasing.receiptHint',
        'operations.purchasing.returnHint',
        'operations.sales.returnHint',
    ];

    for (const key of keys) {
        assert.equal(
            localeMessages.split("'" + key + "':").length - 1,
            supportedLocales.length,
            key + ' must exist in every supported locale',
        );
        assert.equal(
            operationsLivePage.split("'" + key + "'").length - 1,
            1,
            key + ' must render once in its related form',
        );
    }

    assert.ok(
        operationsLivePage.includes(
            'id={`purchase-receipt-${row.id}-guidance`}',
        ),
    );
    assert.equal(
        operationsLivePage.split(
            'describedBy={`purchase-receipt-${row.id}-guidance`}',
        ).length - 1,
        6,
        'All six receipt weight and quantity controls must announce the receipt note',
    );

    for (const [kind, fieldCount] of [
        ['purchase-return', 5],
        ['sale-return', 5],
    ]) {
        assert.ok(
            operationsLivePage.includes(
                'id={`' + kind + '-${row.id}-guidance`}',
            ),
            'Expected the row-scoped ' + kind + ' guidance note',
        );
        assert.equal(
            operationsLivePage.split('`' + kind + '-${row.id}-guidance`')
                .length - 1,
            fieldCount + 1,
            'The note must be referenced by each quantity/refund/account/category/reason field',
        );
    }

    for (const errorId of [
        'purchase-return-${row.id}-refund-amount-error',
        'purchase-return-${row.id}-account-error',
        'purchase-return-${row.id}-category-error',
        'purchase-return-${row.id}-reason-error',
        'sale-return-${row.id}-refund-amount-error',
        'sale-return-${row.id}-account-error',
        'sale-return-${row.id}-category-error',
        'sale-return-${row.id}-reason-error',
    ]) {
        assert.ok(
            operationsLivePage.includes(errorId),
            'Existing validation error ID must be preserved: ' + errorId,
        );
    }
});

void test('Inventory adjustment, transfer and stocktake guidance is accessible on every control', () => {
    const forms = [
        {
            key: 'operations.inventory.adjustmentHint',
            note: 'inventory-adjustment-guidance',
            linkCount: 9,
            links: [
                'inventory-adjustment-product',
                'inventory-adjustment-warehouse',
                'inventory-adjustment-direction',
                'inventory-adjustment-opening-valuation',
                'inventory-adjustment-unit',
                'inventory-adjustment-quantity',
                'inventory-adjustment-unit-cost',
                'inventory-adjustment-currency',
                'inventory-adjustment-reason',
            ],
        },
        {
            key: 'operations.inventory.transferHint',
            note: 'inventory-transfer-guidance',
            linkCount: 6,
            links: [
                'inventory-transfer-product',
                'inventory-transfer-source-warehouse',
                'inventory-transfer-destination-warehouse',
                'inventory-transfer-unit',
                'inventory-transfer-quantity',
                'inventory-transfer-reason',
            ],
        },
        {
            key: 'operations.inventory.stocktakeHint',
            note: 'inventory-stocktake-guidance',
            linkCount: 6,
            links: ['stocktake-warehouse', 'stocktake-reason'],
        },
    ];

    for (const form of forms) {
        assert.equal(
            localeMessages.split("'" + form.key + "':").length - 1,
            supportedLocales.length,
            form.key + ' must exist in every supported locale',
        );
        assert.equal(
            operationsLivePage.split("'" + form.key + "'").length - 1,
            1,
            form.key + ' must render one note',
        );
        assert.ok(
            operationsLivePage.includes('id="' + form.note + '"'),
            'Expected the ' + form.note + ' note',
        );
        assert.equal(
            operationsLivePage.split('describedBy="' + form.note + '"').length -
                1,
            form.linkCount,
            'Every fixed and dynamic control must announce ' + form.note,
        );
        for (const link of form.links) {
            assert.equal(
                operationsLivePage.split('id="' + link + '"').length - 1,
                1,
                'Expected a unique control ID: ' + link,
            );
        }
    }

    for (const suffix of ['product', 'unit', 'quantity', 'note']) {
        assert.match(
            operationsLivePage,
            new RegExp(
                "id=\\{\\s*'stocktake-'\\s*\\+\\s*index\\s*\\+\\s*'-" +
                    suffix +
                    "'\\s*\\}",
            ),
            'Every stocktake row must have a stable ' + suffix + ' control ID',
        );
    }
});

void test('Catalog unit and product-specific conversion forms expose localized accessible guidance', () => {
    const forms = [
        {
            key: 'operations.catalog.unitFormHint',
            note: 'operations-catalog-unit-guidance',
            fieldCount: 6,
            fields: [
                'catalog-unit-name',
                'catalog-unit-symbol',
                'catalog-unit-category',
                'catalog-unit-factor',
                'catalog-unit-ucum',
                'catalog-unit-description',
            ],
        },
        {
            key: 'operations.catalog.conversionFormHint',
            note: 'operations-catalog-conversion-guidance',
            fieldCount: 4,
            fields: [
                'catalog-conversion-product',
                'catalog-conversion-from-unit',
                'catalog-conversion-purpose',
                'catalog-conversion-factor',
            ],
        },
    ];

    for (const form of forms) {
        assert.equal(
            localeMessages.split("'" + form.key + "':").length - 1,
            supportedLocales.length,
            form.key + ' must exist in every supported locale',
        );
        assert.equal(
            operationsLivePage.split("'" + form.key + "'").length - 1,
            1,
            form.key + ' must render exactly once',
        );
        assert.ok(
            operationsLivePage.includes('id="' + form.note + '"'),
            'Expected the ' + form.note + ' note',
        );
        assert.equal(
            operationsLivePage.split('describedBy="' + form.note + '"').length -
                1,
            form.fieldCount,
            'Every form field must announce ' + form.note,
        );
        for (const field of form.fields) {
            assert.equal(
                operationsLivePage.split('id="' + field + '"').length - 1,
                1,
                'Expected a unique catalog field ID: ' + field,
            );
        }
    }
});

void test('Catalog product form provides localized type, unit, tracking and price guidance', () => {
    const key = 'operations.catalog.productFormHint';

    assert.equal(
        localeMessages.split("'" + key + "':").length - 1,
        supportedLocales.length,
        'Product guidance must exist in every supported locale',
    );
    assert.equal(
        operationsLivePage.split("'" + key + "'").length - 1,
        1,
        'The catalog product form must render one shared guidance note',
    );
    assert.ok(
        operationsLivePage.includes('id="catalog-product-guidance"'),
        'Expected the product guidance note to be rendered',
    );

    const describedFields = [
        'catalog-product-barcode',
        'catalog-product-name',
        'catalog-product-type',
        'catalog-product-unit',
        'catalog-product-category',
        'catalog-product-track-inventory',
    ];
    assert.equal(
        operationsLivePage.split('describedBy="catalog-product-guidance"')
            .length - 1,
        describedFields.length,
        'All six reusable product fields must announce the shared note',
    );
    for (const field of describedFields) {
        assert.ok(
            operationsLivePage.includes('id="' + field + '"'),
            'Expected product field ' + field,
        );
    }

    assert.equal(
        operationsLivePage.split("'catalog-product-guidance',").length - 1,
        2,
        'Both textareas must announce product guidance',
    );
    assert.ok(
        operationsLivePage.includes("'catalog-product-description-error'"),
        'Description validation errors must remain in aria-describedby',
    );
    assert.ok(
        operationsLivePage.includes("'catalog-product-attributes-error'"),
        'Attribute validation errors must remain in aria-describedby',
    );
});

void test('Warehouse create and edit fields expose localized branch and location guidance', () => {
    const key = 'operations.inventory.warehouseHint';

    assert.equal(
        localeMessages.split("'" + key + "':").length - 1,
        supportedLocales.length,
        'Warehouse guidance must exist in every supported locale',
    );
    assert.equal(
        operationsLivePage.split("'" + key + "'").length - 1,
        1,
        'The warehouse form must render one shared guidance note',
    );
    assert.ok(
        operationsLivePage.includes('id="inventory-warehouse-guidance"'),
        'Expected the warehouse guidance note to be rendered',
    );
    for (const field of [
        'inventory-warehouse-name',
        'inventory-warehouse-branch',
    ]) {
        assert.ok(
            operationsLivePage.includes('id="' + field + '"'),
            'Expected warehouse field ' + field,
        );
        assert.equal(
            operationsLivePage.split(
                'describedBy="inventory-warehouse-guidance"',
            ).length - 1,
            2,
            'Both warehouse fields must announce the shared guidance',
        );
    }
});

void test('Party create and edit forms expose localized accessible role guidance', () => {
    const key = 'operations.parties.formHint';

    assert.equal(
        localeMessages.split("'" + key + "':").length - 1,
        supportedLocales.length,
        'Party guidance must exist in every supported locale',
    );
    assert.equal(
        operationsLivePage.split("'" + key + "'").length - 1,
        2,
        'Create and edit forms must both render the localized guidance',
    );

    for (const [form, fields] of [
        [
            'operations-party-create-guidance',
            [
                'party-create-name',
                'party-create-type',
                'party-create-phone',
                'party-create-email',
            ],
        ],
        [
            'operations-party-edit-guidance',
            [
                'party-edit-name',
                'party-edit-type',
                'party-edit-phone',
                'party-edit-email',
            ],
        ],
    ]) {
        assert.ok(
            operationsLivePage.includes('id="' + form + '"'),
            'Expected the ' + form + ' note to be rendered',
        );
        assert.equal(
            operationsLivePage.split('describedBy="' + form + '"').length - 1,
            fields.length,
            'Every create/edit party field must announce its form guidance',
        );
        for (const field of fields) {
            assert.ok(
                operationsLivePage.includes('id="' + field + '"'),
                'Expected field ' + field,
            );
        }
    }
});

void test('Cash register guidance is localized and bound to its operational controls', () => {
    const hintKeys = [
        'operations.cash.openShiftHint',
        'operations.cash.movementHint',
        'operations.cash.closingHint',
    ];

    for (const key of hintKeys) {
        assert.equal(
            localeMessages.split("'" + key + "':").length - 1,
            supportedLocales.length,
            'Expected ' + key + ' in every supported locale',
        );
        assert.ok(
            operationsLivePage.includes("'" + key + "'"),
            key + ' must be rendered as localized inline guidance',
        );
    }

    assert.equal(
        operationsLivePage.split('describedBy="cash-open-shift-hint"').length -
            1,
        3,
        'Opening guidance must describe the account, branch and amount fields',
    );
    assert.equal(
        operationsLivePage.split('describedBy="cash-movement-hint"').length - 1,
        6,
        'Movement guidance must describe all six movement controls',
    );
    assert.ok(operationsLivePage.includes('id="cash-open-shift-hint"'));
    assert.ok(operationsLivePage.includes('id="cash-movement-hint"'));
    assert.ok(operationsLivePage.includes('id="cash-close-shift-hint"'));
    assert.ok(operationsLivePage.includes('aria-describedby={describedByIds}'));
    assert.ok(
        operationsLivePage.includes("'cash-close-shift-hint',"),
        'Closing amount must reference the shared note while retaining its dynamic error ID',
    );
});

void test('Procurement request form gives localized, accessible inline guidance', () => {
    const hintKeys = [
        'operations.procurement.draftHint',
        'operations.procurement.warehouseHint',
        'operations.procurement.budgetRequiredHint',
        'operations.procurement.budgetOptionalHint',
    ];

    for (const key of hintKeys) {
        assert.equal(
            localeMessages.split("'" + key + "':").length - 1,
            supportedLocales.length,
            'Expected ' + key + ' in every supported locale',
        );
        assert.match(
            procurementPage,
            new RegExp(
                "procurementHint\\(\\s*(?:'draftHint'|'warehouseHint'|'budgetRequiredHint'|'budgetOptionalHint')",
            ),
            'Procurement guidance must be rendered through the locale helper',
        );
    }

    assert.match(
        procurementPage,
        /normalizeLocale\(\s*\(usePage\(\)\.props as unknown as \{ locale\?: string \}\)\.locale/,
    );
    assert.match(
        procurementPage,
        /id="procurement-request-draft-guidance"[^>]*role="note"/,
    );
    assert.match(
        procurementPage,
        /aria-describedby="procurement-warehouse-guidance"/,
    );
    assert.match(
        procurementPage,
        /id="procurement-warehouse-guidance"[^>]*role="note"/,
    );
    assert.match(
        procurementPage,
        /aria-describedby="procurement-budget-guidance"/,
    );
    assert.match(procurementPage, /required=\{budgetRequired\}/);
    assert.match(
        procurementPage,
        /budgetRequired\s*\?\s*'budgetRequiredHint'\s*:\s*'budgetOptionalHint'/,
    );
});

void test('contextual guides provide a six-second discoverable intro with a blinking countdown and smooth exit', () => {
    assert.match(guide, /aria-valuenow=\{step \+ 1\}/);
    assert.match(guide, /aria-live="polite"/);
    assert.match(guide, /sessionStorage\.getItem/);
    assert.match(guide, /aria-label=\{commonText\('openAria'\)\}/);
    assert.match(guide, /href="\/docs"/);
    assert.match(guide, /CONTEXTUAL_HELP_INTRO_DELAY_MS = 3000/);
    assert.match(guide, /CONTEXTUAL_HELP_INTRO_VISIBLE_MS = 6000/);
    assert.match(guide, /CONTEXTUAL_HELP_INTRO_COUNTDOWN_INTERVAL_MS = 200/);
    assert.match(guide, /CONTEXTUAL_HELP_INTRO_EXIT_MS = 840/);
    assert.match(guide, /setTriggerCountdown\(secondsRemaining\)/);
    assert.match(guide, /setTriggerExiting\(true\)/);
    assert.match(guide, /triggerCountdown/);
    assert.match(guide, /data-visible=\{triggerVisible\}/);
    assert.match(guide, /aria-hidden=\{!triggerVisible\}/);
    assert.match(
        guide,
        /setTimeout\(\(\) => \{[\s\S]*?setTriggerMounted\(false\)[\s\S]*?\}, CONTEXTUAL_HELP_INTRO_EXIT_MS\)/,
    );
    assert.match(navigationCss, /opacity 640ms[\s\S]*transform 760ms/);
    assert.match(navigationCss, /lenya-contextual-help-trigger-countdown/);
    assert.match(
        navigationCss,
        /@keyframes lenya-contextual-help-countdown-blink/,
    );
    assert.match(navigationCss, /prefers-reduced-motion:\s*reduce/);
    assert.match(guide, /setTriggerVisible\(false\);[\s\S]*?setOpen\(true\)/);
    assert.match(
        guide,
        /<span className="sr-only">\{commonText\('button'\)\}<\/span>/,
    );
    assert.match(guide, /dismissalInFlight\.current/);
});
void test('help dismissal is persisted with CSRF and account-scoped backend preferences', () => {
    assert.match(guide, /fetch\(\s*'\/settings\/preferences\/contextual-help'/);
    assert.match(guide, /X-CSRF-TOKEN/);
    assert.match(guide, /if \(dismissed\) \{\s*setOpen\(false\);\s*return;/);
    assert.match(preferenceService, /setContextualHelpDismissed/);
    assert.match(preferenceService, /contextual_help_dismissed\./);
    assert.match(
        preferenceRoute,
        /settings\.preferences\.contextual-help\.update/,
    );
    assert.match(preferenceService, /where\('user_id', \$user->getKey\(\)\)/);
});

void test('the contextual help control is mounted in both app shell variants', () => {
    assert.match(
        shell,
        /import ContextualHelp from '@\/components\/contextual-help'/,
    );
    assert.equal((shell.match(/<ContextualHelp \/>/g) ?? []).length, 2);
});

void test('contextual help accessible name begins with its visible button label in every locale', () => {
    const expectedLabels = [
        [
            "'contextualHelp.button': 'راهنما'",
            "'contextualHelp.openAria': 'راهنما — باز کردن راهنمای هوشمند این صفحه'",
        ],
        [
            "'contextualHelp.button': 'Help'",
            "'contextualHelp.openAria': 'Help — Open contextual help for this page'",
        ],
        [
            "'contextualHelp.button': '帮助'",
            "'contextualHelp.openAria': '帮助：打开此页面的情境帮助'",
        ],
        [
            "'contextualHelp.button': 'Aide'",
            "'contextualHelp.openAria': 'Aide — Ouvrir l’aide contextuelle de cette page'",
        ],
        [
            "'contextualHelp.button': 'Справка'",
            "'contextualHelp.openAria': 'Справка — Открыть контекстную справку этой страницы'",
        ],
    ];

    const normalizedLocaleMessages = localeMessages.replace(/\s+/g, ' ');

    for (const [visibleLabel, accessibleName] of expectedLabels) {
        assert.ok(normalizedLocaleMessages.includes(visibleLabel));
        assert.ok(
            normalizedLocaleMessages.includes(accessibleName),
            accessibleName + ' must include the visible button label',
        );
        assert.ok(
            accessibleName.includes(
                visibleLabel.slice(visibleLabel.indexOf(': ') + 2, -1),
            ),
        );
    }

    assert.match(guide, /aria-label=\{commonText\('openAria'\)\}/);
});

void test('every route-aware contextual Spotlight target has a real JSX anchor', async () => {
    const compiled = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(compiled.outputText).toString('base64');
    const { getContextualSpotlightTargetIds } = await import(moduleUrl);
    const roots = [
        fromRoot('../../../resources/js/pages'),
        fromRoot('../../../resources/js/components'),
    ];
    const sources = [];
    const visit = (directory) => {
        for (const entry of readdirSync(directory, { withFileTypes: true })) {
            const path = join(directory, entry.name);

            if (entry.isDirectory()) {
                visit(path);
                continue;
            }

            if (!/\.(?:tsx|jsx)$/.test(entry.name)) {
                continue;
            }

            if (path.endsWith('/components/contextual-help.tsx')) {
                continue;
            }

            sources.push(readFileSync(path, 'utf8'));
        }
    };

    roots.forEach(visit);
    const targets = getContextualSpotlightTargetIds();
    assert.ok(targets.length > 0);

    const missing = targets.filter((target) => {
        const literalAnchors = [
            `data-lenya-tour-target="${target}"`,
            `data-lenya-tour-target={'${target}'}`,
            `dataTourTarget="${target}"`,
            `dataTourTarget={'${target}'}`,
            `tourTarget="${target}"`,
            `tourTarget={'${target}'}`,
        ];

        return !sources.some((source) => {
            if (literalAnchors.some((anchor) => source.includes(anchor))) {
                return true;
            }

            const hasDynamicAnchor =
                /(?:data-lenya-tour-target|dataTourTarget|tourTarget)\s*=\s*\{/.test(
                    source,
                );

            if (
                hasDynamicAnchor &&
                (source.includes(`'${target}'`) ||
                    source.includes(`"${target}"`))
            ) {
                return true;
            }

            const reportTarget = target.match(
                /^(store|restaurant|gaming|hospitality)-reports-(overview|filters|results)$/,
            );
            if (reportTarget) {
                const reportsSource = sources.find((candidate) =>
                    candidate.includes('const reportTourTarget = ('),
                );
                const verticalWrapperExists = sources.some((candidate) =>
                    candidate.includes(
                        'contextualTour="' + reportTarget[1] + '"',
                    ),
                );

                return Boolean(
                    reportsSource &&
                    verticalWrapperExists &&
                    reportsSource.includes(
                        "data-lenya-tour-target={reportTourTarget('overview')}",
                    ) &&
                    reportsSource.includes(
                        "data-lenya-tour-target={reportTourTarget('filters')}",
                    ) &&
                    reportsSource.includes(
                        "data-lenya-tour-target={reportTourTarget('results')}",
                    ) &&
                    reportsSource.includes(
                        "props.contextualTour + '-reports-' + step",
                    ),
                );
            }

            const operationsTarget = target.match(
                /^operations-(cash-register|catalog|inventory|parties|pos|purchasing|sales)-(overview|navigation|primary-task)$/,
            );
            if (operationsTarget) {
                const operationsSource = sources.find((candidate) =>
                    candidate.includes('primaryPanelSpotlightAssigned'),
                );
                const suffix = operationsTarget[2];

                return Boolean(
                    operationsSource &&
                    operationsSource.includes(
                        '`operations-${section}-' + suffix + '`',
                    ) &&
                    operationsSource.includes(
                        "section === '" + operationsTarget[1] + "'",
                    ),
                );
            }

            const payrollTarget = target.match(/^payroll-(people|periods)$/);
            if (payrollTarget) {
                const payrollSource = sources.find((candidate) =>
                    candidate.includes(
                        "data-lenya-tour-target={'payroll-' + key}",
                    ),
                );

                return Boolean(
                    payrollSource &&
                    payrollSource.includes("['" + payrollTarget[1] + "'"),
                );
            }

            return false;
        });
    });

    assert.deepEqual(
        missing,
        [],
        'Every route-aware Spotlight registry target must resolve to a page or shared UI anchor.',
    );
});
void test('every contextual tour step resolves to a real page element', () => {
    const targets = [
        ['dashboard-profile', dashboardPage],
        ['dashboard-layout', dashboardLayout],
        ['dashboard-workspaces', dashboardPage],
        ['appearance-mode', appearanceTabs],
        ['appearance-palette', appearancePalette],
        ['appearance-language', appearanceLanguage],
        ['assistant-chat', assistantChat],
        ['assistant-composer', assistantComposer],
        ['assistant-context', assistantContext],
        ['finance-overview', financeOverview],
        ['finance-transactions', financeTransactions],
        ['finance-reports', financeReports],
        ['workspace-overview', workspacePage],
        ['workspace-list', workspacePage],
        ['workspace-actions', workspacePage],
        ['workspace-members', tenantMembersPage],
        ['admin-overview', adminDashboard],
        ['admin-users', adminDashboard],
        ['admin-shortcuts', adminDashboard],
        ['general-overview', featureDiscovery],
        ['general-search', featureDiscovery],
        ['general-guides', featureDiscovery],
    ];

    for (const [target, source] of targets) {
        assert.ok(
            guide.includes("'" + target + "'"),
            'The contextual guide must map ' + target,
        );
        assert.ok(
            source.includes('data-lenya-tour-target="' + target + '"') ||
                source.includes('dataTourTarget="' + target + '"') ||
                (target === 'dashboard-workspaces' &&
                    source.includes('data-lenya-tour-target={') &&
                    source.includes("'dashboard-workspaces'")),
            'The target element is missing: ' + target,
        );
    }

    assert.equal(targets.length, 22);
});

void test('announcements inbox exposes dedicated contextual guide targets', () => {
    assert.match(
        announcementInboxPage,
        /(?:data-lenya-tour-target|dataTourTarget)="announcements-overview"/,
    );
    assert.match(
        announcementInboxPage,
        /(?:data-lenya-tour-target|dataTourTarget)="announcements-inbox"/,
    );
    assert.equal(
        (localeMessages.match(/'contextualHelp\.announcements\.title':/g) ?? [])
            .length,
        supportedLocales.length,
    );
});

void test('notification preferences expose dedicated contextual guide targets', () => {
    assert.match(
        notificationSettingsPage,
        /(?:data-lenya-tour-target|dataTourTarget)="notification-settings-overview"/,
    );
    assert.match(
        notificationSettingsPage,
        /(?:data-lenya-tour-target|dataTourTarget)="notification-settings-options"/,
    );
    assert.equal(
        (localeMessages.match(/'contextualHelp\.notifications\.title':/g) ?? [])
            .length,
        supportedLocales.length,
    );
});

void test('account guides resolve profile, security and privacy pages to real spotlight targets', () => {
    assert.ok(contextualHelpRoutes.includes("return 'account'"));
    assert.ok(
        contextualHelpRoutes.includes(
            "isPathWithin(path, '/settings/security')",
        ),
    );
    assert.ok(
        contextualHelpRoutes.includes(
            "isPathWithin(path, '/settings/privacy')",
        ),
    );
    assert.ok(guide.includes('const accountSpotlightTargets'));
    assert.ok(guide.includes("guideId === 'account'"));

    const targets = [
        ['account-profile-form', accountProfilePage],
        ['account-profile-fields', accountProfilePage],
        ['account-profile-save', accountProfilePage],
        ['account-security-password', accountSecurityPage],
        ['account-security-sessions', accountSecurityPage],
        ['account-security-methods', accountSecurityPage],
        ['account-privacy-consent', accountPrivacyPage],
        ['account-privacy-export', accountPrivacyPage],
        ['account-privacy-account-links', accountPrivacyPage],
    ];

    for (const [target, source] of targets) {
        assert.ok(
            source.includes('data-lenya-tour-target="' + target + '"'),
            'Missing real account spotlight target: ' + target,
        );
    }
});

void test('guided steps provide a keyboard-safe spotlight with reduced-motion behavior', () => {
    assert.ok(guide.includes('GUIDE_SPOTLIGHT_TARGETS'));
    assert.ok(guide.includes('data-lenya-tour-target'));
    assert.ok(guide.includes('scrollIntoView'));
    assert.ok(guide.includes('target.focus({ preventScroll: true })'));
    assert.ok(guide.includes('prefers-reduced-motion: reduce'));
    assert.ok(guide.includes('spotlightPreviousTabIndex'));
    assert.ok(guide.includes('spotlightUnavailable'));
    assert.ok(navigationCss.includes('.lenya-contextual-spotlight'));
    assert.ok(navigationCss.includes('prefers-reduced-motion: reduce'));
});

void test('contextual help resolves Workspace vertical routes to published guides', async () => {
    const contextualArticles = [
        ['/personal-finance/transactions', 'personal-finance'],
        ['/ai/chat', 'flame-assistant'],
        ['/workspaces/12/restaurant', 'restaurant-operations'],
        ['/workspaces/12/restaurant/', 'restaurant-operations'],
        ['/workspaces/12/branches/3/restaurant', 'restaurant-operations'],
        [
            '/workspaces/12/branches/3/restaurant/reports',
            'restaurant-operations',
        ],
        [
            '/workspaces/12/branches/3/restaurant/orders?status=open',
            'restaurant-operations',
        ],
        ['/workspaces/12/hospitality', 'hospitality-operations'],
        ['/workspaces/12/branches/3/hospitality', 'hospitality-operations'],
        [
            '/workspaces/12/branches/3/hospitality/reports',
            'hospitality-operations',
        ],
        [
            '/workspaces/12/branches/3/hospitality/reservations',
            'hospitality-operations',
        ],
        ['/workspaces/12/gaming', 'gaming-center-operations'],
        [
            '/workspaces/12/branches/3/gaming/reports',
            'gaming-center-operations',
        ],
        [
            '/workspaces/12/branches/3/gaming/sessions',
            'gaming-center-operations',
        ],
        ['/workspaces/12/loyalty', 'loyalty-and-growth'],
        ['/workspaces/12/loyalty/rewards/4', 'loyalty-and-growth'],
        ['/workspaces/12/manufacturing/orders', 'manufacturing-and-production'],
        ['/workspaces/12/projects/4', 'project-accounting'],
        [
            '/workspaces/12/store-catalog/products',
            'store-catalog-and-inventory',
        ],
        ['/workspaces/12/store', 'store-purchasing-and-sales'],
        ['/workspaces/12/store/reports', 'store-purchasing-and-sales'],
        ['/workspaces/12/loyalty', 'loyalty-and-growth'],
        ['/workspaces/12/store/sales', 'store-purchasing-and-sales'],
        ['/workspaces/12/payroll?tab=people', 'payroll-and-workforce'],
        ['/workspaces/12/payroll/reports', 'payroll-and-workforce'],
        [
            '/workspaces/12/payroll/reports/2026?period=annual',
            'payroll-and-workforce',
        ],
        ['/workspaces/12/operations/inventory', 'business-operations'],
        ['/workspaces/12/operations/procurement', 'business-operations'],
        ['/features', 'start-with-lenya'],
        ['/personal-account/open/profile', 'account-profile'],
        ['/settings/profile', 'account-profile'],
        ['/settings/avatar', 'account-profile'],
        ['/settings/privacy', 'account-profile'],
        ['/settings/privacy/export', 'account-profile'],
        ['/settings/security', 'account-profile'],
        ['/settings/password', 'account-profile'],
        [
            '/settings/sessions/abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789',
            'account-profile',
        ],
        ['/settings/notifications', 'notifications-and-activity'],
        ['/settings/feedback', 'troubleshooting'],
        ['/search?q=members', 'dashboard-and-workspaces'],
        ['/pricing', 'plans-and-subscriptions'],
        ['/docs', 'getting-started'],
        ['/docs/workspaces-and-branches', 'getting-started'],
        ['/plans', 'plans-and-subscriptions'],
        ['/subscription/cancellation', 'plans-and-subscriptions'],
        ['/missions', 'missions-and-rewards'],
        ['/rewards/4/redemptions', 'missions-and-rewards'],
        ['/club/flame', 'flame-assistant'],
        ['/club/flame/reserve', 'flame-assistant'],
        ['/club/games/word-puzzle', 'missions-and-rewards'],
        ['/club', 'start-with-lenya'],
        ['/club/qr', 'start-with-lenya'],
        ['/club/posters', 'start-with-lenya'],
        ['/admin', 'platform-growth-management'],
        ['/admin/growth/missions', 'platform-growth-management'],
        ['/admin/growth/industries', 'platform-growth-management'],
        ['/workspaces/12/financial-accounts', 'advanced-finance'],
        ['/workspaces/12/financial-payables', 'advanced-finance'],
        ['/workspaces/12/financial-receivables', 'advanced-finance'],
        ['/workspaces/12/cheques', 'advanced-finance'],
        ['/workspaces/12/tax-invoices', 'advanced-finance'],
        ['/workspaces/12/ledger', 'advanced-finance'],
        ['/workspaces/12/budgets', 'advanced-finance'],
        ['/workspaces/12/financial-categories', 'advanced-finance'],
        ['/workspaces/12/cost-centers', 'advanced-finance'],
        ['/workspaces/12/financial-reports', 'advanced-finance'],
        ['/workspaces/12/members', 'members-and-access'],
        ['/workspaces/12/roles', 'members-and-access'],
        ['/workspaces/12/permissions', 'members-and-access'],
        ['/workspaces/12/invitations', 'members-and-access'],
        ['/workspaces/12/settings', 'workspaces-and-branches'],
        ['/workspaces/12/organization', 'workspaces-and-branches'],
        ['/workspaces/12/branding', 'workspaces-and-branches'],
        ['/workspaces/12/branches', 'workspaces-and-branches'],
        ['/workspaces/12/industry-pack', 'workspaces-and-branches'],
        ['/invitations/secure-token', 'workspaces-and-branches'],
        ['/workspace-ownership-transfers/7', 'workspaces-and-branches'],
        ['/workspace/switch', 'workspaces-and-branches'],
        ['/tenant/switch', 'workspaces-and-branches'],
        ['/dashboard/activity', 'notifications-and-activity'],
        ['/announcements', 'announcements'],
        ['/workspaces/12/branch-reports', 'financial-reports-and-data'],
        ['/branches/3/members', 'members-and-access'],
        ['/branches/3/members/12', 'members-and-access'],
        ['/branches/3/transfers', 'workspaces-and-branches'],
        ['/branches/3/transfers/7', 'workspaces-and-branches'],
        ['/tenant/members', 'members-and-access'],
        ['/tenant/members/12', 'members-and-access'],
        ['/workspaces', 'workspaces-and-branches'],
    ];

    for (const [path, slug] of contextualArticles) {
        assert.ok(
            contextualArticleRoutes.includes("slug: '" + slug + "'"),
            'Missing mapping for ' + path,
        );
        assert.ok(
            docsCatalog.includes("'slug' => '" + slug + "'"),
            'Missing public doc: ' + slug,
        );
    }

    const transpiled = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(transpiled.outputText).toString('base64');
    const { resolveContextualArticle, resolveContextualSpotlightTargets } =
        await import(moduleUrl);

    for (const [path, slug] of contextualArticles) {
        assert.equal(
            resolveContextualArticle(path),
            slug,
            'Incorrect contextual guide resolution for ' + path,
        );
    }

    assert.equal(
        resolveContextualArticle('/workspaces/12/restaurant-archive'),
        'workspaces-and-branches',
        'vertical routes must respect path-segment boundaries',
    );

    const readOnlySpotlightCases = [
        [
            '/workspaces/12/branches/4/restaurant/reservations',
            [
                'restaurant-reservations-overview',
                'restaurant-reservations-list',
                'restaurant-reservations-waitlist',
            ],
        ],
        [
            '/workspaces/12/branches/4/hospitality/reservations/new',
            ['hospitality-reservation-wizard-overview'],
        ],
        [
            '/workspaces/12/branches/4/gaming/reservations',
            ['gaming-reservations-overview', 'gaming-reservations-list'],
        ],
        [
            '/workspaces/12/branches/4/gaming/waitlist',
            ['gaming-waitlist-overview', 'gaming-waitlist-queue'],
        ],
        [
            '/workspaces/12/branches/4/gaming/stations',
            ['gaming-overview', 'gaming-metrics'],
        ],
    ];

    for (const [path, expectedTargets] of readOnlySpotlightCases) {
        assert.deepEqual(
            resolveContextualSpotlightTargets(path, { canManage: false }),
            expectedTargets,
            'Read-only guidance must not spotlight disabled create/action forms: ' +
                path,
        );
        assert.ok(
            resolveContextualSpotlightTargets(path, { canManage: true })
                ?.length > expectedTargets.length,
            'Managers must retain the full operational Spotlight: ' + path,
        );
        assert.deepEqual(
            resolveContextualSpotlightTargets(path),
            resolveContextualSpotlightTargets(path, { canManage: true }),
            'Missing permission data must preserve the existing default guide: ' +
                path,
        );
    }

    const gamingTariffPath = '/workspaces/12/branches/4/gaming/tariffs';
    const readOnlyGamingTariffTargets = ['gaming-overview', 'gaming-metrics'];
    const configurableGamingTariffTargets = [
        'gaming-overview',
        'gaming-metrics',
        'gaming-tariffs-configuration',
    ];

    assert.deepEqual(
        resolveContextualSpotlightTargets(gamingTariffPath, {
            canManageConfiguration: false,
        }),
        readOnlyGamingTariffTargets,
        'Users without gaming configuration permission must not be directed to tariff administration',
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(gamingTariffPath, {
            canManageConfiguration: true,
        }),
        configurableGamingTariffTargets,
        'Users with gaming configuration permission retain the tariff configuration guidance',
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(gamingTariffPath),
        configurableGamingTariffTargets,
        'Missing configuration permission must preserve the default tariff guide',
    );
    assert.match(
        guide,
        /canManageConfiguration\?: boolean;/,
        'Contextual help must accept the live gaming configuration capability',
    );
    assert.match(
        guide,
        /canManageConfiguration:\s*props\.canManageConfiguration/,
        'Contextual help must pass the live gaming configuration capability to the route resolver',
    );

    const spotlightCases = [
        [
            '/admin/growth',
            [
                'admin-growth-overview',
                'admin-growth-kpis',
                'admin-growth-trends',
            ],
            growthDashboardPage,
        ],
        [
            '/admin/growth/leads',
            [
                'admin-leads-overview',
                'admin-leads-filters',
                'admin-leads-results',
            ],
            growthLeadsPage,
        ],
        [
            '/admin/growth/plans',
            [
                'admin-growth-plans-overview',
                'admin-growth-plans-list',
                'admin-growth-plans-storage',
            ],
            growthPlansPage,
        ],
        [
            '/admin/growth/campaigns',
            [
                'admin-growth-campaigns-overview',
                'admin-growth-campaigns-create',
                'admin-growth-campaigns-list',
            ],
            growthCampaignsPage,
        ],
        [
            '/admin/growth/content',
            [
                'admin-growth-content-overview',
                'admin-growth-content-pages',
                'admin-growth-content-edit',
            ],
            growthContentPage,
        ],
        [
            '/admin/growth/industries',
            [
                'admin-growth-industries-overview',
                'admin-growth-industries-list',
                'admin-growth-industries-edit',
            ],
            growthIndustriesPage,
        ],
        [
            '/admin/growth/experiments',
            [
                'admin-growth-experiments-overview',
                'admin-growth-experiments-create',
                'admin-growth-experiments-list',
            ],
            growthExperimentsPage,
        ],
        [
            '/admin/growth/demos',
            [
                'admin-growth-demos-overview',
                'admin-growth-demos-scenarios',
                'admin-growth-demos-history',
            ],
            growthDemosPage,
        ],
        [
            '/admin/growth/agent',
            [
                'admin-growth-agent-overview',
                'admin-growth-agent-data',
                'admin-growth-agent-prompt',
            ],
            growthAgentPage,
        ],
        [
            '/admin/growth/media',
            [
                'admin-growth-media-overview',
                'admin-growth-media-upload',
                'admin-growth-media-library',
            ],
            growthMediaPage,
        ],
        ['/personal-finance', ['finance-overview'], financeOverview],
        [
            '/personal-finance/accounts',
            [
                'finance-accounts-overview',
                'finance-accounts-create',
                'finance-accounts-list',
            ],
            financeAccounts,
        ],
        [
            '/personal-finance/transactions',
            [
                'finance-transactions-create',
                'finance-transactions',
                'finance-transactions-results',
            ],
            financeTransactions,
        ],
        [
            '/personal-finance/reports',
            [
                'finance-reports',
                'finance-reports-results',
                'finance-reports-export',
            ],
            financeReports,
        ],
        [
            '/personal-finance/budgets',
            [
                'finance-budgets-overview',
                'finance-budgets-create',
                'finance-budgets-list',
            ],
            financeBudgets,
        ],
        [
            '/personal-finance/goals',
            [
                'finance-goals-overview',
                'finance-goals-create',
                'finance-goals-list',
            ],
            financeGoals,
        ],
        [
            '/personal-finance/recurring',
            [
                'finance-recurring-overview',
                'finance-recurring-create',
                'finance-recurring-list',
            ],
            financeRecurring,
        ],
        [
            '/personal-finance/calendar',
            ['finance-calendar-month', 'finance-calendar-events'],
            financeCalendar,
        ],
        [
            '/workspaces/12/operations',
            [
                'operations-overview-overview',
                'operations-overview-metrics',
                'operations-overview-primary-task',
            ],
            operationsDashboardPage,
        ],
        [
            '/workspaces/12/operations/procurement',
            [
                'procurement-overview',
                'procurement-create',
                'procurement-request-form',
                'procurement-requests',
            ],
            procurementPage,
        ],
        [
            '/workspaces/12/operations/parties',
            [
                'operations-parties-overview',
                'operations-parties-navigation',
                'operations-parties-primary-task',
            ],
            operationsLivePage,
        ],
        [
            '/workspaces/12/operations/catalog',
            [
                'operations-catalog-overview',
                'operations-catalog-navigation',
                'operations-catalog-primary-task',
            ],
            operationsLivePage,
        ],
        [
            '/workspaces/12/operations/inventory',
            [
                'operations-inventory-overview',
                'operations-inventory-navigation',
                'operations-inventory-primary-task',
            ],
            operationsLivePage,
        ],
        [
            '/workspaces/12/operations/purchasing',
            [
                'operations-purchasing-overview',
                'purchasing-order-draft',
                'purchasing-receive',
                'purchasing-orders',
            ],
            operationsLivePage,
        ],
        [
            '/workspaces/12/operations/sales',
            [
                'operations-sales-overview',
                'operations-sales-navigation',
                'operations-sales-primary-task',
            ],
            operationsLivePage,
        ],
        [
            '/workspaces/12/operations/cash-register',
            [
                'operations-cash-register-overview',
                'cash-register-open-shift',
                'cash-register-movement',
                'cash-register-shifts',
            ],
            operationsLivePage,
        ],
        [
            '/workspaces/12/operations/pos',
            [
                'operations-pos-overview',
                'pos-sale-draft',
                'pos-finalization-account',
                'pos-finalization',
            ],
            operationsLivePage,
        ],
        [
            '/workspaces/12/manufacturing',
            [
                'manufacturing-overview',
                'manufacturing-schedule',
                'manufacturing-navigation',
            ],
            manufacturingPage,
        ],
        [
            '/workspaces/12/manufacturing/orders/42',
            [
                'manufacturing-order-overview',
                'manufacturing-order-progress',
                'manufacturing-order-schedule',
            ],
            manufacturingOrderPage,
        ],
        [
            '/workspaces/12/store',
            ['store-overview', 'store-metrics', 'store-sections'],
            storeOverviewPage,
        ],
        [
            '/workspaces/12/store/products',
            [
                'operations-catalog-overview',
                'operations-catalog-navigation',
                'operations-catalog-primary-task',
            ],
            operationsLivePage,
            'catalog',
        ],
        [
            '/workspaces/12/store/inventory',
            [
                'operations-inventory-overview',
                'operations-inventory-navigation',
                'operations-inventory-primary-task',
            ],
            operationsLivePage,
            'inventory',
        ],
        [
            '/workspaces/12/store/reports',
            [
                'store-reports-overview',
                'store-reports-filters',
                'store-reports-results',
            ],
            operationalReportsComponent,
            undefined,
            storeReportsPage,
        ],
        [
            '/workspaces/12/branches/4/restaurant/reports',
            [
                'restaurant-reports-overview',
                'restaurant-reports-filters',
                'restaurant-reports-results',
            ],
            operationalReportsComponent,
            undefined,
            restaurantReportsPage,
        ],
        [
            '/workspaces/12/branches/4/hospitality/reports',
            [
                'hospitality-reports-overview',
                'hospitality-reports-filters',
                'hospitality-reports-results',
            ],
            operationalReportsComponent,
            undefined,
            hospitalityReportsPage,
        ],
        [
            '/workspaces/12/branches/4/gaming/reports',
            [
                'gaming-reports-overview',
                'gaming-reports-filters',
                'gaming-reports-results',
            ],
            operationalReportsComponent,
            undefined,
            gamingReportsPage,
        ],
        [
            '/workspaces/12/store/purchase-payments',
            [
                'purchase-payments-overview',
                'purchase-payments-orders',
                'purchase-payments-entry',
            ],
            storePurchasePaymentsPage,
        ],
        [
            '/workspaces/12/store/purchases',
            [
                'operations-purchasing-overview',
                'operations-purchasing-navigation',
                'operations-purchasing-primary-task',
            ],
            operationsLivePage,
            'purchasing',
        ],
        [
            '/workspaces/12/store/sales',
            [
                'operations-pos-overview',
                'operations-pos-navigation',
                'operations-pos-primary-task',
            ],
            operationsLivePage,
            'pos',
        ],
        [
            '/workspaces/12/store/returns',
            [
                'operations-sales-overview',
                'operations-sales-navigation',
                'operations-sales-primary-task',
            ],
            operationsLivePage,
            'sales',
        ],
        [
            '/workspaces/12/store/orders',
            [
                'operations-sales-overview',
                'operations-sales-navigation',
                'operations-sales-primary-task',
            ],
            operationsLivePage,
            'sales',
        ],
        [
            '/workspaces/12/store/customers',
            [
                'operations-parties-overview',
                'operations-parties-navigation',
                'operations-parties-primary-task',
            ],
            operationsLivePage,
            'parties',
        ],
        [
            '/workspaces/12/store/suppliers',
            [
                'operations-parties-overview',
                'operations-parties-navigation',
                'operations-parties-primary-task',
            ],
            operationsLivePage,
            'parties',
        ],
        [
            '/workspaces/12/branches/4/restaurant',
            [
                'restaurant-overview',
                'restaurant-metrics',
                'restaurant-workflows',
            ],
            restaurantOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/restaurant/menu',
            [
                'restaurant-overview',
                'restaurant-metrics',
                'restaurant-menu-content',
            ],
            restaurantOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/restaurant/floor',
            [
                'restaurant-overview',
                'restaurant-metrics',
                'restaurant-floor-workspace',
            ],
            restaurantOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/restaurant/billing',
            [
                'restaurant-overview',
                'restaurant-metrics',
                'restaurant-billing-queue',
            ],
            restaurantOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/hospitality',
            [
                'hospitality-overview',
                'hospitality-metrics',
                'hospitality-navigation',
            ],
            hospitalityOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/hospitality/reservations',
            [
                'hospitality-overview',
                'hospitality-metrics',
                'hospitality-reservations-records',
            ],
            hospitalityOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/hospitality/folio',
            [
                'hospitality-overview',
                'hospitality-metrics',
                'hospitality-folio-stays',
            ],
            hospitalityOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/hospitality/housekeeping',
            [
                'hospitality-overview',
                'hospitality-metrics',
                'hospitality-housekeeping-queue',
            ],
            hospitalityOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/gaming',
            ['gaming-overview', 'gaming-metrics', 'gaming-primary-workspace'],
            gamingOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/gaming/tariffs',
            [
                'gaming-overview',
                'gaming-metrics',
                'gaming-tariffs-configuration',
            ],
            gamingOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/gaming/stations',
            ['gaming-overview', 'gaming-metrics', 'gaming-stations-control'],
            gamingOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/gaming/sessions',
            ['gaming-overview', 'gaming-metrics', 'gaming-sessions-list'],
            gamingOverviewPage,
        ],
        [
            '/workspaces/12/branches/4/restaurant/orders',
            [
                'restaurant-orders-overview',
                'restaurant-orders-status',
                'restaurant-orders-queue',
            ],
            restaurantOrdersPage,
        ],
        [
            '/workspaces/12/branches/4/restaurant/reservations',
            [
                'restaurant-reservations-overview',
                'restaurant-reservations-create',
                'restaurant-reservations-list',
                'restaurant-reservations-waitlist',
            ],
            restaurantReservationsPage,
        ],
        [
            '/workspaces/12/branches/4/hospitality/reservations/new',
            [
                'hospitality-reservation-wizard-overview',
                'hospitality-reservation-wizard-steps',
                'hospitality-reservation-wizard-current-step',
            ],
            hospitalityReservationWizardPage,
        ],
        [
            '/workspaces/12/branches/4/gaming/reservations',
            [
                'gaming-reservations-overview',
                'gaming-reservations-create',
                'gaming-reservations-list',
            ],
            gamingReservationsPage,
        ],
        [
            '/workspaces/12/branches/4/gaming/waitlist',
            [
                'gaming-waitlist-overview',
                'gaming-waitlist-create',
                'gaming-waitlist-queue',
            ],
            gamingWaitlistPage,
        ],
        [
            '/workspaces/12/loyalty',
            ['loyalty-overview', 'loyalty-metrics', 'loyalty-members'],
            loyaltyOverviewPage,
        ],
        [
            '/workspaces/12/loyalty/members/42',
            [
                'loyalty-member-overview',
                'loyalty-member-metrics',
                'loyalty-member-activity',
            ],
            loyaltyMemberPage,
        ],
        [
            '/workspaces/12/financial-payables',
            ['financial-payables-overview', 'financial-payables-records'],
            financialPayablesPage,
        ],
        [
            '/workspaces/12/financial-receivables',
            ['financial-receivables-overview', 'financial-receivables-records'],
            financialReceivablesPage,
        ],
        [
            '/workspaces/12/cheques',
            [
                'financial-cheques-overview',
                'financial-cheques-filters',
                'financial-cheques-register',
            ],
            financialChequesPage,
        ],
        [
            '/workspaces/12/tax-invoices',
            [
                'financial-tax-invoices-overview',
                'financial-tax-invoices-connection',
                'financial-tax-invoices-queue',
            ],
            financialTaxInvoicesPage,
        ],
        [
            '/workspaces/12/financial-accounts',
            [
                'financial-accounts-overview',
                'financial-accounts-create',
                'financial-accounts-list',
            ],
            financialAccountsPage,
        ],
        [
            '/workspaces/12/financial-reports?from=2026-01-01',
            [
                'financial-reports-overview',
                'financial-reports-filters',
                'financial-reports-results',
            ],
            financialReportsPage,
        ],
        [
            '/workspaces/12/payroll',
            ['payroll-overview', 'payroll-people', 'payroll-periods'],
            payrollPage,
        ],
        [
            '/workspaces/12/payroll/reports',
            [
                'payroll-report-overview',
                'payroll-report-filters',
                'payroll-report-results',
            ],
            payrollReportsPage,
        ],
        [
            '/workspaces?type=business',
            ['workspace-overview', 'workspace-actions', 'workspace-list'],
            workspacePage,
        ],
        [
            '/workspaces/12/members?filter=active',
            [
                'workspace-overview',
                'workspace-invitations',
                'workspace-members',
            ],
            workspaceMembersPage,
        ],
        [
            '/workspaces/12/branches',
            ['workspace-overview', 'workspace-actions', 'workspace-list'],
            branchIndexPage,
        ],
        [
            '/branches/3/members',
            ['workspace-overview', 'workspace-actions', 'workspace-members'],
            branchMembersPage,
        ],
        [
            '/branches/3/transfers',
            ['workspace-overview', 'workspace-actions', 'workspace-list'],
            branchTransfersPage,
        ],
        [
            '/workspaces/12/branch-reports?period=month',
            [
                'branch-reports-overview',
                'branch-reports-filters',
                'branch-reports-results',
            ],
            branchReportsPage,
        ],
        [
            '/workspaces/12/projects?status=active',
            ['project-directory-overview', 'project-directory-list'],
            projectIndexPage,
        ],
        [
            '/workspaces/12/projects/42?tab=progress',
            ['project-overview', 'project-wbs', 'project-progress'],
            projectDetailsPage,
        ],
        [
            '/settings/notifications?tab=workspace',
            ['notification-settings-overview', 'notification-settings-options'],
            notificationSettingsPage,
        ],
        [
            '/announcements?view=unread',
            ['announcements-overview', 'announcements-inbox'],
            announcementInboxPage,
        ],
    ];

    for (const [
        path,
        targets,
        pageSource,
        mappedOperationsSection,
        reportWrapperSource,
    ] of spotlightCases) {
        assert.deepEqual(
            resolveContextualSpotlightTargets(path),
            targets,
            'Incorrect operation-specific spotlight targets for ' + path,
        );
        for (const target of targets) {
            const isPayrollTab =
                target === 'payroll-people' || target === 'payroll-periods';
            const isOperationsDashboard = path.endsWith('/operations');
            const operationsSection = isOperationsDashboard
                ? 'overview'
                : (mappedOperationsSection ?? path.split('/').at(-1) ?? '');
            const isOperationsTarget = target.startsWith(
                'operations-' + operationsSection + '-',
            );
            const operationsTargetSuffix = isOperationsTarget
                ? target.slice(('operations-' + operationsSection + '-').length)
                : '';
            let hasRenderedTarget = false;

            if (isPayrollTab) {
                hasRenderedTarget =
                    pageSource.includes(
                        "data-lenya-tour-target={'payroll-' + key}",
                    ) &&
                    pageSource.includes(
                        "['" + target.slice('payroll-'.length) + "'",
                    );
            } else if (isOperationsDashboard) {
                hasRenderedTarget = pageSource.includes(
                    'data-lenya-tour-target="' + target + '"',
                );
            } else if (
                isOperationsTarget &&
                operationsTargetSuffix === 'primary-task'
            ) {
                hasRenderedTarget =
                    pageSource.includes(
                        'let primaryPanelSpotlightAssigned = false;',
                    ) &&
                    pageSource.includes(
                        'data-lenya-tour-target={spotlightTarget}',
                    ) &&
                    pageSource.includes('`operations-${section}-primary-task`');
            } else if (isOperationsTarget) {
                hasRenderedTarget =
                    pageSource.includes(
                        'data-lenya-tour-target={`operations-${section}-' +
                            operationsTargetSuffix +
                            '`}',
                    ) &&
                    pageSource.includes(
                        "section === '" + operationsSection + "'",
                    );
            } else if (target.startsWith('purchasing-')) {
                hasRenderedTarget =
                    target === 'purchasing-order-draft'
                        ? pageSource.includes(
                              "section === 'purchasing' && canManage",
                          ) && pageSource.includes("'purchasing-order-draft'")
                        : target === 'purchasing-receive'
                          ? pageSource.includes(
                                'data-lenya-tour-target="purchasing-receive"',
                            )
                          : pageSource.includes('data-lenya-tour-target={') &&
                            pageSource.includes("section === 'purchasing'") &&
                            pageSource.includes("'purchasing-orders'");
            } else if (target.startsWith('pos-')) {
                hasRenderedTarget =
                    target === 'pos-sale-draft'
                        ? pageSource.includes('data-lenya-tour-target={') &&
                          pageSource.includes("section === 'pos'") &&
                          pageSource.includes("'pos-sale-draft'")
                        : target === 'pos-finalization-account'
                          ? pageSource.includes(
                                'data-lenya-tour-target="pos-finalization-account"',
                            )
                          : pageSource.includes(
                                "section === 'pos' && canManageFinancials",
                            ) && pageSource.includes("'pos-finalization'");
            } else if (target.includes('-reports-') && reportWrapperSource) {
                const reportVertical = target.slice(
                    0,
                    target.indexOf('-reports-'),
                );
                hasRenderedTarget =
                    pageSource.includes(
                        "props.contextualTour + '-reports-' + step",
                    ) &&
                    Boolean(
                        reportWrapperSource?.includes(
                            'contextualTour="' + reportVertical + '"',
                        ),
                    );
            } else {
                hasRenderedTarget = pageSource.includes(
                    'data-lenya-tour-target="' + target + '"',
                );
            }

            assert.ok(
                hasRenderedTarget,
                'Missing live DOM target ' + target + ' on ' + path,
            );
        }
    }

    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/cheques/aging'),
        null,
        'Cheque reports must not inherit the cheque register Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/tax-invoices/fiscal-memories',
        ),
        null,
        'Fiscal-memory management must not inherit the tax invoice index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/operations/purchasing/42',
        ),
        null,
        'Operation document details must not inherit the operations index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/operations/sales/returns',
        ),
        null,
        'Nested sales returns must not inherit the sales index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/operations/procurement/requests/42',
        ),
        null,
        'Procurement request actions must not inherit the procurement index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/manufacturing/orders/42/operations/7',
        ),
        null,
        'Manufacturing action routes must not inherit the order-detail Spotlight',
    );
    const storeOverviewTargets = [
        'store-overview',
        'store-metrics',
        'store-sections',
    ];
    const storeCatalogTargets = [
        'operations-catalog-overview',
        'operations-catalog-navigation',
        'operations-catalog-primary-task',
    ];
    assert.deepEqual(
        resolveContextualSpotlightTargets('/workspaces/12/store'),
        storeOverviewTargets,
        'The Store landing page must retain its own overview Spotlight',
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets('/workspaces/12/store/products'),
        storeCatalogTargets,
        'The Store product directory must use the live catalog Spotlight',
    );
    assert.notDeepEqual(
        storeCatalogTargets,
        storeOverviewTargets,
        'The catalog guide must remain distinct from the Store landing guide',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/store/products/42'),
        null,
        'A nested product route must not inherit the catalog index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/restaurant/menu/items/42/recipe/preview',
        ),
        null,
        'Nested restaurant recipe actions must not inherit the menu Spotlight',
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/hospitality/reservations/new',
        ),
        [
            'hospitality-reservation-wizard-overview',
            'hospitality-reservation-wizard-steps',
            'hospitality-reservation-wizard-current-step',
        ],
        'The reservation wizard must use its dedicated Spotlights, not the reservation-list targets',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/gaming/sessions/42',
        ),
        null,
        'Nested gaming session actions must not inherit the session-list Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/restaurant/orders/42',
        ),
        null,
        'Individual restaurant order actions must not inherit the orders-page Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/restaurant/reservations/42',
        ),
        null,
        'Individual restaurant reservation actions must not inherit the reservations-page Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/hospitality/reservations/new/step/2',
        ),
        null,
        'Nested reservation wizard paths must not inherit the wizard Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/gaming/reservations/42',
        ),
        null,
        'Individual gaming reservation actions must not inherit the reservations-page Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/gaming/waitlist/42',
        ),
        null,
        'Individual waitlist actions must not inherit the waitlist-page Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/loyalty/members/42/purchases',
        ),
        null,
        'Nested loyalty member actions must not inherit the member detail Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/loyalty/members/not-a-number',
        ),
        null,
        'Loyalty member Spotlight must match the numeric member route only',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/admin/growth/leads/42'),
        null,
        'Growth CRM tours must not leak into unrelated nested action routes',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/admin/growth/plans/archive'),
        null,
        'Growth plan tours must match the exact management page only',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/personal-finance/reports/export'),
        null,
        'A report download route must not inherit the report-page Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/personal-finance/accounts-archive'),
        null,
        'Personal Finance Spotlight routes must respect full path segments',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/admin/growth/campaigns/12/spends'),
        null,
        'Campaign action routes must not inherit the campaigns index tour',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/admin/growth/content/home/preview'),
        null,
        'Content preview routes must not inherit the content index tour',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/admin/growth/industries/12'),
        null,
        'Industry action routes must not inherit the industry directory tour',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/admin/growth/experiments/12/report',
        ),
        null,
        'Experiment report routes must not inherit the experiments index tour',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/admin/growth/media/12/download'),
        null,
        'Private media routes must not inherit the media library tour',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/financial-reporting'),
        null,
        'Spotlight routes must not match partial URL segments',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/other'),
        null,
        'Unmapped routes must retain the default workspace guide',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/settings/notification-preferences'),
        null,
        'Notification guide must not match unrelated settings routes',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12'),
        null,
        'Workspace detail routes must not inherit the directory tour',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/branches/3'),
        null,
        'Branch index spotlights must not leak into unrelated nested branch routes',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/memberships'),
        null,
        'Member page spotlights must respect route segment boundaries',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/invitations'),
        null,
        'Invitation actions must not be presented as a standalone invitation index',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/branches/3/members/12'),
        null,
        'Branch member mutation paths must not inherit the members index guide',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/branches/3/transfers/7'),
        null,
        'Branch transfer mutation paths must not inherit the transfers index guide',
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(
            '/workspaces/12/projects?status=active',
        ),
        ['project-directory-overview', 'project-directory-list'],
        'Project index must resolve only its own directory spotlights',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/projects/42/archive'),
        null,
        'Project detail spotlights must not leak into nested non-page routes',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/projects-archive/42'),
        null,
        'Project detail spotlights must respect route segment boundaries',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/projects/not-a-number',
        ),
        null,
        'Project detail spotlights must respect numeric route binding',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/operations/cash-register/shifts/42',
        ),
        null,
        'Cash shift detail actions must not inherit the cash-register index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/operations/pos/sales/42',
        ),
        null,
        'POS order details must not inherit the POS index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/store/reports/export',
        ),
        null,
        'Store report export actions must not inherit the report index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/restaurant/reports/export',
        ),
        null,
        'Restaurant report export actions must not inherit the report index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/hospitality/reports/export',
        ),
        null,
        'Hospitality report export actions must not inherit the report index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/gaming/reports/export',
        ),
        null,
        'Gaming report export actions must not inherit the report index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/store/products/42'),
        null,
        'Store product detail paths must not inherit the products index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/store/orders/42'),
        null,
        'Store order detail paths must not inherit the orders index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/store/purchase-payments/42',
        ),
        null,
        'Nested purchase payment actions must not inherit the purchase payments index Spotlight',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/financial-reports/export',
        ),
        null,
        'Report downloads must not inherit the financial report page tour',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/financial-accounts/5',
        ),
        null,
        'Account mutation paths must not inherit the account directory tour',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/payroll/reports/2026',
        ),
        null,
        'Unknown nested report routes must not inherit the report page tour',
    );
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/payroll-archive'),
        null,
        'Payroll Spotlight matching must respect complete path segments',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branch-reports/export',
        ),
        null,
        'Nested branch report actions must not inherit the branch report page tour',
    );

    const isolatedTargets = resolveContextualSpotlightTargets(
        '/workspaces/12/payroll',
    );
    assert.ok(isolatedTargets);
    isolatedTargets[0] = 'mutated-by-caller';
    assert.equal(
        resolveContextualSpotlightTargets('/workspaces/12/payroll')?.[0],
        'payroll-overview',
        'caller changes must not mutate the shared route registry',
    );
    assert.ok(
        contextualArticleRoutes.includes(
            'pattern: /^\\/club\\/flame(?:\\/|$)/',
        ),
    );
    assert.ok(
        contextualArticleRoutes.includes('pattern: /^\\/rewards(?:\\/|$)/'),
    );
    assert.ok(
        guide.includes("const isPosPage = guideId === 'pos';") &&
            guide.includes(
                'const canManagePosOperations = props.canManage === true;',
            ) &&
            guide.includes(
                'const canManagePosFinancials = props.canManageFinancials === true;',
            ),
        'POS guide must read the live operations and financial permissions',
    );
    assert.ok(
        guide.includes("const isPurchasingPage = guideId === 'purchasing';") &&
            guide.includes(
                'const canManagePurchasing = props.canManage === true;',
            ),
        'Purchasing guide must use the live operations-management permission',
    );
    assert.ok(
        guide.includes('purchasing-order-draft') &&
            guide.includes('purchasing-receive') &&
            guide.includes('purchasing-orders'),
        'Purchasing Spotlight must only reference the draft, receipt and order-list targets',
    );
    assert.match(
        guide,
        /isPosPage\s*\?\s*!canManagePosOperations\s*\?\s*\[\s*1\s*\]\s*:\s*canManagePosFinancials\s*\?\s*\[\s*1,\s*2,\s*3,\s*4\s*\]\s*:\s*\[\s*1,\s*2\s*\]/,
    );
    assert.match(guide, /\}, \[guideId, dismissed, currentPath\]\);/);
    assert.match(guide, /\^\\\/tenant\\\/members\(\?:\\\/\|\$\)/);
    assert.match(
        tenantMembersPage,
        /data-lenya-tour-target="workspace-members"/,
    );
    assert.ok(guide.includes('contextualArticleSlug ? ('));
    assert.ok(guide.includes("href={'/docs/' + contextualArticleSlug}"));
    assert.ok(guide.includes('href="/docs"'));
});

void test('branch pages expose targets for contextual workspace spotlights', () => {
    assert.match(branchIndexPage, /dataTourTarget="workspace-overview"/);
    assert.match(branchIndexPage, /data-lenya-tour-target="workspace-actions"/);
    assert.match(
        branchIndexPage,
        /<section[^>]*data-lenya-tour-target="workspace-list"/,
    );

    assert.match(branchMembersPage, /dataTourTarget="workspace-overview"/);
    assert.match(
        branchMembersPage,
        /<form[^>]*data-lenya-tour-target="workspace-actions"/,
    );
    assert.match(
        branchMembersPage,
        /<section[^>]*data-lenya-tour-target="workspace-members"/,
    );

    assert.match(
        branchTransfersPage,
        /<header[^>]*data-lenya-tour-target="workspace-overview"/,
    );
    assert.match(
        branchTransfersPage,
        /id="branch-transfer-create-form"\s+data-lenya-tour-target="workspace-actions"/,
    );
    assert.match(
        branchTransfersPage,
        /<section[^>]*data-lenya-tour-target="workspace-list"/,
    );

    assert.match(
        branchReportsPage,
        /<header[^>]*data-lenya-tour-target="branch-reports-overview"/,
    );
    assert.match(
        branchReportsPage,
        /<form[^>]*data-lenya-tour-target="branch-reports-filters"/,
    );
    assert.match(
        branchReportsPage,
        /<section[^>]*data-lenya-tour-target="branch-reports-results"/,
    );
});

void test('Growth campaign UTM fields remain optional and use native progressive disclosure', () => {
    const start = growthCampaignsPage.indexOf('<details');
    const end = growthCampaignsPage.indexOf('</details>', start);

    assert.ok(
        start >= 0,
        'Growth campaign attribution fields use a native details disclosure',
    );
    assert.ok(
        end > start,
        'Growth campaign disclosure has a matching closing element',
    );

    const disclosure = growthCampaignsPage.slice(start, end);
    assert.match(disclosure, /<summary[^>]*min-h-11/);
    assert.match(disclosure, /تنظیمات پیشرفته ردیابی/);
    assert.match(disclosure, /UTM Source/);
    assert.match(disclosure, /UTM Medium/);
    assert.match(disclosure, /UTM Campaign/);
    assert.doesNotMatch(disclosure, /<input[^>]*required/);
    assert.doesNotMatch(disclosure, /<details[^>]*open(?:=|\s|>)/);
});

void test('Operational, finance and admin controls meet 44px touch targets', () => {
    const pages = [
        ['Gaming live operations', gamingOverviewPage],
        ['Restaurant live operations', restaurantOverviewPage],
        ['Hospitality live operations', hospitalityOverviewPage],
        ['Restaurant reservations', restaurantReservationsPage],
        ['Gaming reservations', gamingReservationsPage],
        ['Gaming waitlist', gamingWaitlistPage],
        ['Hospitality reservation wizard', hospitalityReservationWizardPage],
        ['Financial accounts', financialAccountsPage],
        ['Financial reports', financialReportsPage],
        ['Financial payables', financialPayablesPage],
        ['Financial receivables', financialReceivablesPage],
        ['Cheques', financialChequesPage],
        ['Tax invoices', financialTaxInvoicesPage],
        ['Payroll', payrollPage],
        ['Projects', projectIndexPage],
        ['Project details', projectDetailsPage],
        ['Manufacturing', manufacturingPage],
        ['Manufacturing order', manufacturingOrderPage],
        ['Bank reconciliation', bankReconciliationPage],
        ['Branches', branchIndexPage],
        ['Branch members', branchMembersPage],
        ['Branch transfers', branchTransfersPage],
        ['Branch reports', branchReportsPage],
        ['Growth dashboard', growthDashboardPage],
        ['Growth campaigns', growthCampaignsPage],
        ['Growth content', growthContentPage],
        ['Growth industries', growthIndustriesPage],
        ['Growth experiments', growthExperimentsPage],
        ['Growth media', growthMediaPage],
        ['Growth articles', growthArticlesPage],
        ['Growth Club administration', growthClubPage],
        ['Admin missions', adminMissionsPage],
        ['Admin user missions', adminUserMissionsPage],
        ['Workspace members', workspaceMembersPage],
        ['Announcement inbox', announcementInboxPage],
        ['Account privacy', accountPrivacyPage],
        ['AI assistant composer', assistantComposer],
        ['Store purchase payments', storePurchasePaymentsPage],
        ['Payroll reports', payrollReportsPage],
        ['Workspace branding', workspaceBrandingPage],
        ['Workspace industry packs', workspaceIndustryPacksPage],
        ['Budgets', budgetsPage],
        ['Data exchange import', dataExchangeImportPage],
        ['Data exchange', dataExchangePage],
        ['Financial analytics', financialAnalyticsPage],
        ['Financial balances', financialBalancesPage],
        ['Ledger', ledgerPage],
        ['Organization settings', organizationEditPage],
        ['Cheque aging', chequeAgingPage],
        ['Cheque reminders', chequeRemindersPage],
        ['Payroll contract revisions', payrollContractRevisionsPage],
        ['Payroll corrections', payrollCorrectionsPage],
        ['Payroll time entries', payrollTimeEntriesPage],
        ['SMS settings', workspaceSmsPage],
        ['Fiscal memories', fiscalMemoriesPage],
        ['Tax submission', taxSubmissionPage],
        ['Workspace creation', workspaceCreatePage],
        ['Payroll shared controls', payrollComponentsPage],
    ];
    const interactiveTags = new Set([
        'input',
        'select',
        'textarea',
        'Input',
        'Button',
        'MoneyInput',
        'button',
        'Link',
        'a',
        'PersianDateInput',
    ]);

    for (const [pageName, source] of pages) {
        const undersized = [];
        for (const match of source.matchAll(/className="([^"]*)"/g)) {
            const start = source.lastIndexOf('<', match.index ?? 0);
            const tag = source
                .slice(start, match.index ?? 0)
                .match(/^<([\w-]+)/)?.[1];
            if (
                interactiveTags.has(tag) &&
                /(?:^|\s)(?:h-10|min-h-10)(?:\s|$)/.test(match[1])
            ) {
                undersized.push({ tag, className: match[1] });
            }
        }

        assert.deepEqual(
            undersized,
            [],
            pageName + ' controls must not use a 40px fixed touch target',
        );
        if (pageName === 'Hospitality reservation wizard') {
            assert.doesNotMatch(
                source,
                /className=\{\[[\s\S]*?\bmin-h-10\b[\s\S]*?\]\}/,
                'Calendar day buttons must have a 44px minimum at every breakpoint',
            );
        }
        assert.doesNotMatch(
            source,
            /<summary[^>]*className="[^"]*min-h-10/,
            pageName + ' disclosure summaries must meet the 44px minimum',
        );
    }
});

void test('contextual guide controls meet 44px touch targets', () => {
    const smallButtons = [...guide.matchAll(/size="sm"/g)];
    assert.equal(smallButtons.length, 4);

    for (const match of smallButtons) {
        const nextButton = guide.indexOf('<Button', (match.index ?? 0) + 1);
        const classStart = guide.indexOf('className="', match.index ?? 0);
        assert.ok(
            classStart >= 0 && (nextButton < 0 || classStart < nextButton),
        );
        const valueStart = classStart + 'className="'.length;
        const valueEnd = guide.indexOf('"', valueStart);
        assert.ok(
            guide.slice(valueStart, valueEnd).split(/\s+/).includes('min-h-11'),
        );
    }

    assert.match(guide, /className="min-h-11 w-full justify-start"/);
});

void test('Hospitality shared-page aliases resolve the hospitality guide and live Spotlight targets', async () => {
    const helpModule = ts.transpileModule(contextualHelpRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const helpUrl =
        'data:text/javascript;base64,' +
        Buffer.from(helpModule.outputText).toString('base64');
    const { resolveContextualHelpGuide } = await import(helpUrl);

    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const articleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets } = await import(articleUrl);

    const expectedTargets = [
        'hospitality-overview',
        'hospitality-metrics',
        'hospitality-navigation',
    ];

    assert.ok(
        hospitalityRoutes.includes(
            "foreach (['rooms', 'room-types', 'rates', 'check-in'] as $section)",
        ),
        'Hospitality setup aliases must remain connected to their real shared GET page',
    );

    for (const section of ['check-in', 'rates', 'rooms', 'room-types']) {
        const path = '/workspaces/12/branches/4/hospitality/' + section;

        assert.equal(
            resolveContextualHelpGuide(path),
            'hospitality',
            'Hospitality alias must use its industry guide: ' + path,
        );
        assert.deepEqual(
            resolveContextualSpotlightTargets(path),
            expectedTargets,
            'Hospitality alias must expose the live shared-page targets: ' +
                path,
        );

        for (const target of expectedTargets) {
            assert.ok(
                hospitalityOverviewPage.includes(
                    'data-lenya-tour-target="' + target + '"',
                ),
                'Missing live Hospitality Spotlight target: ' + target,
            );
        }
    }

    assert.equal(
        resolveContextualHelpGuide(
            '/workspaces/12/branches/4/hospitality/rooms/42',
        ),
        'workspace',
        'Unknown nested Hospitality actions must not inherit the shared page guide',
    );
    assert.equal(
        resolveContextualSpotlightTargets(
            '/workspaces/12/branches/4/hospitality/rooms/42',
        ),
        null,
        'Unknown nested Hospitality actions must not inherit page Spotlights',
    );

    const wizardPath = '/workspaces/12/branches/4/hospitality/reservations/new';
    const wizardTargets = [
        'hospitality-reservation-wizard-overview',
        'hospitality-reservation-wizard-steps',
        'hospitality-reservation-wizard-current-step',
    ];
    assert.deepEqual(
        resolveContextualSpotlightTargets(wizardPath),
        wizardTargets,
        'Unspecified reservation permission must preserve the existing wizard guidance',
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(wizardPath, { canManage: true }),
        wizardTargets,
        'Users with reservation permission keep the complete wizard guidance',
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(wizardPath, { canManage: false }),
        ['hospitality-reservation-wizard-overview'],
        'Read-only users must not be guided to disabled reservation steps',
    );
    assert.ok(
        hospitalityReservationWizardPage.includes('!props.canManage'),
        'The permission-scoped tour must match the real reservation page capability',
    );
});

void test('Gaming station status guidance is translated and associated with every control', () => {
    const key = 'gaming.stationStatusHint';
    assert.equal(
        localeMessages.split("'" + key + "':").length - 1,
        supportedLocales.length,
        'Gaming station status guidance must be available in all supported locales',
    );
    assert.match(
        gamingOverviewPage,
        /translate\(\s*locale,\s*'gaming\.stationStatusHint',?\s*\)/,
    );

    const cardStart = gamingOverviewPage.indexOf(
        'data-lenya-tour-target="gaming-stations-control"',
    );
    const formStart = gamingOverviewPage.indexOf('<form', cardStart);
    const formEnd = gamingOverviewPage.indexOf('</form>', formStart);
    assert.ok(cardStart >= 0 && formStart > cardStart && formEnd > formStart);

    const cardGuidance = gamingOverviewPage.slice(cardStart, formStart);
    const form = gamingOverviewPage.slice(formStart, formEnd);
    assert.match(cardGuidance, /id="gaming-station-status-guidance"/);
    assert.match(cardGuidance, /role="note"/);
    assert.equal(
        [...form.matchAll(/aria-describedby="gaming-station-status-guidance"/g)]
            .length,
        3,
        'Station, destination status and reason must all announce the guidance',
    );
});

void test('Gaming station creation guidance is translated and associated with its fields', () => {
    const key = 'gaming.stationCreateHint';
    assert.equal(
        localeMessages.split("'" + key + "':").length - 1,
        supportedLocales.length,
        'Gaming station creation guidance must be available in all supported locales',
    );
    assert.match(
        gamingOverviewPage,
        /translate\(\s*locale,\s*'gaming\.stationCreateHint',?\s*\)/,
    );

    const titleIndex = gamingOverviewPage.indexOf(
        '<CardTitle>ثبت ایستگاه جدید</CardTitle>',
    );
    const formStart = gamingOverviewPage.indexOf('<form', titleIndex);
    const formEnd = gamingOverviewPage.indexOf('</form>', formStart);
    assert.ok(titleIndex >= 0 && formStart > titleIndex && formEnd > formStart);

    const form = gamingOverviewPage.slice(formStart, formEnd);
    assert.match(form, /id="gaming-station-create-guidance"/);
    assert.match(form, /role="note"/);
    assert.equal(
        [...form.matchAll(/aria-describedby="gaming-station-create-guidance"/g)]
            .length,
        3,
        'Station name, device type and capacity must announce the creation guidance',
    );
});

void test('Gaming station forms meet the 44px control target minimum', () => {
    const statusCardStart = gamingOverviewPage.indexOf(
        'data-lenya-tour-target="gaming-stations-control"',
    );
    const statusFormStart = gamingOverviewPage.indexOf(
        '<form',
        statusCardStart,
    );
    const statusFormEnd = gamingOverviewPage.indexOf(
        '</form>',
        statusFormStart,
    );
    const statusForm = gamingOverviewPage.slice(statusFormStart, statusFormEnd);

    assert.equal(
        [
            ...statusForm.matchAll(
                /h-11 rounded-md border bg-background px-3 text-sm/g,
            ),
        ].length,
        3,
        'Station, destination status and reason controls must be 44px high',
    );
    assert.match(statusForm, /className="min-h-11"/);

    const createCardStart = gamingOverviewPage.indexOf(
        '<CardTitle>ثبت ایستگاه جدید</CardTitle>',
    );
    const createFormStart = gamingOverviewPage.indexOf(
        '<form',
        createCardStart,
    );
    const createFormEnd = gamingOverviewPage.indexOf(
        '</form>',
        createFormStart,
    );
    const createForm = gamingOverviewPage.slice(createFormStart, createFormEnd);

    assert.equal(
        [...createForm.matchAll(/h-11 rounded-md border bg-background px-3/g)]
            .length,
        3,
        'Station name, device type and capacity controls must be 44px high',
    );
    assert.match(createForm, /className="min-h-11 w-full"/);
});

void test('Gaming and restaurant reservation guidance is localized and announced by every form field', () => {
    const cases = [
        [
            gamingReservationsPage,
            'createReservation',
            'gaming-reservation-create-guidance',
            'gaming.reservationCreateHint',
            8,
        ],
        [
            gamingWaitlistPage,
            'createEntry',
            'gaming-waitlist-create-guidance',
            'gaming.waitlistCreateHint',
            4,
        ],
        [
            restaurantReservationsPage,
            'createReservation',
            'restaurant-reservation-create-guidance',
            'restaurant.reservationCreateHint',
            8,
        ],
        [
            restaurantReservationsPage,
            'createWaitlistEntry',
            'restaurant-waitlist-create-guidance',
            'restaurant.waitlistCreateHint',
            4,
        ],
    ];

    for (const [
        source,
        handler,
        noteId,
        localeKey,
        expectedControls,
    ] of cases) {
        assert.equal(
            localeMessages.split("'" + localeKey + "':").length - 1,
            supportedLocales.length,
            localeKey + ' must exist in every supported locale',
        );
        assert.match(
            source,
            new RegExp(
                'translate\\(\\s*locale,\\s*[\'"]' +
                    localeKey.replaceAll('.', '\\.') +
                    '[\'"]\\s*,?\\s*\\)',
            ),
            localeKey + ' must be rendered on the actual page',
        );

        const handlerAt = source.indexOf('onSubmit={' + handler + '}');
        const formStart = source.lastIndexOf('<form', handlerAt);
        const formEnd = source.indexOf('</form>', handlerAt);
        const noteStart = source.lastIndexOf('id="' + noteId + '"', formStart);
        const noteEnd = source.indexOf('</p>', noteStart);
        assert.ok(
            handlerAt >= 0 && formStart >= 0 && formEnd > formStart,
            'Expected the real reservation form for ' + localeKey,
        );
        assert.ok(
            noteStart >= 0 && noteEnd > noteStart,
            'Expected the guidance note before the form for ' + localeKey,
        );
        assert.match(source.slice(noteStart, noteEnd), /role="note"/);
        const form = source.slice(formStart, formEnd);
        assert.equal(
            [...form.matchAll(/aria-describedby="[^"]+"/g)].length,
            expectedControls,
            'Every interactive field must announce ' + localeKey,
        );
    }
});

void test('Gaming tariff guidance matches prorated billing and is announced by each configuration field', () => {
    const key = 'gaming.tariffBillingHint';
    assert.equal(
        localeMessages.split("'" + key + "':").length - 1,
        supportedLocales.length,
        'Gaming tariff billing guidance must exist in every supported locale',
    );
    assert.ok(
        gamingOverviewPage.includes("translate(locale, '" + key + "')"),
        'Tariff guidance must be rendered on the actual configuration page',
    );

    const cardStart = gamingOverviewPage.indexOf(
        'data-lenya-tour-target="gaming-tariffs-configuration"',
    );
    const formStart = gamingOverviewPage.indexOf('<form', cardStart);
    const formEnd = gamingOverviewPage.indexOf('</form>', formStart);
    const card = gamingOverviewPage.slice(cardStart, formStart);
    const form = gamingOverviewPage.slice(formStart, formEnd);

    assert.match(card, /id="gaming-tariff-billing-guidance"/);
    assert.match(card, /role="note"/);
    assert.doesNotMatch(
        card,
        /هر واحد آغازشده به واحد کامل محاسبه/,
        'Tariff copy must not claim full-unit rounding when sessions are prorated',
    );
    assert.equal(
        [...form.matchAll(/aria-describedby="gaming-tariff-billing-guidance"/g)]
            .length,
        4,
        'Name, device, unit price and unit duration must announce the billing guidance',
    );
    assert.equal(
        [...form.matchAll(/<(?:input|select|MoneyInput)\b/g)].length,
        4,
        'The tariff form currently exposes exactly four configurable fields',
    );
    assert.match(
        gamingSessionWorkflowTests,
        /test_hourly_tariff_is_prorated_to_actual_seconds_instead_of_charging_a_full_minimum_unit/,
        'The server-side prorated billing regression must remain present',
    );
});

void test('Manufacturing order Spotlights hide schedule editing from read-only users', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets } = await import(moduleUrl);
    const path = '/workspaces/12/manufacturing/orders/42';
    const allTargets = [
        'manufacturing-order-overview',
        'manufacturing-order-progress',
        'manufacturing-order-schedule',
    ];

    assert.deepEqual(resolveContextualSpotlightTargets(path), allTargets);
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canManage: true }),
        allTargets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canManage: false }),
        ['manufacturing-order-overview', 'manufacturing-order-progress'],
    );

    for (const target of allTargets) {
        assert.ok(
            manufacturingOrderPage.includes(
                'data-lenya-tour-target="' + target + '"',
            ),
            'Missing real Manufacturing Order Spotlight target: ' + target,
        );
    }
});

void test('Project detail Spotlights hide WBS editing from read-only users', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets } = await import(moduleUrl);
    const path = '/workspaces/12/projects/42';
    const allTargets = ['project-overview', 'project-wbs', 'project-progress'];

    assert.deepEqual(resolveContextualSpotlightTargets(path), allTargets);
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canManage: true }),
        allTargets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canManage: false }),
        ['project-overview', 'project-progress'],
    );

    for (const target of allTargets) {
        assert.ok(
            projectDetailsPage.includes(
                'data-lenya-tour-target="' + target + '"',
            ),
            'Missing real Project Details Spotlight target: ' + target,
        );
    }
});

void test('Branch member Spotlights hide member management from read-only users', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets } = await import(moduleUrl);
    const path = '/branches/4/members';
    const allTargets = [
        'workspace-overview',
        'workspace-actions',
        'workspace-members',
    ];

    assert.deepEqual(resolveContextualSpotlightTargets(path), allTargets);
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canManage: true }),
        allTargets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canManage: false }),
        ['workspace-overview', 'workspace-members'],
    );

    assert.ok(
        branchMembersPage.includes(
            'data-lenya-tour-target="workspace-actions"',
        ),
        'The manager-only member-add form must remain a real Spotlight target',
    );
    assert.ok(
        branchMembersPage.includes(
            'data-lenya-tour-target="workspace-members"',
        ),
        'The read-only member list must remain a real Spotlight target',
    );
});

void test('Hospitality room setup and nightly rate guidance is localized and associated with every field', () => {
    const cases = [
        [
            'createRoomType',
            'hospitality-room-type-guidance',
            'hospitality.roomTypeSetupHint',
            5,
        ],
        [
            'createRoom',
            'hospitality-room-guidance',
            'hospitality.roomSetupHint',
            4,
        ],
        [
            'createRate',
            'hospitality-rate-guidance',
            'hospitality.rateSetupHint',
            7,
        ],
    ];

    for (const [handler, noteId, localeKey, expectedControls] of cases) {
        assert.equal(
            localeMessages.split("'" + localeKey + "':").length - 1,
            supportedLocales.length,
            localeKey + ' must exist in every supported locale',
        );
        assert.match(
            hospitalityOverviewPage,
            new RegExp(
                'translate\\(\\s*locale,\\s*[\'"]' +
                    localeKey.replaceAll('.', '\\.') +
                    '[\'"]\\s*,?\\s*\\)',
            ),
            localeKey + ' must render on the real Hospitality page',
        );
        const handlerAt = hospitalityOverviewPage.indexOf(
            'onSubmit={' + handler + '}',
        );
        const formStart = hospitalityOverviewPage.lastIndexOf(
            '<form',
            handlerAt,
        );
        const formEnd = hospitalityOverviewPage.indexOf('</form>', handlerAt);
        assert.ok(handlerAt >= 0 && formStart >= 0 && formEnd > formStart);
        const form = hospitalityOverviewPage.slice(formStart, formEnd);
        assert.match(form, new RegExp('id="' + noteId + '"'));
        assert.match(form, /role="note"/);
        assert.equal(
            [
                ...form.matchAll(
                    new RegExp('aria-describedby="' + noteId + '"', 'g'),
                ),
            ].length,
            expectedControls,
            'Every field must announce ' + localeKey,
        );
    }
});

void test('Branch transfer Spotlights hide creation from users without create permission', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets } = await import(moduleUrl);
    const path = '/branches/4/transfers';
    const allTargets = [
        'workspace-overview',
        'workspace-actions',
        'workspace-list',
    ];

    assert.deepEqual(resolveContextualSpotlightTargets(path), allTargets);
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canCreate: true }),
        allTargets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canCreate: false }),
        ['workspace-overview', 'workspace-list'],
    );

    assert.ok(
        branchTransfersPage.includes(
            'data-lenya-tour-target="workspace-actions"',
        ),
        'The create-transfer form must remain a real Spotlight target',
    );
    assert.ok(
        branchTransfersPage.includes('data-lenya-tour-target="workspace-list"'),
        'The transfer history must remain a real read-only target',
    );
});

void test('Workspace branding and industry-pack Spotlights use role-safe real targets', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const articleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets, resolveContextualArticle } =
        await import(articleUrl);

    const helpModule = ts.transpileModule(contextualHelpRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const helpUrl =
        'data:text/javascript;base64,' +
        Buffer.from(helpModule.outputText).toString('base64');
    const { resolveContextualHelpGuide } = await import(helpUrl);

    const brandingPath = '/workspaces/12/branding';
    const brandingTargets = [
        'workspace-branding-overview',
        'workspace-branding-profile',
        'workspace-branding-assets',
    ];

    assert.equal(resolveContextualHelpGuide(brandingPath), 'workspace');
    assert.equal(
        resolveContextualArticle(brandingPath),
        'workspaces-and-branches',
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(brandingPath),
        brandingTargets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(brandingPath, { canManage: true }),
        brandingTargets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(brandingPath, { canManage: false }),
        ['workspace-branding-overview', 'workspace-branding-assets'],
    );

    for (const target of brandingTargets) {
        assert.ok(
            workspaceBrandingPage.includes(
                'data-lenya-tour-target="' + target + '"',
            ) || workspaceBrandingPage.includes('tourTarget="' + target + '"'),
            'Missing real Workspace Branding target: ' + target,
        );
    }

    const industryPath = '/workspaces/12/industry-pack';
    const industryTargets = [
        'industry-pack-overview',
        'industry-pack-status',
        'industry-pack-integrations',
        'industry-pack-role-permissions',
        'industry-pack-history',
    ];
    const industryReadOnlyTargets = [
        'industry-pack-overview',
        'industry-pack-status',
        'industry-pack-required-modules',
        'industry-pack-capabilities',
        'industry-pack-integrations',
        'industry-pack-role-permissions',
        'industry-pack-history',
    ];

    assert.equal(resolveContextualHelpGuide(industryPath), 'workspace');
    assert.equal(
        resolveContextualArticle(industryPath),
        'workspaces-and-branches',
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(industryPath),
        industryTargets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(industryPath, { canManage: true }),
        industryTargets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(industryPath, { canManage: false }),
        industryReadOnlyTargets,
    );

    for (const target of [
        ...industryTargets,
        'industry-pack-required-modules',
        'industry-pack-capabilities',
    ]) {
        assert.ok(
            workspaceIndustryPacksPage.includes(
                'data-lenya-tour-target="' + target + '"',
            ) ||
                workspaceIndustryPacksPage.includes(
                    'tourTarget="' + target + '"',
                ),
            'Missing real Industry Pack target: ' + target,
        );
    }

    assert.match(
        organizationSection,
        /tourTarget\?: string/,
        'OrganizationSection must expose the optional reusable Spotlight target',
    );
    assert.match(
        organizationSection,
        /data-lenya-tour-target=\{tourTarget\}/,
        'OrganizationSection must put the target on its real card root',
    );
});

void test('Branch report Spotlights identify overview, filters and comparison results', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets, resolveContextualArticle } =
        await import(moduleUrl);
    const path = '/workspaces/12/branch-reports';
    const targets = [
        'branch-reports-overview',
        'branch-reports-filters',
        'branch-reports-results',
    ];

    assert.deepEqual(resolveContextualSpotlightTargets(path), targets);
    assert.equal(resolveContextualArticle(path), 'financial-reports-and-data');
    assert.ok(
        webRoutes.includes(
            "Route::get('/workspaces/{workspace}/branch-reports'",
        ),
        'Branch report Spotlight must follow its real workspace GET route',
    );

    for (const target of targets) {
        assert.ok(
            branchReportsPage.includes(
                'data-lenya-tour-target="' + target + '"',
            ),
            'Missing real branch-report Spotlight target: ' + target,
        );
    }
});

void test('Workspace member RBAC Spotlight follows the server-provided role-management capability', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets, resolveContextualArticle } =
        await import(moduleUrl);
    const path = '/workspaces/12/members';
    const baseTargets = [
        'workspace-overview',
        'workspace-invitations',
        'workspace-members',
    ];

    assert.equal(resolveContextualArticle(path), 'members-and-access');
    assert.deepEqual(resolveContextualSpotlightTargets(path), baseTargets);
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canManageRoles: false }),
        baseTargets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canManageRoles: true }),
        [...baseTargets, 'workspace-access-roles'],
    );

    assert.match(
        workspaceMembersPage,
        /<section[^>]*data-lenya-tour-target="workspace-access-roles"/,
        'The RBAC guidance target must be attached to its real permission-gated section',
    );
    assert.match(
        guide,
        /canManageRoles\?: boolean/,
        'Contextual help must accept the live page capability',
    );
    assert.match(
        guide,
        /isWorkspaceMembersPage\s*\?\s*props\.canManageRoles === true/,
        'The fourth RBAC step must only appear when the live role capability is true',
    );

    assert.equal(
        (
            localeMessages.match(
                /'contextualHelp\.workspaceMembers\.step\.4\.title':/g,
            ) ?? []
        ).length,
        5,
        'The RBAC tour title must be localized in all supported locales',
    );
    assert.equal(
        (
            localeMessages.match(
                /'contextualHelp\.workspaceMembers\.step\.4\.description':/g,
            ) ?? []
        ).length,
        5,
        'The RBAC tour description must be localized in all supported locales',
    );
});

void test('Purchase payment Spotlight follows the page canPay capability', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets } = await import(moduleUrl);
    const path = '/workspaces/12/store/purchase-payments';
    const targets = [
        'purchase-payments-overview',
        'purchase-payments-orders',
        'purchase-payments-entry',
    ];

    assert.deepEqual(resolveContextualSpotlightTargets(path), targets);
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canPay: true }),
        targets,
    );
    assert.deepEqual(
        resolveContextualSpotlightTargets(path, { canPay: false }),
        targets.slice(0, 2),
    );

    assert.match(
        guide,
        /canPay\?: boolean/,
        'Contextual help must accept the live payment capability',
    );
    assert.match(
        guide,
        /canPay: props\.canPay/,
        'Contextual help must forward the payment capability',
    );
    assert.match(
        storePurchasePaymentsPage,
        /props\.canPay\s*&&[\s\S]*data-lenya-tour-target="purchase-payments-entry"/,
        'The payment Spotlight target must exist only alongside the permitted payment form',
    );
});

void test('Read-only operations Spotlights do not lead to disabled create forms', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets } = await import(moduleUrl);
    const cases = [
        {
            path: '/workspaces/12/operations/parties',
            writeTarget: 'operations-parties-primary-task',
        },
        {
            path: '/workspaces/12/operations/catalog',
            writeTarget: 'operations-catalog-primary-task',
        },
        {
            path: '/workspaces/12/operations/sales',
            writeTarget: 'operations-sales-primary-task',
        },
        {
            path: '/workspaces/12/store/products',
            writeTarget: 'operations-catalog-primary-task',
        },
        {
            path: '/workspaces/12/store/purchases',
            writeTarget: 'operations-purchasing-primary-task',
        },
        {
            path: '/workspaces/12/store/sales',
            writeTarget: 'operations-pos-primary-task',
        },
        {
            path: '/workspaces/12/store/returns',
            writeTarget: 'operations-sales-primary-task',
        },
        {
            path: '/workspaces/12/store/orders',
            writeTarget: 'operations-sales-primary-task',
        },
        {
            path: '/workspaces/12/store/customers',
            writeTarget: 'operations-parties-primary-task',
        },
        {
            path: '/workspaces/12/store/suppliers',
            writeTarget: 'operations-parties-primary-task',
        },
    ];

    for (const { path, writeTarget } of cases) {
        const defaultTargets = resolveContextualSpotlightTargets(path);
        assert.ok(
            defaultTargets?.includes(writeTarget),
            path + ' should preserve its default write guide',
        );

        const readOnlyTargets = resolveContextualSpotlightTargets(path, {
            canManage: false,
        });
        assert.ok(
            readOnlyTargets !== null && !readOnlyTargets.includes(writeTarget),
            path + ' must not guide a read-only user to a disabled create form',
        );
        assert.ok(
            readOnlyTargets?.some((target) => target.endsWith('-overview')),
            path + ' must retain its safe overview target',
        );
        assert.ok(
            readOnlyTargets?.some((target) => target.endsWith('-navigation')),
            path + ' must retain its safe navigation target',
        );
        assert.deepEqual(
            resolveContextualSpotlightTargets(path, { canManage: true }),
            defaultTargets,
            path + ' must preserve all targets for a manager',
        );
    }
});

void test('Inventory Spotlight hides the write target without inventory management capability', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets } = await import(moduleUrl);
    const paths = [
        '/workspaces/12/operations/inventory',
        '/workspaces/12/store/inventory',
    ];
    const targets = [
        'operations-inventory-overview',
        'operations-inventory-navigation',
        'operations-inventory-primary-task',
    ];
    const readOnlyTargets = targets.slice(0, 2);

    for (const path of paths) {
        assert.deepEqual(resolveContextualSpotlightTargets(path), targets);
        assert.deepEqual(
            resolveContextualSpotlightTargets(path, {
                canManageInventory: false,
            }),
            readOnlyTargets,
        );
        assert.deepEqual(
            resolveContextualSpotlightTargets(path, {
                canManageInventory: true,
            }),
            targets,
        );
        assert.deepEqual(
            resolveContextualSpotlightTargets(path, {
                canManage: true,
                canManageInventory: false,
            }),
            readOnlyTargets,
            'Generic workspace management must not override the inventory-specific write capability',
        );
    }

    assert.match(
        guide,
        /canManageInventory\?: boolean/,
        'Contextual help must accept the live inventory capability',
    );
    assert.match(
        guide,
        /canManageInventory: props\.canManageInventory/,
        'Contextual help must pass the live capability into the route resolver',
    );
    assert.match(
        operationsLivePage,
        /disabled=\{!canManageInventory \|\| processing\}/,
        'The write task target must match the capability used by live inventory forms',
    );
});

void test('Workspace Organization Spotlights cover all real form sections', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets, resolveContextualArticle } =
        await import(moduleUrl);

    const helpModule = ts.transpileModule(contextualHelpRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const helpUrl =
        'data:text/javascript;base64,' +
        Buffer.from(helpModule.outputText).toString('base64');
    const { resolveContextualHelpGuide } = await import(helpUrl);

    const path = '/workspaces/12/organization';
    const targets = [
        'workspace-organization-overview',
        'organization-identity',
        'organization-contact',
        'organization-address',
        'organization-local-settings',
        'organization-status',
        'organization-review',
        'organization-save',
    ];

    assert.equal(resolveContextualHelpGuide(path), 'workspace');
    assert.equal(resolveContextualArticle(path), 'workspaces-and-branches');
    assert.deepEqual(resolveContextualSpotlightTargets(path), targets);
    assert.ok(
        webRoutes.includes("Route::get('/workspaces/{workspace}/organization'"),
        'Workspace organization Spotlight must follow its real GET route',
    );
    assert.match(
        workspaceOrganizationController,
        /assertCanManage\s*\(/,
        'Full organization-edit guidance must remain behind workspace management authorization',
    );

    for (const target of targets) {
        assert.ok(
            workspaceOrganizationPage.includes(
                'data-lenya-tour-target="' + target + '"',
            ) ||
                workspaceOrganizationPage.includes(
                    'tourTarget="' + target + '"',
                ),
            'Missing real Workspace Organization target: ' + target,
        );
    }
    assert.ok(
        workspaceOrganizationPage.includes(
            'data-lenya-tour-target="organization-save"',
        ),
        'The final save action must remain a Spotlight target',
    );
});

void test('Workspace Settings Spotlights focus on safe rename and sharing actions', async () => {
    const articleModule = ts.transpileModule(contextualArticleRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const moduleUrl =
        'data:text/javascript;base64,' +
        Buffer.from(articleModule.outputText).toString('base64');
    const { resolveContextualSpotlightTargets, resolveContextualArticle } =
        await import(moduleUrl);

    const helpModule = ts.transpileModule(contextualHelpRoutes, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    });
    const helpUrl =
        'data:text/javascript;base64,' +
        Buffer.from(helpModule.outputText).toString('base64');
    const { resolveContextualHelpGuide } = await import(helpUrl);

    const path = '/workspaces/12/settings';
    const targets = [
        'workspace-settings-overview',
        'workspace-settings-copy-link',
        'workspace-settings-rename',
        'workspace-settings-save',
    ];

    assert.equal(resolveContextualHelpGuide(path), 'workspace');
    assert.equal(resolveContextualArticle(path), 'workspaces-and-branches');
    assert.deepEqual(resolveContextualSpotlightTargets(path), targets);
    assert.ok(
        webRoutes.includes("Route::get('/workspaces/{workspace}/settings'"),
        'Workspace Settings Spotlight must follow its real GET route',
    );
    assert.match(
        workspaceSettingsController,
        /assertCanManage\s*\(/,
        'Workspace settings must remain behind management authorization',
    );
    assert.ok(
        workspaceSettingsPage.includes('{canArchive && ('),
        'Owner-only archive UI must remain gated by the page capability',
    );
    assert.equal(
        targets.some((target) => target.includes('archive')),
        false,
        'The contextual guide must not promote destructive workspace archiving',
    );

    for (const target of targets) {
        assert.ok(
            workspaceSettingsPage.includes(
                'data-lenya-tour-target="' + target + '"',
            ),
            'Missing real Workspace Settings target: ' + target,
        );
    }
});
