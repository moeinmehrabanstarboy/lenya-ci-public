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
use App\Services\Operations\SharedOperationsService;
use App\Support\Operations\Decimal;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class BankReconciliationPeriodCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_balanced_statement_period_closes_against_the_account_currency_ledger_balance(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');

        $periodStart = now($timezone)->subDay()->toDateString();
        $periodEnd = now($timezone)->toDateString();
        $openingAt = CarbonImmutable::parse($periodStart, $timezone)->subDay()->setTime(10, 0);
        $movementAt = CarbonImmutable::parse($periodEnd, $timezone)->setTime(10, 0);

        // Financial posting must use a dated, auditable Workspace FX rate when
        // the bank account currency differs from the organization's base currency.
        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'USD',
            'rate' => '1.0000',
            'effective_on' => $openingAt->toDateString(),
            'expires_on' => $periodEnd,
            'source' => 'manual',
        ]);

        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریز جهت تطبیق دوره بانکی',
        );

        $record = app(RecordFinancialTransaction::class);
        $openingEntry = $record->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '100.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'مانده افتتاحیه حساب بانکی',
            'idempotency_key' => 'bank-close-opening-ledger-0001',
            'occurred_at' => $openingAt,
        ]);
        $periodEntry = $record->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '20.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز دوره تطبیق',
            'idempotency_key' => 'bank-close-period-ledger-0001',
            'occurred_at' => $movementAt,
        ]);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $movementAt->toDateString().',20.0000,USD,واریز دوره تطبیق,PERIOD-20',
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('period-statement.csv', $csv),
            (int) $account->getKey(),
        );

        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        app(FinancialDocumentService::class)->matchBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            (int) $periodEntry->getKey(),
            $owner,
        );

        $runId = app(FinancialDocumentService::class)->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->getKey(),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'opening_statement_balance' => '100.0000',
                'closing_statement_balance' => '120.0000',
                'idempotency_key' => 'bank-period-close-balanced-0001',
            ],
        );

        $this->assertGreaterThan(0, $openingEntry->getKey());
        $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
            'id' => $runId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'financial_account_id' => $account->getKey(),
            'branch_id' => $branch->getKey(),
            'opening_statement_balance' => '100.0000',
            'statement_movement' => '20.0000',
            'calculated_statement_balance' => '120.0000',
            'closing_statement_balance' => '120.0000',
            'statement_difference' => '0.0000',
            'ledger_balance' => '120.0000',
            'ledger_difference' => '0.0000',
            'transaction_count' => 1,
            'matched_count' => 1,
            'unmatched_count' => 0,
            'ignored_count' => 0,
            'status' => 'closed_balanced',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.bank.reconciliation_closed',
            'subject_type' => 'financial_bank_reconciliation_run',
            'subject_id' => $runId,
        ]);
    }

    public function test_bank_ledger_balance_sums_multiple_payment_rows_for_one_journal_with_exact_decimals(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'timezone' => 'UTC']);

        $date = now('UTC')->toDateString();
        $openingAt = CarbonImmutable::parse($date, 'UTC')->subDay()->setTime(10, 0);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'مانده افتتاحیه ریزپرداخت',
        );
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '100.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'مانده افتتاحیه آزمون تجمیع پرداخت',
            'idempotency_key' => 'bank-payment-aggregate-opening-0001',
            'occurred_at' => $openingAt,
        ]);

        $operations = app(SharedOperationsService::class);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BANK-AGGREGATE-WH',
            'name' => 'انبار آزمون جمع پرداخت بانکی',
            'branch_id' => $branch->getKey(),
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'bank-payment-aggregate-product-0001',
            'sku' => 'BANK-PAYMENT-AGGREGATE-01',
            'name' => 'خدمت آزمون جمع پرداخت بانکی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری آزمون تجمیع ریزپرداخت',
            'type' => 'customer',
        ]);
        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'bank-payment-aggregate-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '1.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, [
            'payment_amount' => '0.1000',
            'financial_account_id' => $account->getKey(),
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleOrderId)
            ->firstOrFail();
        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivable->id)
            ->firstOrFail();

        // Simulate two immutable payment-source rows being linked to one
        // ledger entry/account snapshot. The ledger movement must use their
        // exact sum, not SQLite's floating-point SUM result.
        $secondPayment = (array) $payment;
        unset($secondPayment['id']);
        $secondPayment['amount'] = '0.2000';
        $secondPayment['base_amount'] = '0.2000';
        $secondPayment['idempotency_key'] = 'bank-payment-aggregate-second-row-0001';
        $secondPayment['payload_hash'] = hash('sha256', 'bank-payment-aggregate-second-row-0001');
        $secondPayment['note'] = 'ردیف دوم برای سنجش جمع دقیق';
        $secondPayment['created_at'] = now();
        $secondPayment['updated_at'] = now();
        DB::table('financial_receivable_payments')->insert($secondPayment);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',0.3000,USD,جمع دو ردیف دریافت,PAYMENT-AGGREGATE-003',
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('payment-aggregate-period.csv', $csv),
            (int) $account->getKey(),
        );

        $runId = app(FinancialDocumentService::class)->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->getKey(),
                'period_start' => $date,
                'period_end' => $date,
                'opening_statement_balance' => '100.0000',
                'closing_statement_balance' => '100.3000',
                'discrepancy_reason' => 'یک ردیف صورت‌حساب برای تجمیع دو ردیف پرداخت منبعی تطبیق نشده است.',
                'idempotency_key' => 'bank-payment-aggregate-close-0001',
            ],
        );

        $run = DB::table('financial_bank_reconciliation_runs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $runId)
            ->firstOrFail();
        $this->assertSame('100.3000', Decimal::add('0.0000', (string) $run->ledger_balance));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $run->ledger_difference));
        $this->assertSame('0.3000', Decimal::add('0.0000', (string) $run->statement_movement));
        $this->assertSame(0, (int) $run->matched_count);
        $this->assertSame(1, (int) $run->unmatched_count);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'import_id' => $import['importId'],
            'financial_account_id' => $account->getKey(),
            'amount' => '0.3000',
            'status' => 'unmatched',
        ]);

        putenv('LENYA_FINANCIAL_ANALYTICS_TRACE=1');
        $analytics = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
        );
        putenv('LENYA_FINANCIAL_ANALYTICS_TRACE');
        $analyticsBalance = collect($analytics['bankBalances'])
            ->firstWhere('accountId', (int) $account->getKey());

        $this->assertNotNull($analyticsBalance);
        $diagnosticLedgerLines = DB::table('ledger_lines as lines')
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.id', '=', 'lines.ledger_entry_id')
                    ->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->where('lines.financial_account_id', $account->getKey())
            ->orderBy('lines.id')
            ->get(['lines.id', 'lines.ledger_entry_id', 'lines.side', 'lines.amount', 'entries.type', 'entries.currency', 'entries.branch_id', 'entries.occurred_at']);
        $diagnosticPayments = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->orderBy('id')
            ->get(['id', 'journal_entry_id', 'amount', 'base_amount', 'currency', 'account_currency', 'reversal_journal_entry_id']);
        fwrite(STDERR, "\\nFINANCE-ANALYTICS-DIAG ".json_encode([
            'expected' => '100.3000',
            'actual' => $analyticsBalance['balance'],
            'ledger_lines' => $diagnosticLedgerLines,
            'receivable_payments' => $diagnosticPayments,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\\n");
        $this->assertSame('100.3000', $analyticsBalance['balance']);
    }

    public function test_period_with_statement_or_ledger_difference_requires_a_reason_and_is_idempotent(): void
    {
        [$owner, $tenant, $workspace, , $account] = $this->createBankWorkspace();
        $date = now((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone'))->toDateString();

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',5.0000,USD,واریز بدون تطبیق,UNMATCHED-5',
        ]);
        app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('period-unmatched.csv', $csv),
            (int) $account->getKey(),
        );

        $payload = [
            'financial_account_id' => $account->getKey(),
            'period_start' => $date,
            'period_end' => $date,
            'opening_statement_balance' => '10.0000',
            'closing_statement_balance' => '14.0000',
            'idempotency_key' => 'bank-period-close-discrepancy-0001',
        ];

        try {
            app(FinancialDocumentService::class)->createBankReconciliationRun(
                (int) $workspace->getKey(),
                $owner,
                $payload,
            );
            $this->fail('A period with an unmatched row and an unexplained balance difference must not close.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('discrepancy_reason', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_reconciliation_runs', 0);

        $payload['discrepancy_reason'] = 'یک ردیف بانکی هنوز به سند دفترکل متصل نشده است.';
        $documents = app(FinancialDocumentService::class);
        $runId = $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            $payload,
        );
        $replayedId = $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            $payload,
        );

        $this->assertSame($runId, $replayedId);
        $this->assertDatabaseCount('financial_bank_reconciliation_runs', 1);
        $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
            'id' => $runId,
            'status' => 'closed_with_discrepancy',
            'unmatched_count' => 1,
            'discrepancy_reason' => $payload['discrepancy_reason'],
        ]);

        $changedPayload = $payload;
        $changedPayload['closing_statement_balance'] = '15.0000';
        try {
            $documents->createBankReconciliationRun(
                (int) $workspace->getKey(),
                $owner,
                $changedPayload,
            );
            $this->fail('An idempotency key must not be reusable for another closing balance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_reconciliation_runs', 1);
    }

    public function test_a_closed_period_cannot_be_closed_again_with_a_different_idempotency_key(): void
    {
        [$owner, , $workspace, , $account] = $this->createBankWorkspace();
        $date = now()->toDateString();
        $documents = app(FinancialDocumentService::class);

        $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->getKey(),
                'period_start' => $date,
                'period_end' => $date,
                'opening_statement_balance' => '0.0000',
                'closing_statement_balance' => '0.0000',
                'idempotency_key' => 'bank-period-close-overlap-0001',
            ],
        );

        try {
            $documents->createBankReconciliationRun(
                (int) $workspace->getKey(),
                $owner,
                [
                    'financial_account_id' => $account->getKey(),
                    'period_start' => $date,
                    'period_end' => $date,
                    'opening_statement_balance' => '0.0000',
                    'closing_statement_balance' => '0.0000',
                    'idempotency_key' => 'bank-period-close-overlap-0002',
                ],
            );

            $this->fail('A previously closed statement period must not be closed again under another idempotency key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period_start', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_reconciliation_runs', 1);
    }

    public function test_database_rejects_mutation_of_a_closed_bank_reconciliation_snapshot(): void
    {
        [$owner, $tenant, $workspace, , $account] = $this->createBankWorkspace();
        $date = now()->toDateString();

        $runId = app(FinancialDocumentService::class)->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->getKey(),
                'period_start' => $date,
                'period_end' => $date,
                'opening_statement_balance' => '0.0000',
                'closing_statement_balance' => '0.0000',
                'idempotency_key' => 'bank-period-close-immutable-0001',
            ],
        );

        try {
            DB::table('financial_bank_reconciliation_runs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $runId)
                ->update(['closing_statement_balance' => '1.0000']);

            $this->fail('A closed bank reconciliation snapshot must be immutable at the database boundary.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
                'id' => $runId,
                'closing_statement_balance' => '0.0000',
            ]);
        }
    }

    public function test_closed_period_allows_exact_statement_reimport_but_rejects_new_rows_atomically(): void
    {
        [$owner, $tenant, $workspace, , $account] = $this->createBankWorkspace();
        $date = now((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone'))->toDateString();

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',5.0000,USD,تراکنش صورت‌حساب تکراری,CLOSED-REIMPORT-001',
            $date.',5.0000,USD,تراکنش صورت‌حساب تکراری,CLOSED-REIMPORT-001',
        ]);
        $documents = app(FinancialDocumentService::class);
        $firstImport = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('closed-statement-original.csv', $csv),
            (int) $account->getKey(),
        );

        $this->assertSame(2, $firstImport['rows']);
        $this->assertSame(2, $firstImport['imported']);
        $this->assertSame(0, $firstImport['duplicates']);
        $this->assertSame(2, DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->count());

        $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->getKey(),
                'period_start' => $date,
                'period_end' => $date,
                'opening_statement_balance' => '0.0000',
                'closing_statement_balance' => '10.0000',
                'discrepancy_reason' => 'گردش صورت‌حساب با دفترکل نیازمند تطبیق مستقل است.',
                'idempotency_key' => 'bank-closed-reimport-period-0001',
            ],
        );

        $reimport = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('closed-statement-reimport.csv', $csv),
            (int) $account->getKey(),
        );

        $this->assertSame(2, $reimport['rows']);
        $this->assertSame(0, $reimport['imported']);
        $this->assertSame(2, $reimport['duplicates']);
        $this->assertSame(2, DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->count());
        $this->assertDatabaseHas('financial_bank_imports', [
            'id' => $reimport['importId'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'row_count' => 2,
            'imported_count' => 0,
            'duplicate_count' => 2,
        ]);

        $mixedCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',5.0000,USD,تراکنش صورت‌حساب تکراری,CLOSED-REIMPORT-001',
            $date.',1.0000,USD,تراکنش تازه در دوره بسته,CLOSED-REIMPORT-NEW',
        ]);

        try {
            $documents->importBankCsv(
                (int) $workspace->getKey(),
                $owner,
                UploadedFile::fake()->createWithContent('closed-statement-new-row.csv', $mixedCsv),
                (int) $account->getKey(),
            );
            $this->fail('A new transaction must not be imported into a closed statement period.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_reconciliation_runs', 1);
        $this->assertDatabaseCount('financial_bank_imports', 2);
        $this->assertSame(2, DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->count());
        $this->assertDatabaseMissing('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'external_reference' => 'CLOSED-REIMPORT-NEW',
        ]);
    }

    public function test_imported_bank_rows_cannot_be_changed_after_their_reconciliation_period_is_closed(): void
    {
        [$owner, , $workspace, , $account] = $this->createBankWorkspace();
        $date = now()->toDateString();
        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',5.0000,USD,ردیف نادیده‌گرفته‌شده,CLOSED-IGNORED',
            $date.',5.0000,USD,ردیف تطبیق‌نیافته,CLOSED-UNMATCHED',
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('closed-period.csv', $csv),
            (int) $account->getKey(),
        );
        $transactionIds = DB::table('financial_bank_transactions')
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $this->assertCount(2, $transactionIds);

        $documents = app(FinancialDocumentService::class);
        $documents->ignoreBankTransaction(
            (int) $workspace->getKey(),
            $transactionIds[0],
            $owner,
            'تراکنش تکراری صورت‌حساب است.',
        );
        $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->getKey(),
                'period_start' => $date,
                'period_end' => $date,
                'opening_statement_balance' => '0.0000',
                'closing_statement_balance' => '10.0000',
                'discrepancy_reason' => 'یک ردیف نادیده‌گرفته‌شده و یک ردیف تطبیق‌نیافته برای بررسی باقی مانده است.',
                'idempotency_key' => 'bank-closed-row-immutability-01',
            ],
        );

        $operations = [
            fn () => $documents->restoreIgnoredBankTransaction(
                (int) $workspace->getKey(), $transactionIds[0], $owner,
            ),
            fn () => $documents->ignoreBankTransaction(
                (int) $workspace->getKey(), $transactionIds[1], $owner, 'نیازمند بررسی دستی است.',
            ),
            fn () => $documents->matchBankTransaction(
                (int) $workspace->getKey(), $transactionIds[1], 1, $owner,
            ),
            fn () => $documents->allocateBankTransaction(
                (int) $workspace->getKey(), $transactionIds[1], $owner,
                [
                    ['ledger_entry_id' => 1, 'amount' => '5.0000'],
                    ['ledger_entry_id' => 2, 'amount' => '5.0000'],
                ],
            ),
            fn () => $documents->matchBankTransactionToCheque(
                (int) $workspace->getKey(), $transactionIds[1], $owner,
            ),
        ];

        foreach ($operations as $operation) {
            try {
                $operation();
                $this->fail('A bank statement row inside a closed reconciliation period must remain immutable.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('transaction', $exception->errors());
            }
        }

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $transactionIds[0],
            'status' => 'ignored',
        ]);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $transactionIds[1],
            'status' => 'unmatched',
        ]);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: FinancialAccount}
     */
    private function createBankWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'دوره تطبیق بانکی'],
            ['name' => 'سازمان دوره تطبیق بانکی', 'business_type' => 'retail'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه تطبیق',
            'code' => 'BANK-CLOSE',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی دوره تطبیق',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace, $branch, $account];
    }
}
