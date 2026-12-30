import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) =>
    readFileSync(resolve(root, path), 'utf8').replace(/\s+/g, ' ');

const reportPages = [
    'resources/js/pages/verticals/store/reports/index.tsx',
    'resources/js/pages/verticals/restaurant/reports/index.tsx',
    'resources/js/pages/verticals/gaming/reports/index.tsx',
    'resources/js/pages/verticals/hospitality/reports/index.tsx',
];

void test('business report pages use shared live data and server-backed date filters', () => {
    for (const path of reportPages) {
        const source = read(path);
        assert.match(source, /OperationalReportsPage/);
        assert.doesNotMatch(source, /snapshots|const periods|نمونه نمایشی/);
    }

    const shared = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    assert.match(shared, /router\.get\(\s*props\.reportUrl/);
    assert.match(shared, /type="date"/);
    assert.match(shared, /aria-label="شاخص‌های گزارش"/);
});

void test('recurring finance rules use server-backed previews and manually reviewed reminders only', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/recurring/index.tsx',
    );
    assert.match(source, /const openCreate/);
    assert.match(source, /const openEdit/);
    assert.match(source, /const submitRule/);
    assert.match(source, /const showPreview/);
    assert.match(source, /const changeStatus/);
    assert.match(source, /const reviewNextOccurrence/);
    assert.match(source, /busyRuleId/);
    assert.match(source, /actionLock\.current/);
    assert.match(source, /expected_revision/);
    assert.match(source, /idempotency_key/);
    assert.match(
        source,
        /هیچ پرداخت، انتقال، ثبت دفترکل یا اجرای خودکاری انجام نمی‌شود/,
    );
    assert.match(source, /هیچ تراکنش مالی ثبت نمی‌شود/);
    assert.match(source, /aria-live/);
});

void test('shared operational report date filters are a labelled control group', () => {
    const shared = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );
    assert.match(
        shared,
        /<div\b(?=[^>]*role="group")(?=[^>]*aria-label="انتخاب بازه گزارش")[^>]*>/s,
    );
});

void test('supporting vertical list pages provide accessible filters, live result counts and reset actions', () => {
    const paths = [
        'resources/js/pages/verticals/store/customers/index.tsx',
        'resources/js/pages/verticals/store/suppliers/index.tsx',
        'resources/js/pages/verticals/store/variants/index.tsx',
        'resources/js/pages/verticals/gaming/services/index.tsx',
        'resources/js/pages/verticals/hospitality/rates/index.tsx',
    ];

    for (const path of paths) {
        const pageSource = read(path);
        let source = pageSource;

        if (
            path === 'resources/js/pages/verticals/store/customers/index.tsx' ||
            path === 'resources/js/pages/verticals/store/suppliers/index.tsx'
        ) {
            assert.match(
                pageSource,
                /export \{ default \} from '\.\.\/live\/(customers|suppliers)'/,
                'Store directory must delegate to the live shared-operations page: ' +
                    path,
            );
            source = read(
                'resources/js/components/workspaces/operations/operations-live-page.tsx',
            );
        } else if (
            path === 'resources/js/pages/verticals/gaming/services/index.tsx'
        ) {
            assert.ok(
                pageSource.includes("export { default } from '../live/index';"),
                'Gaming service catalog must delegate to the persisted live page.',
            );
            source = read('resources/js/pages/verticals/gaming/live/index.tsx');
        } else if (
            path === 'resources/js/pages/verticals/hospitality/rates/index.tsx'
        ) {
            assert.match(
                pageSource,
                /export \{ default \} from '\.\.\/live'/,
                'Hospitality rates must delegate to the canonical live page.',
            );
            source = read(
                'resources/js/pages/verticals/hospitality/live/index.tsx',
            );
        }

        assert.match(
            source,
            /<div\b(?=[^>]*role="group")(?=[^>]*aria-label=)[^>]*>/s,
            'Missing labelled filter group: ' + path,
        );
        assert.match(
            source,
            /<p\b(?=[^>]*aria-live="polite")(?=[^>]*aria-atomic="true")[^>]*>/s,
            'Missing result count announcement: ' + path,
        );
        assert.match(
            source,
            /پاک‌کردن جست‌وجو و فیلتر|پاک‌کردن جست‌وجو و فیلترها/,
            'Missing empty-state reset action: ' + path,
        );
        assert.match(
            source,
            /focus-visible:ring-2/,
            'Missing visible keyboard focus: ' + path,
        );
        if (source.includes('<table')) {
            assert.match(
                source,
                /<th\b[^>]*scope="col"/s,
                'Missing column header scope: ' + path,
            );
        }
    }
});

void test('personal finance monthly chart includes year and accessible bar labels', () => {
    const source = read(
        'resources/js/pages/verticals/personal-finance/reports/index.tsx',
    );
    assert.ok(
        source.includes("const monthKey = 'month.'") &&
            source.includes('function monthLabel'),
            source.includes('t(monthKey)') &&
            source.includes("new Intl.NumberFormat('fa-IR').format(year)"),
        'Monthly Solar Hijri labels must include the Persian year and month name.',
    );
    assert.equal(
        (source.match(/role="img"/g) ?? []).length,
        2,
        'Income and expense bars must expose image semantics.',
    );
    assert.ok(
        source.includes('aria-label={'),
        'Chart bars need accessible labels.',
    );
    assert.ok(
        source.includes('monthLabel(row.period)'),
        'Accessible chart labels must include the month.',
    );
    assert.ok(
        source.includes("'chart.incomeAria'") &&
            source.includes("'chart.expenseAria'"),
        'Income and expense bars need separate localized accessible labels.',
    );
    const locale = read('resources/js/lib/locale.ts');
    assert.equal(
        (
            locale.match(
                /'personalFinance\.reports\.chart\.incomeAria'\s*:/g,
            ) ?? []
        ).length,
        5,
        'Income chart labels must exist in all five locales.',
    );
    assert.equal(
        (
            locale.match(
                /'personalFinance\.reports\.chart\.expenseAria'\s*:/g,
            ) ?? []
        ).length,
        5,
        'Expense chart labels must exist in all five locales.',
    );
});

void test('Personal Finance shell distinguishes live backend pages from sample prototypes', () => {
    const source = read(
        'resources/js/components/verticals/personal-finance/finance-kit.tsx',
    );
    assert.match(
        source,
        /translate\(locale, live \? 'personalFinance\.shell\.connectedTitle' : 'personalFinance\.shell\.demoTitle'\)/,
    );
    assert.match(
        source,
        /translate\(locale, live \? 'personalFinance\.shell\.connectedDescription' : 'personalFinance\.shell\.demoDescription'\)/,
    );
    assert.match(source, /!live && \(/);
    assert.ok(
        source.includes(
            "translate(locale, 'personalFinance.shell.demoNotice')",
        ),
        'Sample pages need an explicit, localized demo notice.',
    );
});

void test('inventory transfer UX restricts destinations to a different authorized warehouse in the same branch', () => {
    const source = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(
        source,
        /const inventoryWriteWarehouses = warehouses\.filter\(\s*\(warehouse\)\s*=>\s*warehouse\.status === 'active' && canManageWarehouse\(warehouse\)\s*,?\s*\)/,
    );
    assert.match(
        source,
        /const transferSourceWarehouse = inventoryWriteWarehouses\.find/,
    );
    assert.match(
        source,
        /const transferDestinationOptions = optionRows\(\s*inventoryWriteWarehouses\.filter\(\s*\(warehouse\)\s*=>/,
    );
    assert.match(
        source,
        /String\(warehouse\.id\) !== val\('from_warehouse_id'\)/,
    );
    assert.ok(
        /String\(warehouse\.branch_id \?\? ''\) === String\(transferSourceWarehouse\?\.branch_id \?\? ''\)/.test(
            source,
        ) ||
            /scalarString\(warehouse\.branch_id\) ===\s*scalarString\(transferSourceWarehouse\?\.branch_id\)/.test(
                source,
            ) ||
            (/const isSameBranch = \(warehouse: Row\)/.test(source) &&
                /isSameBranch\(warehouse\)/.test(source)),
        'Transfer destinations must remain restricted to the source warehouse branch.',
    );
    assert.match(
        source,
        /if\s*\(v === val\('to_warehouse_id'\)\)\s*\{\s*set\('to_warehouse_id', ''\);/,
    );
    assert.match(
        source,
        /label="به انبار"[\s\S]*?options=\{transferDestinationOptions\}/,
    );
});

void test('quantity and unit-price inputs expose positive and non-negative numeric constraints', () => {
    const source = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(
        source,
        /min\?: number;\s*max\?: number \| string;\s*step\?: number \| 'any';/,
    );
    assert.match(
        source,
        /<Input\b[\s\S]{0,120}type=\{type\}[\s\S]{0,120}required=\{required\}[\s\S]{0,120}min=\{min\}[\s\S]{0,120}step=\{step\}/,
    );
    const normalizedSource = source.replace(/\s+/g, ' ');
    assert.match(
        normalizedSource,
        /label=\{\s*line\.weight_method\s*\?\s*'مقدار خالص \(محاسبه سرور\)'\s*:\s*'تعداد \/ مقدار'\s*\}\s*type="number"\s*min=\{0\.0001\}\s*step="any"/,
    );
    assert.match(
        normalizedSource,
        /id="inventory-adjustment-quantity" label="مقدار" type="number" min=\{0\.0001\} step="any"/,
    );
    assert.match(
        source,
        /label=\{\s*usesPriceList\s*\?\s*["']قیمت واحد \(قیمت‌نامه\)["']\s*:\s*["']قیمت واحد \(ورودی\)["']\s*\}\s*type="number"\s*min=\{0\}\s*money\s*currency=\{currency\}/,
    );
});

void test('shared operations search inputs have explicit accessible names', () => {
    const source = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(source, /aria-label="جست‌وجوی طرف تجاری"/);
    assert.match(source, /aria-label="جست‌وجوی کالا یا خدمت"/);
});

void test('live operations preserve unrelated drafts after inline mutations', () => {
    const source = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(source, /clearDrafts = false/);
    assert.match(
        source,
        /if \(clearDrafts\) \{[\s\S]*?setValues\(\{\}\);[\s\S]*?setLineItems/,
    );
    assert.match(
        source,
        /send\(path, data, method, afterSuccess === undefined, afterSuccess\)/,
    );
    assert.match(source, /processingRef\.current\) return/);
});

void test('live operations announce validation failures as alerts and expose keyboard focus', () => {
    const source = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(source, /setFeedbackType\('alert'\)/);
    assert.match(
        source,
        /role=\{\s*Object\.keys\(props\.errors\s*\?\?\s*\{\}\)\.length\s*\?\s*'alert'\s*:\s*feedbackType\s*\}/,
    );
    assert.match(
        source,
        /aria-live=\{\s*Object\.keys\(props\.errors\s*\?\?\s*\{\}\)\.length\s*\|\|\s*feedbackType\s*===\s*'alert'\s*\?\s*'assertive'\s*:\s*'polite'\s*\}/,
    );
    assert.match(source, /focus-visible:ring-2 focus-visible:ring-ring/);
});

void test('live operations pagination labels are rendered as text rather than raw HTML', () => {
    const source = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(source, /function safePageLabel\(label: string\): string/);
    assert.match(source, /safePageLabel\(link\.label\)/);
    assert.doesNotMatch(source, /dangerouslySetInnerHTML/);
});

void test('live operations render readable record cards on mobile and tables on desktop', () => {
    const source = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(
        source,
        /className="operations-data-table-desktop hidden overflow-x-auto rounded-xl border md:block"/,
    );
    assert.match(
        source,
        /className="operations-data-table-mobile divide-y rounded-xl border md:hidden"/,
    );
    assert.match(source, /<dl className="space-y-3">/);
    assert.match(
        source,
        /<dt className="text-xs leading-5 text-muted-foreground">\s*\{col\.label\}\s*<\/dt>/,
    );
    assert.match(
        source,
        /<dd className="min-w-0 (?:break-words text-sm|text-sm break-words)">/,
    );
});

void test('workspace dashboard exposes customer and integration modules through permission-aware navigation', () => {
    const card = read(
        'resources/js/components/workspaces/core/WorkspaceCard.tsx',
    );
    assert.match(card, /\/operations'/);
    assert.doesNotMatch(card, /\/operations\/parties/);

    const operations = read(
        'resources/js/pages/workspaces/operations/index.tsx',
    );
    for (const path of [
        '/loyalty',
        '/sms',
        '/webhooks',
        '/data-exchange',
        '/api-tokens',
    ]) {
        assert.ok(
            operations.includes(path),
            'Missing integration shortcut: ' + path,
        );
    }
    assert.match(operations, /props\.canManageCustomerModules/);
    assert.match(operations, /props\.canViewApiTokens/);
    assert.match(operations, /integrationShortcuts\s*\.filter/);
    assert.match(operations, /item\.available/);

    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    assert.match(
        controller,
        /'canManageCustomerModules' => [$]canManageCustomerModules/,
    );
    assert.match(controller, /'canViewApiTokens' => [$]canViewApiTokens/);
    assert.match(controller, /workspaceWideAccess->assert/);
});

void test('read-only API token access cannot create or revoke credentials from the UI', () => {
    const controller = read(
        'app/Http/Controllers/Workspaces/ApiTokenController.php',
    );
    assert.ok(
        controller.includes(
            "$canManage = $role !== null && $this->permissions->allows((string) $role, 'operations.manage', $workspace);",
        ),
    );
    assert.ok(controller.includes("'canManage' => $canManage"));
    assert.ok(
        controller.includes("$request->session()->forget('api_token_secret');"),
    );

    const page = read('resources/js/pages/workspaces/api-tokens/index.tsx');
    assert.match(page, /canManage \? \(/);
    assert.match(page, /canManage && !token\.revokedAt/);
    assert.match(page, /فقط برای مشاهده توکن‌های صادرشده است/);
});

// Keep the signed provider callback outside bearer-token scope enforcement.
void test('public API routes stay aligned with OpenAPI operations and required scopes', () => {
    const routes = readFileSync(resolve(root, 'routes/api.php'), 'utf8');
    const spec = readFileSync(
        resolve(root, 'docs/api/v1/openapi.yaml'),
        'utf8',
    );
    const routeBlocks = [
        ...routes.matchAll(
            /Route::(get|post|patch|put|delete)\('([^']+)'([\s\S]*?);/g,
        ),
    ];
    const operations = new Map();
    let currentPath = null;
    let currentMethod = null;
    let currentLines = [];

    const saveOperation = () => {
        if (currentPath && currentMethod) {
            operations.set(
                currentMethod + ' ' + currentPath,
                currentLines.join('\n'),
            );
        }
    };

    for (const line of spec.split(/\r?\n/)) {
        const pathMatch = line.match(/^  (\/[^:]+):\s*$/);
        if (pathMatch) {
            saveOperation();
            currentPath = pathMatch[1];
            currentMethod = null;
            currentLines = [];
            continue;
        }

        const methodMatch = line.match(
            /^    (get|post|put|patch|delete|options|head):\s*$/,
        );
        if (methodMatch) {
            saveOperation();
            currentMethod = methodMatch[1].toUpperCase();
            currentLines = [line];
            continue;
        }

        if (currentMethod) currentLines.push(line);
    }
    saveOperation();

    assert.equal(routeBlocks.length, 28);
    assert.equal(operations.size, 28);

    for (const route of routeBlocks) {
        const method = route[1].toUpperCase();
        const path = route[2].replace(/^\/v1/, '');
        const key = method + ' ' + path;
        const operation = operations.get(key);
        assert.ok(operation, 'Missing OpenAPI operation: ' + key);
        assert.match(operation, /^\s*operationId:/m, key);
        assert.match(operation, /^\s*summary:/m, key);
        assert.match(operation, /^\s*responses:/m, key);

        const scope = route[3].match(/api\.scope:([a-z]+:[a-z]+)/)?.[1];
        if (scope) {
            assert.ok(
                operation.includes(scope),
                'OpenAPI must state required scope ' + scope + ' for ' + key,
            );
        }
    }

    const callback = operations.get('POST /sms/delivery-report') ?? '';
    assert.match(callback, /^\s*security:\s*\[\s*\]/m);
    assert.match(callback, /HMAC-SHA256/);
});

void test('project creation opens guided setup dialogs for missing contractor references and preserves the draft while refreshing choices', () => {
    const page = read('resources/js/pages/workspaces/projects/index.tsx');
    const ledger = read('resources/js/pages/workspaces/ledger/index.tsx');
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );

    assert.match(page, /DialogContent/);
    assert.match(page, /aria-haspopup="dialog"/);
    assert.match(page, /setSetupDialog\('client'\)/);
    assert.match(page, /setSetupDialog\('contractor'\)/);
    assert.match(page, /setSetupDialog\('cost_center'\)/);
    assert.match(page, /\/operations\/parties/);
    assert.match(page, /\/ledger#cost-centers/);
    assert.match(page, /target="_blank"/);
    assert.match(page, /rel="noopener noreferrer"/);
    assert.match(page, /router\.reload\(\{ only: \['parties', 'costCenters'\]/);
    assert.match(page, /canViewPartnerDirectory/);
    assert.match(page, /canManageFinance/);
    assert.match(page, /!props\.canManageFinance \|\| !props\.canViewFinance/);
    assert.match(page, /projects\.guide\.refresh/);
    assert.match(page, /projects\.guide\.back/);
    assert.match(ledger, /id="cost-centers"/);
    assert.match(operationsPage, /ثبت طرف تجاری/);
    assert.match(operationsPage, /ثبت تأمین‌کننده/);
});

void test('manufacturing dashboard guides empty product, BOM, warehouse and line prerequisites with a responsive dialog', () => {
    const source = read(
        'resources/js/pages/workspaces/manufacturing/index.tsx',
    );
    const dialog = read(
        'resources/js/components/workspaces/manufacturing/prerequisite-guide-dialog.tsx',
    );
    const styles = read('resources/css/app-ui-system.css');

    assert.match(
        source,
        /openPrerequisiteGuide\(\s*'finished-product'\s*,?\s*\)/,
    );
    assert.match(source, /openPrerequisiteGuide\(\s*'material'\s*,?\s*\)/);
    assert.match(source, /openPrerequisiteGuide\(\s*'approved-bom'\s*,?\s*\)/);
    assert.match(source, /openPrerequisiteGuide\(\s*'warehouse'\s*,?\s*\)/);
    assert.match(source, /openPrerequisiteGuide\(\s*'work-center'\s*,?\s*\)/);
    assert.match(
        source,
        /openPrerequisiteGuide\(\s*'work-station'\s*,\s*centerId\s*,?\s*\)/,
    );
    assert.match(source, /guideWorkCenterId/);
    assert.match(source, /station\.work_center_id === guideWorkCenterId/);
    assert.match(source, /matchingApprovedBoms/);
    assert.match(source, /materialCandidates/);
    assert.match(
        source,
        /status: props\.workCenters\.length > 0 \? 'ready' : 'recommended'/,
    );
    assert.match(source, /<ManufacturingPrerequisiteGuideDialog/);
    assert.match(dialog, /max-h-\[88dvh\]/);
    assert.match(dialog, /lenya-manufacturing-guide-header/);
    assert.match(
        styles,
        /\.lenya-manufacturing-guide-header\s*\{[^}]*background:\s*var\(--lenya-color-surface-secondary\)/s,
    );
    assert.match(dialog, /statusLabel\[step\.status\]/);
    assert.match(dialog, /openWorkflowDestination/);
});

void test('manufacturing inventory reservation failures open a guided, auditable stock-intake path', () => {
    const source = read(
        'resources/js/pages/workspaces/manufacturing/order.tsx',
    );
    assert.match(source, /onError: \(errors\) =>/);
    assert.match(
        source,
        /موجودی ثبت‌شده\|موجودی آزاد\|کالا یا انبار فعال\|محدوده شعبه/,
    );
    assert.match(source, /setStockGuideOpen\(true\)/);
    assert.match(source, /ثبت ورود مواد اولیه در انبار سفارش/);
    assert.match(source, /operations\/inventory/);
    assert.match(source, /ثبت مصرف مواد/);
    assert.match(source, /WIP/);
    assert.match(source, /ثبت ورود محصول نهایی/);
});

void test('shared operations empty selectors guide catalog goods, stock movement, transfers and trading records', () => {
    const source = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.match(source, /onEmptyClick/);
    assert.match(source, /openPrerequisiteGuide\('inventory-product'\)/);
    assert.match(source, /openPrerequisiteGuide\('warehouse'\)/);
    assert.match(source, /openPrerequisiteGuide\('transfer-warehouse'\)/);
    assert.match(source, /openPrerequisiteGuide\('party'\)/);
    assert.match(
        source,
        /onProductMissing=\{\(\)\s*=>\s*openPrerequisiteGuide\('product'\)\s*\}/,
    );
    assert.match(source, /const inventoryProductGuideStep/);
    assert.match(source, /const transferWarehouseGuideStep/);
    assert.match(source, /const guideDefinitions/);
    assert.match(source, /<ManufacturingPrerequisiteGuideDialog/);
    assert.match(source, /ورود و خروج/);
    assert.match(source, /انتقال موجودی/);
});

void test('operations overview provides a prominent prerequisite guide backed by workspace-scoped readiness counts', () => {
    const page = read('resources/js/pages/workspaces/operations/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');

    assert.match(page, /برای شروع عملیات، پیش‌نیازها را آماده کنید/);
    assert.match(page, /setGuideOpen\(true\)/);
    assert.match(page, /activeCatalogItems/);
    assert.match(page, /activeInventoryProducts/);
    assert.match(page, /activeWarehouses/);
    assert.match(page, /activeParties/);
    assert.match(page, /<ManufacturingPrerequisiteGuideDialog/);
    assert.match(controller, /'guideCounts' => \$inventory\['guideCounts'\]/);
    assert.match(service, /'activeCatalogItems' =>/);
    assert.match(service, /'activeInventoryProducts' =>/);
    assert.match(service, /'activeWarehouses' =>/);
    assert.match(service, /'activeParties' =>/);
});

void test('manufacturing direct-cost form guides missing financial account and expense-category references', () => {
    const page = read('resources/js/pages/workspaces/manufacturing/order.tsx');
    const service = read('app/Services/Manufacturing/ManufacturingService.php');

    assert.match(page, /canManageFinancialReferences: boolean/);
    assert.match(page, /props\.canManageFinance\s*&&\s*props\.canViewFinance/);
    assert.match(
        service,
        /'canManageFinancialReferences' => \$canManageFinance/,
    );
    assert.match(service, /\$canManageFinance\s*&&\s*\$canViewFinance/);
    assert.match(page, /costPrerequisiteGuideOpen/);
    assert.match(page, /costPrerequisiteSteps/);
    assert.match(page, /financial-accounts/);
    assert.ok(page.includes("props.workspaceId + '/ledger'"));
    assert.match(page, /setCostPrerequisiteGuideOpen\(true\)/);
    assert.match(page, /props\.financialAccounts\.length === 0/);
    assert.match(page, /props\.expenseCategories\.length === 0/);
    assert.match(page, /ثبت هزینه در دفترکل/);
    assert.match(page, /<ManufacturingPrerequisiteGuideDialog/);
});

void test('guided prerequisite navigation preserves the unfinished operation and provides a one-click return path', () => {
    const dialog = read(
        'resources/js/components/workspaces/manufacturing/prerequisite-guide-dialog.tsx',
    );
    const helper = read('resources/js/lib/workflow-return.ts');
    const banner = read(
        'resources/js/components/workspaces/WorkflowReturnBanner.tsx',
    );
    const layout = read('resources/js/layouts/app-layout.tsx');

    assert.match(dialog, /openWorkflowDestination/);
    assert.doesNotMatch(dialog, /target="_blank"/);
    assert.match(dialog, /صفحهٔ فعلی و اطلاعات/);
    assert.match(helper, /window\.location\.pathname/);
    assert.match(helper, /window\.location\.search/);
    assert.match(helper, /window\.location\.hash/);
    assert.match(helper, /targetWindow\.opener = null/);
    assert.match(helper, /BroadcastChannel/);
    assert.match(helper, /window\.open\(/);
    assert.match(banner, /بازگشت به عملیات قبلی/);
    assert.match(banner, /requestWorkflowReturn\(context\)/);
    assert.match(layout, /<WorkflowReturnBanner\s*\/>/);
});
