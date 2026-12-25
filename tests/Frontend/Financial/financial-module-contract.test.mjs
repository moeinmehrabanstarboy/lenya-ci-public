import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');

const pages = [
    'resources/js/pages/workspaces/ledger/index.tsx',
    'resources/js/pages/workspaces/financial-receivables/index.tsx',
    'resources/js/pages/workspaces/financial-payables/index.tsx',
    'resources/js/pages/workspaces/bank-reconciliation/index.tsx',
    'resources/js/pages/workspaces/tax-invoices/index.tsx',
    'resources/js/pages/workspaces/financial-balances/index.tsx',
    'resources/js/pages/workspaces/financial-analytics/index.tsx',
];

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


await test('legacy FX snapshot controls are read-only without workspace-wide finance management', () => {
    const page = read('resources/js/pages/workspaces/financial-legacy-fx/index.tsx');
    const service = read('app/Services/Financial/RecordLegacyLedgerFxSnapshot.php');
    const listing = read('app/Services/Financial/ListLegacyLedgerFxEntries.php');

    assert.ok(page.includes('canManage: boolean'));
    assert.ok(page.includes('{canManage ? ('));
    assert.match(page, /<form\s+onSubmit=\{submit\}/);
    assert.ok(page.includes('canManage={props.canManage}'));
    assert.ok(page.includes('role="status"'));
    assert.ok(service.includes('assertCanManageWorkspaceWide('));
    assert.ok(listing.includes("'canManage' => $this->authorization->canManage"));
});


await test('payable and receivable payments expose audited reversals without bypassing cheque settlement', () => {
    const service = read('app/Services/Financial/FinancialDocumentService.php');
    const controller = read('app/Http/Controllers/Workspaces/AdvancedFinancialController.php');
    const routes = read('routes/advanced-finance.php');
    const payables = read('resources/js/pages/workspaces/financial-payables/index.tsx');
    const receivables = read('resources/js/pages/workspaces/financial-receivables/index.tsx');
    const chequeService = read('app/Services/Financial/ChequeManagementService.php');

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

    assert.ok(controller.includes("public function reversePayablePayment("));
    assert.ok(controller.includes("public function reverseReceivablePayment("));
    assert.ok(routes.includes("/financial-payables/{payable}/payments/{payment}/reverse"));
    assert.ok(routes.includes("/financial-receivables/{receivable}/payments/{payment}/reverse"));

    assert.ok(payables.includes("function reversePayment(item: Payable, payment: Payment)"));
    assert.ok(payables.includes("props.canManage && item.sourceType !== 'payroll'"));
    assert.ok(payables.includes("payment.reversedAt === null"));
    assert.ok(payables.includes("chequeLinked: boolean;"));
    assert.ok(payables.includes("!payment.chequeLinked"));
    assert.ok(payables.includes("برگشت آن فقط از بخش مدیریت و برگشت تسویه چک انجام می‌شود"));
    assert.ok(payables.includes("reversalReasons[payment.id]"));
    assert.ok(receivables.includes("function reversePayment(item: Receivable, payment: Payment)"));
    assert.ok(receivables.includes("props.canManage && payment.reversedAt === null"));
    assert.ok(receivables.includes("chequeLinked: boolean;"));
    assert.ok(receivables.includes("!payment.chequeLinked"));
    assert.ok(receivables.includes("برگشت آن فقط از بخش مدیریت و برگشت تسویه چک انجام می‌شود"));
    assert.ok(receivables.includes("payment.reversalJournalEntryId"));

    assert.ok(chequeService.includes("'payment_id' => $paymentId"));
    assert.ok(chequeService.includes('paymentReversalAttributes('));
});


await test('purchase return cash refunds post WAC inventory and purchase price variance rather than revenue', () => {
    const financial = read('app/Services/Financial/FinancialDocumentService.php');
    const operations = read('app/Services/Operations/SharedOperationsService.php');
    const chart = read('app/Services/Financial/ChartOfAccounts.php');
    const controller = read('app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php');
    const page = read('resources/js/components/workspaces/operations/operations-live-page.tsx');

    assert.ok(financial.includes('public function postPurchaseReturnCashRefund('));
    assert.ok(financial.includes("'source_type' => 'purchase_return_cash_refund'"));
    assert.ok(financial.includes("'code' => '5200'") || chart.includes("'code' => '5200'"));
    assert.ok(operations.includes('postPurchaseReturnCashRefund('));
    assert.ok(controller.includes("private function purchaseReturnRules(): array"));
    assert.match(page, /\[\s*'cash'\s*,\s*'bank'\s*,?\s*\]\s*\.includes\(/);
    assert.ok(!page.includes('purchase_return_category_'));
});


await test('purchase return offers a supplier credit note against a matching posted payable', () => {
    const service = read('app/Services/Operations/SharedOperationsService.php');
    const finance = read('app/Services/Financial/FinancialDocumentService.php');
    const controller = read('app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php');
    const page = read('resources/js/components/workspaces/operations/operations-live-page.tsx');

    assert.ok(service.includes("'supplierPayables' => $supplierPayables"));
    assert.ok(service.includes('postPurchaseReturnSupplierCreditNote('));
    assert.ok(finance.includes('public function postPurchaseReturnSupplierCreditNote('));
    assert.ok(finance.includes('financial_payable_credit_notes'));
    assert.ok(finance.includes('purchase-return-credit-note:'));
    assert.ok(controller.includes("'supplier_credit_note_payable_id'"));
    assert.ok(page.includes('purchase_return_credit_note_payable_'));
    assert.ok(page.includes('supplier_credit_note_payable_id'));
    assert.ok(page.includes('supplierPayables.some'));
});
