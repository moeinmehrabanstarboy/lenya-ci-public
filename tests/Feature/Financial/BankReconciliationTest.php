<?php

namespace Tests\Feature\Financial;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_reversed_supplier_payment_can_be_matched_to_a_bank_inflow(): void
    {
        [$owner, $tenant, $workspace, $branch, $bankAccount] = $this->createBankWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده برگشت پرداخت',
            'type' => 'supplier',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'bank-payable-reversal-product-01',
            'name' => 'کالای پرداختنی بانکی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار پرداختنی بانکی',
            'branch_id' => $branch->getKey(),
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'bank-payable-reversal-purchase-01',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $purchaseItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'bank-payable-reversal-receipt-01',
            'items' => [['order_item_id' => $purchaseItemId, 'quantity' => '1.0000']],
        ]);

        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $documents = app(FinancialDocumentService::class);
        $documents->postPayable((int) $workspace->getKey(), $payableId, $owner, []);
        $paymentId = $documents->payPayable(
            (int) $workspace->getKey(),
            $payableId,
            $owner,
            [
                'amount' => '10.0000',
                'financial_account_id' => $bankAccount->getKey(),
                'idempotency_key' => 'bank-payable-reversal-payment-01',
            ],
        );
        $reversalReason = 'برگشت پرداخت تأمین‌کننده به حساب بانکی';
        $reversalKey = 'bank-payable-reversal-idempotency-01';
        $reversalJournalId = $documents->reversePayablePayment(
            (int) $workspace->getKey(),
            $payableId,
            $paymentId,
            $owner,
            $reversalReason,
            $reversalKey,
        );

        $ledgerEntryCountAfterReversal = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $paymentCountAfterReversal = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $payableId)
            ->count();

        $this->assertSame(
            $reversalJournalId,
            $documents->reversePayablePayment(
                (int) $workspace->getKey(),
                $payableId,
                $paymentId,
                $owner,
                $reversalReason,
                $reversalKey,
            ),
        );

        try {
            $documents->reversePayablePayment(
                (int) $workspace->getKey(),
                $payableId,
                $paymentId,
                $owner,
                'تغییر دلیل برگشت پرداخت برای آزمون',
                $reversalKey,
            );
            $this->fail('A reversal idempotency key must not replay a different reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        try {
            $documents->reversePayablePayment(
                (int) $workspace->getKey(),
                $payableId,
                $paymentId,
                $owner,
                $reversalReason,
                'bank-payable-reversal-idempotency-02',
            );
            $this->fail('A payment must not be reversed twice under another idempotency key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $this->assertSame(
            $ledgerEntryCountAfterReversal,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
        $this->assertSame(
            $paymentCountAfterReversal,
            DB::table('financial_payable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('payable_id', $payableId)
                ->count(),
        );

        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $this->assertSame($reversalJournalId, (int) $payment->reversal_journal_entry_id);

        // A valid foreign-key target is not sufficient reversal evidence:
        // the linked journal must be a reversal of this payment's original entry.
        DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->update(['reversal_journal_entry_id' => $payment->journal_entry_id]);

        try {
            $documents->reversePayablePayment(
                (int) $workspace->getKey(),
                $payableId,
                $paymentId,
                $owner,
                $reversalReason,
                $reversalKey,
            );
            $this->fail('A reversal replay must reject a journal entry that is not the original payment reversal.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $this->assertSame(
            $ledgerEntryCountAfterReversal,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );

        DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->update(['reversal_journal_entry_id' => $reversalJournalId]);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = \Illuminate\Support\Carbon::parse((string) $payment->reversed_at, 'UTC')
            ->setTimezone($timezone)
            ->toDateString();
        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',10.0000,USD,بازگشت پرداخت تأمین‌کننده,REF-PAYABLE-REVERSAL',
        ]);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('supplier-payment-reversal.csv', $csv),
            (int) $bankAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $reversalJournalId,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $bankTransactionId,
            'amount' => '10.0000',
            'currency' => 'USD',
            'status' => 'matched',
            'matched_ledger_entry_id' => $reversalJournalId,
        ]);
    }


    public function test_reversed_supplier_cash_refund_can_be_matched_to_a_bank_outflow(): void
    {
        [$owner, $tenant, $workspace, $branch, $bankAccount] = $this->createBankWorkspace();
        app(CurrentTenant::class)->set($tenant);
        // Tracked inventory receipts currently require the Workspace operating
        // currency. Keep this reversal-matching scenario internally consistent
        // with its USD bank account instead of asserting unsupported cross-FX receipt behavior.
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
            ]);
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده بازپرداخت‌شده',
            'type' => 'supplier',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'bank-reversal-product-0001',
            'sku' => 'BANK-REVERSAL-PRODUCT',
            'name' => 'کالای مرجوعی بانکی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BANK-REVERSAL-WH',
            'name' => 'انبار بازپرداخت بانکی',
            'branch_id' => $branch->getKey(),
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'bank-reversal-purchase-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $purchaseItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'bank-reversal-receipt-0001',
            'items' => [['order_item_id' => $purchaseItemId, 'quantity' => '1.0000']],
        ]);
        $operations->returnPurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'bank-reversal-return-0001',
            'reason' => 'بازپرداخت نقدی مرجوعی برای آزمون تطبیق بانکی',
            'items' => [['order_item_id' => $purchaseItemId, 'quantity' => '1.0000']],
            'refund_amount' => '10.0000',
            'financial_account_id' => $bankAccount->getKey(),
        ]);

        $purchaseReturn = DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->where('idempotency_key', 'bank-reversal-return-0001')
            ->firstOrFail();
        $refund = DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $purchaseReturn->id)
            ->firstOrFail();

        $documents = app(FinancialDocumentService::class);
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $originalRefundDate = \Illuminate\Support\Carbon::parse(
            (string) $refund->created_at,
            'UTC',
        )->setTimezone($timezone)->toDateString();
        $originalRefundCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $originalRefundDate.',10.0000,USD,بازپرداخت اولیه مرجوعی,REF-SUPPLIER-REFUND-ORIGINAL',
        ]);
        $originalRefundImport = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('supplier-refund-original.csv', $originalRefundCsv),
            (int) $bankAccount->getKey(),
        );
        $originalRefundTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $originalRefundImport['importId'])
            ->value('id');

        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            $originalRefundTransactionId,
            (int) $refund->journal_entry_id,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $originalRefundTransactionId,
            'amount' => '10.0000',
            'currency' => 'USD',
            'status' => 'matched',
            'matched_ledger_entry_id' => $refund->journal_entry_id,
        ]);

        $reversalJournalId = $documents->reversePurchaseReturnCashRefund(
            $workspace->getKey(),
            $purchaseOrderId,
            (int) $purchaseReturn->id,
            $owner,
            [
                'reason' => 'برگشت بازپرداخت مرجوعی به تأمین‌کننده',
                'idempotency_key' => 'bank-reversal-refund-replay-0001',
            ],
        );
        $reversalEvidence = DB::table('financial_purchase_return_refund_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('refund_id', $refund->id)
            ->firstOrFail();
        $this->assertSame($reversalJournalId, (int) $reversalEvidence->reversal_journal_entry_id);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = \Illuminate\Support\Carbon::parse(
            (string) $reversalEvidence->created_at,
            'UTC',
        )->setTimezone($timezone)->toDateString();
        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',-10.0000,USD,بازگشت وجه به تأمین‌کننده,REF-SUPPLIER-REFUND-REVERSAL',
        ]);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('supplier-refund-reversal.csv', $csv),
            (int) $bankAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $reversalJournalId,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $bankTransactionId,
            'amount' => '-10.0000',
            'currency' => 'USD',
            'status' => 'matched',
            'matched_ledger_entry_id' => $reversalJournalId,
        ]);
        $this->assertDatabaseHas('financial_purchase_return_refund_reversals', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'refund_id' => $refund->id,
            'original_journal_entry_id' => $refund->journal_entry_id,
            'reversal_journal_entry_id' => $reversalJournalId,
        ]);
        $runId = $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $bankAccount->getKey(),
                'period_start' => min($originalRefundDate, $bankDate),
                'period_end' => max($originalRefundDate, $bankDate),
                'opening_statement_balance' => '0.0000',
                'closing_statement_balance' => '0.0000',
                'idempotency_key' => 'bank-period-refund-reversal-fx-0001',
            ],
        );

        $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
            'id' => $runId,
            'status' => 'closed_balanced',
            'statement_movement' => '0.0000',
            'closing_statement_balance' => '0.0000',
            'ledger_balance' => '0.0000',
            'statement_difference' => '0.0000',
            'ledger_difference' => '0.0000',
            'matched_count' => 2,
            'unmatched_count' => 0,
        ]);
    }

    public function test_immediate_customer_refund_reversal_matches_bank_inflow_in_account_currency(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBankWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
                'timezone' => 'UTC',
            ]);

        app(CurrentTenant::class)->set($tenant);
        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.1000',
            'effective_on' => now('UTC')->subDay()->toDateString(),
            'source' => 'manual',
        ]);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'bank-credit-reversal-product-0001',
            'sku' => 'BANK-CREDIT-REVERSAL',
            'name' => 'کالای برگشت اعتبار مشتری',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BANK-CREDIT-REVERSAL-WH',
            'name' => 'انبار برگشت اعتبار مشتری',
            'branch_id' => $branch->getKey(),
        ]);
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری برگشت اعتبار بانکی',
            'type' => 'customer',
        ]);
        $bankAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یورویی برگشت اعتبار',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'bank-credit-reversal-stock-0001',
        ]);
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'bank-credit-reversal-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $incomeCategory = app(\App\Services\Financial\CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'دریافت فروش آزمون برگشت اعتبار',
        );
        $operations->postSale($workspace->getKey(), $saleId, $owner, [
            'payment_amount' => '2.0000',
            'financial_account_id' => $bankAccount->id,
            'category_id' => $incomeCategory->id,
            'exchange_rate' => '1.1000',
        ]);

        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        $operations->returnSale($workspace->getKey(), $saleId, $owner, [
            'idempotency_key' => 'bank-credit-reversal-return-0001',
            'reason' => 'بازپرداخت فوری برای آزمون برگشت اعتبار مشتری',
            'refund_amount' => '1.0000',
            'financial_account_id' => $bankAccount->id,
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);

        $returnId = (int) DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        $creditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_return_id', $returnId)
            ->firstOrFail();
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $creditNote->refund_amount));
        $this->assertSame('EUR', strtoupper((string) $creditNote->refund_account_currency));

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();
        $initialPayment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivable->id)
            ->where('financial_account_id', $bankAccount->id)
            ->firstOrFail();
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $initialPayment->amount));
        $documents = app(FinancialDocumentService::class);
        $reversalJournalId = $documents->reverseCustomerCreditNote(
            (int) $workspace->getKey(),
            (int) $receivable->id,
            (int) $creditNote->id,
            $owner,
            [
                'reason' => 'اصلاح مرجوعی فروش دارای بازپرداخت فوری',
                'idempotency_key' => 'bank-credit-reversal-credit-note-0001',
            ],
        );

        $bankDate = now('UTC')->toDateString();
        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',2.0000,EUR,دریافت اولیه فروش,REF-INITIAL-SALE-RECEIPT',
            $bankDate.',-1.0000,EUR,بازپرداخت اولیه اعتبار,REF-IMMEDIATE-CREDIT-REFUND',
            $bankDate.',1.0000,EUR,برگشت بازپرداخت اعتبار,REF-IMMEDIATE-CREDIT-REVERSAL',
        ]);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('immediate-credit-refund-reversal.csv', $csv),
            (int) $bankAccount->id,
        );
        $bankRows = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->get()
            ->keyBy('description');
        $paymentRow = $bankRows->get('دریافت اولیه فروش');
        $originalRow = $bankRows->get('بازپرداخت اولیه اعتبار');
        $reversalRow = $bankRows->get('برگشت بازپرداخت اعتبار');
        $this->assertNotNull($paymentRow);
        $this->assertNotNull($originalRow);
        $this->assertNotNull($reversalRow);

        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $paymentRow->id,
            (int) $initialPayment->journal_entry_id,
            $owner,
        );
        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $originalRow->id,
            (int) $creditNote->journal_entry_id,
            $owner,
        );
        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $reversalRow->id,
            $reversalJournalId,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $paymentRow->id,
            'status' => 'matched',
            'matched_ledger_entry_id' => $initialPayment->journal_entry_id,
        ]);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $originalRow->id,
            'status' => 'matched',
            'matched_ledger_entry_id' => $creditNote->journal_entry_id,
        ]);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $reversalRow->id,
            'status' => 'matched',
            'matched_ledger_entry_id' => $reversalJournalId,
        ]);

        $reconciliationRunId = $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $bankAccount->id,
                'period_start' => $bankDate,
                'period_end' => $bankDate,
                'opening_statement_balance' => '0.0000',
                'closing_statement_balance' => '2.0000',
                'idempotency_key' => 'bank-credit-reversal-period-0001',
            ],
        );
        $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
            'id' => $reconciliationRunId,
            'status' => 'closed_balanced',
            'statement_movement' => '2.0000',
            'closing_statement_balance' => '2.0000',
            'ledger_balance' => '2.0000',
            'statement_difference' => '0.0000',
            'ledger_difference' => '0.0000',
            'matched_count' => 3,
            'unmatched_count' => 0,
        ]);
    }

    public function test_multiple_supplier_cash_refunds_can_be_allocated_to_one_bank_transaction(): void
    {
        [$owner, $tenant, $workspace, $branch, $bankAccount] = $this->createBankWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده تخصیص چندسندی',
            'type' => 'supplier',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'bank-multi-refund-product-0001',
            'sku' => 'BANK-MULTI-REFUND',
            'name' => 'کالای بازپرداخت چندسندی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BANK-MULTI-REFUND-WH',
            'name' => 'انبار بازپرداخت چندسندی',
            'branch_id' => $branch->getKey(),
        ]);

        $refunds = [];
        foreach ([1, 2] as $sequence) {
            $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
                'party_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'bank-multi-refund-purchase-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => '10.0000',
                ]],
            ]);
            $purchaseItemId = (int) DB::table('operations_purchase_order_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $purchaseOrderId)
                ->value('id');

            $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
                'idempotency_key' => 'bank-multi-refund-receipt-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
                'items' => [['order_item_id' => $purchaseItemId, 'quantity' => '1.0000']],
            ]);
            $operations->returnPurchase($workspace->getKey(), $purchaseOrderId, $owner, [
                'idempotency_key' => 'bank-multi-refund-return-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
                'reason' => 'بازپرداخت نقدی برای تخصیص چندسندی بانکی',
                'items' => [['order_item_id' => $purchaseItemId, 'quantity' => '1.0000']],
                'refund_amount' => '10.0000',
                'financial_account_id' => $bankAccount->getKey(),
            ]);

            $purchaseReturnId = (int) DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $purchaseOrderId)
                ->value('id');
            $refunds[] = DB::table('financial_purchase_return_refunds')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_return_id', $purchaseReturnId)
                ->firstOrFail();
        }

        $this->assertCount(2, $refunds);
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = \Illuminate\Support\Carbon::parse((string) $refunds[0]->created_at, 'UTC')
            ->setTimezone($timezone)
            ->toDateString();
        $this->assertSame(
            $bankDate,
            \Illuminate\Support\Carbon::parse((string) $refunds[1]->created_at, 'UTC')
                ->setTimezone($timezone)
                ->toDateString(),
        );

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',20.0000,USD,دو بازپرداخت تأمین‌کننده,REF-MULTI-SUPPLIER-REFUNDS',
        ]);
        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('supplier-refunds-multi-allocation.csv', $csv),
            (int) $bankAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        try {
            $documents->allocateBankTransaction(
                (int) $workspace->getKey(),
                $bankTransactionId,
                $owner,
                [
                    ['ledger_entry_id' => (int) $refunds[0]->journal_entry_id, 'amount' => '9.0000'],
                    ['ledger_entry_id' => (int) $refunds[1]->journal_entry_id, 'amount' => '11.0000'],
                ],
            );
            $this->fail('A multi-allocation must reject a per-document amount that differs from its refund evidence.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('allocations.0.ledger_entry_id', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_transaction_allocations', 0);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'unmatched',
            'matched_ledger_entry_id' => null,
        ]);

        $allocationCount = $documents->allocateBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
            [
                ['ledger_entry_id' => (int) $refunds[0]->journal_entry_id, 'amount' => '10.0000'],
                ['ledger_entry_id' => (int) $refunds[1]->journal_entry_id, 'amount' => '10.0000'],
            ],
        );

        $this->assertSame(2, $allocationCount);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $bankTransactionId,
            'amount' => '20.0000',
            'currency' => 'USD',
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);
        foreach ($refunds as $refund) {
            $this->assertDatabaseHas('financial_bank_transaction_allocations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'bank_transaction_id' => $bankTransactionId,
                'journal_entry_id' => $refund->journal_entry_id,
                'amount' => '10.0000',
            ]);
        }
        $this->assertDatabaseCount('financial_bank_transaction_allocations', 2);
    }

    public function test_bank_transaction_allocations_require_exact_total_and_match_each_ledger_entry_once(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریز بانکی آزمایشی',
        );
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $occurredAt = now($timezone);
        $record = app(RecordFinancialTransaction::class);

        $firstEntry = $record->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '5.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز اول',
            'idempotency_key' => 'bank-recon-entry-000001',
            'occurred_at' => $occurredAt,
        ]);
        $secondEntry = $record->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '7.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز دوم',
            'idempotency_key' => 'bank-recon-entry-000002',
            'occurred_at' => $occurredAt,
        ]);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $occurredAt->toDateString().',13.0000,USD,Combined bank deposit mismatch,REF-BANK-13',
            $occurredAt->toDateString().',12.0000,USD,Combined bank deposit,REF-BANK-12',
        ]);
        $file = UploadedFile::fake()->createWithContent('bank-reconciliation.csv', $csv);
        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            $file,
            (int) $account->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->where('amount', '13.0000')
            ->value('id');

        try {
            $documents->allocateBankTransaction(
                (int) $workspace->getKey(),
                $bankTransactionId,
                $owner,
                [
                    ['ledger_entry_id' => $firstEntry->getKey(), 'amount' => '5.0000'],
                    ['ledger_entry_id' => $secondEntry->getKey(), 'amount' => '7.0000'],
                ],
            );

            $this->fail('A bank transaction must not match when allocation totals differ from the imported amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('allocations', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_transaction_allocations', 0);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'unmatched',
            'matched_ledger_entry_id' => null,
        ]);

        $matchingBankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->where('amount', '12.0000')
            ->value('id');

        $this->assertGreaterThan(0, $matchingBankTransactionId);

        $count = $documents->allocateBankTransaction(
            (int) $workspace->getKey(),
            $matchingBankTransactionId,
            $owner,
            [
                ['ledger_entry_id' => $firstEntry->getKey(), 'amount' => '5.0000'],
                ['ledger_entry_id' => $secondEntry->getKey(), 'amount' => '7.0000'],
            ],
        );

        $this->assertSame(2, $count);
        $this->assertDatabaseCount('financial_bank_transaction_allocations', 2);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $matchingBankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);
        $this->assertDatabaseHas('financial_bank_transaction_allocations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'bank_transaction_id' => $matchingBankTransactionId,
            'journal_entry_id' => $firstEntry->getKey(),
            'amount' => '5.0000',
        ]);
        $this->assertDatabaseHas('financial_bank_transaction_allocations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'bank_transaction_id' => $matchingBankTransactionId,
            'journal_entry_id' => $secondEntry->getKey(),
            'amount' => '7.0000',
        ]);

        // Replay the same mapping in a different row order; immutable evidence
        // is returned rather than duplicated.
        $retryCount = $documents->allocateBankTransaction(
            (int) $workspace->getKey(),
            $matchingBankTransactionId,
            $owner,
            [
                ['ledger_entry_id' => $secondEntry->getKey(), 'amount' => '7.0000'],
                ['ledger_entry_id' => $firstEntry->getKey(), 'amount' => '5.0000'],
            ],
        );
        $this->assertSame(2, $retryCount);
        $this->assertDatabaseCount('financial_bank_transaction_allocations', 2);
        $this->assertSame(
            1,
            DB::table('audit_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('event_key', 'financial.bank.transaction_allocated')
                ->where('subject_id', $matchingBankTransactionId)
                ->count(),
        );

        try {
            $documents->allocateBankTransaction(
                (int) $workspace->getKey(),
                $matchingBankTransactionId,
                $owner,
                [
                    ['ledger_entry_id' => $firstEntry->getKey(), 'amount' => '6.0000'],
                    ['ledger_entry_id' => $secondEntry->getKey(), 'amount' => '6.0000'],
                ],
            );
            $this->fail('A matched bank row must reject changed allocation amounts even when the new total is unchanged.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('allocations', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_transaction_allocations', 2);

        try {
            $documents->ignoreBankTransaction(
                (int) $workspace->getKey(),
                $matchingBankTransactionId,
                $owner,
                'تراکنش قبلاً تطبیق داده شده است.',
            );
            $this->fail('A matched bank transaction must not be hidden from reconciliation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $matchingBankTransactionId,
            'status' => 'matched',
        ]);

        try {
            (require database_path('migrations/2026_12_05_290000_create_financial_bank_transaction_allocations.php'))->down();
            $this->fail('A migration rollback must not delete immutable bank allocation evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable financial evidence', $exception->getMessage());
        }

        $this->assertDatabaseCount('financial_bank_transaction_allocations', 2);
    }

    public function test_a_ledger_entry_can_only_be_directly_matched_to_one_bank_transaction(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریز بانکی یکتا',
        );
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $occurredAt = now($timezone);

        $entry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '9.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز متناظر',
            'idempotency_key' => 'bank-direct-match-0001',
            'occurred_at' => $occurredAt,
        ]);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $occurredAt->toDateString().',9.0000,USD,واریز اول,REF-DIRECT-ONE',
            $occurredAt->toDateString().',9.0000,USD,واریز دوم,REF-DIRECT-TWO',
        ]);
        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-direct-match.csv', $csv),
            (int) $account->getKey(),
        );

        $bankTransactionIds = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->orderBy('id')
            ->pluck('id');

        $this->assertCount(2, $bankTransactionIds);

        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $bankTransactionIds[0],
            (int) $entry->getKey(),
            $owner,
        );
        // A lost response must not make an exact retry fail or duplicate audit.
        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $bankTransactionIds[0],
            (int) $entry->getKey(),
            $owner,
        );

        $secondEntry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '9.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز جایگزین',
            'idempotency_key' => 'bank-direct-match-0002',
            'occurred_at' => $occurredAt,
        ]);

        try {
            $documents->matchBankTransaction(
                (int) $workspace->getKey(),
                (int) $bankTransactionIds[0],
                (int) $secondEntry->getKey(),
                $owner,
            );
            $this->fail('A matched bank row must reject a different ledger entry on replay.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        $this->assertSame(
            1,
            DB::table('audit_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('event_key', 'financial.bank.transaction_matched')
                ->where('subject_id', $bankTransactionIds[0])
                ->count(),
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionIds[0],
            'status' => 'matched',
            'matched_ledger_entry_id' => $entry->getKey(),
        ]);

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $entry,
                $owner,
                'تلاش برای برگشت عمومی ثبت تطبیق‌شده بانکی',
            );
            $this->fail('A ledger entry already matched to a bank transaction must not be reversed generically.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $entry->getKey(),
        ]);

        try {
            DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionIds[1])
                ->update([
                    'status' => 'matched',
                    'matched_ledger_entry_id' => $entry->getKey(),
                    'matched_by' => $owner->getKey(),
                    'matched_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->fail('The database must reject linking one ledger entry to multiple bank transactions.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_bank_transactions', [
                'id' => $bankTransactionIds[1],
                'status' => 'unmatched',
                'matched_ledger_entry_id' => null,
            ]);
        }
    }

    public function test_ignored_bank_transaction_can_be_restored_with_complete_audit_history(): void
    {
        [$owner, $tenant, $workspace, , $account] = $this->createBankWorkspace();
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $date = now($timezone)->toDateString();
        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',17.0000,USD,تراکنش نیازمند بررسی,REF-IGNORE-RESTORE',
        ]);

        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-ignore-restore.csv', $csv),
            (int) $account->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        $reason = 'این ردیف نیازمند بررسی دستی است.';
        $lockedAccountQueries = 0;
        if (DB::getDriverName() === 'mysql') {
            DB::listen(function ($query) use (&$lockedAccountQueries): void {
                $sql = strtolower($query->sql);
                if (str_contains($sql, 'financial_accounts') && str_contains($sql, 'for update')) {
                    $lockedAccountQueries++;
                }
            });
        }
        $documents->ignoreBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
            $reason,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'ignored',
            'last_ignored_by' => $owner->getKey(),
            'last_ignore_reason' => $reason,
        ]);

        $documents->restoreIgnoredBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'unmatched',
            'last_ignored_by' => $owner->getKey(),
            'last_ignore_reason' => $reason,
        ]);

        $ignoreMetadata = json_decode((string) DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.bank.transaction_ignored')
            ->value('metadata'), true, 512, JSON_THROW_ON_ERROR);
        $restoreMetadata = json_decode((string) DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.bank.transaction_restored')
            ->value('metadata'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($reason, $ignoreMetadata['reason']);
        $this->assertSame($reason, $restoreMetadata['previous_ignore_reason']);
        $this->assertSame($owner->getKey(), (int) $restoreMetadata['previous_ignored_by']);

        if (DB::getDriverName() === 'mysql') {
            $this->assertGreaterThanOrEqual(
                2,
                $lockedAccountQueries,
                'Ignore and restore must both lock the bank account row before checking its branch scope.',
            );
        }
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: FinancialAccount}
     */
    private function createBankWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای تطبیق بانکی'],
            ['name' => 'سازمان تطبیق بانکی', 'business_type' => 'retail'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه بانکی',
            'code' => 'BANK-REC',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی تطبیق',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $branch, $account];
    }
}
