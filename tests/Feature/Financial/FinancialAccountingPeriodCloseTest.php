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
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\CloseFinancialAccountingPeriod;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\ManageWorkspaceExchangeRates;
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

        $period = $this->completedPeriod($workspace);
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $incomeCategory, $branch, '0.1000'),
                'occurred_at' => $period['occurred_at'],
            ],
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('expense', $account, $expenseCategory, $branch, '0.3000'),
                'occurred_at' => $period['occurred_at'],
            ],
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $incomeCategory, $branch, '0.2000'),
                'occurred_at' => $period['occurred_at'],
            ],
        );

        $periodStart = $period['start'];
        $periodEnd = $period['end'];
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
        $this->assertSame(3, (int) $closure->entry_count);
        $this->assertSame(6, (int) $closure->line_count);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $closure->snapshot_hash);

        $currencyTotals = json_decode((string) $closure->currency_totals, true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $currencyTotals);
        $this->assertSame('USD', $currencyTotals[0]['currency']);
        $this->assertSame('0.6000', $currencyTotals[0]['debit_total']);
        $this->assertSame('0.6000', $currencyTotals[0]['credit_total']);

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

    public function test_period_snapshot_keeps_currency_totals_separate_instead_of_combining_them(): void
    {
        [$owner, $tenant, $workspace, $branch, $usdAccount] = $this->createFinancialWorkspace();
        $eurAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق یورو برای بستن دوره',
            'type' => 'cash',
            'currency' => 'EUR',
            'branch_id' => $branch->getKey(),
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد چندارزی دوره',
        );
        $period = $this->completedPeriod($workspace);

        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.0800',
            'effective_on' => $period['start'],
            'source' => 'manual',
        ]);

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $usdAccount, $category, $branch, '12.3400'),
                'occurred_at' => $period['occurred_at'],
            ],
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $eurAccount, $category, $branch, '56.7800'),
                'occurred_at' => $period['occurred_at'],
            ],
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $usdAccount, $category, $branch, '7.6600'),
                'occurred_at' => $period['occurred_at'],
            ],
        );

        $closureId = app(CloseFinancialAccountingPeriod::class)->execute($workspace, $owner, [
            'period_start' => $period['start'],
            'period_end' => $period['end'],
            'idempotency_key' => 'accounting-close-multi-currency-0001',
        ]);
        $closure = DB::table('financial_accounting_period_closures')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $closureId)
            ->firstOrFail();

        $currencyTotals = json_decode((string) $closure->currency_totals, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(3, (int) $closure->entry_count);
        $this->assertSame(6, (int) $closure->line_count);
        $this->assertSame(['EUR', 'USD'], array_column($currencyTotals, 'currency'));
        $this->assertSame('56.7800', $currencyTotals[0]['debit_total']);
        $this->assertSame('56.7800', $currencyTotals[0]['credit_total']);
        $this->assertSame(1, $currencyTotals[0]['entry_count']);
        $this->assertSame(2, $currencyTotals[0]['line_count']);
        $this->assertSame(2, $currencyTotals[1]['entry_count']);
        $this->assertSame(4, $currencyTotals[1]['line_count']);
        $this->assertSame('20.0000', $currencyTotals[1]['debit_total']);
        $this->assertSame('20.0000', $currencyTotals[1]['credit_total']);
    }

    public function test_closed_period_rejects_backdated_transactions_journals_and_reversals(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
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

        $period = $this->completedPeriod($workspace);
        $occurredAt = $period['occurred_at'];
        $original = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $incomeCategory, $branch, '25.0000'),
                'occurred_at' => $occurredAt,
            ],
        );

        $periodStart = $period['start'];
        $periodEnd = $period['end'];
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

        $organizationTimezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        Carbon::setTestNow(CarbonImmutable::parse($occurredAt, $organizationTimezone)->utc());

        try {
            app(ReverseFinancialTransaction::class)->execute($workspace, $original, $owner, 'برگشت در دوره بسته');
            $this->fail('A reversal dated inside a closed accounting period must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('occurred_at', $exception->errors());
        } finally {
            Carbon::setTestNow();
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

    public function test_closed_period_allows_a_current_period_reversal_without_changing_the_closure_snapshot(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد اصلاحی دوره',
        );
        $period = $this->completedPeriod($workspace);
        $original = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('income', $account, $category, $branch, '35.0000'),
                'occurred_at' => $period['occurred_at'],
            ],
        );

        $closureId = app(CloseFinancialAccountingPeriod::class)->execute($workspace, $owner, [
            'period_start' => $period['start'],
            'period_end' => $period['end'],
            'idempotency_key' => 'accounting-close-open-period-reversal-0001',
        ]);
        $closureBefore = DB::table('financial_accounting_period_closures')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $closureId)
            ->first();

        $reversal = app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $original,
            $owner,
            'اصلاح سند قدیمی در دوره جاری',
        );

        $this->assertSame('reversal', $reversal->type);
        $this->assertSame($original->getKey(), (int) $reversal->reversal_of_id);
        $this->assertGreaterThan(
            CarbonImmutable::parse($period['end'], $this->organizationTimezone($workspace))->endOfDay()->timestamp,
            CarbonImmutable::parse($reversal->occurred_at, 'UTC')->timestamp,
        );

        $closureAfter = DB::table('financial_accounting_period_closures')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $closureId)
            ->first();

        $this->assertSame($closureBefore->snapshot_hash, $closureAfter->snapshot_hash);
        $this->assertSame((int) $closureBefore->entry_count, (int) $closureAfter->entry_count);
        $this->assertSame((int) $closureBefore->line_count, (int) $closureAfter->line_count);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $original->getKey(),
            'reversal_of_id' => null,
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $reversal->getKey(),
            'reversal_of_id' => $original->getKey(),
        ]);
    }

    public function test_current_and_future_accounting_periods_cannot_be_closed(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $today = CarbonImmutable::now($timezone !== '' ? $timezone : config('app.timezone', 'UTC'))->toDateString();

        foreach ([
            ['period_start' => $today, 'period_end' => $today, 'idempotency_key' => 'accounting-close-current-0001'],
            ['period_start' => CarbonImmutable::parse($today)->addDay()->toDateString(), 'period_end' => CarbonImmutable::parse($today)->addDay()->toDateString(), 'idempotency_key' => 'accounting-close-future-0001'],
        ] as $payload) {
            try {
                app(CloseFinancialAccountingPeriod::class)->execute($workspace, $owner, $payload);
                $this->fail('Current and future accounting periods cannot be closed.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('period_end', $exception->errors());
            }
        }

        $this->assertSame(0, DB::table('financial_accounting_period_closures')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_branch_finance_viewer_cannot_read_workspace_wide_accounting_closure_snapshot(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد محرمانه دوره',
        );
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $account, $category, $branch, '75.0000'),
        );

        $period = $this->completedPeriod($workspace);
        app(CloseFinancialAccountingPeriod::class)->execute($workspace, $owner, [
            'period_start' => $period['start'],
            'period_end' => $period['end'],
            'idempotency_key' => 'accounting-close-branch-privacy-0001',
        ]);

        $viewer = User::factory()->create();
        $tenant->users()->attach($viewer->getKey(), ['role' => 'member']);

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'branch-period-viewer',
            'name' => 'Branch period viewer',
            'permissions' => json_encode(['finance.view', 'reports.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $workspace->users()->attach($viewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'branch-period-viewer',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $viewer->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $viewerPage = app(CloseFinancialAccountingPeriod::class)->pageData($workspace, $viewer);
        $ownerPage = app(CloseFinancialAccountingPeriod::class)->pageData($workspace, $owner);

        $this->assertFalse($viewerPage['canManage']);
        $this->assertSame([], $viewerPage['closures']);
        $this->assertCount(1, $ownerPage['closures']);
        $this->assertSame('75.0000', $ownerPage['closures'][0]['currencyTotals'][0]['debit_total']);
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

        $firstPeriod = $this->completedPeriod($workspace);
        $start = $firstPeriod['start'];
        $end = $firstPeriod['end'];
        $service = app(CloseFinancialAccountingPeriod::class);
        $service->execute($workspace, $owner, [
            'period_start' => $start,
            'period_end' => $end,
            'idempotency_key' => 'accounting-close-test-0003',
        ]);
        $secondPeriod = $this->completedPeriod($workspace);

        try {
            $service->execute($workspace, $owner, [
                'period_start' => $secondPeriod['start'],
                'period_end' => $secondPeriod['end'],
                'idempotency_key' => 'accounting-close-test-0004',
            ]);
            $this->fail('Overlapping accounting closures must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period_start', $exception->errors());
        }

        [$secondOwner, $secondTenant, $secondWorkspace, $secondBranch, $secondAccount] = $this->createFinancialWorkspace();
        $secondPeriod = $this->completedPeriod($secondWorkspace);
        $outsidePeriod = $secondPeriod['occurred_at'];
        $badEntryId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $secondTenant->getKey(),
            'workspace_id' => $secondWorkspace->getKey(),
            'branch_id' => $secondBranch->getKey(),
            'type' => 'journal',
            'amount' => '15.0000',
            'currency' => 'USD',
            'base_currency' => 'USD',
            'exchange_rate' => '1.0000',
            'base_amount' => '15.0000',
            'description' => 'legacy unbalanced journal test',
            'occurred_at' => $outsidePeriod,
            'created_by' => $secondOwner->getKey(),
            'reversal_of_id' => null,
            'idempotency_key' => hash('sha256', 'unbalanced-period-journal'),
            'idempotency_hash' => hash('sha256', 'unbalanced-period-journal-payload'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('ledger_lines')->insert([
            'tenant_id' => $secondTenant->getKey(),
            'workspace_id' => $secondWorkspace->getKey(),
            'ledger_entry_id' => $badEntryId,
            'financial_account_id' => $secondAccount->getKey(),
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
            app(CloseFinancialAccountingPeriod::class)->execute($secondWorkspace, $secondOwner, [
                'period_start' => $secondPeriod['start'],
                'period_end' => $secondPeriod['end'],
                'idempotency_key' => 'accounting-close-test-0005',
            ]);
            $this->fail('Unbalanced legacy ledger entries must prevent period closure.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period_end', $exception->errors());
        }

        $this->assertDatabaseMissing('financial_accounting_period_closures', [
            'tenant_id' => $secondTenant->getKey(),
            'workspace_id' => $secondWorkspace->getKey(),
            'period_start' => $secondPeriod['start'],
            'period_end' => $secondPeriod['end'],
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $badEntryId,
            'tenant_id' => $secondTenant->getKey(),
        ]);
    }

    private function organizationTimezone(Workspace $workspace): string
    {
        return (string) (DB::table('organizations')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone') ?: config('app.timezone', 'UTC'));
    }

    /**
     * @return array{start: string, end: string, occurred_at: string}
     */
    private function completedPeriod(Workspace $workspace): array
    {
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');

        $localNow = CarbonImmutable::now($timezone !== '' ? $timezone : config('app.timezone', 'UTC'));
        $periodEnd = $localNow->subDay();

        return [
            'start' => $localNow->subDays(2)->toDateString(),
            'end' => $periodEnd->toDateString(),
            'occurred_at' => $periodEnd->setTime(12, 0)->toDateTimeString(),
        ];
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
            ['name' => 'سازمان بستن دوره', 'business_type' => 'retail', 'currency' => 'USD'],
        );

        // Newer subscription flows use explicit retained-workspace selections.
        // This fixture opts this Workspace into the active subscription rather
        // than relying on the legacy implicit multi-workspace entitlement.
        $subscription = $tenant->subscription()->firstOrFail();
        DB::table('subscription_workspace_selections')->updateOrInsert(
            [
                'tenant_id' => $tenant->getKey(),
                'subscription_id' => $subscription->getKey(),
                'workspace_id' => $workspace->getKey(),
            ],
            [
                'is_writable' => true,
                'selected_by_user_id' => $owner->getKey(),
                'selected_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه بستن دوره',
            'code' => 'PERIOD',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق بستن دوره',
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
            'description' => 'تراکنش آزمایشی دوره حسابداری',
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => $this->completedPeriod($account->workspace()->firstOrFail())['occurred_at'],
        ];
    }

}
