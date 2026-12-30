import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');
const compact = (path) => read(path).replace(/\s+/g, ' ').trim();
const localeCatalog = read('resources/js/lib/locale.ts');
const compactLocaleCatalog = localeCatalog.replace(/\s+/g, ' ');
const pages = {
    dashboard: 'resources/js/pages/dashboard.tsx',
    onboarding: 'resources/js/pages/workspaces/create.tsx',
    organization: 'resources/js/pages/workspaces/organization/edit.tsx',
    branches: 'resources/js/pages/workspaces/branches/index.tsx',
};

await test('all Core Workspace target pages exist', () => {
    for (const path of Object.values(pages)) {
        assert.equal(
            existsSync(resolve(root, path)),
            true,
            path + ' must exist',
        );
    }
});

await test('business onboarding retains the existing nested payload keys', () => {
    const source = read(pages.onboarding);
    for (const key of [
        'name',
        'organization.name',
        'organization.legal_name',
        'organization.business_type',
        'organization.registration_number',
        'organization.tax_id',
        'organization.email',
        'organization.phone',
        'organization.website',
        'organization.country_code',
        'organization.province',
        'organization.city',
        'organization.address',
        'organization.postal_code',
        'organization.timezone',
        'organization.currency',
    ]) {
        assert.ok(source.includes(key), 'missing onboarding key: ' + key);
    }
});

await test('business onboarding selects data-driven workspace profiles from the canonical family catalog', () => {
    const onboarding = read(pages.onboarding);
    const organization = read(pages.organization);
    const businessTypes = read(
        'app/Support/Workspaces/OrganizationBusinessType.php',
    );
    const profileCatalog = read(
        'app/Support/Workspaces/WorkspaceProfileCatalog.php',
    );

    for (const value of [
        'retail',
        'restaurant',
        'cafe',
        'gaming_center',
        'hotel',
        'guest_house',
    ]) {
        assert.ok(
            businessTypes.includes("'" + value + "'"),
            'canonical organization catalog is missing ' + value,
        );
        assert.ok(
            profileCatalog.includes("'commercial." + value + "'"),
            'workspace profile catalog is missing commercial.' + value,
        );
    }

    for (const profile of [
        'industrial.factory',
        'industrial.workshop',
        'industrial.production_unit',
        'industrial.assembly_unit',
        'contracting.independent',
        'contracting.company',
        'contracting.project_team',
    ]) {
        assert.ok(
            profileCatalog.includes("'" + profile + "'"),
            'workspace profile catalog is missing ' + profile,
        );
    }

    assert.match(onboarding, /workspaceFamilies: WorkspaceFamilyOption\[\]/);
    assert.match(onboarding, /workspaceProfiles: WorkspaceProfileOption\[\]/);
    assert.match(onboarding, /id="workspace-family"/);
    assert.match(onboarding, /id="workspace-profile"/);
    assert.match(onboarding, /workspaceFamilies\.map/);
    assert.match(onboarding, /familyProfiles\.map/);
    assert.match(onboarding, /profile\.business_type \?\? ''/);
    assert.match(onboarding, /profile\.industry_type \?\? ''/);
    assert.match(onboarding, /profile\.contracting_type \?\? ''/);
    assert.match(onboarding, /organization\.business_type/);
    assert.match(organization, /field\.name === 'business_type' \?/);
    assert.match(organization, /businessTypeOptions\.map/);
    assert.match(organization, /form\.errors\.business_type/);
    assert.doesNotMatch(onboarding, /Field id="business-type"/);
});

await test('Inertia endpoints match the existing web routes', () => {
    const onboarding = read(pages.onboarding);
    const organization = read(pages.organization);
    const branches = read(pages.branches);
    assert.match(onboarding, /post\('\/workspaces\/business'/);
    assert.match(
        organization,
        /put\('\/organizations\/'\s*\+\s*organization\.id/,
    );
    assert.match(
        branches,
        /post\('\/workspaces\/'\s*\+\s*workspace\.id\s*\+\s*'\/branches'/,
    );
    assert.match(branches, /put\('\/branches\/'\s*\+\s*editing\.id/);
    assert.match(
        branches,
        /router\.delete\('\/branches\/'\s*\+\s*pendingDelete\.id/,
    );
});

await test('pages expose empty and validation-error states', () => {
    const dashboard = read(pages.dashboard);
    const onboarding = read(pages.onboarding);
    const organization = read(pages.organization);
    const branches = read(pages.branches);
    assert.match(dashboard, /WorkspaceEmptyState/);
    assert.match(onboarding, /role="alert"/);
    assert.match(onboarding, /InputError/);
    assert.match(organization, /InputError/);
    assert.match(organization, /Object\.keys\(form\.errors\)/);
    assert.match(branches, /WorkspaceEmptyState/);
    assert.match(branches, /InputError/);
    assert.match(branches, /pendingDelete/);
});

await test('UI does not introduce mock API calls or browser persistence', () => {
    for (const path of Object.values(pages)) {
        const source = read(path);
        assert.doesNotMatch(
            source,
            /\bfetch\s*\(|\baxios\s*\.|localStorage|sessionStorage/,
        );
    }
});

await test('protected membership audit and live shared operations dashboard remain intact', () => {
    const members = read('resources/js/pages/workspaces/members/index.tsx');
    const operations = read(
        'resources/js/pages/workspaces/operations/index.tsx',
    );
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const routes = read('routes/operations.php');

    assert.match(members, /تاریخچه فعالیت‌ها/);
    assert.match(members, /auditEvents\.map/);
    assert.match(
        operations,
        /const props = usePage\(\)\.props as unknown as PageProps/,
    );
    assert.match(operations, /metrics\.products/);
    assert.match(operations, /recentSales/);
    assert.match(operations, /recentPurchases/);
    assert.match(operations, /recentMovements/);
    assert.match(operations, /props\.canManageInventory/);
    assert.match(operations, /OperationsDashboard\.layout/);
    assert.match(controller, /public function dashboard\(/);
    assert.match(routes, /workspaces\.operations\.dashboard/);
    assert.doesNotMatch(
        operations,
        /OperationsShell|SamplePageNote|sampleSales|samplePurchases/,
    );
});

await test('dashboard uses the existing tenant-switch endpoint rather than inventing workspace switching', () => {
    const dashboard = read(pages.dashboard);
    const switcher = read(
        'resources/js/components/workspaces/core/WorkspaceTenantSwitcher.tsx',
    );
    assert.match(dashboard, /WorkspaceTenantSwitcher/);
    assert.match(switcher, /router\.post\(\s*'\/tenant\/switch'/);
    assert.match(switcher, /tenant_id:\s*Number\(nextId\)/);
    assert.match(switcher, /tenants\.length < 2/);
});

await test('onboarding prevents skipping required identity steps', () => {
    const source = read(pages.onboarding);
    assert.match(source, /function goToStep\(targetStep: number\)/);
    assert.match(source, /firstMissingStep/);
    assert.match(source, /localErrors\['organization\.name'\]/);
    assert.match(source, /onStepChange=\{goToStep\}/);
});

await test('branch deletion is single-flight and filtered empty states are recoverable', () => {
    const source = compact(pages.branches);
    for (const token of [
        'const [deleting, setDeleting] = useState(false)',
        'function requestDelete(branch: Branch)',
        "setDeleteError('');",
        'onDelete={requestDelete}',
        'setPendingDelete(null)',
        'onStart: () => setDeleting(true)',
        'onFinish: () => setDeleting(false)',
        'branch.management.deleteSuccess',
        'branch.management.createdToast',
        'branch.management.formSaved',
        'disabled={deleting}',
        'branch.management.deleteFailed',
        'role="group"',
        'aria-labelledby="delete-branch-title"',
        "aria-live={deleteError ? 'assertive' : 'polite'}",
        'aria-atomic="true"',
        'branch.management.clearFilters',
    ]) {
        assert.ok(
            typeof token === 'string'
                ? source.includes(token)
                : token.test(source),
            'Missing branch UX contract: ' + token,
        );
    }
    assert.ok(
        source.includes('aria-live={') &&
            source.includes("feedback.type === 'alert'") &&
            source.includes("'assertive'") &&
            source.includes("'polite'"),
    );
    for (const [key, copy] of [
        ['branch.management.deleteSuccess', 'شعبه با موفقیت حذف شد.'],
        ['branch.management.createdToast', 'شعبه جدید با موفقیت ثبت شد'],
        ['branch.management.formSaved', 'تغییرات شعبه با موفقیت ذخیره شد.'],
        ['branch.management.deleteFailed', 'حذف شعبه انجام نشد.'],
        ['branch.management.clearFilters', 'پاک‌کردن جست‌وجو و فیلترها'],
    ]) {
        assert.ok(compactLocaleCatalog.includes("'" + key + "': '" + copy));
    }
});

await test('business workspace cards expose the dedicated dashboard for every supported business type', () => {
    const source = compact(
        'resources/js/components/workspaces/core/WorkspaceCard.tsx',
    );

    for (const token of [
        'retail',
        'restaurant',
        'cafe',
        'gaming_center',
        'hotel',
        'guest_house',
        'workspace.canReadStore',
        'workspace.canReadRestaurant',
        'workspace.canReadGaming',
        'workspace.canReadHospitality',
        "profileFamily === 'industrial'",
        'workspace.canReadManufacturing',
        "'/manufacturing'",
        "profileFamily === 'contracting'",
        'workspace.canReadProjects',
        "'/projects'",
        'workspace.card.open.manufacturing',
        'workspace.card.open.projects',
        'workspace.active_branches_count === 0',
        'workspace.card.branch.first',
        'workspace.card.branch.activate',
        "'/branches'",
        "'/store'",
        "'/restaurant'",
        "'/gaming'",
        "'/hospitality'",
        'workspace.card.open.store',
        'workspace.card.open.restaurant',
        'workspace.card.open.cafe',
        'workspace.card.open.gaming',
        'workspace.card.open.hotel',
        'workspace.card.open.hospitality',
    ]) {
        assert.ok(
            source.includes(token),
            'Missing business dashboard contract: ' + token,
        );
    }

    assert.match(
        read('routes/operations.php'),
        /workspaces\/\{workspace\}\/store/,
    );
    assert.match(
        read('routes/restaurant.php'),
        /get\('\/workspaces\/\{workspace\}\/restaurant'/,
    );
    assert.match(
        read('routes/gaming.php'),
        /get\('\/workspaces\/\{workspace\}\/gaming'/,
    );
    assert.match(
        read('routes/hospitality.php'),
        /get\('\/workspaces\/\{workspace\}\/hospitality'/,
    );

    const inertia = compact('app/Http/Middleware/HandleInertiaRequests.php');

    for (const capability of [
        'canReadStore',
        'canReadRestaurant',
        'canReadGaming',
        'canReadHospitality',
        'canReadManufacturing',
        'canReadProjects',
    ]) {
        assert.ok(
            inertia.includes(capability),
            'Missing server capability: ' + capability,
        );
    }

    assert.match(source, /workspace\.isArchived/);
    assert.match(source, /isPersonal/);
    assert.match(source, /const roleLabel/);
    assert.match(source, /switch \(workspace\.role\)/);
    assert.match(source, /workspace\.isCollaborative &&/);
    assert.doesNotMatch(source, /workspace\.role\s*===|permissions\.includes/);
});

await test('Lenya Home is named consistently and all specialized dashboards can return to it', () => {
    const dashboard = read(pages.dashboard);
    assert.match(dashboard, /translate\(locale,\s*'dashboard\.title'\)/);
    assert.ok(
        dashboard.includes("breadcrumbs: [{ title: 'dashboard.breadcrumb' }]"),
    );
    const breadcrumbComponent = read('resources/js/components/breadcrumbs.tsx');
    assert.match(breadcrumbComponent, /translate\(locale,\s*item\.title\)/);
    for (const key of ['dashboard.title', 'dashboard.breadcrumb']) {
        assert.equal(
            (localeCatalog.match(new RegExp("'" + key + "':", 'g')) ?? [])
                .length,
            5,
            key + ' must be translated in all supported locales.',
        );
    }

    for (const path of [
        'resources/js/pages/verticals/gaming/live/index.tsx',
        'resources/js/pages/verticals/hospitality/live/index.tsx',
        'resources/js/pages/verticals/restaurant/live/index.tsx',
        'resources/js/pages/verticals/store/live/index.tsx',
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    ]) {
        assert.match(read(path), /<Link href="\/dashboard">خانه Lenya<\/Link>/);
    }
});

await test('workspace cards reflect write access from each supported vertical', () => {
    const card = compact(
        'resources/js/components/workspaces/core/WorkspaceCard.tsx',
    );
    const tenancy = compact('resources/js/types/tenancy.ts');

    for (const permission of [
        'canWriteGaming',
        'canWriteHospitality',
        'canWriteRestaurant',
        'canWriteStore',
    ]) {
        assert.ok(
            tenancy.includes(permission),
            'Missing typed capability: ' + permission,
        );
        assert.ok(
            card.includes('workspace.' + permission),
            'Card ignores ' + permission,
        );
    }

    const operations = compact(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.ok(operations.includes('branches.length > 1'));
    assert.ok(operations.includes('نمای کلی'));
    const inertia = compact('app/Http/Middleware/HandleInertiaRequests.php');
    assert.ok(inertia.includes('$hasAnyBranchMembership'));
    assert.ok(inertia.includes('$hasScopedBranchManagement'));
    assert.ok(inertia.includes("'canWriteGaming'"));
});

await test('multi-branch vertical dashboards expose only authorized branch choices', () => {
    const switcher = compact(
        'resources/js/components/workspaces/core/WorkspaceBranchSwitcher.tsx',
    );

    assert.match(
        switcher,
        /if\s*\(\s*!Array\.isArray\(branches\)\s*\|\|\s*branches\.length\s*<=\s*1\s*\)\s*return\s+null/,
    );
    assert.ok(switcher.includes('router.get('));
    assert.ok(switcher.includes("'/workspaces/'"));
    assert.ok(switcher.includes("'/branches/'"));

    for (const [path, vertical] of [
        ['resources/js/pages/verticals/gaming/live/index.tsx', 'gaming'],
        [
            'resources/js/pages/verticals/hospitality/live/index.tsx',
            'hospitality',
        ],
        [
            'resources/js/pages/verticals/restaurant/live/index.tsx',
            'restaurant',
        ],
    ]) {
        const page = compact(path);
        assert.ok(page.includes('WorkspaceBranchSwitcher'));
        assert.ok(page.includes('vertical="' + vertical + '"'));
        assert.ok(
            page.includes(
                vertical === 'gaming'
                    ? 'branches={props.branches}'
                    : 'branches={props.availableBranches}',
            ),
        );
        const branchSwitcherAt = page.indexOf('<WorkspaceBranchSwitcher');
        assert.ok(branchSwitcherAt >= 0);

        if (vertical === 'restaurant') {
            assert.ok(page.includes('</Button> <WorkspaceBranchSwitcher'));
        } else {
            const verticalHomeAt = page.indexOf('<VerticalHomeLink');
            assert.ok(page.includes('</Button> <VerticalHomeLink'));
            assert.ok(verticalHomeAt >= 0 && verticalHomeAt < branchSwitcherAt);
        }
    }
});

await test('Gaming operators receive only scoped invoice payment capability', () => {
    const permissions = read(
        'app/Support/Workspaces/WorkspacePermissionCatalog.php',
    );
    const gaming = read('app/Services/Gaming/GamingCenterService.php');
    const finance = read(
        'app/Services/Financial/RecordFinancialTransaction.php',
    );
    const authorization = read(
        'app/Support/Financial/FinancialAccountAuthorization.php',
    );
    const reportBuilder = read(
        'app/Services/Workspaces/BuildVerticalOperationalReport.php',
    );
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );

    assert.ok(permissions.includes('gaming.payments.receive'));
    assert.ok(permissions.includes('gaming.configuration.manage'));
    assert.ok(
        gaming.includes(
            '$canReadSessionInvoices = $canViewFinance || $canReceivePayments',
        ),
    );
    assert.ok(gaming.includes("'canReceivePayments' => $canReceivePayments"));
    assert.ok(gaming.includes("'canManageFinance' => $canManageFinance"));
    assert.ok(
        gaming.includes("'canManageConfiguration' => $canManageConfiguration"),
    );
    assert.ok(gaming.includes("'canViewReports' => $canViewReports"));
    assert.ok(gaming.includes('resolveOperatorPaymentDestination'));
    assert.ok(
        gaming.includes('$this->resolveRentIncomeCategoryId($workspace)'),
    );
    assert.ok(gaming.includes('$accounts->count() !== 1'));
    assert.ok(finance.includes('executeForGamingPayment'));
    assert.ok(authorization.includes('assertCanReceiveGamingPayment'));
    assert.ok(reportBuilder.includes("$vertical === 'gaming'"));
    assert.ok(reportBuilder.includes("'reports.view'"));
    assert.ok(
        controller.includes(
            "'financial_account_id' => ['sometimes', 'nullable'",
        ),
    );
    assert.ok(!controller.includes("with('ledger_entry_id'"));
    assert.match(
        page,
        /function paymentConfigurationNotice\([\s\S]*?if \(!props\.canManageFinance\) return null;/,
    );
    assert.match(page, /billStatusLabel\[\s*session\.bill\s*\.status\s*\]/);
    assert.ok(page.includes('props.canViewFinance && ('));
    assert.ok(page.includes('props.canManageConfiguration'));
    assert.ok(page.includes('props.canViewReports &&'));
});

await test('personal workspace cards enter the dedicated Personal Finance experience', () => {
    const source = compact(
        'resources/js/components/workspaces/core/WorkspaceCard.tsx',
    );
    assert.ok(source.includes('isPersonal ? ('));
    assert.ok(source.includes('personal-finance'));
    assert.ok(source.includes("'workspace.card.open.personalFinance'"));
    assert.ok(source.includes('financial-accounts'));
});

await test('workspace budget dates come from the organization-local server date', () => {
    const source = compact('resources/js/pages/workspaces/budgets/index.tsx');
    assert.match(source, /today: string/);
    assert.match(source, /canManageWorkspaceWide: boolean/);
    assert.match(source, /today, }: Props/);
    assert.doesNotMatch(source, /function localDateString\\(\\): string/);
    assert.doesNotMatch(
        source,
        /new Date\\(\\)\\.toISOString\\(\\)\\.slice\\(0, 10\\)/,
    );
    assert.match(source, /starts_on: today/);
    assert.match(source, /ends_on: today/);
});

await test('workspace members page displays and enforces the active plan member quota', () => {
    const source = compact('resources/js/pages/workspaces/members/index.tsx');
    assert.match(
        source,
        /memberQuota: \{ limit: number \| null; used: number; remaining: number \| null;? \}/,
    );
    assert.match(source, /اعضای فعال:/);
    assert.match(source, /memberQuota\.remaining === 0/);
    assert.match(source, /memberQuota\.limit === null/);
    assert.match(
        source,
        /disabled=\{\s*form\.processing\s*\|\|\s*memberQuota\.remaining === 0\s*\}/,
    );
    assert.doesNotMatch(
        source,
        /disabled=\{[^}]*memberQuota\.(?:limit|remaining) === null/,
        'Unlimited member quotas must not disable invitations.',
    );
    assert.match(source, /invitationErrors\.plan/);
});

await test('workspace member access changes require confirmation and expose mutation states', () => {
    const source = compact('resources/js/pages/workspaces/members/index.tsx');
    assert.match(
        source,
        /مدیر به عملیات مدیریتی مجاز این فضای کاری دسترسی خواهد داشت/,
    );
    assert.match(source, /دسترسی او به این فضای کاری قطع می‌شود/);
    assert.match(source, /window\.confirm\(confirmation\)/);
    assert.match(source, /mutationRef\.current/);
    assert.match(source, /onFinish: \(\) =>/);
    assert.match(source, /role=\{feedback\.type\}/);
    assert.match(
        source,
        /aria-live=\{\s*feedback\.type === 'alert' \? 'assertive' : 'polite'\s*\}/,
    );
    assert.match(source, /aria-atomic="true"/);
    assert.match(source, /pendingMutation !== null/);
});

await test('plans page distinguishes enabled entitlements and handles an empty plan catalog', () => {
    const source = compact('resources/js/pages/plans/index.tsx');
    assert.match(source, /plan\.personalFinanceEnabled \?/);
    assert.match(
        source,
        /function businessWorkspaceText\(plan: Plan\): string/,
    );
    assert.match(source, /switch \(plan\.businessWorkspaceMode\)/);
    for (const mode of ['none', 'limited', 'multi']) {
        assert.ok(source.includes("case '" + mode + "'"));
    }
    assert.match(source, /CircleX/);
    assert.match(source, /plans\.length > 0/);
    assert.match(source, /فعلاً پلنی برای نمایش در دسترس نیست/);
    assert.match(source, /پرداخت پس از تأیید پذیرنده فعال می‌شود/);
    assert.match(source, /disabled/);
    assert.match(source, /قیمت‌گذاری و پرداخت هنوز فعال نشده است/);
    assert.match(
        source,
        /plans\.length > 0 && \([\s\S]*?چطور پلن مناسب را انتخاب کنیم/,
    );
});

await test('organization status changes require explicit confirmation before save', () => {
    const source = read(pages.organization);
    assert.match(source, /form\.data\.status !== organization\.status/);
    assert.match(
        source,
        /const confirmation\s*=\s*form\.data\.status\s*===\s*'inactive'/,
    );
    assert.match(source, /window\.confirm\(confirmation\)/);
    assert.match(source, /if \(form\.processing\) return/);
    assert.match(source, /form\.put\('\/organizations\/' \+ organization\.id/);
});

await test('workspace invitation copy does not promise email delivery before mail configuration', () => {
    const source = compact('resources/js/pages/workspaces/members/index.tsx');
    assert.match(source, /دعوت‌نامه در سامانه ایجاد می‌شود/);
    assert.match(
        source,
        /ارسال و تحویل ایمیل به تنظیمات کانال ایمیل وابسته است/,
    );
    assert.match(source, /دریافت ایمیل را قطعی فرض نکنید/);
    assert.doesNotMatch(source, /دعوت‌نامه به ایمیل ارسال می‌شود و تا ۷۲ ساعت/);
});

await test('financial account deactivation requires confirmation and guarded feedback', () => {
    const source = compact(
        'resources/js/pages/workspaces/financial-accounts/index.tsx',
    );
    assert.match(source, /function toggleAccountStatus\(account: Account\)/);
    assert.match(source, /window\.confirm\(confirmation\)/);
    assert.match(source, /statusMutationRef\.current/);
    assert.match(source, /disabled=\{\s*pendingAccountId !== null\s*\}/);
    assert.match(source, /role=\{statusFeedback\.type\}/);
    assert.match(
        source,
        /aria-live=\{\s*statusFeedback\.type === 'alert' \? 'assertive' : 'polite'\s*\}/,
    );
});

await test('budget archive and reactivation require confirmation and guarded feedback', () => {
    const source = compact('resources/js/pages/workspaces/budgets/index.tsx');
    assert.match(source, /function toggleBudgetStatus\(budget: Budget\)/);
    assert.match(source, /window\.confirm\(confirmation\)/);
    assert.match(source, /statusMutationRef\.current/);
    assert.match(source, /disabled=\{\s*pendingBudgetId !== null\s*\}/);
    assert.match(source, /role=\{statusFeedback\.type\}/);
    assert.match(
        source,
        /aria-live=\{\s*statusFeedback\.type === 'alert' \? 'assertive' : 'polite'\s*\}/,
    );
});

await test('ledger category and cost center status changes require confirmation and guarded feedback', () => {
    const source = compact('resources/js/pages/workspaces/ledger/index.tsx');
    assert.match(
        source,
        /function toggleFinancialSetting\(\s*kind: 'category' \| 'cost-center'/,
    );
    assert.match(source, /window\.confirm\(confirmation\)/);
    assert.match(source, /statusMutationRef\.current/);
    assert.match(source, /disabled=\{\s*pendingStatusKey !== null\s*\}/);
    assert.match(
        source,
        /aria-live=\{\s*statusFeedback\.type === 'alert' \? 'assertive' : 'polite'\s*\}/,
    );
    assert.match(source, /toggleFinancialSetting\(\s*'category'/);
    assert.match(source, /toggleFinancialSetting\(\s*'cost-center'/);
});

await test('organization deactivation or reactivation requires explicit confirmation', () => {
    const source = compact(
        'resources/js/pages/workspaces/organization/edit.tsx',
    );
    assert.match(source, /form\.data\.status !== organization\.status/);
    assert.match(
        source,
        /const confirmation = form\.data\.status === 'inactive'/,
    );
    assert.match(source, /window\.confirm\(confirmation\)/);
    assert.match(source, /if \(form\.processing\) return/);
});

await test('workspace cards gate navigation with server-resolved capabilities', () => {
    const types = compact('resources/js/types/tenancy.ts');
    const card = compact(
        'resources/js/components/workspaces/core/WorkspaceCard.tsx',
    );
    for (const capability of [
        'canViewWorkspaceSettings',
        'canViewBranches',
        'canViewMembers',
        'canViewFinancialAccounts',
        'canReadOperations',
        'canReadStore',
        'canReadRestaurant',
        'canReadGaming',
        'canReadHospitality',
        'canViewReports',
    ]) {
        assert.match(types, new RegExp(capability + ': boolean'));
        assert.ok(
            card.includes('workspace.' + capability),
            'WorkspaceCard must use ' + capability,
        );
    }
    for (const capability of [
        'canReadRestaurant',
        'canReadGaming',
        'canReadHospitality',
    ]) {
        assert.match(types, new RegExp(capability + ': boolean'));
        assert.ok(card.includes('workspace.' + capability));
    }
    assert.match(card, /workspace\.canReadStore/);
    assert.match(card, /const roleLabel/);
    assert.match(card, /switch \(workspace\.role\)/);
    assert.match(card, /workspace\.isCollaborative &&/);
    assert.doesNotMatch(card, /workspace\.role\s*===|permissions\.includes/);
});

await test('read-only workspaces explain preserved data and disabled writes', () => {
    const source = read(
        'resources/js/components/workspaces/core/WorkspaceCard.tsx',
    );
    assert.match(source, /isViewOnly &&/);
    assert.match(source, /workspace\.card\.badge\.readOnly/);
    assert.match(source, /workspace\.card\.readOnly\.subscription/);
    assert.match(source, /workspace\.card\.readOnly\.access/);
    assert.match(source, /role="note"/);
});

await test('financial reports and ledger provide mobile record cards', () => {
    const ledger = compact('resources/js/pages/workspaces/ledger/index.tsx');
    assert.match(ledger, /className="space-y-3 md:hidden"/);
    assert.match(ledger, /<article key=\{entry\.id\}/);
    assert.match(ledger, /function reverseEntry\(entry: Entry\)/);
    assert.match(ledger, /pendingReverseId !== null/);
    assert.match(
        ledger,
        /aria-live=\{\s*reverseFeedback\.type === 'alert' \? 'assertive' : 'polite'\s*\}/,
    );
    assert.match(ledger, /<th scope="col"/);

    const reports = compact(
        'resources/js/pages/workspaces/financial-reports/index.tsx',
    );
    assert.match(reports, /className="grid gap-4 md:grid-cols-2/);
    assert.match(reports, /<article key=\{item\.currency\}/);
    assert.match(reports, /<th scope="col"/);
});

await test('workspace ledger renders event timestamps in the organization timezone', () => {
    const source = compact('resources/js/pages/workspaces/ledger/index.tsx');
    assert.match(source, /timezone: string/);
    assert.match(
        source,
        /formatPersianDateTime\(\s*entry\.occurredAt,\s*workspace\.timezone\s*,?\s*\)/,
    );
});

await test('dashboard presents the personal profile and activity sections without replacing live tenancy contracts', () => {
    const dashboard = read(pages.dashboard);
    const styles = read('resources/css/dashboard-experience.css');
    const profileStyles = read('resources/css/dashboard-profile.css');
    const card = read(
        'resources/js/components/workspaces/core/WorkspaceCard.tsx',
    );

    for (const token of [
        'function PersonalProfileCard',
        'DashboardLayoutBuilder',
        'dashboardLayoutItems',
        'UserActivityCalendar',
        'MostActiveWorkspaces',
        'dashboardInsights',
        'achievements',
        'WorkspaceTenantSwitcher',
        'WorkspaceQuotaNotice',
        'WorkspaceOwnershipRequests',
        'WorkspaceEmptyState',
        'WorkspaceCard',
        'workspaceFilter === option.value',
        'data-dashboard-reveal',
        'tenancy.currentWorkspace',
        'tenancy.subscription',
    ]) {
        assert.ok(dashboard.includes(token), 'Dashboard is missing ' + token);
    }

    assert.match(styles, /\.dashboard-layout-grid\s*\{/);
    assert.match(profileStyles, /\.dashboard-profile-card/);
    assert.match(styles, /@media \(prefers-reduced-motion: reduce\)/);
    assert.match(styles, /@media \(max-width: 767px\)/);
    assert.ok(card.includes('workspace.canViewFinancialAccounts'));
    assert.match(card, /workspace\.canReadOperations/);
    assert.match(card, /workspace\.canViewMembers/);
    assert.doesNotMatch(
        dashboard,
        /\bfetch\s*\(|\baxios\s*\.|localStorage|sessionStorage/,
    );
});

await test('application shell keeps a persistent desktop rail and adaptive mobile dock', async () => {
    const layout = read('resources/js/layouts/app/app-sidebar-layout.tsx');
    const navigation = read('resources/js/components/app-top-navigation.tsx');
    const workspaceNavigation = read(
        'resources/js/components/app-workspace-navigation.tsx',
    );
    const mobileNavigation = read(
        'resources/js/components/app-mobile-navigation.tsx',
    );

    assert.match(layout, /AppShell variant="header"/);
    assert.ok(layout.includes('<AppWorkspaceNavigation'));
    assert.ok(layout.includes('collapsed={sidebarCollapsed}'));
    assert.ok(layout.includes('commandOpen={commandOpen}'));
    assert.ok(layout.includes('<AppMobileNavigation'));
    assert.doesNotMatch(layout, /<AppSidebar\s*\/>|variant="sidebar"/);

    assert.ok(navigation.includes('onCommandOpenChange'));
    assert.ok(navigation.includes('controlledCommandOpen'));
    assert.ok(navigation.includes('<Sheet'));
    assert.ok(navigation.includes('SheetClose'));
    assert.ok(navigation.includes('/tenant/switch'));
    assert.ok(navigation.includes('WorkspaceSwitcher'));
    assert.ok(navigation.includes('UserMenuContent'));

    assert.ok(workspaceNavigation.includes('buildShortcutGroups'));
    assert.ok(workspaceNavigation.includes('onToggleCollapsed'));
    assert.match(workspaceNavigation, /function isActive\(href: string\)/);
    assert.match(
        workspaceNavigation,
        /currentUrl === targetPath \|\| currentUrl\.startsWith\(sectionPath\)/,
    );
    assert.match(workspaceNavigation, /aria-current=\{/);
    assert.ok(mobileNavigation.includes('buildShortcutGroups'));
    assert.ok(mobileNavigation.includes('onOpenCommandCenter'));
});
await test('top navigation is a searchable Lenya command center with capability-gated product shortcuts', () => {
    const navigation = read('resources/js/components/app-top-navigation.tsx');
    const styles = read('resources/css/app-navigation.css');

    for (const token of [
        'buildShortcutGroups',
        'workspace.isArchived',
        'canCreateWorkspace',
        'workspace.organization?.business_type',
        'WorkspaceSwitcher',
        'workspace.canReadOperations',
        'workspace.canAccessStore',
        'workspace.canReadManufacturing',
        'workspace.canReadProjects',
        'workspace.canViewFinancialAccounts',
        'workspace.canViewWorkspaceSettings',
        'workspace.canViewBranches',
        'workspace.canViewMembers',
        'workspace.canReadRestaurant',
        '/personal-finance/transactions',
        '/personal-finance/recurring',
        '/operations/inventory',
        '/store/products',
        '/projects/reports/period',
        '/restaurant',
        '/gaming',
        '/hospitality',
        'event.ctrlKey',
        'event.metaKey',
        'SheetContent',
        'navigation.searchPlaceholder',
    ]) {
        assert.ok(
            navigation.includes(token),
            'Missing command-center contract: ' + token,
        );
    }

    assert.doesNotMatch(
        navigation,
        /laravel\.com\/docs|github\.com\/moeinmehrabanstarboy/,
        'External documentation and repository links must not appear in product navigation.',
    );
    assert.match(styles, /\.lenya-command-card:hover/);
    assert.match(styles, /@media \(prefers-reduced-motion: reduce\)/);
    assert.match(styles, /\.lenya-command-sheet/);
});

await test('command center exposes advanced business finance and store catalog routes', () => {
    const navigation = read('resources/js/components/app-top-navigation.tsx');
    for (const token of [
        '/cheques',
        '/cheques/aging',
        '/cheque-reminders',
        '/tax-invoices',
        '/tax-invoices/registry',
        '/financial-payables',
        '/financial-receivables',
        '/bank-reconciliation',
        '/financial-balances',
        '/financial-analytics',
        '/store-catalog',
    ]) {
        assert.ok(
            navigation.includes(token),
            'Missing product shortcut: ' + token,
        );
    }
});

await test('command shortcut imports and landing scripts use module scope', () => {
    const navigation = read('resources/js/components/app-top-navigation.tsx');
    const landing = read('resources/js/landing.ts');
    const experience = read('resources/js/landing-experience.ts');

    assert.match(navigation, /\bZap,/);
    assert.match(landing, /^export \{\};/);
    assert.match(experience, /^export \{\};/);
});

await test('product-wide UI system styles all shared operational primitives', () => {
    const styles = read('resources/css/app-ui-system.css');
    const appStyles = read('resources/css/app.css');
    const content = read('resources/js/components/app-content.tsx');

    assert.match(appStyles, /@import '\.\/app-ui-system\.css';/);
    assert.match(content, /lenya-app-content/);
    for (const slot of ['card', 'input', 'select-trigger', 'button', 'badge']) {
        assert.match(
            styles,
            new RegExp('\\[data-slot=[\'"]' + slot + '[\'"]\\]'),
            'Missing UI system contract: ' + slot,
        );
    }

    for (const token of [
        'table thead th',
        'table tbody tr:hover',
        '.lenya-form-grid',
        '.lenya-filter-bar',
        '.lenya-table-shell',
        '.lenya-empty-state',
        '@media (max-width: 640px)',
        '@media (prefers-reduced-motion: reduce)',
    ]) {
        assert.ok(
            styles.includes(token),
            'Missing UI system contract: ' + token,
        );
    }
});

await test('workspace operations and administration pages share the focused UI system', () => {
    const targets = [
        'resources/js/pages/workspaces/manufacturing/index.tsx',
        'resources/js/pages/workspaces/projects/index.tsx',
        'resources/js/pages/workspaces/financial-reports/index.tsx',
        'resources/js/pages/workspaces/settings/edit.tsx',
        'resources/js/pages/workspaces/organization/edit.tsx',
        'resources/js/pages/workspaces/branches/index.tsx',
        'resources/js/pages/workspaces/members/index.tsx',
    ];

    for (const path of targets) {
        assert.match(
            read(path),
            /workspace-command-page/,
            path + ' must use the shared workspace UI',
        );
    }

    const stylesheet = read('resources/css/workspace-command-page.css');
    assert.match(stylesheet, /workspace-command-page > header/);
    assert.match(stylesheet, /workspace-command-page :where\(input/);
    assert.match(stylesheet, /@media \(max-width: 640px\)/);
    assert.match(stylesheet, /prefers-reduced-motion/);
});

await test('finance and subscription pages share the responsive visual shell', () => {
    const targets = [
        'resources/js/pages/plans/index.tsx',
        'resources/js/pages/workspaces/budgets/index.tsx',
        'resources/js/pages/workspaces/cheques/aging.tsx',
        'resources/js/pages/workspaces/cheques/index.tsx',
        'resources/js/pages/workspaces/cheques/reminders.tsx',
        'resources/js/pages/workspaces/create.tsx',
        'resources/js/pages/workspaces/financial-accounts/index.tsx',
        'resources/js/pages/workspaces/tax-invoices/fiscal-memories/index.tsx',
    ];

    for (const path of targets) {
        const source = compact(path);
        assert.match(
            source,
            /workspace-command-page/,
            path + ' must use the shared finance design',
        );
        assert.match(source, /p-4 sm:p-6 lg:p-8/, path + ' must be responsive');
        if (path === 'resources/js/pages/workspaces/create.tsx') {
            assert.match(
                source,
                /className="workspace-onboarding-hero"/,
                path + ' must use its dedicated onboarding header',
            );
            const commandPageStyles = read(
                'resources/css/workspace-command-page.css',
            );
            assert.match(
                commandPageStyles,
                /\.workspace-command-page\s*>\s*:is\([\s\S]*?\.workspace-onboarding-hero/,
            );
            assert.match(
                commandPageStyles,
                /\.workspace-onboarding-hero[\s\S]*?background:\s*var\(--lenya-color-surface\)/,
            );
        } else {
            assert.match(
                source,
                /rounded-3xl border border-slate-200/,
                path + ' must use the shared page header',
            );
            assert.match(
                source,
                /dark:border-slate-800/,
                path + ' must support dark mode',
            );
        }
    }
});

await test('finance pages inherit the shared accessible command-page design', () => {
    const styles = read('resources/css/workspace-command-page.css');
    assert.match(styles, /workspace-command-page > header/);
    assert.match(styles, /workspace-command-page :where\(/);
    assert.match(styles, /prefers-reduced-motion/);
});

await test('dashboard workspace family filters keep the personal entry pinned and business groups visible after repeated changes', () => {
    const dashboard = compact(pages.dashboard);
    const styles = compact('resources/css/dashboard-experience.css');

    assert.doesNotMatch(
        dashboard,
        /className="dashboard-workspace-section[^"]*is-dashboard-visible/,
        'workspace groups must not bypass the viewport reveal state',
    );
    assert.match(
        dashboard,
        /className="dashboard-workspace-section[^"]*"[^>]*data-dashboard-reveal/,
        'filtered workspace sections must be visible immediately when remounted',
    );
    assert.match(
        dashboard,
        /new MutationObserver\(scheduleObserveNewItems\)/,
        'newly mounted groups after filtering must be observed and revealed dynamically',
    );
    assert.match(
        dashboard,
        /observer\.observe\(item\.element\)/,
        'new workspace sections must enter the intersection observer',
    );
    assert.match(
        dashboard,
        /aria-pressed=\{\s*workspaceFilter === option\.value\s*\}/,
        'the selected filter must remain exposed to assistive technology',
    );
    assert.match(
        dashboard,
        /onClick=\{\(\)\s*=>\s*setWorkspaceFilter\(option\.value\)\s*\}/,
        'every filter option must remain interactive',
    );
    assert.match(
        dashboard,
        /personal:\s*filteredPersonal\.length\s*>\s*0\s*\|\|\s*!hasActiveWorkspaceFilters/,
    );
    assert.match(
        styles,
        /\.dashboard-motion-ready \[data-dashboard-reveal\]:not\(\.is-dashboard-visible\)\s*\{\s*opacity:\s*1;/,
        'unrevealed workspace sections must remain visible before observer activation',
    );
    const visibleGroupCollections = {
        commercial: 'familyWorkspaces.commercial.length',
        industrial: 'familyWorkspaces.industrial.length',
        contracting: 'familyWorkspaces.contracting.length',
        shared: 'filteredSharedBusiness.length',
    };
    for (const [family, collection] of Object.entries(
        visibleGroupCollections,
    )) {
        assert.ok(
            dashboard.includes(
                `${family}: (workspaceFilter === 'all' || workspaceFilter === '${family}') && (${collection} > 0 || !normalizedWorkspaceSearch)`,
            ),
            'filter must retain the ' +
                family +
                ' group for all/family selections',
        );
    }
    assert.match(dashboard, /workspace\.workspaceProfileFamily/);
    assert.match(dashboard, /collaborativeBusiness/);
    assert.match(
        styles,
        /\.dashboard-motion-ready \[data-dashboard-reveal\]:not\(\.is-dashboard-visible\)/,
        'the global reveal behavior must continue to apply to other dashboard sections',
    );
});

await test('branchless business dashboard shortcuts open a shared setup guide without navigating or prefetching', () => {
    const navigation = read('resources/js/components/app-top-navigation.tsx');
    const card = read(
        'resources/js/components/workspaces/core/WorkspaceCard.tsx',
    );
    const guide = read(
        'resources/js/components/workspaces/core/WorkspaceBranchSetupDialog.tsx',
    );

    for (const group of [
        'operations',
        'store',
        'restaurant',
        'gaming',
        'hospitality',
    ]) {
        assert.ok(
            navigation.includes("'" + group + "'"),
            'Missing branch-dependent shortcut group: ' + group,
        );
    }

    assert.match(
        navigation,
        /requiresActiveBranch: branchBoundGroups\.has\(group\.id\)/,
    );
    assert.match(navigation, /activeWorkspace\?\.active_branches_count === 0/);
    assert.match(navigation, /event\.preventDefault\(\)/);
    assert.match(navigation, /setBranchGuideOpen\(true\)/);
    assert.match(navigation, /<WorkspaceBranchSetupDialog/);
    assert.match(navigation, /prefetch=\{\s*!item\.requiresActiveBranch/);

    assert.match(card, /requiresBranchSetup: true/);
    assert.match(card, /setBranchGuideOpen\(true\)/);
    assert.match(card, /<WorkspaceBranchSetupDialog/);
    assert.match(guide, /workspace\.canViewBranches/);
    assert.match(guide, /workspace\.canManageBranches/);
    assert.match(
        guide,
        /translate\(\s*locale,\s*'workspace\.branchDialog\.noPermission',?\s*\)/,
    );
    assert.match(guide, /workspace\.branchDialog\.actionCreate/);
    assert.match(guide, /workspace\.branchDialog\.actionManage/);
});

await test('branch management panel, live capacity and success toast keep their accessibility contract', () => {
    const source = compact(pages.branches);
    const controller = read(
        'app/Http/Controllers/Workspaces/ShowWorkspaceBranchesController.php',
    );
    const entitlements = read(
        'app/Services/Subscriptions/EntitlementService.php',
    );

    for (const token of [
        'activeBranchCount: number',
        'aria-expanded={isFormOpen}',
        'aria-controls="branch-form"',
        'inert={!isFormOpen}',
        'grid-rows-[0fr]',
        'grid-rows-[1fr]',
        'motion-reduce:transition-none',
        "event.key !== 'Escape'",
        "document.addEventListener('pointerdown'",
        "only: ['branchQuota', 'activeBranchCount']",
        'setToast({',
        'branch.management.createdToast',
        'branch.management.capacityFull',
        'branch.management.capacityNear',
        'branch.management.activeBranches',
        'branch.management.quotaUsed',
        'activeToneClasses',
        'activeDotClasses',
        'quotaToneClasses',
        'aria-live="polite"',
    ]) {
        assert.ok(
            source.includes(token),
            'Missing branch management experience contract: ' + token,
        );
    }

    for (const [key, copy] of [
        ['branch.management.createdToast', 'شعبه جدید با موفقیت ثبت شد'],
        ['branch.management.capacityFull', 'تمام ظرفیت شعب استفاده شده است.'],
        [
            'branch.management.capacityNear',
            'در حال استفاده از آخرین ظرفیت شعب هستید.',
        ],
        ['branch.management.activeBranches', 'شعب فعال'],
        ['branch.management.quotaUsed', 'سهمیه مصرف‌شده'],
    ]) {
        assert.ok(compactLocaleCatalog.includes("'" + key + "': '" + copy));
    }

    const activeToneLogic = source.slice(
        source.indexOf('const activeTone ='),
        source.indexOf('const quotaTone ='),
    );
    assert.match(activeToneLogic, /activeBranchCount >= 8/);
    assert.match(activeToneLogic, /activeBranchCount >= 6/);
    assert.doesNotMatch(activeToneLogic, /branchQuota\.(?:used|remaining)/);
    assert.match(source, /}, 3000\)/);
    assert.match(source, /}, 3300\)/);
    assert.match(controller, /'activeBranchCount' =>/);
    assert.match(controller, /->where\('status', 'active'\)/);
    assert.match(
        entitlements,
        /Inactive branches still count toward the limit/,
    );
    assert.match(entitlements, /Branch::withoutGlobalScopes\(\)/);
});

await test('dashboard content remains visible if reveal observation does not complete', () => {
    const styles = compact('resources/css/dashboard-experience.css');
    assert.doesNotMatch(
        styles,
        /\.dashboard-motion-ready \[data-dashboard-reveal\][^{]*\{ opacity: 0/,
        'Dashboard reveal must never hide page content while waiting for an observer.',
    );
});
