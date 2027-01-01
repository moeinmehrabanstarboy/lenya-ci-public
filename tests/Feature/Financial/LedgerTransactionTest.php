<?php

namespace Tests\Feature\Financial;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\LedgerEntry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\CreateCostCenter;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LedgerTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_ledger_page_filters_entries_and_keeps_filter_values_in_the_response(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $income = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $expense = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه',
        );

        $matching = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $cash, $income, $branch),
                'description' => 'فروش حضوری',
                'occurred_at' => now()->subDays(2)->toDateTimeString(),
            ],
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('expense', $cash, $expense, $branch),
                'description' => 'هزینه نگهداری',
                'occurred_at' => now()->subDay()->toDateTimeString(),
            ],
        );

        $filters = [
            'from' => now()->subDays(3)->toDateString(),
            'to' => now()->toDateString(),
            'type' => 'income',
            'branch_id' => (string) $branch->id,
            'account_id' => (string) $cash->id,
            'search' => 'حضوری',
        ];

        $this->actingAs($owner)
            ->get(route('workspaces.ledger.index', $workspace).'?'.http_build_query($filters))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('entries.total', 1)
                ->where('entries.data.0.id', $matching->getKey())
                ->where('filters.search', 'حضوری')
                ->where('filters.type', 'income'));
    }

    public function test_ledger_filters_cannot_reference_another_workspaces_branch_or_account(): void
    {
        [$owner, , $workspace] = $this->createFinancialWorkspace();
        [, , , $foreignBranch, $foreignAccount] = $this->createFinancialWorkspace();

        $this->actingAs($owner)
            ->withHeaders(['Accept' => 'application/json'])
            ->get(route('workspaces.ledger.index', $workspace).'?'.http_build_query([
                'branch_id' => $foreignBranch->id,
            ]))
            ->assertUnprocessable();

        $this->withHeaders(['Accept' => 'application/json'])
            ->get(route('workspaces.ledger.index', $workspace).'?'.http_build_query([
                'account_id' => $foreignAccount->id,
            ]))
            ->assertUnprocessable();
    }

    public function test_workspace_ledger_endpoint_requires_an_idempotency_key(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );

        $payload = $this->transactionData('income', $cash, $category, $branch);
        unset($payload['idempotency_key']);

        $this->actingAs($owner)
            ->withHeaders(['Accept' => 'application/json'])
            ->post(
                route('workspaces.ledger.store', $workspace),
                $payload,
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('ledger_lines', 0);
    }

    public function test_financial_transaction_service_rejects_missing_idempotency_key(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $payload = $this->transactionData('income', $cash, $category, $branch);
        unset($payload['idempotency_key']);

        try {
            app(RecordFinancialTransaction::class)->execute($workspace, $owner, $payload);
            $this->fail('Financial writes must require an idempotency key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('ledger_lines', 0);
    }

    public function test_database_restricts_bulk_deletion_of_posted_ledger_entries(): void
    {
        [$owner, $tenant, $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );

        $entry = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $cash, $category, $branch),
        );

        try {
            // Bypass Eloquent model events deliberately: the database must
            // still prevent a posted parent entry from cascading away its lines.
            DB::table('ledger_entries')->where('id', $entry->getKey())->delete();
            $this->fail('The database must restrict deletion of a posted ledger entry.');
        } catch (QueryException) {
            $this->assertDatabaseHas('ledger_entries', [
                'id' => $entry->getKey(),
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
            ]);
            $this->assertDatabaseCount('ledger_lines', 2);
        }
    }

    public function test_bank_csv_preserves_identical_rows_and_persists_fx_payment_columns(): void
    {
        [$owner, , $workspace] = $this->createFinancialWorkspace();
        $bank = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی آزمایشی',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $csv = "date,amount,currency,description,reference\n"
            ."2026-12-01,-10.00,USD,کارمزد,REF-1\n"
            ."2026-12-01,-10.00,USD,کارمزد,REF-1\n";
        $file = UploadedFile::fake()->createWithContent('bank.csv', $csv);

        $result = app(FinancialDocumentService::class)->importBankCsv(
            $workspace->getKey(),
            $owner,
            $file,
            $bank->getKey(),
        );

        $this->assertSame(2, $result['rows']);
        $this->assertSame(2, $result['imported']);
        $this->assertSame(0, $result['duplicates']);
        $this->assertSame(2, DB::table('financial_bank_transactions')
            ->where('workspace_id', $workspace->getKey())->count());
        $this->assertTrue(Schema::hasColumns('financial_payable_payments', ['exchange_rate', 'account_currency']));
        $this->assertTrue(Schema::hasColumns('financial_receivable_payments', ['exchange_rate', 'account_currency']));
    }

    public function test_bank_csv_import_rejects_impossible_calendar_dates_and_rolls_back(): void
    {
        [$owner, , $workspace] = $this->createFinancialWorkspace();
        $bank = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی آزمایشی',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $file = UploadedFile::fake()->createWithContent(
            'invalid-date.csv',
            "date,amount,currency\n2026-02-31,-10.00,USD\n",
        );

        try {
            app(FinancialDocumentService::class)->importBankCsv(
                $workspace->getKey(),
                $owner,
                $file,
                $bank->getKey(),
            );
            $this->fail('Impossible calendar dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }

        $this->assertDatabaseMissing('financial_bank_imports', [
            'workspace_id' => $workspace->getKey(),
        ]);
        $this->assertDatabaseMissing('financial_bank_transactions', [
            'workspace_id' => $workspace->getKey(),
        ]);
    }

    public function test_advanced_analytics_keeps_foreign_currency_totals_separate(): void
    {
        [$owner, $tenant, $workspace, $branch, $usdAccount] = $this->createFinancialWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);
        $eurAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یورویی',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد ارزی',
        );

        $usdData = $this->transactionData('income', $usdAccount, $category, $branch);
        $usdData['amount'] = '100.0000';
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, $usdData);

        $eurData = $this->transactionData('income', $eurAccount, $category, $branch);
        $eurData['amount'] = '200.0000';
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, $eurData);

        $report = app(FinancialDocumentService::class)->analytics($workspace->getKey(), $owner);
        $currencyTotals = collect($report['profitLoss']['byCurrency'])->keyBy('currency');

        $this->assertSame('100.0000', $currencyTotals['USD']['income']);
        $this->assertSame('200.0000', $currencyTotals['EUR']['income']);
        $this->assertSame('100.0000', $report['profitLoss']['income']);
        $this->assertSame('100.0000', $report['balanceSheet']['assets']);
        $balanceByCurrency = collect($report['balanceSheet']['byCurrency'])->keyBy('currency');
        $this->assertSame('200.0000', $balanceByCurrency['EUR']['assets']);
        $this->assertSame('200.0000', $balanceByCurrency['EUR']['currentEarnings']);
        $this->assertCount(2, $currencyTotals);
    }

    public function test_ledger_transactions_apply_organization_rounding_and_timezone_policy(): void
    {
        [$owner, $tenant, $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_even',
                'timezone' => 'Europe/Berlin',
            ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد گرد‌شده',
        );
        $payload = $this->transactionData('income', $cash, $category, $branch);
        $payload['amount'] = '10.0050';
        $payload['occurred_at'] = '2026-12-01 10:00:00';

        $entry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, $payload);

        $stored = DB::table('ledger_entries')->where('id', $entry->getKey())->first();
        $this->assertSame('10.0000', Decimal::add('0', (string) $stored->amount));
        $this->assertSame('2026-12-01 09:00:00', $stored->occurred_at);
    }

    public function test_chart_of_accounts_resolves_legacy_lines_without_mutating_the_append_only_ledger(): void
    {
        [$owner, $tenant, $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد قدیمی',
        );

        $timestamp = now();
        $entryId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'type' => 'income',
            'amount' => '25.0000',
            'currency' => $cash->currency,
            'description' => 'Legacy immutable ledger entry',
            'occurred_at' => $timestamp,
            'created_by' => $owner->getKey(),
            'reversal_of_id' => null,
            'idempotency_key' => 'legacy-chart-'.bin2hex(random_bytes(8)),
            'idempotency_hash' => hash('sha256', 'legacy-chart-entry'),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        DB::table('ledger_lines')->insert([
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'ledger_entry_id' => $entryId,
                'financial_account_id' => $cash->getKey(),
                'category_id' => null,
                'cost_center_id' => null,
                'chart_account_id' => null,
                'line_number' => 1,
                'side' => 'debit',
                'amount' => '25.0000',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'ledger_entry_id' => $entryId,
                'financial_account_id' => null,
                'category_id' => $category->getKey(),
                'cost_center_id' => null,
                'chart_account_id' => null,
                'line_number' => 2,
                'side' => 'credit',
                'amount' => '25.0000',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ]);

        app(ChartOfAccounts::class)->ensure($workspace, $owner);

        $legacyLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $entryId)
            ->orderBy('line_number')
            ->get();

        $this->assertCount(2, $legacyLines);
        $this->assertNull($legacyLines[0]->chart_account_id);
        $this->assertNull($legacyLines[1]->chart_account_id);

        $cashChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $cash->getKey())
            ->first();
        $categoryChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_category_id', $category->getKey())
            ->first();

        $this->assertNotNull($cashChart);
        $this->assertNotNull($categoryChart);

        $chartCount = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        app(ChartOfAccounts::class)->ensure($workspace, $owner);

        $this->assertSame($chartCount, DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $report = app(FinancialDocumentService::class)->analytics($workspace->getKey(), $owner);
        $trialBalance = collect($report['trialBalance'])->keyBy('code');
        $cashCode = '10'.str_pad((string) $cash->getKey(), 8, '0', STR_PAD_LEFT);
        $categoryCode = 'I-'.$category->getKey();

        $this->assertTrue($trialBalance->has($cashCode));
        $this->assertTrue($trialBalance->has($categoryCode));
        $this->assertSame(
            0,
            Decimal::compare((string) $trialBalance[$cashCode]['debit'], '25.0000'),
        );
        $this->assertSame(
            0,
            Decimal::compare((string) $trialBalance[$categoryCode]['credit'], '25.0000'),
        );
        $profitLossByCurrency = collect($report['profitLoss']['byCurrency'])->keyBy('currency');
        $this->assertSame(
            0,
            Decimal::compare((string) $profitLossByCurrency['USD']['income'], '25.0000'),
        );
    }

    public function test_advanced_journal_rejects_category_account_type_or_normal_side_mismatch(): void
    {
        [$owner, $tenant, $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد ژورنال',
        );

        $cashChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $cash->getKey())
            ->firstOrFail();
        $incomeChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_category_id', $incomeCategory->getKey())
            ->firstOrFail();

        // Simulate inconsistent chart metadata. The category remains active
        // and tenant-scoped, but its account type/normal side are corrupted.
        DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $incomeChart->id)
            ->update([
                'account_type' => 'expense',
                'normal_side' => 'debit',
            ]);

        try {
            app(PostFinancialJournalEntry::class)->execute($workspace, $owner, [
                'currency' => 'USD',
                'branch_id' => $branch->getKey(),
                'description' => 'سند با کدینگ ناسازگار',
                'idempotency_key' => 'journal-invalid-category-0001',
                'lines' => [
                    ['chart_account_id' => $cashChart->id, 'side' => 'debit', 'amount' => '10.0000'],
                    ['chart_account_id' => $incomeChart->id, 'side' => 'credit', 'amount' => '10.0000'],
                ],
            ]);
            $this->fail('A journal must reject a chart account whose category type or normal side is inconsistent.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines', $exception->errors());
        }

        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('ledger_lines', 0);
        $this->assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.journal.posted',
        ]);
    }

    public function test_income_creates_balanced_debit_and_credit_lines(): void
    {
        [$owner, $tenant, $workspace, $branch, $cash] = $this->createFinancialWorkspace();

        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'فروش خدمات',
        );

        $entry = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $cash, $category, $branch),
        );

        $lines = $entry->lines->keyBy('side');

        $this->assertSame('income', $entry->type);
        $this->assertSame('USD', $entry->currency);
        $this->assertSame('125.5000', $entry->amount);
        $this->assertCount(2, $lines);
        $this->assertSame($cash->id, $lines['debit']->financial_account_id);
        $this->assertSame($category->id, $lines['credit']->category_id);
        $this->assertGreaterThan(0, (int) $lines['debit']->chart_account_id);
        $this->assertGreaterThan(0, (int) $lines['credit']->chart_account_id);
        $this->assertSame('125.5000', $lines['debit']->amount);
        $this->assertSame($lines['debit']->amount, $lines['credit']->amount);
        $this->assertSame($tenant->id, $entry->tenant_id);
        $this->assertSame($workspace->id, $entry->workspace_id);
        $this->assertSame($branch->id, $entry->branch_id);
        $this->assertDatabaseCount('ledger_lines', 2);

        $auditEvent = AuditEvent::query()
            ->where('event_key', 'financial.transaction.recorded')
            ->where('subject_id', $entry->getKey())
            ->firstOrFail();

        $this->assertSame('ledger_entry', $auditEvent->subject_type);
        $this->assertEquals([
            'type' => 'income',
            'currency' => 'USD',
            'base_currency' => 'USD',
            'exchange_rate' => '1.0000',
            'base_amount' => '125.5000',
        ], $auditEvent->metadata);
    }

    public function test_expense_records_cost_center_on_the_debit_category_line(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();

        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه نگهداری',
        );
        $center = app(CreateCostCenter::class)->execute(
            $workspace,
            $owner,
            'OPS-01',
            'عملیات شعبه',
            $branch->id,
        );

        $entry = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('expense', $cash, $category, $branch),
                'cost_center_id' => $center->id,
            ],
        );

        $lines = $entry->lines->keyBy('side');

        $this->assertGreaterThan(0, (int) $lines['debit']->chart_account_id);
        $this->assertGreaterThan(0, (int) $lines['credit']->chart_account_id);
        $this->assertSame($category->id, $lines['debit']->category_id);
        $this->assertSame($center->id, $lines['debit']->cost_center_id);
        $this->assertSame($cash->id, $lines['credit']->financial_account_id);
        $this->assertNull($lines['credit']->cost_center_id);
        $this->assertSame($lines['debit']->amount, $lines['credit']->amount);
    }

    public function test_transfer_debits_destination_and_credits_source(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $bank = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'حساب بانکی',
                'type' => 'bank',
                'currency' => 'USD',
                'branch_id' => $branch->id,
            ],
        );

        $entry = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('transfer', $cash, null, $branch),
                'destination_account_id' => $bank->id,
            ],
        );

        $lines = $entry->lines->keyBy('side');

        $this->assertGreaterThan(0, (int) $lines['debit']->chart_account_id);
        $this->assertGreaterThan(0, (int) $lines['credit']->chart_account_id);
        $this->assertSame($bank->id, $lines['debit']->financial_account_id);
        $this->assertSame($cash->id, $lines['credit']->financial_account_id);
        $this->assertSame($lines['debit']->amount, $lines['credit']->amount);
        $this->assertNull($lines['debit']->category_id);
        $this->assertNull($lines['credit']->category_id);
    }

    public function test_replayed_transaction_with_same_idempotency_key_returns_the_original_entry(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $payload = [
            ...$this->transactionData('income', $cash, $category, $branch),
            'idempotency_key' => 'ledger-request-2026-0001',
        ];

        $first = app(RecordFinancialTransaction::class)->execute($workspace, $owner, $payload);
        $second = app(RecordFinancialTransaction::class)->execute($workspace, $owner, $payload);

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertDatabaseCount('ledger_lines', 2);
        $this->assertSame(
            1,
            AuditEvent::query()
                ->where('event_key', 'financial.transaction.recorded')
                ->where('subject_id', $first->getKey())
                ->count(),
        );
        $this->assertSame('ledger-request-2026-0001', $first->idempotency_key);
        $this->assertNotNull($first->idempotency_hash);
    }

    public function test_idempotency_key_cannot_be_reused_for_a_different_financial_request(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $payload = [
            ...$this->transactionData('income', $cash, $category, $branch),
            'idempotency_key' => 'ledger-request-2026-0002',
        ];

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, $payload);

        try {
            app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
                ...$payload,
                'amount' => '999.0000',
            ]);

            $this->fail('An idempotency key must not be reused with a different payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertDatabaseCount('ledger_lines', 2);
    }

    public function test_income_cannot_use_an_expense_category(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه اشتباه',
        );

        $this->expectException(ValidationException::class);

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $cash, $category, $branch),
        );
    }

    public function test_financial_account_from_another_tenant_cannot_be_used(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFinancialWorkspace();
        [, , , , $foreignAccount] = $this->createFinancialWorkspace();

        app(CurrentTenant::class)->set($tenant);

        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );

        try {
            app(RecordFinancialTransaction::class)->execute(
                $workspace,
                $owner,
                $this->transactionData('income', $foreignAccount, $category, $branch),
            );

            $this->fail('An account from another tenant must not be posted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('financial_account_id', $exception->errors());
        }

        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('ledger_lines', 0);
    }

    public function test_regular_workspace_member_cannot_record_financial_transactions(): void
    {
        [$owner, $tenant, $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $member = User::factory()->create();

        $tenant->users()->attach($member->id, ['role' => 'member']);
        $workspace->users()->attach($member->id, [
            'tenant_id' => $tenant->id,
            'role' => 'member',
            'status' => 'active',
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );

        $this->expectException(AuthorizationException::class);

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $member,
            $this->transactionData('income', $cash, $category, $branch),
        );
    }

    public function test_posted_ledger_entry_and_lines_cannot_be_changed_or_deleted(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $entry = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $cash, $category, $branch),
        );

        try {
            $entry->forceFill(['description' => 'تغییر غیرمجاز'])->save();
            $this->fail('Posted entries must be immutable.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('ledger_entries', [
                'id' => $entry->id,
                'description' => 'آزمون دفترکل',
            ]);
        }

        $line = $entry->lines->first();

        $this->expectException(AuthorizationException::class);
        $line->delete();
    }

    public function test_transaction_reversal_creates_opposite_lines_and_preserves_original(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $original = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $cash, $category, $branch),
        );

        $reversal = app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $original,
            $owner,
            'اصلاح مبلغ اشتباه',
        );

        $originalLines = $original->lines->keyBy('side');
        $reversalLines = $reversal->lines->keyBy('side');

        $this->assertSame('reversal', $reversal->type);
        $this->assertSame($original->id, $reversal->reversal_of_id);
        $this->assertStringContainsString('اصلاح مبلغ اشتباه', $reversal->description);
        $this->assertSame('آزمون دفترکل', $original->fresh()->description);
        $this->assertSame($originalLines['debit']->financial_account_id, $reversalLines['credit']->financial_account_id);
        $this->assertSame($originalLines['credit']->category_id, $reversalLines['debit']->category_id);
        $this->assertSame($originalLines['debit']->amount, $reversalLines['credit']->amount);
        $this->assertSame($originalLines['credit']->amount, $reversalLines['debit']->amount);
        $this->assertDatabaseCount('ledger_entries', 2);
        $this->assertDatabaseCount('ledger_lines', 4);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'financial.transaction.reversed',
            'subject_type' => 'ledger_entry',
            'subject_id' => $reversal->getKey(),
            'actor_user_id' => $owner->getKey(),
        ]);
        $reversalAudit = AuditEvent::query()
            ->where('event_key', 'financial.transaction.reversed')
            ->where('subject_id', $reversal->getKey())
            ->firstOrFail();
        $this->assertSame(
            ['currency' => 'USD', 'reversal_of_id' => $original->getKey()],
            $reversalAudit->metadata,
        );
    }



    public function test_opening_balance_journal_cannot_be_reversed_without_its_balance_item_workflow(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();
        $accounts = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $asset = $accounts->get('1500');
        $equity = $accounts->get('3000');

        $this->assertNotNull($asset);
        $this->assertNotNull($equity);

        $balanceId = app(FinancialDocumentService::class)->createBalanceItem(
            (int) $workspace->getKey(),
            $owner,
            [
                'kind' => 'asset',
                'amount' => '1250.0000',
                'account_id' => (int) $asset->id,
                'counter_chart_account_id' => (int) $equity->id,
                'name' => 'دارایی افتتاحیه آزمایشی',
                'reference' => 'OPENING-REVERSAL-TEST-01',
                'effective_date' => now()->toDateString(),
                'branch_id' => null,
                'idempotency_key' => 'opening-balance-generic-reversal-0001',
            ],
        );

        $balance = DB::table('financial_balance_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $balanceId)
            ->firstOrFail();
        $entry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $balance->journal_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $entry,
                $owner,
                'تلاش برای برگشت عمومی مانده افتتاحیه',
            );
            $this->fail('An opening-balance journal must be reversed only through its balance-item workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseHas('financial_balance_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $balanceId,
            'journal_entry_id' => $entry->getKey(),
            'status' => 'active',
        ]);
        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $entry->getKey(),
        ]);
    }

    public function test_generic_ledger_reversal_rejects_customer_credit_note_entries(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();
        $operations = app(SharedOperationsService::class);
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری سند بستانکاری',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ledger-reversal-credit-product-0001',
            'sku' => 'LEDGER-REV-CREDIT-01',
            'name' => 'خدمت مرجوعی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'LEDGER-REV-CREDIT-WH',
            'name' => 'انبار خدمات مرجوعی',
        ]);
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'ledger-reversal-credit-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);

        $orderItemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        $operations->returnSale($workspace->getKey(), $saleId, $owner, [
            'idempotency_key' => 'ledger-reversal-credit-return-0001',
            'reason' => 'صدور اعتبار مشتری برای آزمون برگشت عمومی',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '0.2500',
            ]],
        ]);

        $receivableId = (int) DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        $creditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivableId)
            ->firstOrFail();
        $original = \App\Models\LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $creditNote->journal_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $original,
                $owner,
                'تلاش برای برگشت عمومی سند بستانکاری مشتری',
            );
            $this->fail('A customer credit-note entry must not be reversed outside its specialized workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();

        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $receivable->credited_amount));
        $this->assertDatabaseHas('financial_receivable_credit_notes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $creditNote->id,
            'journal_entry_id' => $original->getKey(),
        ]);
        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $original->getKey(),
        ]);
    }



    public function test_generic_ledger_reversal_rejects_a_bank_reconciled_entry(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFinancialWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['timezone' => 'UTC']);

        $bank = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'بانک تطبیق‌شده',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->id,
        ]);
        $income = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد بانکی تطبیق',
        );
        $payload = $this->transactionData('income', $bank, $income, $branch);
        $payload['amount'] = '125.5000';
        $payload['occurred_at'] = now('UTC')->toDateTimeString();
        $entry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, $payload);

        $bankDate = now('UTC')->toDateString();
        $csv = "date,amount,currency,description,reference\n"
            .$bankDate.",125.5000,USD,دریافت تطبیق‌شده,REVERSAL-BANK-MATCH-01\n";
        $import = app(FinancialDocumentService::class)->importBankCsv(
            $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('matched-bank-entry.csv', $csv),
            $bank->getKey(),
        );
        $bankRow = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->firstOrFail();

        app(FinancialDocumentService::class)->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $bankRow->id,
            (int) $entry->getKey(),
            $owner,
        );

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $entry,
                $owner,
                'تلاش برای برگشت عمومی ثبت تطبیق‌شده بانکی',
            );
            $this->fail('A matched bank-statement ledger entry must not be reversed without an unreconciliation workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $bankRow->id,
            'status' => 'matched',
            'matched_ledger_entry_id' => $entry->getKey(),
        ]);
        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $entry->getKey(),
        ]);
    }

    public function test_long_reversal_reason_cannot_overflow_ledger_description_column(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $original = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $cash, $category, $branch),
        );
        $reason = str_repeat('دلیل برگشت طولانی ', 40);

        $reversal = app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $original,
            $owner,
            $reason,
        );

        $this->assertLessThanOrEqual(255, mb_strlen((string) $reversal->description));
        $this->assertStringStartsWith('برگشت ثبت #'.$original->getKey(), (string) $reversal->description);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $reversal->getKey(),
            'reversal_of_id' => $original->getKey(),
        ]);
    }

    public function test_transaction_can_only_be_reversed_once(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $original = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $cash, $category, $branch),
        );

        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $original,
            $owner,
        );

        $this->expectException(ValidationException::class);

        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $original,
            $owner,
        );
    }

    public function test_zero_amount_is_rejected_before_any_ledger_write(): void
    {
        [$owner, , $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );

        try {
            app(RecordFinancialTransaction::class)->execute(
                $workspace,
                $owner,
                [
                    ...$this->transactionData('income', $cash, $category, $branch),
                    'amount' => '0.0000',
                ],
            );

            $this->fail('A zero-value transaction must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('ledger_lines', 0);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: FinancialAccount}
     */
    public function test_database_restricts_deleting_posted_ledger_entries_even_through_query_builder(): void
    {
        [$owner, $tenant, $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $entry = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $cash, $category, $branch),
        );

        try {
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $entry->getKey())
                ->delete();

            $this->fail('The database must reject deletion of a posted ledger entry with lines.');
        } catch (QueryException) {
            $this->assertDatabaseHas('ledger_entries', [
                'id' => $entry->getKey(),
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
            ]);
        }

        $this->assertDatabaseCount('ledger_lines', 2);
    }

    public function test_all_financial_module_pages_render_for_the_same_business_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()]);

        $pages = [
            'workspaces.ledger.index' => 'workspaces/ledger/index',
            'workspaces.financial-receivables.index' => 'workspaces/financial-receivables/index',
            'workspaces.financial-payables.index' => 'workspaces/financial-payables/index',
            'workspaces.bank-reconciliation.index' => 'workspaces/bank-reconciliation/index',
            'workspaces.tax-invoices.index' => 'workspaces/tax-invoices/index',
            'workspaces.financial-balances.index' => 'workspaces/financial-balances/index',
            'workspaces.financial-analytics.index' => 'workspaces/financial-analytics/index',
        ];

        foreach ($pages as $routeName => $component) {
            $this->get(route($routeName, $workspace))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component)
                    ->where('workspace.id', $workspace->getKey()));
        }
    }

    public function test_ledger_page_exposes_only_the_fixed_payroll_return_context(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.ledger.index', $workspace).'?return=payroll')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('returnToPayroll', true));

        $this->get(route('workspaces.ledger.index', $workspace).'?return=https%3A%2F%2Fexample.com')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('returnToPayroll', false));
    }

    public function test_ledger_page_exposes_tax_invoice_shortcut_permission_for_authorized_business_owner(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.ledger.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('workspace.type', 'business')
                ->where('canViewTaxInvoices', true)
                ->where('canViewReports', true));
    }

    private function createFinancialWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->id,
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'کسب‌وکار آزمایشی'],
            [
                'name' => 'سازمان آزمایشی',
                'business_type' => 'retail',
                'currency' => 'USD',
            ],
        );
        app(\App\Support\Tenancy\CurrentTenant::class)->set($tenant);
        app(\App\Services\Financial\ManageWorkspaceExchangeRates::class)->record(
            $workspace,
            $owner,
            [
                'quote_currency' => 'EUR',
                'rate' => '1.0800',
                'effective_on' => '2020-01-01',
                'source' => 'manual',
            ],
        );

        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه مرکزی',
                'code' => 'MAIN',
                'is_main' => true,
            ],
        );

        $cash = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق اصلی',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->id,
            ],
        );

        return [$owner, $tenant, $workspace, $branch, $cash];
    }

    private function transactionData(
        string $type,
        FinancialAccount $account,
        ?FinancialCategory $category,
        Branch $branch,
    ): array {
        return [
            'type' => $type,
            'amount' => '125.5000',
            'currency' => $account->currency,
            'financial_account_id' => $account->id,
            'destination_account_id' => null,
            'category_id' => $category?->id,
            'cost_center_id' => null,
            'branch_id' => $branch->id,
            'description' => 'آزمون دفترکل',
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ];
    }
}
