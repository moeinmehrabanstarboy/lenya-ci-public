<?php

namespace Tests\Feature\Financial;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\LedgerEntry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\BuildFinancialReport;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinancialReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_applies_reversals_and_keeps_currencies_separate(): void
    {
        [$owner, , $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'فروش',
        );
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه جاری',
        );

        $income = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $incomeCategory, $branch),
                'amount' => '100.0000',
            ],
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('expense', $account, $expenseCategory, $branch),
                'amount' => '40.0000',
            ],
        );

        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $income,
            $owner,
            'آزمون برگشت درآمد',
        );

        $report = app(BuildFinancialReport::class)->execute(
            $workspace,
            $owner,
            ['branch_id' => $branch->id],
        );

        $this->assertCount(1, $report['summary']);
        $this->assertSame('USD', $report['summary'][0]['currency']);
        $this->assertEquals(0, (float) $report['summary'][0]['incomeTotal']);
        $this->assertEquals(40, (float) $report['summary'][0]['expenseTotal']);
        $this->assertEquals(-40, (float) $report['summary'][0]['netTotal']);

        $categories = collect($report['categories'])->keyBy('type');
        $this->assertEquals(0, (float) $categories['income']['total']);
        $this->assertEquals(40, (float) $categories['expense']['total']);
    }

    public function test_report_folds_fractional_amounts_without_driver_float_drift(): void
    {
        [$owner, , $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'جمع دقیق اعشار',
        );

        $categoryId = (int) $category->getKey();
        $record = app(RecordFinancialTransaction::class);
        foreach (['0.1000', '0.2000'] as $index => $amount) {
            $record->execute(
                $workspace,
                $owner,
                [
                    ...$this->transactionData('income', $account, $category, $branch),
                    'amount' => $amount,
                    'idempotency_key' => 'financial-report-decimal-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                ],
            );
        }

        $report = app(BuildFinancialReport::class)->execute(
            $workspace,
            $owner,
            ['branch_id' => $branch->getKey()],
        );

        $summary = collect($report['summary'])->firstWhere('currency', 'USD');
        $this->assertNotNull($summary);
        $this->assertSame('0.3000', $summary['incomeTotal']);
        $this->assertSame('0.0000', $summary['expenseTotal']);
        $this->assertSame('0.3000', $summary['netTotal']);

        $categoryReport = collect($report['categories'])->firstWhere('id', $categoryId);
        $this->assertNotNull($categoryReport);
        $this->assertSame('0.3000', $categoryReport['total']);

        $baseSummary = collect($report['baseSummaries'])->firstWhere('baseCurrency', 'USD');
        $this->assertNotNull($baseSummary);
        $this->assertSame('0.3000', $baseSummary['incomeTotal']);
        $this->assertSame('0.3000', $baseSummary['netTotal']);

        app(ChartOfAccounts::class)->ensure($workspace, $owner);
        $cashChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->firstOrFail();
        $incomeChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_category_id', $categoryId)
            ->firstOrFail();

        $journal = app(PostFinancialJournalEntry::class);
        foreach (['0.1000', '0.2000'] as $index => $amount) {
            $journal->execute($workspace, $owner, [
                'currency' => 'USD',
                'branch_id' => $branch->getKey(),
                'description' => 'ثبت اعشاری گزارش',
                'idempotency_key' => 'financial-report-journal-decimal-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'lines' => [
                    ['chart_account_id' => $cashChart->id, 'side' => 'debit', 'amount' => $amount],
                    ['chart_account_id' => $incomeChart->id, 'side' => 'credit', 'amount' => $amount],
                ],
            ]);
        }

        $combinedReport = app(BuildFinancialReport::class)->execute(
            $workspace,
            $owner,
            ['branch_id' => $branch->getKey()],
        );
        $combinedSummary = collect($combinedReport['summary'])->firstWhere('currency', 'USD');
        $combinedBaseSummary = collect($combinedReport['baseSummaries'])->firstWhere('baseCurrency', 'USD');
        $combinedCategory = collect($combinedReport['categories'])->firstWhere('id', $categoryId);
        $incomeChartTotal = collect($combinedReport['chartAccounts'])->firstWhere('id', $incomeChart->id);

        $this->assertSame('0.6000', $combinedSummary['incomeTotal']);
        $this->assertSame('0.6000', $combinedBaseSummary['incomeTotal']);
        $this->assertSame('0.6000', $combinedCategory['total']);
        $this->assertSame('0.3000', $incomeChartTotal['total']);
    }

    public function test_base_report_distinguishes_legacy_base_entries_from_unconvertible_foreign_entries(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد تاریخی',
        );

        // Legacy rows are inserted in their original shape with no FX snapshot;
        // never mutate a posted entry to simulate pre-snapshot history.
        $baseEntry = $this->createLegacyEntry(
            $workspace,
            $owner,
            $account,
            $category,
            $branch,
            'USD',
            '10.0000',
            'report-legacy-base-entry-0001',
        );
        $foreignEntry = $this->createLegacyEntry(
            $workspace,
            $owner,
            $account,
            $category,
            $branch,
            'EUR',
            '7.0000',
            'report-legacy-foreign-entry-0001',
        );

        $report = app(BuildFinancialReport::class)->execute(
            $workspace,
            $owner,
            ['branch_id' => $branch->getKey()],
        );
        $baseSummary = collect($report['baseSummaries'])->firstWhere('baseCurrency', 'USD');

        $this->assertNotNull($baseSummary);
        $this->assertSame('10.0000', $baseSummary['incomeTotal']);
        $this->assertSame('0.0000', $baseSummary['expenseTotal']);
        $this->assertSame(1, $baseSummary['missingConversionCount']);
        $this->assertSame(1, $baseSummary['assumedBaseCurrencyCount']);
    }

    public function test_report_category_totals_include_journal_entries_and_their_reversals(): void
    {
        [$owner, $tenant, $workspace, $branch, $cash] = $this->createFinancialWorkspace();
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد روزنامه',
        );
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه روزنامه',
        );

        app(ChartOfAccounts::class)->ensure($workspace, $owner);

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
        $expenseChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_category_id', $expenseCategory->getKey())
            ->firstOrFail();

        $journal = app(PostFinancialJournalEntry::class);
        $incomeEntryId = $journal->execute($workspace, $owner, [
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
            'description' => 'ثبت درآمد روزنامه',
            'idempotency_key' => 'report-journal-income-0001',
            'lines' => [
                ['chart_account_id' => $cashChart->id, 'side' => 'debit', 'amount' => '85.0000'],
                ['chart_account_id' => $incomeChart->id, 'side' => 'credit', 'amount' => '85.0000'],
            ],
        ]);

        $expenseEntryId = $journal->execute($workspace, $owner, [
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
            'description' => 'ثبت هزینه روزنامه',
            'idempotency_key' => 'report-journal-expense-0001',
            'lines' => [
                ['chart_account_id' => $expenseChart->id, 'side' => 'debit', 'amount' => '20.0000'],
                ['chart_account_id' => $cashChart->id, 'side' => 'credit', 'amount' => '20.0000'],
            ],
        ]);

        $reversedExpenseId = $journal->execute($workspace, $owner, [
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
            'description' => 'ثبت هزینه برگشت‌خورده',
            'idempotency_key' => 'report-journal-expense-0002',
            'lines' => [
                ['chart_account_id' => $expenseChart->id, 'side' => 'debit', 'amount' => '5.0000'],
                ['chart_account_id' => $cashChart->id, 'side' => 'credit', 'amount' => '5.0000'],
            ],
        ]);
        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            LedgerEntry::query()->findOrFail($reversedExpenseId),
            $owner,
            'برگشت آزمایشی گزارش',
        );

        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $incomeEntryId,
            'category_id' => $incomeCategory->getKey(),
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $expenseEntryId,
            'category_id' => $expenseCategory->getKey(),
        ]);

        $report = app(BuildFinancialReport::class)->execute(
            $workspace,
            $owner,
            ['branch_id' => $branch->getKey()],
        );
        $categories = collect($report['categories'])->keyBy('id');
        $summary = collect($report['summary'])->firstWhere('currency', 'USD');

        $this->assertNotNull($summary);
        $this->assertSame('85.0000', $summary['incomeTotal']);
        $this->assertSame('20.0000', $summary['expenseTotal']);
        $this->assertSame('85.0000', $categories[$incomeCategory->getKey()]['total']);
        $this->assertSame('20.0000', $categories[$expenseCategory->getKey()]['total']);
    }

    public function test_report_date_filters_use_the_organization_timezone(): void
    {
        [$owner, , $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد منطقه زمانی',
        );

        DB::table('organizations')
            ->where('workspace_id', $workspace->getKey())
            ->update(['timezone' => 'Europe/Berlin']);

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $category, $branch),
                'amount' => '10.0000',
                'occurred_at' => '2026-01-15 00:30:00',
            ],
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $category, $branch),
                'amount' => '20.0000',
                'occurred_at' => '2026-01-14 23:30:00',
            ],
        );

        $report = app(BuildFinancialReport::class)->execute(
            $workspace,
            $owner,
            [
                'from' => '2026-01-15',
                'to' => '2026-01-15',
                'branch_id' => $branch->id,
            ],
        );

        $this->assertCount(1, $report['summary']);
        $this->assertEquals(10, (float) $report['summary'][0]['incomeTotal']);
    }



    public function test_financial_analytics_compares_equal_length_adjacent_periods_without_float_arithmetic(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
                'timezone' => 'Europe/Berlin',
            ]);

        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد مقایسه',
        );
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه مقایسه',
        );
        $record = app(RecordFinancialTransaction::class);

        foreach ([
            ['income', $incomeCategory, '50.0000', '2026-03-27 10:00:00'],
            ['income', $incomeCategory, '50.0000', '2026-03-28 10:00:00'],
            ['expense', $expenseCategory, '20.0000', '2026-03-27 12:00:00'],
            ['expense', $expenseCategory, '10.0000', '2026-03-28 12:00:00'],
            ['income', $incomeCategory, '60.0000', '2026-03-29 10:00:00'],
            ['income', $incomeCategory, '80.0000', '2026-03-30 10:00:00'],
            ['expense', $expenseCategory, '15.0000', '2026-03-29 12:00:00'],
            ['expense', $expenseCategory, '25.0000', '2026-03-30 12:00:00'],
        ] as $index => [$type, $category, $amount, $occurredAt]) {
            $record->execute(
                $workspace,
                $owner,
                [
                    ...$this->transactionData($type, $account, $category, $branch),
                    'amount' => $amount,
                    'occurred_at' => $occurredAt,
                    'idempotency_key' => 'financial-period-compare-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                ],
            );
        }

        $analytics = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
            [
                'from' => '2026-03-29',
                'to' => '2026-03-30',
            ],
        );

        $comparison = $analytics['profitLoss']['comparison'];
        $this->assertNotNull($comparison);
        $this->assertSame('2026-03-27', $comparison['from']);
        $this->assertSame('2026-03-28', $comparison['to']);
        $this->assertSame(2, $comparison['periodDays']);
        $this->assertCount(1, $comparison['byCurrency']);
        $this->assertSame('USD', $comparison['byCurrency'][0]['currency']);
        $this->assertSame('100.0000', $comparison['byCurrency'][0]['previousIncome']);
        $this->assertSame('140.0000', $comparison['byCurrency'][0]['currentIncome']);
        $this->assertSame('40.0000', $comparison['byCurrency'][0]['incomeChange']);
        $this->assertSame('30.0000', $comparison['byCurrency'][0]['previousExpense']);
        $this->assertSame('40.0000', $comparison['byCurrency'][0]['currentExpense']);
        $this->assertSame('10.0000', $comparison['byCurrency'][0]['expenseChange']);
        $this->assertSame('70.0000', $comparison['byCurrency'][0]['previousNet']);
        $this->assertSame('100.0000', $comparison['byCurrency'][0]['currentNet']);
        $this->assertSame('30.0000', $comparison['byCurrency'][0]['netChange']);
        $this->assertSame('140.0000', $analytics['profitLoss']['income']);
        $this->assertSame('40.0000', $analytics['profitLoss']['expense']);
        $this->assertSame('100.0000', $analytics['profitLoss']['net']);

        $withoutSelectedInterval = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
            [],
        );
        $this->assertNull($withoutSelectedInterval['profitLoss']['comparison']);
    }

    public function test_report_csv_export_is_utf8_and_neutralizes_formula_like_category_names(): void
    {
        [$owner, , $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            '=HYPERLINK("https://example.invalid","open")',
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $category, $branch),
                'amount' => '42.2500',
            ],
        );

        $response = $this->actingAs($owner)
            ->get(route('workspaces.financial-reports.export', $workspace));

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('42.25', $csv);
    }

    public function test_report_date_filters_exclude_entries_outside_the_selected_period(): void
    {
        [$owner, , $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $category, $branch),
                'occurred_at' => now()->subDays(10)->toDateTimeString(),
            ],
        );

        $report = app(BuildFinancialReport::class)->execute(
            $workspace,
            $owner,
            [
                'from' => now()->toDateString(),
                'to' => now()->addDay()->toDateString(),
            ],
        );

        $this->assertSame([], $report['summary']);
        $this->assertSame([], $report['categories']);
    }

    public function test_cash_flow_opening_bank_balance_excludes_future_dated_ledger_entries(): void
    {
        [$owner, , $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد پیش‌بینی',
        );

        $pastDate = now()->subDays(2)->setTime(12, 0)->toDateTimeString();
        $futureDate = now()->addDays(5)->setTime(12, 0)->toDateTimeString();

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $category, $branch),
                'amount' => '100.0000',
                'occurred_at' => $pastDate,
            ],
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $category, $branch),
                'amount' => '50.0000',
                'occurred_at' => $futureDate,
            ],
        );

        $analytics = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
        );

        $bankAccountBalance = collect($analytics['bankBalances'])
            ->firstWhere('accountId', (int) $account->getKey());
        $forecastTotal = collect($analytics['cashFlowForecast']['currencyTotals'])
            ->firstWhere('currency', 'USD');

        $this->assertNotNull($bankAccountBalance);
        $this->assertSame('100.0000', $bankAccountBalance['balance']);
        $this->assertNotNull($forecastTotal);
        $this->assertSame('100.0000', $forecastTotal['openingBankBalance']);
        $this->assertSame('no_automatic_fx_conversion', $analytics['cashFlowForecast']['currencyPolicy']);
    }

    public function test_branch_scoped_cash_flow_forecast_excludes_other_branch_account_balances(): void
    {
        [$owner, $tenant, $workspace, $mainBranch, $mainAccount] = $this->createFinancialWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $otherBranch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه محرمانه مالی',
                'code' => 'REPORT-PRIVATE',
                'is_main' => false,
            ],
        );
        $otherAccount = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق شعبه دیگر',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $otherBranch->getKey(),
            ],
        );
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریز شعب',
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $mainAccount, $category, $mainBranch),
                'amount' => '5.0000',
                'idempotency_key' => 'branch-cashflow-main-0001',
            ],
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $otherAccount, $category, $otherBranch),
                'amount' => '90.0000',
                'idempotency_key' => 'branch-cashflow-other-0001',
            ],
        );

        $branchManager = User::factory()->create();
        $tenant->users()->attach($branchManager->getKey(), ['role' => 'member']);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $branchManager->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $mainBranch->getKey(),
            'user_id' => $branchManager->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $forecast = app(FinancialDocumentService::class)->analytics(
            $workspace->getKey(),
            $branchManager,
        )['cashFlowForecast'];

        $usdTotal = collect($forecast['currencyTotals'])->firstWhere('currency', 'USD');

        $this->assertNotNull($usdTotal);
        $this->assertSame('5.0000', $usdTotal['openingBankBalance']);
        $this->assertSame('5.0000', $usdTotal['projectedBankBalance']);
    }

    public function test_cash_flow_forecast_counts_linked_cheque_at_maturity_not_again_at_payable_due_date(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFinancialWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $asOf = now($timezone)->startOfDay();
        $payableDueDate = $asOf->copy()->addDays(5)->toDateString();
        $chequeDueDate = $asOf->copy()->addDays(8)->toDateString();
        $account = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'حساب چک‌های پیش‌بینی',
                'type' => 'bank',
                'currency' => 'USD',
                'branch_id' => $branch->getKey(),
            ],
        );

        $payableId = (int) DB::table('financial_payables')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'supplier_party_id' => null,
            'purchase_order_id' => null,
            'purchase_receipt_id' => null,
            'payroll_slip_id' => null,
            'journal_entry_id' => null,
            'document_number' => 'AP-FORECAST-CHEQUE-001',
            'issue_date' => $asOf->toDateString(),
            'due_date' => $payableDueDate,
            'currency' => 'USD',
            'exchange_rate' => null,
            'total_amount' => '120.0000',
            'base_total' => '120.0000',
            'paid_amount' => '0.0000',
            'status' => 'open',
            'idempotency_key' => 'cashflow-payable-cheque-001',
            'payload_hash' => hash('sha256', 'cashflow-payable-cheque-001'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('financial_cheques')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_book_id' => null,
            'financial_account_id' => $account->getKey(),
            'payable_id' => $payableId,
            'receivable_id' => null,
            'direction' => 'outgoing',
            'cheque_number' => 'OUT-FORECAST-COVERAGE-001',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'تأمین‌کننده پیش‌بینی',
            'amount' => '120.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.0000',
            'issue_date' => $asOf->toDateString(),
            'due_date' => $chequeDueDate,
            'status' => 'issued',
            'reference' => null,
            'note' => null,
            'idempotency_key' => 'cashflow-cheque-coverage-001',
            'payload_hash' => hash('sha256', 'cashflow-cheque-coverage-001'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $forecast = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
        )['cashFlowForecast'];

        $payableDateRow = collect($forecast['rows'])->firstWhere('date', $payableDueDate);
        $chequeDateRow = collect($forecast['rows'])->firstWhere('date', $chequeDueDate);
        $usdTotal = collect($forecast['currencyTotals'])->firstWhere('currency', 'USD');

        $this->assertNull($payableDateRow, 'A fully cheque-covered payable must not be counted again on its invoice due date.');
        $this->assertNotNull($chequeDateRow);
        $this->assertSame('120.0000', $chequeDateRow['outgoing']);
        $this->assertSame(1, $chequeDateRow['chequeCount']);
        $this->assertNotNull($usdTotal);
        $this->assertSame('120.0000', $usdTotal['outgoing']);
        $this->assertSame('no_automatic_fx_conversion', $forecast['currencyPolicy']);
    }

    public function test_cash_flow_forecast_warns_when_an_open_cheque_makes_projected_bank_balance_negative(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFinancialWorkspace();

        $bankAccount = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'حساب بانکی پیش‌بینی کسری',
                'type' => 'bank',
                'currency' => 'USD',
                'branch_id' => $branch->getKey(),
            ],
        );
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'افزایش موجودی بانکی',
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $bankAccount, $incomeCategory, $branch),
                'amount' => '5.0000',
                'idempotency_key' => 'negative-forecast-opening-0001',
            ],
        );

        DB::table('financial_cheques')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_book_id' => null,
            'financial_account_id' => $bankAccount->getKey(),
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'outgoing',
            'cheque_number' => 'OUT-NEGATIVE-FORECAST-001',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'ذی‌نفع پرداخت',
            'amount' => '10.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.0000',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(2)->toDateString(),
            'status' => 'issued',
            'reference' => null,
            'note' => null,
            'idempotency_key' => 'negative-forecast-cheque-0001',
            'payload_hash' => hash('sha256', 'negative-forecast-cheque-0001'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $forecast = app(FinancialDocumentService::class)->analytics(
            $workspace->getKey(),
            $owner,
        )['cashFlowForecast'];

        $negativeRow = collect($forecast['rows'])
            ->first(fn (array $row): bool => $row['currency'] === 'USD'
                && $row['projectedBankBalance'] !== null
                && $row['projectedBankBalance'] === '-5.0000');

        $this->assertNotNull($negativeRow);
        $this->assertTrue(collect($forecast['issues'])
            ->contains(fn (array $issue): bool => $issue['type'] === 'negative_projected_bank_balance'
                && $issue['documentNumber'] === $negativeRow['date']
                && $issue['currency'] === 'USD'));
        $this->assertTrue(collect($forecast['issues'])
            ->contains(fn (array $issue): bool => $issue['type'] === 'unlinked_cheque'
                && $issue['documentNumber'] === 'OUT-NEGATIVE-FORECAST-001'));
    }

    public function test_cash_flow_forecast_export_is_a_private_utf8_csv(): void
    {
        [$owner, , $workspace] = $this->createFinancialWorkspace();

        $response = $this->actingAs($owner)
            ->get(route('workspaces.financial-analytics.cash-flow.export', $workspace));

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('cache-control', 'no-store, private')
            ->assertHeader('x-content-type-options', 'nosniff');

        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('row_type', $csv);
        $this->assertStringContainsString('opening_bank_balance', $csv);
        $this->assertStringContainsString('projected_bank_balance', $csv);
        $this->assertStringContainsString('source_examples_max_10', $csv);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: FinancialAccount}
     */


    public function test_financial_analytics_compares_multiple_currencies_without_implicit_conversion(): void
    {
        [$owner, $tenant, $workspace, $branch, $usdAccount] = $this->createFinancialWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
                'timezone' => 'UTC',
            ]);

        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.1000',
            'effective_on' => '2026-02-01',
            'source' => 'manual',
            'source_reference' => 'FX-REPORT-TEST-2026-02',
        ]);

        $eurAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب ارزی گزارش',
            'type' => 'bank',
            'currency' => 'EUR',
            'branch_id' => $branch->getKey(),
        ]);
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد چندارزی',
        );
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه چندارزی',
        );
        $record = app(RecordFinancialTransaction::class);

        $entries = [
            ['USD', $usdAccount, 'income', '10.0000', '2026-02-01 10:00:00'],
            ['USD', $usdAccount, 'expense', '4.0000', '2026-02-01 11:00:00'],
            ['USD', $usdAccount, 'income', '20.0000', '2026-02-02 10:00:00'],
            ['USD', $usdAccount, 'expense', '5.0000', '2026-02-02 11:00:00'],
            ['EUR', $eurAccount, 'income', '100.0000', '2026-02-01 12:00:00'],
            ['EUR', $eurAccount, 'expense', '20.0000', '2026-02-01 13:00:00'],
            ['EUR', $eurAccount, 'income', '200.0000', '2026-02-02 12:00:00'],
            ['EUR', $eurAccount, 'expense', '30.0000', '2026-02-02 13:00:00'],
        ];

        foreach ($entries as $index => [$currency, $account, $type, $amount, $occurredAt]) {
            $record->execute(
                $workspace,
                $owner,
                [
                    ...$this->transactionData(
                        $type,
                        $account,
                        $type === 'income' ? $incomeCategory : $expenseCategory,
                        $branch,
                    ),
                    'amount' => $amount,
                    'occurred_at' => $occurredAt,
                    'idempotency_key' => 'financial-multicurrency-report-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                ],
            );
        }

        $analytics = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
            [
                'from' => '2026-02-02',
                'to' => '2026-02-02',
            ],
        );

        $comparison = $analytics['profitLoss']['comparison'];
        $this->assertNotNull($comparison);
        $this->assertSame('2026-02-01', $comparison['from']);
        $this->assertSame('2026-02-01', $comparison['to']);
        $this->assertSame(1, $comparison['periodDays']);
        $this->assertSame(
            ['EUR', 'USD'],
            array_column($comparison['byCurrency'], 'currency'),
        );

        $eur = collect($comparison['byCurrency'])->firstWhere('currency', 'EUR');
        $usd = collect($comparison['byCurrency'])->firstWhere('currency', 'USD');

        $this->assertSame('100.0000', $eur['previousIncome']);
        $this->assertSame('200.0000', $eur['currentIncome']);
        $this->assertSame('20.0000', $eur['previousExpense']);
        $this->assertSame('30.0000', $eur['currentExpense']);
        $this->assertSame('80.0000', $eur['previousNet']);
        $this->assertSame('170.0000', $eur['currentNet']);
        $this->assertSame('90.0000', $eur['netChange']);

        $this->assertSame('10.0000', $usd['previousIncome']);
        $this->assertSame('20.0000', $usd['currentIncome']);
        $this->assertSame('4.0000', $usd['previousExpense']);
        $this->assertSame('5.0000', $usd['currentExpense']);
        $this->assertSame('6.0000', $usd['previousNet']);
        $this->assertSame('15.0000', $usd['currentNet']);
        $this->assertSame('9.0000', $usd['netChange']);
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
            ['name' => 'کسب‌وکار گزارش'],
            [
                'name' => 'سازمان گزارش',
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
                'name' => 'شعبه گزارش',
                'code' => 'REPORT',
                'is_main' => true,
            ],
        );

        $account = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق گزارش',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->id,
            ],
        );

        return [$owner, $tenant, $workspace, $branch, $account];
    }

    private function createLegacyEntry(
        Workspace $workspace,
        User $owner,
        FinancialAccount $account,
        FinancialCategory $category,
        Branch $branch,
        string $currency,
        string $amount,
        string $key,
    ): LedgerEntry {
        app(ChartOfAccounts::class)->ensure($workspace, $owner);
        $cashChartId = app(ChartOfAccounts::class)->idForFinancialAccount(
            (int) $workspace->tenant_id,
            (int) $workspace->getKey(),
            (int) $account->getKey(),
        );
        $categoryChartId = app(ChartOfAccounts::class)->idForFinancialCategory(
            (int) $workspace->tenant_id,
            (int) $workspace->getKey(),
            (int) $category->getKey(),
        );
        $occurredAt = now()->subDay()->setTime(12, 0)->toDateTimeString();
        $idempotencyKey = hash('sha256', $key);
        $entryId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'type' => 'income',
            'amount' => $amount,
            'currency' => strtoupper($currency),
            'base_currency' => null,
            'exchange_rate' => null,
            'base_amount' => null,
            'description' => 'ثبت تاریخی بدون Snapshot نرخ ارز',
            'occurred_at' => $occurredAt,
            'created_by' => $owner->getKey(),
            'reversal_of_id' => null,
            'idempotency_key' => $idempotencyKey,
            'idempotency_hash' => hash('sha256', $idempotencyKey),
            'created_at' => $occurredAt,
            'updated_at' => $occurredAt,
        ]);
        DB::table('ledger_lines')->insert([
            [
                'tenant_id' => $workspace->tenant_id,
                'workspace_id' => $workspace->getKey(),
                'ledger_entry_id' => $entryId,
                'financial_account_id' => $account->getKey(),
                'category_id' => null,
                'cost_center_id' => null,
                'chart_account_id' => $cashChartId,
                'line_number' => 1,
                'side' => 'debit',
                'amount' => $amount,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ],
            [
                'tenant_id' => $workspace->tenant_id,
                'workspace_id' => $workspace->getKey(),
                'ledger_entry_id' => $entryId,
                'financial_account_id' => null,
                'category_id' => $category->getKey(),
                'cost_center_id' => null,
                'chart_account_id' => $categoryChartId,
                'line_number' => 2,
                'side' => 'credit',
                'amount' => $amount,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ],
        ]);

        return LedgerEntry::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($entryId)
            ->firstOrFail();
    }

    private function transactionData(
        string $type,
        FinancialAccount $account,
        FinancialCategory $category,
        Branch $branch,
    ): array {
        return [
            'type' => $type,
            'amount' => '25.0000',
            'currency' => $account->currency,
            'financial_account_id' => $account->id,
            'destination_account_id' => null,
            'category_id' => $category->id,
            'cost_center_id' => null,
            'branch_id' => $branch->id,
            'description' => 'گزارش آزمایشی',
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ];
    }
}
