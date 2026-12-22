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
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\CloseFinancialAccountingPeriod;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FinancialAccountingPeriodCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_balanced_period_close_persists_immutable_currency_snapshot_and_supports_exact_replay(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد دوره',
        );
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه دوره',
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $account, $incomeCategory, $branch, '100.0000'),
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('expense', $account, $expenseCategory, $branch, '40.0000'),
        );

        $periodStart = now()->subDays(2)->toDateString();
        $periodEnd = now()->toDateString();
        $data = [
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'idempotency_key' => 'accounting-close-test-0001',
        ];

        $service = app(CloseFinancialAccountingPeriod::class);
        $closureId = $service->execute($workspace, $owner, $data);
        $replayId = $service->execute($workspace, $owner, $data);

        $this->assertSame($closureId, $replayId);
        $closure = DB::table('financial_accounting_period_closures')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $closureId)
            ->first();

        $this->assertNotNull($closure);
        $this->assertSame($periodStart, $closure->period_start);
        $this->assertSame($periodEnd, $closure->period_end);
        $this->assertSame(2, (int) $closure->entry_count);
        $this->assertSame(4, (int) $closure->line_count);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $closure->snapshot_hash);

        $currencyTotals = json_decode((string) $closure->currency_totals, true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $currencyTotals);
        $this->assertSame('USD', $currencyTotals[0]['currency']);
        $this->assertSame('140.0000', $currencyTotals[0]['debit_total']);
        $this->assertSame('140.0000', $currencyTotals[0]['credit_total']);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.accounting_period.closed',
            'subject_type' => 'financial_accounting_period_closure',
            'subject_id' => $closureId,
            'actor_user_id' => $owner->getKey(),
        ]);

        try {
            DB::table('financial_accounting_period_closures')
                ->where('id', $closureId)
                ->update(['period_end' => now()->addDay()->toDateString()]);
            $this->fail('Accounting period snapshots must reject updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_accounting_period_closures', [
                'id' => $closureId,
                'period_end' => $periodEnd,
            ]);
        }

        try {
            DB::table('financial_accounting_period_closures')
                ->where('id', $closureId)
                ->delete();
            $this->fail('Accounting period snapshots must reject deletes.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_accounting_period_closures', ['id' => $closureId]);
        }
    }

    public function test_closed_period_rejects_backdated_transactions_journals_and_reversals(): void
    {
        [$owner, , $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد برگشت',
        );
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه ژورنال',
        );

        $occurredAt = now()->subDay()->toDateTimeString();
        $original = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $incomeCategory, $branch, '25.0000'),
                'occurred_at' => $occurredAt,
            ],
        );

        $periodStart = now()->subDays(2)->toDateString();
        $periodEnd = now()->toDateString();
        app(CloseFinancialAccountingPeriod::class)->execute($workspace, $owner, [
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'idempotency_key' => 'accounting-close-test-0002',
        ]);

        $entryCount = DB::table('ledger_entries')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            app(RecordFinancialTransaction::class)->execute(
                $workspace,
                $owner,
                [
                    ...$this->transactionData('income', $account, $incomeCategory, $branch, '5.0000'),
                    'occurred_at' => $occurredAt,
                ],
            );
            $this->fail('A transaction backdated into a closed period must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('occurred_at', $exception->errors());
        }

        app(ChartOfAccounts::class)->ensure($workspace, $owner);
        $cashChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->firstOrFail();
        $expenseChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_category_id', $expenseCategory->getKey())
            ->firstOrFail();

        try {
            app(PostFinancialJournalEntry::class)->execute($workspace, $owner, [
                'currency' => 'USD',
                'branch_id' => $branch->getKey(),
                'occurred_at' => $occurredAt,
                'description' => 'ثبت ژورنال در دوره بسته',
                'idempotency_key' => 'accounting-journal-test-0001',
                'lines' => [
                    ['chart_account_id' => $expenseChart->id, 'side' => 'debit', 'amount' => '5.0000'],
                    ['chart_account_id' => $cashChart->id, 'side' => 'credit', 'amount' => '5.0000'],
                ],
            ]);
            $this->fail('A journal posting backdated into a closed period must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('occurred_at', $exception->errors());
        }

        try {
            app(ReverseFinancialTransaction::class)->execute($workspace, $original, $owner, 'برگشت در دوره بسته');
            $this->fail('A reversal dated inside a closed accounting period must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('occurred_at', $exception->errors());
        }

        $this->assertSame(
            $entryCount,
            DB::table('ledger_entries')
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $original->getKey(),
        ]);
    }

    public function test_overlapping_accounting_periods_and_unbalanced_legacy_entries_cannot_be_closed(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد کنترل دوره',
        );
        $entry = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $account, $category, $branch, '10.0000'),
        );

        $start = now()->subDays(2)->toDateString();
        $end = now()->toDateString();
        $service = app(CloseFinancialAccountingPeriod::class);
        $service->execute($workspace, $owner, [
            'period_start' => $start,
            'period_end' => $end,
            'idempotency_key' => 'accounting-close-test-0003',
        ]);

        try {
            $service->execute($workspace, $owner, [
                'period_start' => now()->subDay()->toDateString(),
                'period_end' => now()->addDay()->toDateString(),
                'idempotency_key' => 'accounting-close-test-0004',
            ]);
            $this->fail('Overlapping accounting closures must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period_start', $exception->errors());
        }

        $outsidePeriod = now()->addDays(3)->utc()->toDateTimeString();
        $badEntryId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'type' => 'journal',
            'amount' => '15.0000',
            'currency' => 'USD',
            'base_currency' => 'USD',
            'exchange_rate' => '1.0000',
            'base_amount' => '15.0000',
            'description' => 'legacy unbalanced journal test',
            'occurred_at' => $outsidePeriod,
            'created_by' => $owner->getKey(),
            'reversal_of_id' => null,
            'idempotency_key' => hash('sha256', 'unbalanced-period-journal'),
            'idempotency_hash' => hash('sha256', 'unbalanced-period-journal-payload'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('ledger_lines')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $badEntryId,
            'financial_account_id' => $account->getKey(),
            'category_id' => null,
            'cost_center_id' => null,
            'chart_account_id' => null,
            'line_number' => 1,
            'side' => 'debit',
            'amount' => '15.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $service->execute($workspace, $owner, [
                'period_start' => now()->addDays(2)->toDateString(),
                'period_end' => now()->addDays(4)->toDateString(),
                'idempotency_key' => 'accounting-close-test-0005',
            ]);
            $this->fail('Unbalanced legacy ledger entries must prevent period closure.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period_end', $exception->errors());
        }

        $this->assertDatabaseHas('ledger_entries', [
            'id' => $entry->getKey(),
            'tenant_id' => $tenant->getKey(),
        ]);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: FinancialAccount}
     */
    private function createFinancialWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری بستن دوره'],
            ['name' => 'سازمان بستن دوره', 'business_type' => 'retail'],
        );
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'timezone' => 'UTC']);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوره حسابداری',
            'code' => 'PERIOD',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق دوره حسابداری',
            'type' => 'cash',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace, $branch, $account];
    }

    private function transactionData(
        string $type,
        FinancialAccount $account,
        FinancialCategory $category,
        Branch $branch,
        string $amount,
    ): array {
        return [
            'type' => $type,
            'amount' => $amount,
            'currency' => $account->currency,
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'داده آزمایشی دوره حسابداری',
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->subDay()->toDateTimeString(),
        ];
    }
}
