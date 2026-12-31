<?php

namespace Tests\Feature\Financial;

use App\Models\LedgerEntry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\ChequeManagementService;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChequeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_register_a_scoped_cheque_book_and_view_the_cheque_register(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace();

        $bookId = app(ChequeManagementService::class)->createBook(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'bank_name' => 'بانک آزمایشی',
                'account_reference' => 'ACCT-TEST-01',
                'series' => 'الف',
                'first_number' => 100,
                'last_number' => 109,
            ],
        );

        $this->assertDatabaseHas('financial_cheque_books', [
            'id' => $bookId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'financial_account_id' => $account->id,
            'next_number' => 100,
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->get(route('workspaces.cheques.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/cheques/index')
                ->where('workspace.id', $workspace->id)
                ->where('canManage', true)
                ->has('books', 1)
                ->where('books.0.id', $bookId)
                ->where('books.0.financial_account_id', $account->id)
            );
    }

    public function test_cheque_book_cannot_reference_another_workspaces_branch(): void
    {
        [$owner, $tenant, $workspace, , $account] = $this->createChequeWorkspace('فضای چک اول');
        [, , , $foreignBranch] = $this->createChequeWorkspace('فضای چک دوم');
        app(CurrentTenant::class)->set($tenant);

        try {
            app(ChequeManagementService::class)->createBook(
                (int) $workspace->getKey(),
                $owner,
                [
                    'financial_account_id' => $account->id,
                    'branch_id' => $foreignBranch->id,
                    'bank_name' => 'بانک آزمایشی',
                    'account_reference' => 'ACCT-FOREIGN',
                    'first_number' => 1,
                    'last_number' => 10,
                ],
            );

            $this->fail('A cheque book must not reference another Workspace branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $this->assertDatabaseCount('financial_cheque_books', 0);
    }

    public function test_incoming_cheque_partially_settles_receivable_once_through_the_ledger(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'rounding_mode' => 'half_up']);
        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چک آزمایشی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-test-product-0001',
            'sku' => 'CHQ-SVC-001',
            'name' => 'خدمت آزمایشی چک',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-WH',
            'name' => 'انبار خدمات چک',
            'branch_id' => $branch->id,
        ]);
        $orderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'cheque-test-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'دریافت چک آزمایشی',
        );
        // Leave an open balance so cheque settlement proves partial invoice collection.
        $operations->postSale($workspace->getKey(), $orderId, $owner, [
            'payment_amount' => '2.0000',
            'financial_account_id' => $account->id,
            'category_id' => $category->id,
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('sale_order_id', $orderId)
            ->firstOrFail();
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $receivable->received_amount));
        $ledgerCountBeforeCheque = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count();

        $chequeId = app(ChequeManagementService::class)->register(
            $workspace->getKey(),
            $owner,
            [
                'direction' => 'incoming',
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'cheque_number' => 'IN-CHQ-0001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'مشتری چک آزمایشی',
                'amount' => '3.0000',
                'currency' => 'USD',
                'due_date' => now()->addDays(3)->toDateString(),
                'receivable_id' => $receivable->id,
                'idempotency_key' => 'cheque-test-incoming-0001',
            ],
        );

        $transferId = app(ChequeManagementService::class)->transferHolder(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'دارنده بعدی چک',
            'HOLDER-0001',
            'endorsement',
            'ظهرنویسی آزمایشی',
        );
        $this->assertDatabaseHas('financial_cheque_transfers', [
            'id' => $transferId,
            'cheque_id' => $chequeId,
            'transfer_type' => 'endorsement',
            'to_holder_name' => 'دارنده بعدی چک',
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'current_holder_name' => 'دارنده بعدی چک',
            'current_holder_reference' => 'HOLDER-0001',
        ]);
        $this->assertDatabaseHas('financial_cheque_events', [
            'cheque_id' => $chequeId,
            'event_key' => 'endorsed',
            'from_status' => 'registered',
            'to_status' => 'registered',
        ]);
        try {
            DB::table('financial_cheque_transfers')
                ->where('id', $transferId)
                ->update(['note' => 'tampered']);
            $this->fail('Cheque endorsement history must be immutable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_cheque_transfers', [
                'id' => $transferId,
                'note' => 'ظهرنویسی آزمایشی',
            ]);
        }

        app(ChequeManagementService::class)->transition(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'deposited',
        );
        $paymentId = app(ChequeManagementService::class)->settle(
            $workspace->getKey(),
            $chequeId,
            $owner,
            app(FinancialDocumentService::class),
        );

        $this->assertDatabaseHas('financial_receivable_payments', [
            'id' => $paymentId,
            'receivable_id' => $receivable->id,
            'amount' => '3.0000',
            'currency' => 'USD',
        ]);

        $receivablePage = app(FinancialDocumentService::class)->receivablePageData(
            (int) $workspace->getKey(),
            $owner,
        );
        $receivableCard = collect($receivablePage['receivables'])->firstWhere('id', (int) $receivable->id);
        $chequePayment = collect($receivableCard['payments'])->firstWhere('id', $paymentId);
        $this->assertTrue($chequePayment['chequeLinked'], 'Single-cheque payments must be marked as cheque-linked in the receivables UI data.');
        $this->assertDatabaseHas('financial_receivables', [
            'id' => $receivable->id,
            'received_amount' => '5.0000',
            'status' => 'partially_paid',
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'cleared',
        ]);

        $this->assertSame($ledgerCountBeforeCheque + 1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());

        try {
            app(ChequeManagementService::class)->settle(
                $workspace->getKey(),
                $chequeId,
                $owner,
                app(FinancialDocumentService::class),
            );
            $this->fail('A cleared cheque must not create another payment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cheque', $exception->errors());
        }

        $this->assertSame('5.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivable->id)->value('received_amount')));
        $this->assertSame($ledgerCountBeforeCheque + 1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());

        $cheques = app(ChequeManagementService::class);
        $reversalReason = 'برگشت تسویه تک‌سندی چک';
        $reversalEvidenceId = $cheques->reverseSettlement(
            (int) $workspace->getKey(),
            $chequeId,
            $owner,
            $reversalReason,
        );
        $this->assertGreaterThan(0, $reversalEvidenceId);
        $this->assertSame(
            $reversalEvidenceId,
            $cheques->reverseSettlement(
                (int) $workspace->getKey(),
                $chequeId,
                $owner,
                $reversalReason,
            ),
        );

        try {
            $cheques->reverseSettlement(
                (int) $workspace->getKey(),
                $chequeId,
                $owner,
                'دلیل متفاوت برای برگشت تک‌سندی',
            );
            $this->fail('A single-document cheque reversal replay must reject a changed reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cheque', $exception->errors());
        }

        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $ledgerCountBeforeTamperedReplay = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        // A valid foreign-key target is still invalid when it points back to
        // the original journal instead of the recorded reversal journal.
        DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->update(['reversal_journal_entry_id' => $payment->journal_entry_id]);

        try {
            $cheques->reverseSettlement(
                (int) $workspace->getKey(),
                $chequeId,
                $owner,
                $reversalReason,
            );
            $this->fail('A cheque reversal replay must reject a pointer to the original, non-reversal journal.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cheque', $exception->errors());
        }

        $this->assertSame($ledgerCountBeforeTamperedReplay, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->update(['reversal_journal_entry_id' => $payment->reversal_journal_entry_id]);

        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $this->assertNotNull($payment->reversed_at);
        $this->assertNotNull($payment->reversal_journal_entry_id);
        $this->assertDatabaseHas('financial_cheque_settlement_reversals', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'cheque_id' => $chequeId,
            'settlement_sequence' => 1,
            'id' => $reversalEvidenceId,
            'payment_id' => $paymentId,
            'reversal_journal_entry_id' => (int) $payment->reversal_journal_entry_id,
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'returned',
            'settlement_revision' => 1,
        ]);
        $this->assertDatabaseHas('financial_receivables', [
            'id' => $receivable->id,
            'received_amount' => '2.0000',
            'status' => 'partially_paid',
        ]);

        $this->assertSame($ledgerCountBeforeCheque + 2, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());
    }

    public function test_foreign_currency_cheque_settlement_uses_the_stored_fx_snapshot_for_base_currency_ledger(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('تسویه چک با نرخ تاریخی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'EUR',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $chequeIssueDate = now($timezone)->subDay()->toDateString();
        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'USD',
            'rate' => '1.5000',
            'effective_on' => $chequeIssueDate,
            'source' => 'manual',
        ]);
        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'USD',
            'rate' => '1.2500',
            'effective_on' => now($timezone)->toDateString(),
            'source' => 'manual',
        ]);

        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چک ارزی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-fx-product-0001',
            'sku' => 'CHQ-FX-001',
            'name' => 'خدمت چک ارزی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-FX-WH',
            'name' => 'انبار خدمات ارزی',
            'branch_id' => $branch->getKey(),
        ]);
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'cheque-fx-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, [
            'exchange_rate' => '1.2500',
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();

        $this->assertSame('1.2500', Decimal::add('0.0000', (string) $receivable->exchange_rate));
        $this->assertSame('12.5000', Decimal::add('0.0000', (string) $receivable->base_total));

        $cheques = app(ChequeManagementService::class);
        $chequePayload = [
            'direction' => 'incoming',
            'financial_account_id' => $account->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_number' => 'IN-CHQ-FX-0001',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'مشتری چک ارزی',
            'amount' => '4.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.5000',
            'issue_date' => $chequeIssueDate,
            'due_date' => now($timezone)->addDays(3)->toDateString(),
            'receivable_id' => $receivable->id,
            'idempotency_key' => 'cheque-fx-incoming-0001',
        ];

        try {
            $cheques->register($workspace->getKey(), $owner, [
                ...$chequePayload,
                'cheque_number' => 'IN-CHQ-FX-INVALID',
                'exchange_rate' => '1.6000',
                'idempotency_key' => 'cheque-fx-incoming-invalid-0001',
            ]);
            $this->fail('A cheque must not override its Workspace rate for the issue date.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('exchange_rate', $exception->errors());
        }

        $this->assertDatabaseMissing('financial_cheques', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'cheque_number' => 'IN-CHQ-FX-INVALID',
        ]);

        $chequeId = $cheques->register($workspace->getKey(), $owner, $chequePayload);

        $cheques->transition($workspace->getKey(), $chequeId, $owner, 'deposited');
        $paymentId = $cheques->settle(
            $workspace->getKey(),
            $chequeId,
            $owner,
            app(FinancialDocumentService::class),
        );

        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $payment->amount));
        $this->assertSame('USD', strtoupper((string) $payment->currency));
        $this->assertSame('1.5000', Decimal::add('0.0000', (string) $payment->exchange_rate));
        $this->assertSame('USD', strtoupper((string) $payment->account_currency));
        $this->assertSame('6.0000', Decimal::add('0.0000', (string) $payment->base_amount));

        $this->assertDatabaseHas('financial_receivables', [
            'id' => $receivable->id,
            'received_amount' => '4.0000',
            'status' => 'partially_paid',
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'cleared',
            'exchange_rate' => '1.5000',
        ]);

        $cashChartAccountId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->where('is_active', true)
            ->value('id');
        $lines = DB::table('ledger_lines as lines')
            ->join('financial_chart_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'lines.chart_account_id')
                    ->on('accounts.tenant_id', '=', 'lines.tenant_id')
                    ->on('accounts.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->where('lines.ledger_entry_id', $payment->journal_entry_id)
            ->get(['accounts.id as chart_account_id', 'accounts.code', 'lines.side', 'lines.amount']);

        $this->assertSame('6.0000', Decimal::add('0.0000', (string) $lines
            ->first(fn (object $line): bool => (int) $line->chart_account_id === $cashChartAccountId && $line->side === 'debit')?->amount));
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $lines
            ->first(fn (object $line): bool => $line->code === '1100' && $line->side === 'credit')?->amount));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $lines
            ->first(fn (object $line): bool => $line->code === '7000' && $line->side === 'credit')?->amount));

        // A cheque-linked payment cannot be reversed through the generic
        // receivable endpoint; the instrument and bank period must move together.
        try {
            app(FinancialDocumentService::class)->reverseReceivablePayment(
                (int) $workspace->getKey(),
                (int) $receivable->id,
                $paymentId,
                $owner,
                'برگشت مستقیم پرداخت چک نباید مجاز باشد',
                'cheque-direct-payment-reversal-0001',
            );
            $this->fail('A cheque-linked payment must only be reversed through its cheque settlement.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $this->assertDatabaseHas('financial_cheques', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $chequeId,
            'status' => 'cleared',
        ]);
        $this->assertDatabaseHas('financial_receivable_payments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $paymentId,
            'reversed_at' => null,
        ]);

        // Reversal must use the recorded settlement, not a newly resolved rate.
        $reversalId = $cheques->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'برگشت تسویه چک ارزی با نرخ تاریخی',
        );

        $this->assertGreaterThan(0, $reversalId);
        $this->assertDatabaseHas('financial_receivables', [
            'id' => $receivable->id,
            'received_amount' => '0.0000',
            'status' => 'open',
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'returned',
            'settlement_revision' => 1,
        ]);
        $reversedPayment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $this->assertSame('1.5000', Decimal::add('0.0000', (string) $reversedPayment->exchange_rate));
        $this->assertSame('6.0000', Decimal::add('0.0000', (string) $reversedPayment->base_amount));
        $this->assertNotNull($reversedPayment->reversed_at);
        $this->assertNotNull($reversedPayment->reversal_journal_entry_id);
    }

    public function test_cheque_idempotent_retry_reuses_issue_date_and_fx_snapshot_after_new_rate_revision(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('بازپخش چک با نرخ تاریخی');
        app(CurrentTenant::class)->set($tenant);

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'EUR',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
                'timezone' => 'UTC',
            ]);

        $effectiveOn = now('UTC')->toDateString();
        $rateManager = app(ManageWorkspaceExchangeRates::class);
        $rateManager->record($workspace, $owner, [
            'quote_currency' => 'USD',
            'rate' => '1.5000',
            'effective_on' => $effectiveOn,
            'source' => 'manual',
        ]);

        $operations = app(SharedOperationsService::class);
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری بازپخش چک',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-fx-replay-product-001',
            'sku' => 'CHQ-FX-REPLAY-01',
            'name' => 'خدمت چک ارزی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-FX-REPLAY-WH',
            'name' => 'انبار خدمات چک ارزی',
            'branch_id' => $branch->getKey(),
        ]);
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'cheque-fx-replay-sale-001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();

        // issue_date and exchange_rate are intentionally omitted. Registration
        // stores both defaults in the immutable cheque record.
        $payload = [
            'direction' => 'incoming',
            'financial_account_id' => $account->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_number' => 'IN-CHQ-FX-REPLAY-001',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'مشتری بازپخش چک',
            'amount' => '1.0000',
            'currency' => 'USD',
            'due_date' => now('UTC')->addDays(3)->toDateString(),
            'receivable_id' => $receivable->id,
            'idempotency_key' => 'cheque-fx-replay-idempotency-0001',
        ];

        $cheques = app(ChequeManagementService::class);
        $firstId = $cheques->register($workspace->getKey(), $owner, $payload);
        $first = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstId)
            ->firstOrFail();

        $this->assertSame($effectiveOn, $first->issue_date);
        $this->assertSame('1.5000', Decimal::add('0.0000', (string) $first->exchange_rate));

        // A later revision at the same effective date must not change the
        // already-issued cheque or turn an exact retry into a conflict.
        $rateManager->record($workspace, $owner, [
            'quote_currency' => 'USD',
            'rate' => '1.6000',
            'effective_on' => $effectiveOn,
            'source' => 'manual',
        ]);

        $replayedId = $cheques->register($workspace->getKey(), $owner, $payload);

        $this->assertSame($firstId, $replayedId);
        $this->assertSame(1, DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $payload['idempotency_key'])
            ->count());
        $this->assertDatabaseHas('financial_cheques', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $firstId,
            'issue_date' => $effectiveOn,
            'exchange_rate' => '1.5000',
            'status' => 'registered',
        ]);
    }

    public function test_cheque_event_history_is_append_only(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace();

        $bookId = app(ChequeManagementService::class)->createBook(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'bank_name' => 'بانک آزمایشی',
                'account_reference' => 'ACCT-TEST-02',
                'first_number' => 10,
                'last_number' => 19,
            ],
        );

        DB::table('financial_cheques')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'cheque_book_id' => null,
            'financial_account_id' => $account->id,
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'incoming',
            'cheque_number' => 'IN-100',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'مشتری آزمایشی',
            'amount' => '100.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.0000',
            'issue_date' => null,
            'due_date' => now()->toDateString(),
            'status' => 'registered',
            'reference' => null,
            'note' => null,
            'idempotency_key' => 'cheque-event-test-100',
            'payload_hash' => hash('sha256', 'cheque-event-test-100'),
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $chequeId = (int) DB::table('financial_cheques')->where('cheque_number', 'IN-100')->value('id');

        DB::table('financial_cheque_events')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'cheque_id' => $chequeId,
            'from_status' => null,
            'to_status' => 'registered',
            'event_key' => 'registered',
            'note' => null,
            'actor_user_id' => $owner->id,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::table('financial_cheque_events')->where('cheque_id', $chequeId)->update(['note' => 'tampered']);
            $this->fail('Cheque event history must not be mutable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_cheque_events', [
                'cheque_id' => $chequeId,
                'event_key' => 'registered',
                'note' => null,
            ]);
        }

        try {
            DB::table('financial_cheque_events')->where('cheque_id', $chequeId)->delete();
            $this->fail('Cheque event history must not be deletable.');
        } catch (QueryException) {
            $this->assertDatabaseCount('financial_cheque_events', 1);
        }

        $this->assertDatabaseHas('financial_cheque_books', ['id' => $bookId]);
    }

    public function test_branch_manager_cannot_read_or_change_a_cheque_from_another_branch(): void
    {
        [$owner, $tenant, $workspace, $branchA] = $this->createChequeWorkspace('فضای محدودیت شعبه');
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'CHQ2',
            'is_main' => false,
        ]);
        $manager = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $manager->id,
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'user_id' => $manager->id,
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branchA->id,
            'user_id' => $manager->id,
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب شعبه دوم',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branchB->id,
        ]);
        DB::table('financial_cheques')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branchB->id,
            'cheque_book_id' => null,
            'financial_account_id' => $otherAccount->id,
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'incoming',
            'cheque_number' => 'IN-BRANCH-B',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'مشتری شعبه دوم',
            'amount' => '10.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.0000',
            'issue_date' => null,
            'due_date' => now()->toDateString(),
            'status' => 'registered',
            'reference' => null,
            'note' => null,
            'idempotency_key' => 'cheque-branch-b-test',
            'payload_hash' => hash('sha256', 'cheque-branch-b-test'),
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $chequeId = (int) DB::table('financial_cheques')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('cheque_number', 'IN-BRANCH-B')
            ->value('id');

        app(CurrentTenant::class)->set($tenant);

        $this->actingAs($manager)
            ->get(route('workspaces.cheques.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/cheques/index')
                ->has('cheques', 0)
                ->where('canManage', true)
            );

        $this->actingAs($manager)
            ->get(route('workspaces.cheques.aging', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/cheques/aging')
                ->has('buckets', 0)
                ->has('weightedMaturities', 0)
            );

        try {
            app(ChequeManagementService::class)->transition(
                (int) $workspace->getKey(),
                $chequeId,
                $manager,
                'deposited',
            );
            $this->fail('A branch manager must not change another branch cheque.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('financial_cheques', [
                'id' => $chequeId,
                'status' => 'registered',
            ]);
        }
    }

    public function test_aging_report_groups_open_cheques_by_direction_currency_and_due_bucket(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('گزارش سررسید چک');

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->value('timezone');
        $asOf = Carbon::now($timezone)->startOfDay();
        $base = [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'cheque_book_id' => null,
            'financial_account_id' => DB::table('financial_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->value('id'),
            'payable_id' => null,
            'receivable_id' => null,
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'طرف حساب گزارش',
            'exchange_rate' => null,
            'issue_date' => $asOf->copy()->subDays(10)->toDateString(),
            'reference' => null,
            'note' => null,
            'payload_hash' => hash('sha256', 'aging-report-test'),
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        foreach ([
            ['direction' => 'incoming', 'cheque_number' => 'AGING-IRR-1', 'amount' => '125.0000', 'currency' => 'IRR', 'due_date' => $asOf->copy()->subDays(9)->toDateString(), 'status' => 'registered', 'idempotency_key' => 'aging-report-incoming-0001'],
            ['direction' => 'incoming', 'cheque_number' => 'AGING-USD-1', 'amount' => '50.0000', 'currency' => 'USD', 'due_date' => $asOf->copy()->addDays(3)->toDateString(), 'status' => 'deposited', 'idempotency_key' => 'aging-report-incoming-0002'],
            ['direction' => 'incoming', 'cheque_number' => 'AGING-USD-3', 'amount' => '50.0000', 'currency' => 'USD', 'due_date' => $asOf->copy()->addDays(4)->toDateString(), 'status' => 'deposited', 'idempotency_key' => 'aging-report-incoming-0003'],
            ['direction' => 'outgoing', 'cheque_number' => 'AGING-USD-2', 'amount' => '75.0000', 'currency' => 'USD', 'due_date' => $asOf->copy()->addDays(20)->toDateString(), 'status' => 'issued', 'idempotency_key' => 'aging-report-outgoing-0001'],
            ['direction' => 'incoming', 'cheque_number' => 'AGING-RETURNED', 'amount' => '20.0000', 'currency' => 'IRR', 'due_date' => now()->subDays(2)->toDateString(), 'status' => 'returned', 'idempotency_key' => 'aging-report-returned-0001'],
            ['direction' => 'incoming', 'cheque_number' => 'AGING-CLEARED', 'amount' => '999.0000', 'currency' => 'IRR', 'due_date' => now()->subDays(2)->toDateString(), 'status' => 'cleared', 'idempotency_key' => 'aging-report-cleared-0001'],
        ] as $row) {
            DB::table('financial_cheques')->insert(array_merge($base, $row));
        }

        $this->actingAs($owner)
            ->get(route('workspaces.cheques.aging', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/cheques/aging')
                ->where('workspace.id', $workspace->id)
                ->has('buckets', 4)
                ->where('buckets.0.count', 1)
                ->where('dayCountBasis', 'calendar_days')
                ->where('roundingPolicy', 'half_up_to_whole_day')
                ->has('weightedMaturities', 3)
                ->where('weightedMaturities.0.direction', 'incoming')
                ->where('weightedMaturities.0.currency', 'IRR')
                ->where('weightedMaturities.0.weightedDayOffset', -9)
                ->where('weightedMaturities.1.direction', 'incoming')
                ->where('weightedMaturities.1.currency', 'USD')
                ->where('weightedMaturities.1.count', 2)
                ->where('weightedMaturities.1.amount', '100.0000')
                ->where('weightedMaturities.1.weightedDayOffset', 4)
                ->where('weightedMaturities.1.weightedDate', $asOf->copy()->addDays(4)->toDateString())
                ->where('weightedMaturities.2.direction', 'outgoing')
                ->where('weightedMaturities.2.weightedDayOffset', 20)
            );
    }

    public function test_aging_report_uses_the_organization_timezone_for_weighted_maturity(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-01 12:00:00', 'UTC'));

        try {
            [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('گزارش منطقه زمانی');

            DB::table('organizations')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->update(['timezone' => 'Pacific/Kiritimati']);

            $accountId = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->value('id');

            DB::table('financial_cheques')->insert([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'branch_id' => $branch->id,
                'cheque_book_id' => null,
                'financial_account_id' => $accountId,
                'payable_id' => null,
                'receivable_id' => null,
                'direction' => 'incoming',
                'cheque_number' => 'AGING-TZ-001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'طرف حساب منطقه زمانی',
                'amount' => '100.0000',
                'currency' => 'USD',
                'exchange_rate' => null,
                'issue_date' => '2026-01-01',
                'due_date' => '2026-01-03',
                'status' => 'registered',
                'reference' => null,
                'note' => null,
                'idempotency_key' => 'aging-timezone-0001',
                'payload_hash' => hash('sha256', 'aging-timezone-0001'),
                'created_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->actingAs($owner)
                ->get(route('workspaces.cheques.aging', $workspace))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('asOf', '2026-01-02')
                    ->has('weightedMaturities', 1)
                    ->where('weightedMaturities.0.weightedDayOffset', 1)
                    ->where('weightedMaturities.0.weightedDate', '2026-01-03')
                );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cheque_manager_without_compensation_access_cannot_view_or_attach_salary_payables(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('محرمانگی پرداختنی حقوق');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);
        app(CurrentTenant::class)->set($tenant);

        $bookId = app(ChequeManagementService::class)->createBook(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->getKey(),
                'branch_id' => $branch->getKey(),
                'bank_name' => 'بانک آزمایشی',
                'account_reference' => 'PAYROLL-CHEQUE-SEC',
                'series' => 'SEC',
                'first_number' => 700,
                'last_number' => 710,
            ],
        );

        $employeeId = (int) DB::table('payroll_employees')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cost_center_id' => null,
            'employee_code' => 'PAYROLL-PRIVATE-SEC',
            'full_name' => 'پرسنل آزمایشی محرمانه',
            'national_id' => null,
            'national_id_fingerprint' => null,
            'mobile_phone' => null,
            'work_email' => null,
            'birth_date' => null,
            'hired_at' => '2026-01-01',
            'terminated_at' => null,
            'employment_status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $contractId = (int) DB::table('payroll_contracts')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'employee_id' => $employeeId,
            'branch_id' => $branch->getKey(),
            'cost_center_id' => null,
            'contract_number' => 'PAYROLL-PRIVATE-CONT-001',
            'employment_type' => 'full_time',
            'job_title' => 'کارمند آزمایشی',
            'department_name' => null,
            'starts_on' => '2026-01-01',
            'ends_on' => null,
            'pay_frequency' => 'monthly',
            'base_salary' => '500.0000',
            'currency' => 'USD',
            'weekly_working_hours' => 44,
            'status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $periodId = (int) DB::table('payroll_periods')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_code' => 'PAYROLL-PRIVATE-PERIOD',
            'title' => 'دوره آزمایشی محرمانه',
            'starts_on' => '2026-03-01',
            'ends_on' => '2026-03-31',
            'payable_on' => '2026-04-05',
            'pay_frequency' => 'monthly',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $runId = (int) DB::table('payroll_runs')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_id' => $periodId,
            'tax_rule_set_id' => null,
            'insurance_rule_set_id' => null,
            'branch_id' => $branch->getKey(),
            'run_scope_key' => 'branch:'.$branch->getKey().':USD',
            'revision' => 1,
            'status' => 'calculated',
            'currency' => 'USD',
            'employee_count' => 1,
            'gross_total' => '500.0000',
            'deduction_total' => '0.0000',
            'tax_total' => '0.0000',
            'employee_insurance_total' => '0.0000',
            'employer_insurance_total' => '0.0000',
            'net_total' => '500.0000',
            'journal_entry_id' => null,
            'calculation_hash' => hash('sha256', 'payroll-private-run'),
            'idempotency_key' => 'payroll-private-run-001',
            'idempotency_hash' => hash('sha256', 'payroll-private-run-001'),
            'generated_by' => $owner->getKey(),
            'approved_by' => null,
            'approved_at' => null,
            'locked_by' => null,
            'locked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $slipId = (int) DB::table('payroll_slips')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'run_id' => $runId,
            'employee_id' => $employeeId,
            'contract_id' => $contractId,
            'branch_id' => $branch->getKey(),
            'cost_center_id' => null,
            'currency' => 'USD',
            'gross_amount' => '500.0000',
            'deduction_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'employee_insurance_amount' => '0.0000',
            'employer_insurance_amount' => '0.0000',
            'net_amount' => '500.0000',
            'status' => 'draft',
            'issued_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $salaryPayableId = (int) DB::table('financial_payables')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'supplier_party_id' => null,
            'purchase_order_id' => null,
            'purchase_receipt_id' => null,
            'payroll_slip_id' => $slipId,
            'journal_entry_id' => null,
            'document_number' => 'PAYROLL-PRIVATE-001',
            'issue_date' => '2026-03-01',
            'due_date' => '2026-03-31',
            'currency' => 'USD',
            'exchange_rate' => null,
            'total_amount' => '500.0000',
            'base_total' => '500.0000',
            'paid_amount' => '0.0000',
            'status' => 'open',
            'idempotency_key' => 'payroll-private-cheque-001',
            'payload_hash' => hash('sha256', 'payroll-private-cheque-001'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $salaryChequeId = (int) DB::table('financial_cheques')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_book_id' => $bookId,
            'financial_account_id' => $account->getKey(),
            'payable_id' => $salaryPayableId,
            'receivable_id' => null,
            'direction' => 'outgoing',
            'cheque_number' => 'PAYROLL-PRIVATE-CHEQUE-700',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'پرداخت‌کننده حقوق',
            'amount' => '500.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.0000',
            'issue_date' => '2026-03-01',
            'due_date' => '2026-03-31',
            'status' => 'registered',
            'reference' => null,
            'note' => null,
            'idempotency_key' => 'payroll-private-cheque-insert-001',
            'payload_hash' => hash('sha256', 'payroll-private-cheque-insert-001'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $operator = User::factory()->create();
        $tenant->users()->attach($operator->getKey(), ['role' => 'member']);
        $roleKey = (string) Str::uuid();

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر چک بدون مشاهده حقوق',
            'permissions' => json_encode([
                'finance.view',
                'finance.manage',
                'cheques.view',
                'cheques.manage',
                'reports.view',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $operator->getKey(),
            'role' => $roleKey,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $operator->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(ChequeManagementService::class);
        $pageData = $service->pageData((int) $workspace->getKey(), $operator);

        $this->assertTrue($pageData['canManage']);
        $this->assertSame([], $pageData['allocatablePayables']);
        $this->assertSame([], $pageData['cheques']);
        $analytics = app(FinancialDocumentService::class)->analytics((int) $workspace->getKey(), $operator);
        $analyticsJson = json_encode($analytics, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('PAYROLL-PRIVATE-001', $analyticsJson);
        $this->assertStringNotContainsString('PAYROLL-PRIVATE-CHEQUE-700', $analyticsJson);

        try {
            $service->printData((int) $workspace->getKey(), $salaryChequeId, $operator);
            $this->fail('A cheque linked to a salary payable must not be printable without compensation visibility.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('financial_cheques', [
                'id' => $salaryChequeId,
                'payable_id' => $salaryPayableId,
            ]);
        }

        DB::table('financial_cheque_books')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $bookId)
            ->update(['next_number' => 701]);

        try {
            $service->register((int) $workspace->getKey(), $operator, [
                'direction' => 'outgoing',
                'cheque_book_id' => $bookId,
                'financial_account_id' => $account->getKey(),
                'cheque_number' => '701',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'پرداخت‌کننده',
                'amount' => '100.00',
                'currency' => 'USD',
                'exchange_rate' => '1.0000',
                'issue_date' => '2026-03-01',
                'due_date' => '2026-03-15',
                'payable_id' => $salaryPayableId,
                'receivable_id' => null,
                'idempotency_key' => 'payroll-private-outgoing-001',
            ]);

            $this->fail('A cheque manager without payroll compensation access must not attach a salary payable by ID.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('جبران خدمات', $exception->getMessage());
        }

        $this->assertDatabaseMissing('financial_cheques', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'cheque_number' => '701',
        ]);
    }

    public function test_single_incoming_cheque_supports_a_third_bank_currency_and_reconciliation(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('چک تک‌سندی چندارزی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $effectiveOn = now($timezone)->toDateString();
        $exchangeRates = app(ManageWorkspaceExchangeRates::class);
        foreach ([['EUR', '1.1000'], ['JPY', '0.0100']] as [$quoteCurrency, $rate]) {
            $exchangeRates->record($workspace, $owner, [
                'quote_currency' => $quoteCurrency,
                'rate' => $rate,
                'effective_on' => $effectiveOn,
                'source' => 'manual',
            ]);
        }

        $bankAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دریافت ین',
            'type' => 'bank',
            'currency' => 'JPY',
            'branch_id' => $branch->getKey(),
        ]);
        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چک یورویی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'third-cheque-product-0001',
            'sku' => 'THIRD-CHQ-001',
            'name' => 'خدمت یورویی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'THIRD-CHQ-WH',
            'name' => 'انبار چک یورویی',
            'branch_id' => $branch->getKey(),
        ]);
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'third-cheque-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, [
            'exchange_rate' => '1.1000',
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();

        $chequeId = app(ChequeManagementService::class)->register(
            $workspace->getKey(),
            $owner,
            [
                'direction' => 'incoming',
                'financial_account_id' => $bankAccount->getKey(),
                'branch_id' => $branch->getKey(),
                'cheque_number' => 'IN-THIRD-CURRENCY-0001',
                'bank_name' => 'بانک ین',
                'party_name' => 'مشتری چک یورویی',
                'amount' => '4.0000',
                'currency' => 'EUR',
                'exchange_rate' => '1.1000',
                'due_date' => now()->addDays(3)->toDateString(),
                'receivable_id' => (int) $receivable->id,
                'idempotency_key' => 'third-cheque-register-0001',
            ],
        );

        app(ChequeManagementService::class)->transition(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'deposited',
        );

        try {
            app(ChequeManagementService::class)->settle(
                $workspace->getKey(),
                $chequeId,
                $owner,
                app(FinancialDocumentService::class),
            );
            $this->fail('A third-currency cheque settlement must require its account-side amount and exchange rate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('account_amount', $exception->errors());
        }

        $paymentId = app(ChequeManagementService::class)->settle(
            $workspace->getKey(),
            $chequeId,
            $owner,
            app(FinancialDocumentService::class),
            [
                'account_amount' => '440',
                'account_exchange_rate' => '0.0100',
            ],
        );
        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $this->assertSame('EUR', $payment->currency);
        $this->assertSame('JPY', $payment->account_currency);
        $this->assertSame('440.0000', Decimal::add('0', (string) $payment->account_amount));
        $this->assertSame('4.4000', Decimal::add('0', (string) $payment->base_amount));
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $payment->journal_entry_id,
            'currency' => 'USD',
            'amount' => '4.4000',
        ]);

        $analytics = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
        );
        $bankBalance = collect($analytics['bankBalances'])->firstWhere('accountId', $bankAccount->getKey());
        $this->assertNotNull($bankBalance);
        $this->assertSame('JPY', $bankBalance['currency']);
        $this->assertSame('440.0000', $bankBalance['balance']);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = now($timezone)->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',440,JPY,دریافت چک,IN-THIRD-CURRENCY-0001',
        ]);
        $bankImport = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('third-currency-cheque-bank.csv', $bankCsv),
            (int) $bankAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $bankImport['importId'])
            ->value('id');

        $bankPage = app(FinancialDocumentService::class)->bankPageData(
            (int) $workspace->getKey(),
            $owner,
        );
        $bankRow = collect($bankPage['transactions']->items())->firstWhere('id', $bankTransactionId);
        $this->assertNotNull($bankRow);
        $this->assertTrue($bankRow['chequeMatchable']);

        app(FinancialDocumentService::class)->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);

        $reconciliation = DB::table('financial_bank_cheque_reconciliations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bank_transaction_id', $bankTransactionId)
            ->first();

        $this->assertNotNull($reconciliation);
        $this->assertSame(1, (int) $reconciliation->allocation_count);
        $this->assertSame('JPY', $reconciliation->currency);

        $reconciliationItem = DB::table('financial_bank_cheque_reconciliation_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reconciliation_id', $reconciliation->id)
            ->first();

        $this->assertNotNull($reconciliationItem);
        $this->assertSame((int) $payment->journal_entry_id, (int) $reconciliationItem->journal_entry_id);
        // SQLite may normalize decimal strings by dropping trailing zeroes.
        $this->assertEqualsWithDelta(440.0, (float) $reconciliationItem->amount, 0.0001);

        app(FinancialDocumentService::class)->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );

        $this->assertSame(
            1,
            DB::table('financial_bank_cheque_reconciliations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('bank_transaction_id', $bankTransactionId)
                ->count(),
        );
    }

    public function test_outgoing_cheque_supports_a_third_bank_currency_and_reconciliation(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('چک پرداختی چندارزی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $effectiveOn = now($timezone)->toDateString();
        $exchangeRates = app(ManageWorkspaceExchangeRates::class);
        foreach ([['EUR', '1.1000'], ['JPY', '0.0080']] as [$quoteCurrency, $rate]) {
            $exchangeRates->record($workspace, $owner, [
                'quote_currency' => $quoteCurrency,
                'rate' => $rate,
                'effective_on' => $effectiveOn,
                'source' => 'manual',
            ]);
        }

        $bankAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت ین',
            'type' => 'bank',
            'currency' => 'JPY',
            'branch_id' => $branch->getKey(),
        ]);
        $cheques = app(ChequeManagementService::class);
        $bookId = $cheques->createBook($workspace->getKey(), $owner, [
            'financial_account_id' => $bankAccount->getKey(),
            'branch_id' => $branch->getKey(),
            'bank_name' => 'بانک ین',
            'account_reference' => 'JPY-0042',
            'series' => 'FX',
            'first_number' => 700,
            'last_number' => 709,
        ]);

        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده چک چندارزی',
            'type' => 'supplier',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'outgoing-third-cheque-product-0001',
            'sku' => 'OUT-THIRD-CHQ-001',
            'name' => 'خدمت خریداری‌شده',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'OUT-THIRD-CHQ-WH',
            'name' => 'انبار خرید چک',
            'branch_id' => $branch->getKey(),
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'outgoing-third-cheque-purchase-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $purchaseItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'outgoing-third-cheque-receipt-0001',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $this->assertGreaterThan(0, $payableId);

        $documents = app(FinancialDocumentService::class);
        $documents->postPayable($workspace->getKey(), $payableId, $owner, [
            'exchange_rate' => '1.1000',
        ]);

        $chequeId = $cheques->register($workspace->getKey(), $owner, [
            'direction' => 'outgoing',
            'cheque_book_id' => $bookId,
            'financial_account_id' => $bankAccount->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_number' => '700',
            'bank_name' => 'بانک ین',
            'party_name' => 'تأمین‌کننده چک چندارزی',
            'amount' => '4.0000',
            'currency' => 'EUR',
            'exchange_rate' => '1.1000',
            'issue_date' => $effectiveOn,
            'due_date' => now($timezone)->addDays(3)->toDateString(),
            'payable_id' => $payableId,
            'idempotency_key' => 'outgoing-third-cheque-register-0001',
        ]);
        $cheques->transition($workspace->getKey(), $chequeId, $owner, 'issued');

        try {
            $cheques->settle(
                $workspace->getKey(),
                $chequeId,
                $owner,
                $documents,
            );
            $this->fail('A third-currency outgoing cheque must require its account-side amount and exchange rate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('account_amount', $exception->errors());
        }

        $paymentId = $cheques->settle(
            $workspace->getKey(),
            $chequeId,
            $owner,
            $documents,
            [
                'account_amount' => '550',
                'account_exchange_rate' => '0.0080',
            ],
        );
        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $this->assertSame('EUR', $payment->currency);
        $this->assertSame('JPY', $payment->account_currency);
        $this->assertSame('550.0000', Decimal::add('0', (string) $payment->account_amount));
        $this->assertSame('4.4000', Decimal::add('0', (string) $payment->base_amount));
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'direction' => 'outgoing',
            'status' => 'cleared',
            'currency' => 'EUR',
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $payment->journal_entry_id,
            'currency' => 'USD',
            'amount' => '4.4000',
        ]);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = now($timezone)->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',-550,JPY,پرداخت چک,700',
        ]);
        $bankImport = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('third-currency-outgoing-cheque.csv', $bankCsv),
            (int) $bankAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $bankImport['importId'])
            ->value('id');

        $bankPage = $documents->bankPageData((int) $workspace->getKey(), $owner);
        $bankRow = collect($bankPage['transactions']->items())->firstWhere('id', $bankTransactionId);
        $this->assertNotNull($bankRow);
        $this->assertTrue($bankRow['chequeMatchable']);

        $documents->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);

        $reconciliation = DB::table('financial_bank_cheque_reconciliations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bank_transaction_id', $bankTransactionId)
            ->first();

        $this->assertNotNull($reconciliation);
        $this->assertSame(1, (int) $reconciliation->allocation_count);
        $this->assertSame('JPY', $reconciliation->currency);

        $reconciliationItem = DB::table('financial_bank_cheque_reconciliation_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reconciliation_id', $reconciliation->id)
            ->first();

        $this->assertNotNull($reconciliationItem);
        $this->assertSame((int) $payment->journal_entry_id, (int) $reconciliationItem->journal_entry_id);
        $this->assertEqualsWithDelta(550.0, (float) $reconciliationItem->amount, 0.0001);

        $documents->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );

        $this->assertSame(
            1,
            DB::table('financial_bank_cheque_reconciliations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('bank_transaction_id', $bankTransactionId)
                ->count(),
        );

        $analytics = $documents->analytics((int) $workspace->getKey(), $owner);
        $bankBalance = collect($analytics['bankBalances'])->firstWhere('accountId', $bankAccount->getKey());
        $this->assertNotNull($bankBalance);
        $this->assertSame('JPY', $bankBalance['currency']);
        $this->assertSame('-550.0000', $bankBalance['balance']);

        $cheques->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'برگشت آزمایشی چک چندارزی خروجی',
        );

        $reversedAnalytics = $documents->analytics((int) $workspace->getKey(), $owner);
        $reversedBankBalance = collect($reversedAnalytics['bankBalances'])
            ->firstWhere('accountId', $bankAccount->getKey());
        $this->assertNotNull($reversedBankBalance);
        $this->assertSame('JPY', $reversedBankBalance['currency']);
        $this->assertSame('0.0000', $reversedBankBalance['balance']);
    }

    public function test_direct_receivable_payment_reversal_restores_balance_and_replays_idempotently(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('برگشت مستقیم دریافت');

        DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'rounding_mode' => 'half_up']);

        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری برگشت مستقیم',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'direct-reversal-product-0001',
            'sku' => 'DIRECT-REV-001',
            'name' => 'خدمت برگشت مستقیم',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'DIRECT-REV-WH',
            'name' => 'انبار برگشت مستقیم',
            'branch_id' => $branch->id,
        ]);
        $orderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'direct-reversal-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $orderId, $owner, []);

        $receivableId = (int) DB::table('financial_receivables')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('sale_order_id', $orderId)
            ->value('id');
        $accountId = (int) DB::table('financial_accounts')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->value('id');

        $paymentId = app(FinancialDocumentService::class)->receiveReceivable(
            (int) $workspace->getKey(),
            $receivableId,
            $owner,
            [
                'amount' => '3.0000',
                'financial_account_id' => $accountId,
                'exchange_rate' => '1',
                'received_at' => now()->toDateTimeString(),
                'note' => 'دریافت مستقیم برای آزمون برگشت',
                'idempotency_key' => 'direct-receivable-payment-0001',
            ],
        );

        $this->assertSame(
            '3.0000',
            Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableId)->value('received_amount')),
        );
        $this->assertSame(
            'partially_paid',
            DB::table('financial_receivables')->where('id', $receivableId)->value('status'),
        );

        $reversalService = app(FinancialDocumentService::class);
        $reversalId = $reversalService->reverseReceivablePayment(
            (int) $workspace->getKey(),
            $receivableId,
            $paymentId,
            $owner,
            'اصلاح دریافت اشتباه مشتری',
            'direct-receivable-reversal-0001',
        );

        $this->assertGreaterThan(0, $reversalId);
        $this->assertSame(
            '0.0000',
            Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableId)->value('received_amount')),
        );
        $this->assertSame(
            'open',
            DB::table('financial_receivables')->where('id', $receivableId)->value('status'),
        );
        $this->assertDatabaseHas('financial_receivable_payments', [
            'id' => $paymentId,
            'reversed_by' => $owner->getKey(),
            'reversal_reason' => 'اصلاح دریافت اشتباه مشتری',
            'reversal_idempotency_key' => 'direct-receivable-reversal-0001',
            'reversal_journal_entry_id' => $reversalId,
        ]);
        $this->assertMatchesRegularExpression(
            '/^[a-f0-9]{64}$/',
            (string) DB::table('financial_receivable_payments')->where('id', $paymentId)->value('reversal_payload_hash'),
        );
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'event_key' => 'financial.receivable.payment_reversed',
            'subject_type' => 'financial_receivable_payments',
            'subject_id' => $paymentId,
        ]);

        $replayedId = $reversalService->reverseReceivablePayment(
            (int) $workspace->getKey(),
            $receivableId,
            $paymentId,
            $owner,
            'اصلاح دریافت اشتباه مشتری',
            'direct-receivable-reversal-0001',
        );
        $this->assertSame($reversalId, $replayedId);
        $this->assertSame(
            1,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('reversal_of_id', DB::table('financial_receivable_payments')
                    ->where('id', $paymentId)
                    ->value('journal_entry_id'))
                ->count(),
        );

        try {
            $reversalService->reverseReceivablePayment(
                (int) $workspace->getKey(),
                $receivableId,
                $paymentId,
                $owner,
                'دلیل متفاوت برای همان شناسه',
                'direct-receivable-reversal-0001',
            );
            $this->fail('An idempotency key must not be replayed with a different payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }
    }

    public function test_incoming_cheque_bank_transaction_match_is_exactly_retryable(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'rounding_mode' => 'half_up']);

        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چک برای تطبیق بانکی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-bank-retry-product-0001',
            'sku' => 'CHQ-BANK-RETRY-001',
            'name' => 'خدمت تطبیق بانکی چک',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-BANK-RETRY-WH',
            'name' => 'انبار خدمات تطبیق چک',
            'branch_id' => $branch->id,
        ]);
        $orderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'cheque-bank-retry-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'دریافت چک برای تطبیق بانکی',
        );
        $operations->postSale($workspace->getKey(), $orderId, $owner, [
            'payment_amount' => '2.0000',
            'financial_account_id' => $account->id,
            'category_id' => $category->id,
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('sale_order_id', $orderId)
            ->firstOrFail();
        $ledgerCountBeforeCheque = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count();

        $chequeId = app(ChequeManagementService::class)->register(
            $workspace->getKey(),
            $owner,
            [
                'direction' => 'incoming',
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'cheque_number' => 'IN-CHQ-BANK-RETRY-0001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'مشتری چک برای تطبیق بانکی',
                'amount' => '3.0000',
                'currency' => 'USD',
                'due_date' => now()->addDays(3)->toDateString(),
                'receivable_id' => $receivable->id,
                'idempotency_key' => 'cheque-bank-retry-register-0001',
            ],
        );
        app(ChequeManagementService::class)->transition(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'deposited',
        );
        $paymentId = app(ChequeManagementService::class)->settle(
            $workspace->getKey(),
            $chequeId,
            $owner,
            app(FinancialDocumentService::class),
        );
        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $organizationTimezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = Carbon::parse($payment->received_at, 'UTC')
            ->setTimezone($organizationTimezone)
            ->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',3.0000,USD,دریافت چک برای تطبیق,IN-CHQ-BANK-RETRY-0001',
        ]);
        $documents = app(FinancialDocumentService::class);
        $bankImport = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('single-cheque-bank-retry.csv', $bankCsv),
            (int) $account->id,
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $bankImport['importId'])
            ->value('id');

        $documents->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );
        // A lost response after a committed bank match must be a no-op retry.
        $documents->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'cleared',
        ]);
        $reconciliation = DB::table('financial_bank_cheque_reconciliations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bank_transaction_id', $bankTransactionId)
            ->where('allocation_count', 1)
            ->firstOrFail();
        $allocation = DB::table('financial_cheque_settlement_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('cheque_id', $chequeId)
            ->where('payment_id', $paymentId)
            ->firstOrFail();
        $this->assertDatabaseHas('financial_bank_cheque_reconciliation_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reconciliation_id' => $reconciliation->id,
            'allocation_id' => $allocation->id,
            'journal_entry_id' => $payment->journal_entry_id,
            'amount' => '3.0000',
        ]);
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.bank.cheque_reconciled')
            ->where('subject_id', $bankTransactionId)
            ->count());
        $this->assertSame($ledgerCountBeforeCheque + 1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_multi_document_cheque_settlement_reverses_each_allocation_atomically(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('تسویه چندسندی چک');
        DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'rounding_mode' => 'half_up']);

        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چندسندی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-multi-product-0001',
            'sku' => 'CHQ-MULTI-001',
            'name' => 'خدمت چندسندی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-MULTI-WH',
            'name' => 'انبار چندسندی',
            'branch_id' => $branch->id,
        ]);

        $receivableIds = [];
        foreach ([10, 5] as $index => $amount) {
            $orderId = $operations->createSale($workspace->getKey(), $owner, [
                'party_id' => $partyId,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'cheque-multi-sale-000'.($index + 1),
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => number_format((float) $amount, 4, '.', ''),
                ]],
            ]);
            $operations->postSale($workspace->getKey(), $orderId, $owner, []);

            $receivableIds[] = (int) DB::table('financial_receivables')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('sale_order_id', $orderId)
                ->value('id');
        }

        $this->assertCount(2, $receivableIds);
        $this->assertNotSame($receivableIds[0], $receivableIds[1]);

        $chequeId = app(ChequeManagementService::class)->register(
            $workspace->getKey(),
            $owner,
            [
                'direction' => 'incoming',
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'cheque_number' => 'IN-MULTI-CHQ-0001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'مشتری چندسندی',
                'amount' => '8.0000',
                'currency' => 'USD',
                'due_date' => now()->addDays(3)->toDateString(),
                'receivable_id' => $receivableIds[0],
                'idempotency_key' => 'cheque-multi-incoming-0001',
            ],
        );

        app(ChequeManagementService::class)->transition(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'deposited',
        );

        $settledAllocationCount = app(ChequeManagementService::class)->settleWithAllocations(
            $workspace->getKey(),
            $chequeId,
            $owner,
            [
                ['document_id' => $receivableIds[0], 'amount' => '5.0000'],
                ['document_id' => $receivableIds[1], 'amount' => '3.0000'],
            ],
            app(FinancialDocumentService::class),
        );

        $this->assertSame(2, $settledAllocationCount);
        $this->assertDatabaseCount('financial_cheque_settlement_allocations', 2);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'cleared',
            'settlement_revision' => 1,
        ]);
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableIds[0])->value('received_amount')));
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableIds[1])->value('received_amount')));

        $receivablePage = app(FinancialDocumentService::class)->receivablePageData(
            (int) $workspace->getKey(),
            $owner,
        );
        foreach ($receivableIds as $receivableId) {
            $receivableCard = collect($receivablePage['receivables'])->firstWhere('id', $receivableId);
            $this->assertNotEmpty($receivableCard['payments']);
            $this->assertTrue(
                $receivableCard['payments'][0]['chequeLinked'],
                'Allocation-based cheque payments must be marked as cheque-linked in the receivables UI data.',
            );
        }

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->value('timezone');
        $bankDate = now($timezone)->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',8.0000,USD,دریافت چک چندسندی,IN-MULTI-CHQ-0001',
        ]);
        $bankImport = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('multi-cheque-reconciliation.csv', $bankCsv),
            (int) $account->id,
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('import_id', $bankImport['importId'])
            ->value('id');

        $documents = app(FinancialDocumentService::class);
        $documents->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );
        // Exact retry must re-use the immutable reconciliation header and items.
        $documents->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);
        $this->assertSame(1, DB::table('financial_bank_cheque_reconciliations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bank_transaction_id', $bankTransactionId)
            ->count());
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.bank.cheque_reconciled')
            ->where('subject_id', $bankTransactionId)
            ->count());
        $this->assertDatabaseHas('financial_bank_cheque_reconciliations', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'bank_transaction_id' => $bankTransactionId,
            'cheque_id' => $chequeId,
            'settlement_sequence' => 1,
            'allocation_count' => 2,
            'amount' => '8.0000',
            'currency' => 'USD',
        ]);
        $this->assertDatabaseCount('financial_bank_cheque_reconciliation_items', 2);

        $chequePaymentId = (int) DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('receivable_id', $receivableIds[0])
            ->whereNotNull('reversed_at')
            ->value('id') ?: (int) DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('receivable_id', $receivableIds[0])
            ->value('id');

        try {
            app(FinancialDocumentService::class)->reverseReceivablePayment(
                (int) $workspace->getKey(),
                $receivableIds[0],
                $chequePaymentId,
                $owner,
                'تلاش برای دور زدن برگشت چک',
                'cheque-direct-reversal-block-0001',
            );
            $this->fail('Cheque-linked payments must be reversed through the cheque settlement workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $reversalId = app(ChequeManagementService::class)->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'برگشت آزمایشی تسویه چندسندی چک',
        );

        $this->assertGreaterThan(0, $reversalId);
        $this->assertDatabaseCount('financial_cheque_settlement_reversals', 2);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'returned',
            'settlement_revision' => 1,
        ]);
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableIds[0])->value('received_amount')));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableIds[1])->value('received_amount')));
        $this->assertSame(2, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->whereNotNull('reversed_at')
            ->count());

        $reversedPayments = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->whereNotNull('reversed_at')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $reversedPayments);
        foreach ($reversedPayments as $payment) {
            $this->assertSame($owner->getKey(), (int) $payment->reversed_by);
            $this->assertSame('برگشت آزمایشی تسویه چندسندی چک', $payment->reversal_reason);
            $this->assertSame(
                'cheque:'.$chequeId.':settlement:1:payment:'.$payment->id,
                $payment->reversal_idempotency_key,
            );
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $payment->reversal_payload_hash);
        }

        $this->assertSame(2, DB::table('financial_cheque_settlement_reversals')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('cheque_id', $chequeId)
            ->where('settlement_sequence', 1)
            ->count());

        // Replaying the same multi-document bank match after a cheque reversal
        // must reuse the persisted reconciliation header and item records.
        app(FinancialDocumentService::class)->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.bank.cheque_reconciled')
            ->where('subject_id', $bankTransactionId)
            ->count());

        // Reconciliation is a historical record: reversing a later cheque
        // settlement must not erase or mutate the original bank statement match.
        $this->assertDatabaseCount('financial_bank_cheque_reconciliations', 1);
        $this->assertDatabaseCount('financial_bank_cheque_reconciliation_items', 2);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);

        try {
            (require database_path('migrations/2026_12_05_280000_create_financial_cheque_settlement_allocations.php'))->down();
            $this->fail('A migration rollback must not delete cheque settlement allocation evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable financial evidence', $exception->getMessage());
        }

        try {
            (require database_path('migrations/2026_12_05_282000_create_financial_bank_cheque_reconciliations.php'))->down();
            $this->fail('A migration rollback must not delete bank-cheque reconciliation evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable financial evidence', $exception->getMessage());
        }

        $this->assertDatabaseCount('financial_cheque_settlement_allocations', 2);
        $this->assertDatabaseCount('financial_bank_cheque_reconciliations', 1);
        $this->assertDatabaseCount('financial_bank_cheque_reconciliation_items', 2);
    }

    public function test_outgoing_cheque_partially_settles_and_reverses_multiple_payables_atomically(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('تسویه چندسندی چک صادره');
        DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'rounding_mode' => 'half_up']);

        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده چک صادره',
            'type' => 'supplier',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'outgoing-cheque-multi-product-0001',
            'sku' => 'OUT-CHQ-MULTI-001',
            'name' => 'خدمت خریداری‌شده',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'OUT-CHQ-MULTI-WH',
            'name' => 'انبار چک صادره',
            'branch_id' => $branch->id,
        ]);

        $payableIds = [];
        foreach ([10, 5] as $index => $amount) {
            $purchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
                'party_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'outgoing-cheque-purchase-000'.($index + 1),
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => number_format((float) $amount, 4, '.', ''),
                ]],
            ]);
            $orderItemId = (int) DB::table('operations_purchase_order_items')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_id', $purchaseId)
                ->value('id');

            $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
                'idempotency_key' => 'outgoing-cheque-receipt-000'.($index + 1),
                'items' => [['order_item_id' => $orderItemId, 'quantity' => '1.0000']],
            ]);

            $payableId = (int) DB::table('financial_payables')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_id', $purchaseId)
                ->value('id');
            $this->assertGreaterThan(0, $payableId);

            app(FinancialDocumentService::class)->postPayable(
                $workspace->getKey(),
                $payableId,
                $owner,
                [],
            );
            $payableIds[] = $payableId;
        }

        $this->assertCount(2, $payableIds);
        $this->assertNotSame($payableIds[0], $payableIds[1]);

        $cheques = app(ChequeManagementService::class);
        $bookId = $cheques->createBook($workspace->getKey(), $owner, [
            'financial_account_id' => $account->id,
            'branch_id' => $branch->id,
            'bank_name' => 'بانک آزمایشی',
            'account_reference' => 'ACCT-1234',
            'series' => 'OUT-MULTI',
            'first_number' => 100,
            'last_number' => 199,
        ]);
        $chequeId = $cheques->register($workspace->getKey(), $owner, [
            'direction' => 'outgoing',
            'financial_account_id' => $account->id,
            'branch_id' => $branch->id,
            'cheque_book_id' => $bookId,
            'cheque_number' => '100',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'تأمین‌کننده چک صادره',
            'amount' => '8.0000',
            'currency' => 'USD',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(3)->toDateString(),
            'payable_id' => $payableIds[0],
            'idempotency_key' => 'outgoing-cheque-multi-0001',
        ]);

        $cheques->transition(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'issued',
        );

        $settledAllocationCount = $cheques->settleWithAllocations(
            $workspace->getKey(),
            $chequeId,
            $owner,
            [
                ['document_id' => $payableIds[0], 'amount' => '5.0000'],
                ['document_id' => $payableIds[1], 'amount' => '3.0000'],
            ],
            app(FinancialDocumentService::class),
        );

        $this->assertSame(2, $settledAllocationCount);
        $this->assertDatabaseCount('financial_cheque_settlement_allocations', 2);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'direction' => 'outgoing',
            'status' => 'cleared',
            'settlement_revision' => 1,
        ]);
        $this->assertSame(
            '5.0000',
            Decimal::add('0.0000', (string) DB::table('financial_payables')->where('id', $payableIds[0])->value('paid_amount')),
        );
        $this->assertSame(
            '3.0000',
            Decimal::add('0.0000', (string) DB::table('financial_payables')->where('id', $payableIds[1])->value('paid_amount')),
        );
        $this->assertSame(2, DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->whereIn('payable_id', $payableIds)
            ->count());

        $reversalReason = 'برگشت آزمایشی تسویه چندسندی چک صادره';
        $reversalId = $cheques->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            $reversalReason,
        );
        $this->assertGreaterThan(0, $reversalId);
        $this->assertSame(
            $reversalId,
            $cheques->reverseSettlement(
                $workspace->getKey(),
                $chequeId,
                $owner,
                $reversalReason,
            ),
            'An exact outgoing-cheque reversal retry must return the original reversal.',
        );

        $firstReversalEvidence = DB::table('financial_cheque_settlement_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('cheque_id', $chequeId)
            ->where('settlement_sequence', 1)
            ->orderBy('id')
            ->firstOrFail();
        $firstReversedPayment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstReversalEvidence->payment_id)
            ->firstOrFail();
        $ledgerCountBeforeTamperedReplay = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstReversedPayment->id)
            ->update(['reversal_journal_entry_id' => $firstReversedPayment->journal_entry_id]);

        try {
            $cheques->reverseSettlement(
                $workspace->getKey(),
                $chequeId,
                $owner,
                $reversalReason,
            );
            $this->fail('A multi-document outgoing-cheque replay must reject a pointer to the original journal.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cheque', $exception->errors());
        }

        $this->assertSame($ledgerCountBeforeTamperedReplay, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstReversedPayment->id)
            ->update(['reversal_journal_entry_id' => $firstReversedPayment->reversal_journal_entry_id]);

        $this->assertSame(
            $reversalId,
            $cheques->reverseSettlement(
                $workspace->getKey(),
                $chequeId,
                $owner,
                $reversalReason,
            ),
            'Restoring the persisted reversal proof must make the exact retry valid again.',
        );

        $this->assertDatabaseCount('financial_cheque_settlement_reversals', 2);
        $this->assertSame(
            '0.0000',
            Decimal::add('0.0000', (string) DB::table('financial_payables')->where('id', $payableIds[0])->value('paid_amount')),
        );
        $this->assertSame(
            '0.0000',
            Decimal::add('0.0000', (string) DB::table('financial_payables')->where('id', $payableIds[1])->value('paid_amount')),
        );
        $this->assertSame(2, DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->whereIn('payable_id', $payableIds)
            ->whereNotNull('reversed_at')
            ->count());
    }

    public function test_bank_csv_preserves_identical_statement_rows_and_deduplicates_reuploads(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('ورود تکراری تراکنش بانکی');

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            '2026-12-01,-12.50,USD,Bank fee,REF-IMPORT-001',
            '2026-12-01,-12.50,USD,Bank fee,REF-IMPORT-001',
        ]);

        $firstFile = UploadedFile::fake()->createWithContent('bank-statement.csv', $csv);
        $service = app(FinancialDocumentService::class);
        $firstImport = $service->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            $firstFile,
            (int) $account->getKey(),
        );

        $this->assertSame(2, $firstImport['rows']);
        $this->assertSame(2, $firstImport['imported']);
        $this->assertSame(0, $firstImport['duplicates']);
        $this->assertDatabaseCount('financial_bank_transactions', 2);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'financial_account_id' => $account->getKey(),
            'transaction_date' => '2026-12-01',
            'amount' => '-12.5000',
            'currency' => 'USD',
            'external_reference' => 'REF-IMPORT-001',
            'status' => 'unmatched',
        ]);

        $secondFile = UploadedFile::fake()->createWithContent('bank-statement-retry.csv', $csv);
        $secondImport = $service->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            $secondFile,
            (int) $account->getKey(),
        );

        $this->assertSame(2, $secondImport['rows']);
        $this->assertSame(0, $secondImport['imported']);
        $this->assertSame(2, $secondImport['duplicates']);
        $this->assertDatabaseCount('financial_bank_transactions', 2);
        $this->assertDatabaseCount('financial_bank_imports', 2);
    }

    public function test_cheque_reminder_command_notifies_once_and_keeps_workspace_owner_inbox_private(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 09:00:00', 'UTC'));

        try {
            [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('یادآوری سررسید چک');
            app(CurrentTenant::class)->set($tenant);
            DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['currency' => 'USD', 'currency_precision' => 2, 'rounding_mode' => 'half_up']);

            $operations = app(SharedOperationsService::class);
            $partyId = $operations->storeParty($workspace->getKey(), $owner, [
                'name' => 'مشتری یادآوری',
                'type' => 'customer',
            ]);
            $productId = $operations->storeProduct($workspace->getKey(), $owner, [
                'idempotency_key' => 'cheque-reminder-product-001',
                'sku' => 'CHQ-REMIND-001',
                'name' => 'خدمت یادآوری',
                'type' => 'service',
                'unit' => 'عدد',
                'track_inventory' => false,
            ]);
            $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
                'code' => 'CHQ-REMIND-WH',
                'name' => 'انبار یادآوری',
                'branch_id' => $branch->getKey(),
            ]);
            $orderId = $operations->createSale($workspace->getKey(), $owner, [
                'party_id' => $partyId,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'cheque-reminder-sale-0001',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => '10.0000',
                ]],
            ]);
            $operations->postSale($workspace->getKey(), $orderId, $owner, []);
            $receivableId = (int) DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $orderId)
                ->value('id');

            $cheques = app(ChequeManagementService::class);
            $chequeId = $cheques->register($workspace->getKey(), $owner, [
                'direction' => 'incoming',
                'financial_account_id' => $account->getKey(),
                'branch_id' => $branch->getKey(),
                'cheque_number' => 'IN-REMINDER-0001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'مشتری یادآوری',
                'amount' => '10.0000',
                'currency' => 'USD',
                'due_date' => '2026-12-10',
                'receivable_id' => $receivableId,
                'idempotency_key' => 'cheque-reminder-incoming-0001',
            ]);

            $timezone = (string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('timezone');
            $remindOn = Carbon::now($timezone)->toDateString();
            $reminderId = $cheques->createReminder(
                (int) $workspace->getKey(),
                $chequeId,
                $owner,
                $remindOn,
                'یادآوری آزمون',
            );

            $branchManager = User::factory()->create();
            $unassignedManager = User::factory()->create();

            foreach ([$branchManager, $unassignedManager] as $member) {
                DB::table('tenant_user')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'user_id' => $member->getKey(),
                    'role' => 'member',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('workspace_user')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'user_id' => $member->getKey(),
                    'role' => 'manager',
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('branch_memberships')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $branchManager->getKey(),
                'role' => 'branch_manager',
                'status' => 'active',
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->assertSame(0, Artisan::call('cheques:deliver-reminders', ['--limit' => 100]));
            $this->assertSame(0, Artisan::call('cheques:deliver-reminders', ['--limit' => 100]));

            $this->assertDatabaseHas('financial_cheque_reminders', [
                'id' => $reminderId,
                'status' => 'pending',
            ]);
            $this->assertNotNull(DB::table('financial_cheque_reminders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reminderId)
                ->value('notified_at'));
            $this->assertDatabaseCount('financial_cheque_reminder_inbox', 2);
            $this->assertDatabaseHas('financial_cheque_reminder_inbox', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reminder_id' => $reminderId,
                'recipient_user_id' => $owner->getKey(),
            ]);
            $this->assertDatabaseHas('financial_cheque_reminder_inbox', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reminder_id' => $reminderId,
                'recipient_user_id' => $branchManager->getKey(),
            ]);
            $this->assertDatabaseMissing('financial_cheque_reminder_inbox', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reminder_id' => $reminderId,
                'recipient_user_id' => $unassignedManager->getKey(),
            ]);
            $this->assertSame(1, DB::table('financial_cheque_reminder_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('reminder_id', $reminderId)
                ->where('event_key', 'notified')
                ->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cheque_settlement_reversal_preserves_receivable_status_after_customer_credit(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('برگشت چک با اعتبار مشتری');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری برگشت چک',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-credit-reversal-product-0001',
            'sku' => 'CHQ-CREDIT-REVERSAL-01',
            'name' => 'کالای مرجوعی چک',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-CREDIT-REVERSAL-WH',
            'name' => 'انبار برگشت چک',
            'branch_id' => $branch->id,
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'cheque-credit-reversal-stock-0001',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'cheque-credit-reversal-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();
        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        $cheques = app(ChequeManagementService::class);
        $chequeId = $cheques->register(
            $workspace->getKey(),
            $owner,
            [
                'direction' => 'incoming',
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'cheque_number' => 'IN-CREDIT-REVERSAL-0001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'مشتری برگشت چک',
                'amount' => '2.0000',
                'currency' => 'USD',
                'due_date' => now()->addDays(3)->toDateString(),
                'receivable_id' => $receivable->id,
                'idempotency_key' => 'cheque-credit-reversal-0001',
            ],
        );
        $cheques->transition($workspace->getKey(), $chequeId, $owner, 'deposited');
        $paymentId = $cheques->settle(
            $workspace->getKey(),
            $chequeId,
            $owner,
            app(FinancialDocumentService::class),
        );

        $operations->returnSale($workspace->getKey(), $saleId, $owner, [
            'idempotency_key' => 'cheque-credit-reversal-return-0001',
            'reason' => 'مرجوعی بخشی از فروش پس از تسویه چک',
            'items' => [['order_item_id' => $itemId, 'quantity' => '0.2500']],
        ]);

        $creditedReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivable->id)
            ->firstOrFail();
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $creditedReceivable->received_amount));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $creditedReceivable->credited_amount));
        $this->assertSame('partially_paid', $creditedReceivable->status);

        $reversalId = $cheques->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'برگشت چک دریافتی با حفظ بستانکاری مشتری',
        );

        $replayedReversalId = $cheques->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'برگشت چک دریافتی با حفظ بستانکاری مشتری',
        );
        $this->assertSame($reversalId, $replayedReversalId);
        $this->assertSame(1, DB::table('financial_cheque_settlement_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('cheque_id', $chequeId)
            ->where('settlement_sequence', 1)
            ->count());

        $reversedReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivable->id)
            ->firstOrFail();
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $reversedReceivable->received_amount));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $reversedReceivable->credited_amount));
        $this->assertSame('3.0000', Decimal::subtract(
            Decimal::subtract((string) $reversedReceivable->total_amount, (string) $reversedReceivable->received_amount),
            (string) $reversedReceivable->credited_amount,
        ));
        $this->assertSame('partially_paid', $reversedReceivable->status);
        $this->assertDatabaseHas('financial_cheques', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $chequeId,
            'status' => 'returned',
        ]);
        $this->assertDatabaseHas('financial_cheque_settlement_reversals', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reversalId,
            'cheque_id' => $chequeId,
            'payment_id' => $paymentId,
        ]);
        $this->assertGreaterThan(0, (int) DB::table('financial_cheque_settlement_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $reversalId)
            ->value('reversal_journal_entry_id'));
    }

    public function test_multi_document_cheque_allocation_uses_receivable_balance_after_customer_credits(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('تخصیص چک پس از بستانکاری');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری تخصیص پس از بستانکاری',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-credit-allocation-product-0001',
            'sku' => 'CHQ-CREDIT-ALLOC-01',
            'name' => 'کالای تخصیص چک',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-CREDIT-ALLOC-WH',
            'name' => 'انبار تخصیص چک',
            'branch_id' => $branch->id,
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'cheque-credit-allocation-stock-0001',
        ]);

        $receivableIds = [];
        foreach ([1, 2] as $index) {
            $saleId = $operations->createSale($workspace->getKey(), $owner, [
                'party_id' => $partyId,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'cheque-credit-allocation-sale-000'.$index,
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => '4.0000',
                ]],
            ]);
            $operations->postSale($workspace->getKey(), $saleId, $owner, []);
            $receivableIds[] = (int) DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleId)
                ->value('id');

            if ($index === 1) {
                $itemId = (int) DB::table('operations_sales_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('sale_order_id', $saleId)
                    ->value('id');
                $operations->returnSale($workspace->getKey(), $saleId, $owner, [
                    'idempotency_key' => 'cheque-credit-allocation-return-0001',
                    'reason' => 'مرجوعی جزئی پیش از تخصیص چندسندی چک',
                    'items' => [['order_item_id' => $itemId, 'quantity' => '0.2500']],
                ]);
            }
        }

        $this->assertCount(2, $receivableIds);
        $creditedReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivableIds[0])
            ->firstOrFail();
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $creditedReceivable->received_amount));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $creditedReceivable->credited_amount));
        $this->assertSame('3.0000', Decimal::subtract(
            Decimal::subtract((string) $creditedReceivable->total_amount, (string) $creditedReceivable->received_amount),
            (string) $creditedReceivable->credited_amount,
        ));

        $cheques = app(ChequeManagementService::class);
        $chequeId = $cheques->register(
            $workspace->getKey(),
            $owner,
            [
                'direction' => 'incoming',
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'cheque_number' => 'IN-CREDIT-ALLOC-0001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'مشتری تخصیص پس از بستانکاری',
                'amount' => '4.0000',
                'currency' => 'USD',
                'due_date' => now()->addDays(3)->toDateString(),
                'receivable_id' => $receivableIds[0],
                'idempotency_key' => 'cheque-credit-allocation-0001',
            ],
        );
        $cheques->transition($workspace->getKey(), $chequeId, $owner, 'deposited');

        try {
            $cheques->settleWithAllocations(
                $workspace->getKey(),
                $chequeId,
                $owner,
                [
                    ['document_id' => $receivableIds[0], 'amount' => '3.5000'],
                    ['document_id' => $receivableIds[1], 'amount' => '0.5000'],
                ],
                app(FinancialDocumentService::class),
            );
            $this->fail('A multi-document cheque allocation cannot exceed a receivable balance after customer credits.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('allocations.0.amount', $exception->errors());
        }

        $this->assertDatabaseHas('financial_cheques', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $chequeId,
            'status' => 'deposited',
            'settlement_revision' => 0,
        ]);
        $this->assertDatabaseCount('financial_cheque_settlement_allocations', 0);
        $this->assertSame(0, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('receivable_id', $receivableIds)
            ->count());
    }

    public function test_adjusted_maturity_uses_following_working_day_and_workspace_holiday_override(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-20 12:00:00', 'UTC'));

        try {
            [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('تقویم تعدیل سررسید');

            DB::table('organizations')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->update(['timezone' => 'Asia/Tehran']);

            $service = app(ChequeManagementService::class);
            $service->saveWorkingDays((int) $workspace->getKey(), $owner, [1, 2, 3, 4, 5]);
            $overrideId = $service->saveCalendarOverride(
                (int) $workspace->getKey(),
                $owner,
                [
                    'calendar_date' => '2026-03-23',
                    'is_working_day' => false,
                    'label' => 'تعطیلی سازمانی',
                ],
            );

            DB::table('financial_cheques')->insert([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'branch_id' => $branch->id,
                'cheque_book_id' => null,
                'financial_account_id' => $account->id,
                'payable_id' => null,
                'receivable_id' => null,
                'direction' => 'incoming',
                'cheque_number' => 'MATURITY-FOLLOWING-001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'طرف حساب تقویم',
                'amount' => '125.0000',
                'currency' => 'USD',
                'exchange_rate' => null,
                'issue_date' => '2026-03-01',
                'due_date' => '2026-03-21',
                'status' => 'registered',
                'reference' => null,
                'note' => null,
                'idempotency_key' => 'maturity-following-001',
                'payload_hash' => hash('sha256', 'maturity-following-001'),
                'created_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $report = $service->agingData((int) $workspace->getKey(), $owner);
            $adjusted = $report['adjustedMaturities'];

            $this->assertSame('2026-03-20', $report['asOf']);
            $this->assertSame('Asia/Tehran', $report['workspace']['timezone']);
            $this->assertSame('following_working_day', $adjusted['shiftPolicy']);
            $this->assertFalse($adjusted['truncated']);
            $this->assertSame(1, $adjusted['totalOpenCheques']);
            $this->assertSame(1, $adjusted['includedCheques']);
            $this->assertCount(1, $adjusted['rows']);
            $this->assertSame([
                'direction' => 'incoming',
                'currency' => 'USD',
                'adjustedDueDate' => '2026-03-24',
                'businessDayOffset' => 1,
                'count' => 1,
                'amount' => '125.0000',
                'shiftedCount' => 1,
                'maxCalendarShiftDays' => 3,
            ], $adjusted['rows'][0]);
            $this->assertDatabaseHas('financial_working_calendar_overrides', [
                'id' => $overrideId,
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'calendar_date' => '2026-03-23',
                'is_working_day' => false,
                'is_active' => true,
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createChequeWorkspace(string $name = 'فضای چک'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => 'CHQ',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی چک',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->id,
        ]);

        return [$owner, $tenant, $workspace, $branch, $account];
    }

    public function test_foreign_currency_cheque_allocates_to_multiple_receivables_using_base_currency_bank_account(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('چک ارزی چندسندی با حساب مبنا');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'EUR',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $issueDate = now($timezone)->toDateString();
        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'USD',
            'rate' => '1.5000',
            'effective_on' => $issueDate,
            'source' => 'manual',
        ]);

        $baseCurrencyBank = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'بانک یورویی تسویه چک',
            'type' => 'bank',
            'currency' => 'EUR',
            'branch_id' => $branch->getKey(),
        ]);
        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چندسندی ارزی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-fx-multi-product-0001',
            'sku' => 'CHQ-FX-MULTI-001',
            'name' => 'خدمت چندسندی ارزی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-FX-MULTI-WH',
            'name' => 'انبار خدمات چندسندی ارزی',
            'branch_id' => $branch->getKey(),
        ]);

        $receivableIds = [];
        foreach ([6, 6] as $index => $amount) {
            $saleId = $operations->createSale($workspace->getKey(), $owner, [
                'party_id' => $partyId,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'cheque-fx-multi-sale-000'.($index + 1),
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => number_format((float) $amount, 4, '.', ''),
                ]],
            ]);
            $operations->postSale($workspace->getKey(), $saleId, $owner, [
                'exchange_rate' => '1.5000',
            ]);
            $receivableIds[] = (int) DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleId)
                ->value('id');
        }

        $cheques = app(ChequeManagementService::class);
        $chequeId = $cheques->register($workspace->getKey(), $owner, [
            'direction' => 'incoming',
            'financial_account_id' => $baseCurrencyBank->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_number' => 'IN-CHQ-FX-MULTI-0001',
            'bank_name' => 'بانک یورویی آزمایشی',
            'party_name' => 'مشتری چندسندی ارزی',
            'amount' => '5.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.5000',
            'issue_date' => $issueDate,
            'due_date' => now($timezone)->addDays(3)->toDateString(),
            'receivable_id' => $receivableIds[0],
            'idempotency_key' => 'cheque-fx-multi-incoming-0001',
        ]);
        $cheques->transition($workspace->getKey(), $chequeId, $owner, 'deposited');

        $allocationCount = $cheques->settleWithAllocations(
            $workspace->getKey(),
            $chequeId,
            $owner,
            [
                ['document_id' => $receivableIds[0], 'amount' => '2.0000'],
                ['document_id' => $receivableIds[1], 'amount' => '3.0000'],
            ],
            app(FinancialDocumentService::class),
        );

        $this->assertSame(2, $allocationCount);
        $payments = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('receivable_id', $receivableIds)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $payments);
        $this->assertSame(['2.0000', '3.0000'], $payments->pluck('amount')->map(
            static fn ($amount): string => Decimal::add('0.0000', (string) $amount),
        )->all());
        $this->assertSame(['3.0000', '4.5000'], $payments->pluck('base_amount')->map(
            static fn ($amount): string => Decimal::add('0.0000', (string) $amount),
        )->all());
        $this->assertSame(['1.5000', '1.5000'], $payments->pluck('exchange_rate')->map(
            static fn ($rate): string => Decimal::add('0.0000', (string) $rate),
        )->all());
        $this->assertSame(['EUR', 'EUR'], $payments->map(
            fn (object $payment): string => strtoupper((string) $payment->account_currency),
        )->all());

        $this->assertSame('2.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')
            ->where('id', $receivableIds[0])
            ->value('received_amount')));
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')
            ->where('id', $receivableIds[1])
            ->value('received_amount')));
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'cleared',
            'exchange_rate' => '1.5000',
            'currency' => 'USD',
            'financial_account_id' => $baseCurrencyBank->getKey(),
        ]);

        $cashChartId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $baseCurrencyBank->getKey())
            ->value('id');
        $cashDebits = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('chart_account_id', $cashChartId)
            ->where('side', 'debit')
            ->whereIn('ledger_entry_id', $payments->pluck('journal_entry_id')->all())
            ->sum('amount');
        $this->assertSame('7.5000', Decimal::add('0.0000', (string) $cashDebits));

        $allocationTotal = (string) DB::table('financial_cheque_settlement_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('cheque_id', $chequeId)
            ->where('settlement_sequence', 1)
            ->sum('amount');
        $this->assertSame('5.0000', Decimal::add('0.0000', $allocationTotal));
        $this->assertDatabaseCount('financial_cheque_settlement_allocations', 2);

        $reversalEventId = $cheques->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'برگشت تسویه چندسندی چک ارزی',
        );
        $this->assertGreaterThan(0, $reversalEventId);
        $this->assertSame(
            $reversalEventId,
            $cheques->reverseSettlement(
                $workspace->getKey(),
                $chequeId,
                $owner,
                'برگشت تسویه چندسندی چک ارزی',
            ),
        );

        try {
            $cheques->reverseSettlement(
                $workspace->getKey(),
                $chequeId,
                $owner,
                'دلیل متفاوت برای همان برگشت چک',
            );
            $this->fail('A cheque settlement reversal replay must reject a changed reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cheque', $exception->errors());
        }

        $reversalRows = DB::table('financial_cheque_settlement_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('cheque_id', $chequeId)
            ->where('settlement_sequence', 1)
            ->orderBy('payment_id')
            ->get();
        $this->assertCount(2, $reversalRows);
        $reversalJournalIds = $reversalRows->pluck('reversal_journal_entry_id')->map(
            static fn ($id): int => (int) $id,
        )->all();
        $this->assertCount(2, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('receivable_id', $receivableIds)
            ->whereNotNull('reversed_at')
            ->get());
        foreach ($receivableIds as $receivableId) {
            $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $receivableId)
                ->value('received_amount')));
        }
        $reversalCashCredits = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('chart_account_id', $cashChartId)
            ->where('side', 'credit')
            ->whereIn('ledger_entry_id', $reversalJournalIds)
            ->sum('amount');
        $this->assertSame('7.5000', Decimal::add('0.0000', (string) $reversalCashCredits));
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'returned',
            'settlement_revision' => 1,
        ]);
    }
}
