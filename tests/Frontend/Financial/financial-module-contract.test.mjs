import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');

const financialAccountsPage = read(
    'resources/js/pages/workspaces/financial-accounts/index.tsx',
);
const budgetsPage = read('resources/js/pages/workspaces/budgets/index.tsx');

const pages = [
    'resources/js/pages/workspaces/ledger/index.tsx',
    'resources/js/pages/workspaces/financial-receivables/index.tsx',
    'resources/js/pages/workspaces/financial-payables/index.tsx',
    'resources/js/pages/workspaces/bank-reconciliation/index.tsx',
    'resources/js/pages/workspaces/tax-invoices/index.tsx',
    'resources/js/pages/workspaces/financial-balances/index.tsx',
    'resources/js/pages/workspaces/financial-analytics/index.tsx',
];

const workspaceShellLayout = read(
    'resources/js/layouts/app/app-sidebar-layout.tsx',
);
const viewportScrollbarStyles = read('resources/css/lenya-scrollbar.css');

await test('workspace layout prevents document-level horizontal scrolling', () => {
    assert.match(
        workspaceShellLayout,
        /lenya-workspace-shell min-w-0 w-full max-w-full/,
    );
    assert.match(
        workspaceShellLayout,
        /lenya-workspace-main min-w-0 max-w-full overflow-x-clip/,
    );
    assert.match(
        viewportScrollbarStyles,
        /html,\s*body\s*\{[^}]*overflow-x:\s*clip/s,
    );
});

await test('financial account creation reports success and failure in a toast', () => {
    assert.match(financialAccountsPage, /import \{ toast \} from 'sonner';/);
    assert.match(
        financialAccountsPage,
        /toast\.success\(\s*'حساب جدید ساخته شد'/,
    );
    assert.match(
        financialAccountsPage,
        /toast\.error\(\s*'ساخت حساب انجام نشد'/,
    );
    assert.match(financialAccountsPage, /onError:\s*\(errors\)\s*=>/);
    assert.match(financialAccountsPage, /onCancel:\s*\(\)\s*=>/);
    assert.match(financialAccountsPage, /onFinish:\s*\(\)\s*=>/);
});

await test('all finance pages use the shared finance command design', () => {
    for (const path of pages) {
        assert.equal(
            existsSync(resolve(root, path)),
            true,
            path + ' must exist',
        );
        assert.match(
            read(path),
            /financial-command-page/,
            path + ' must use the shared finance design',
        );
    }

    assert.match(read('resources/css/app.css'), /financial-command-page\.css/);
});

await test('business-only financial navigation follows the active workspace type', () => {
    const ledger = read('resources/js/pages/workspaces/ledger/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/WorkspaceLedgerController.php',
    );

    assert.match(controller, /'type'\s*=>\s*\$workspace->type/);
    assert.match(ledger, /workspace\.type === 'business'/);
    assert.match(ledger, /workspace\.id\s*\+\s*'\/financial-payables'/);
    assert.match(ledger, /workspace\.id\s*\+\s*'\/financial-receivables'/);
    assert.match(
        controller,
        /'canViewTaxInvoices'\s*=>\s*\$canViewTaxInvoices/,
    );
    assert.match(ledger, /canViewTaxInvoices\s*&&\s*\(/);
});

await test('ledger keeps branch-scoped accounts and transfers aligned with the selected branch', () => {
    const ledger = read('resources/js/pages/workspaces/ledger/index.tsx');

    assert.match(ledger, /account\.branch_id === null/);
    assert.match(ledger, /String\(account\.branch_id\)/);
    assert.match(ledger, /selected\?\.branch_id\s*===\s*null/);
    assert.match(
        ledger,
        /String\s*\(\s*sourceAccount\.branch_id,?\s*\)\s*!==\s*nextBranchId/,
    );
    assert.match(ledger, /financial_account_id:\s*''/);
    assert.match(ledger, /destination_account_id:\s*''/);
});

await test('ledger cost centers stay aligned with the selected branch', () => {
    const ledger = read('resources/js/pages/workspaces/ledger/index.tsx');

    assert.match(ledger, /selectedCostCenter\?\.branch_id/);
    assert.match(ledger, /center\.branch_id\s*===\s*null/);
    assert.match(ledger, /String\s*\(\s*center\.branch_id,?\s*\)\s*===/);
    assert.match(ledger, /cost_center_id:\s*''/);
});

await test('finance controls explain permission and missing-account prerequisites', () => {
    for (const path of pages.slice(0, 6)) {
        const source = read(path);
        assert.match(
            source,
            /finance-permission-notice/,
            path + ' must explain read-only access',
        );
    }

    for (const path of [
        'resources/js/pages/workspaces/ledger/index.tsx',
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
        'resources/js/pages/workspaces/financial-payables/index.tsx',
        'resources/js/pages/workspaces/bank-reconciliation/index.tsx',
    ]) {
        assert.match(
            read(path),
            /finance-prerequisite-notice/,
            path + ' must explain account prerequisites',
        );
    }
});

await test('empty receivable and payable queues link to their source workflows', () => {
    const receivables = read(
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
    );
    const payables = read(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );

    assert.match(receivables, /operations\/sales/);
    assert.match(payables, /operations\/purchasing/);
});

await test('rental fee totals use precise decimal strings and surface server-level validation errors', () => {
    const rental = read('resources/js/pages/workspaces/rental/index.tsx');
    const finance = read('resources/js/lib/finance.ts');

    assert.match(
        finance,
        /export function sumDecimalAmounts\(values: string\[\]\): string \| null/,
    );
    assert.match(rental, /sumDecimalAmounts\(\[/);
    assert.match(rental, /contract\.lateFeeAmount/);
    assert.match(rental, /contract\.damageFeeAmount/);
    assert.match(rental, /lateAndDamageAmount === null/);
    assert.doesNotMatch(rental, /Number\(contract\.lateFeeAmount\)/);
    assert.match(
        rental,
        /formErrorMessage\(\s*handover\.errors,\s*'booking',?\s*\)/,
    );
    assert.match(
        rental,
        /formErrorMessage\(\s*returnForm\.errors,\s*'contract',?\s*\)/,
    );
});

await test('payroll corrections and slips use active-locale date-time formatting', () => {
    const corrections = read(
        'resources/js/pages/workspaces/payroll/corrections/index.tsx',
    );
    const slip = read('resources/js/pages/workspaces/payroll/slips/show.tsx');

    assert.match(
        corrections,
        /import \{[\s\S]*formatPersianDateTime[\s\S]*\} from '@\/lib\/persian-calendar';/,
    );
    assert.match(
        corrections,
        /formatPersianDateTime\(value, props\.workspace\.timezone\)/,
    );
    assert.match(
        slip,
        /import \{ formatPersianDateTime \} from '@\/lib\/persian-calendar';/,
    );
    assert.match(slip, /return formatPersianDateTime\(value, timezone\);/);
    assert.doesNotMatch(corrections, /new Intl\.DateTimeFormat\('fa-IR/);
    assert.doesNotMatch(slip, /new Intl\.DateTimeFormat\('fa-IR/);
});

await test('cheque status transitions are confirmed, guarded, localized and tracked on success', async () => {
    const [page, locale, catalog, routes] = [
        read('resources/js/pages/workspaces/cheques/index.tsx'),
        read('resources/js/lib/locale.ts'),
        read('app/Support/PlatformIntelligence/PlatformFeatureCatalog.php'),
        read('routes/advanced-finance.php'),
    ];

    const transition =
        page
            .split('function transition(item: Cheque, status: string)')[1]
            ?.split('function settleCheque')[0] ?? '';

    assert.match(transition, /cheques\.confirm\.transition/);
    assert.match(transition, /transitioningChequeId !== null/);
    assert.match(transition, /setTransitioningChequeId\(item\.id\)/);
    assert.match(
        transition,
        /recordPlatformFeatureUse\([\s\S]*?workspace\.cheque\.status\.transition/,
    );
    assert.match(transition, /cheques\.status\.updated/);
    assert.match(transition, /cheques\.status\.updateFailed/);
    assert.match(routes, /\/cheques\/\{cheque\}\/transition/);
    assert.match(catalog, /'key' => 'workspace\.cheque\.status\.transition'/);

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
            'cheques.confirm.transition',
            'cheques.status.updated',
            'cheques.status.updateFailed',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

function buttonOpeningTag(source, markerIndex) {
    const start = source.lastIndexOf('<Button', markerIndex);
    assert.ok(start >= 0, 'small action must belong to a Button');

    let braces = 0;
    let quote = null;
    let escaped = false;
    for (let index = start; index < source.length; index += 1) {
        const character = source[index];
        if (quote !== null) {
            if (escaped) {
                escaped = false;
                continue;
            }
            if (character === '\\') {
                escaped = true;
                continue;
            }
            if (character === quote) {
                quote = null;
            }
            continue;
        }
        if (character === '"' || character === "'" || character === '`') {
            quote = character;
            continue;
        }
        if (character === '{') {
            braces += 1;
            continue;
        }
        if (character === '}') {
            braces -= 1;
            continue;
        }
        if (character === '>' && braces === 0) {
            return source.slice(start, index + 1);
        }
    }

    assert.fail('Button opening tag must terminate');
}
function assertSmallButtonsHave44pxTargets(source, expectedCount, label) {
    const markers = [...source.matchAll(/size="sm"/g)];
    assert.equal(markers.length, expectedCount, label + ' small action count');
    for (const marker of markers) {
        const openingTag = buttonOpeningTag(source, marker.index ?? 0);
        assert.match(openingTag, /className="[^"]*\bmin-h-11\b[^"]*"/);
    }
}

void test('workspace financial account actions meet 44px touch targets', () => {
    assertSmallButtonsHave44pxTargets(
        financialAccountsPage,
        2,
        'workspace financial accounts',
    );
});

await test('workspace budget drafts support bounded undo and redo before explicit validated submission', () => {
    assert.match(
        budgetsPage,
        /import \{ useUndoRedo \} from '@\/hooks\/use-undo-redo'/,
    );
    assert.match(budgetsPage, /function cloneBudgetForm\(values: BudgetForm\)/);
    assert.match(
        budgetsPage,
        /useUndoRedo\(\s*form\.data,\s*applyBudgetFormValues,\s*cloneBudgetForm,\s*20,?\s*\)/,
    );
    assert.match(
        budgetsPage,
        /budgetUndoRedo\.commit\(\{ \.\.\.form\.data, \[field\]: value \}\)/,
    );
    assert.match(budgetsPage, /budgetUndoRedo\.reset\(\)/);
    assert.match(budgetsPage, /budgetFormRef/);
    assert.match(budgetsPage, /event\.isComposing/);
    assert.match(budgetsPage, /event\.repeat/);
    assert.match(
        budgetsPage,
        /target\.closest\(\s*'input, textarea, select, \[contenteditable="true"\]'/,
    );
    assert.match(budgetsPage, /aria-keyshortcuts="Control\+Z Meta\+Z"/);
    assert.match(
        budgetsPage,
        /aria-keyshortcuts="Control\+Shift\+Z Meta\+Shift\+Z Control\+Y"/,
    );
    assert.match(budgetsPage, /className="min-h-11"/);
    assert.match(budgetsPage, /form\.post\(/);
    assert.match(budgetsPage, /budgetValidation\.validate\(\)/);
    assert.doesNotMatch(budgetsPage, /localStorage|sessionStorage/);
});

await test('legacy FX snapshot controls are read-only without workspace-wide finance management', () => {
    const page = read(
        'resources/js/pages/workspaces/financial-legacy-fx/index.tsx',
    );
    const service = read(
        'app/Services/Financial/RecordLegacyLedgerFxSnapshot.php',
    );
    const listing = read(
        'app/Services/Financial/ListLegacyLedgerFxEntries.php',
    );
    assert.ok(page.includes('canManage: boolean'));
    assert.ok(page.includes('{canManage ? ('));
    assert.match(page, /<form\s+onSubmit=\{submit\}/);
    assert.ok(page.includes('canManage={props.canManage}'));
    assert.ok(page.includes('role="status"'));
    assert.ok(service.includes('assertCanManageWorkspaceWide('));
    assert.ok(
        listing.includes("'canManage' => $this->authorization->canManage"),
    );
});
await test('payable and receivable payments expose audited reversals without bypassing cheque settlement', () => {
    const service = read('app/Services/Financial/FinancialDocumentService.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/AdvancedFinancialController.php',
    );
    const routes = read('routes/advanced-finance.php');
    const payables = read(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );
    const receivables = read(
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
    );
    const chequeService = read(
        'app/Services/Financial/ChequeManagementService.php',
    );
    assert.ok(service.includes('public function reversePayablePayment('));
    assert.ok(service.includes('public function reverseReceivablePayment('));
    assert.ok(service.includes('private function reverseDocumentPayment('));
    assert.ok(service.includes('allowFinancialDocumentPayment: true'));
    assert.ok(service.includes('reversal_idempotency_key'));
    assert.ok(service.includes('financial_cheque_settlement_allocations'));
    assert.ok(service.includes('financial.payable.payment_reversed'));
    assert.ok(service.includes('financial.receivable.payment_reversed'));
    assert.ok(service.includes('$chequeLinkedPayablePaymentIds'));
    assert.ok(service.includes('$chequeLinkedReceivablePaymentIds'));
    assert.ok(service.includes("'chequeLinked' =>"));
    assert.ok(controller.includes('public function reversePayablePayment('));
    assert.ok(controller.includes('public function reverseReceivablePayment('));
    assert.ok(
        routes.includes(
            '/financial-payables/{payable}/payments/{payment}/reverse',
        ),
    );
    assert.ok(
        routes.includes(
            '/financial-receivables/{receivable}/payments/{payment}/reverse',
        ),
    );
    assert.ok(
        payables.includes(
            'function reversePayment(item: Payable, payment: Payment)',
        ),
    );
    assert.ok(
        payables.includes("props.canManage && item.sourceType !== 'payroll'"),
    );
    assert.ok(payables.includes('payment.reversedAt === null'));
    assert.ok(payables.includes('chequeLinked: boolean;'));
    assert.ok(payables.includes('!payment.chequeLinked'));
    assert.ok(
        payables.includes(
            'برگشت آن فقط از بخش مدیریت و برگشت تسویه چک انجام می‌شود',
        ),
    );
    assert.ok(payables.includes('reversalReasons[payment.id]'));
    assert.ok(
        receivables.includes(
            'function reversePayment(item: Receivable, payment: Payment)',
        ),
    );
    assert.ok(
        receivables.includes('props.canManage && payment.reversedAt === null'),
    );
    assert.ok(receivables.includes('chequeLinked: boolean;'));
    assert.ok(receivables.includes('!payment.chequeLinked'));
    assert.ok(
        receivables.includes(
            'برگشت آن فقط از بخش مدیریت و برگشت تسویه چک انجام می‌شود',
        ),
    );
    assert.ok(receivables.includes('payment.reversalJournalEntryId'));
    assert.ok(chequeService.includes("'payment_id' => $paymentId"));
    assert.ok(chequeService.includes('paymentReversalAttributes('));
});
await test('purchase return cash refunds post WAC inventory and purchase price variance rather than revenue', () => {
    const financial = read(
        'app/Services/Financial/FinancialDocumentService.php',
    );
    const operations = read(
        'app/Services/Operations/SharedOperationsService.php',
    );
    const chart = read('app/Services/Financial/ChartOfAccounts.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    assert.ok(
        financial.includes('public function postPurchaseReturnCashRefund('),
    );
    assert.ok(
        financial.includes("'source_type' => 'purchase_return_cash_refund'"),
    );
    assert.ok(
        financial.includes("'code' => '5200'") ||
            chart.includes("'code' => '5200'"),
    );
    assert.ok(operations.includes('postPurchaseReturnCashRefund('));
    assert.ok(
        controller.includes('private function purchaseReturnRules(): array'),
    );
    assert.match(page, /\[\s*'cash'\s*,\s*'bank'\s*,?\s*\]\s*\.includes\(/);
    assert.ok(!page.includes('purchase_return_category_'));
});
await test('purchase return offers a supplier credit note against a matching posted payable', () => {
    const controller = read(
        'app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php',
    );
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const finance = read('app/Services/Financial/FinancialDocumentService.php');
    assert.ok(service.includes("'supplierPayables' => $supplierPayables"));
    assert.ok(service.includes('postPurchaseReturnSupplierCreditNote('));
    assert.ok(
        finance.includes(
            'public function postPurchaseReturnSupplierCreditNote(',
        ),
    );
    assert.ok(finance.includes('financial_payable_credit_notes'));
    assert.ok(finance.includes('purchase-return-credit-note:'));
    assert.ok(controller.includes("'supplier_credit_note_payable_id'"));
    assert.ok(page.includes('purchase_return_credit_note_payable_'));
    assert.ok(page.includes('supplier_credit_note_payable_id'));
    assert.ok(page.includes('supplierPayables.some'));
});

void test('wide finance tables expose named keyboard-scrollable regions', () => {
    const bankReconciliation = read(
        'resources/js/pages/workspaces/bank-reconciliation/index.tsx',
    );
    const financialAnalytics = read(
        'resources/js/pages/workspaces/financial-analytics/index.tsx',
    );

    assert.match(
        bankReconciliation,
        /role="region"\s+aria-label="سوابق دوره‌های بسته‌شده؛ پیمایش افقی"\s+tabIndex=\{0\}/,
    );
    assert.match(
        financialAnalytics,
        /role="region"\s+aria-label="مقایسه سود و زیان با دوره قبل؛ پیمایش افقی"\s+tabIndex=\{0\}/,
    );
});

void test('receivables aging table is a named keyboard-scrollable region', () => {
    const receivables = read(
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
    );

    assert.match(
        receivables,
        /role="region"\s+aria-label="جدول سنی مطالبات به تفکیک ارز؛ پیمایش افقی"\s+tabIndex=\{0\}\s+className="overflow-x-auto"/,
    );
});

await test('payroll guides users to create a workspace-default cost center and return to personnel', () => {
    const payroll = read('resources/js/pages/workspaces/payroll/index.tsx');
    const ledger = read('resources/js/pages/workspaces/ledger/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/WorkspaceLedgerController.php',
    );

    assert.match(
        payroll,
        /!props\.costCenters\.some\(\s*\(item\)\s*=>\s*item\.branch_id\s*===\s*null\s*\)/,
    );
    assert.match(payroll, /ledger\?return=payroll#cost-centers/);
    assert.match(ledger, /returnToPayroll: boolean/);
    assert.match(ledger, /returnToPayroll \? '\?return=payroll'/);
    assert.match(ledger, /payroll#payroll-section-people/);
    assert.match(ledger, /بازگشت به ثبت پرسنل/);
    assert.match(
        controller,
        /'returnToPayroll' => \$request->query\('return'\) === 'payroll'/,
    );
    assert.match(
        controller,
        /route\('workspaces\.ledger\.index', \$workspace\)\.'?return=payroll#cost-centers'/,
    );
});

await test('payroll onboarding keeps only essential employee and compensation fields prominent', () => {
    const payroll = read('resources/js/pages/workspaces/payroll/index.tsx');

    assert.doesNotMatch(payroll, /payroll-employee-code/);
    assert.doesNotMatch(payroll, /payroll-contract-number/);
    assert.doesNotMatch(payroll, /payroll-contract-currency/);
    assert.match(payroll, /order-1 space-y-5 xl:order-1/);
    assert.match(payroll, /order-2 space-y-4 xl:order-2/);
    assert.ok(
        payroll.includes('grid-cols-[minmax(350px,.9fr)_minmax(0,1.1fr)]'),
    );
    assert.match(payroll, /اطلاعات تکمیلی پرسنل \(اختیاری\)/);
    assert.ok(
        payroll.indexOf(
            'مرکز هزینه پیش‌فرضی برای این فضای کاری تعریف نشده است.',
        ) < payroll.indexOf('اطلاعات تکمیلی پرسنل (اختیاری)'),
    );
    assert.match(payroll, /اطلاعات تکمیلی قرارداد \(اختیاری\)/);
    assert.ok(payroll.includes('<option value="part_time">پاره‌وقت</option>'));
    assert.match(payroll, /payroll-period-pay-frequency/);
    assert.match(payroll, /<option value="daily">\s*روزانه\s*<\/option>/);
    assert.match(payroll, /<option value="weekly">\s*هفتگی\s*<\/option>/);
    assert.match(payroll, /شماره قرارداد و ارز به‌صورت خودکار ثبت می‌شوند/);
});
