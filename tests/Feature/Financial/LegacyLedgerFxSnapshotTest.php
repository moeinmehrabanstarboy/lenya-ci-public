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
use App\Services\Financial\CloseFinancialAccountingPeriod;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Financial\ListLegacyLedgerFxEntries;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\RecordLegacyLedgerFxSnapshot;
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

final class LegacyLedgerFxSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_fx_snapshot_is_append_only_idempotent_and_used_for_reversal_reporting(): void
    {
        [$owner, $tenant, $workspace, $branch, $account, $category, $rateId] = $this->createLegacyForeignIncome();
        $entry = $this->createLegacyEntry($workspace, $owner, $account, $category, $branch, '100.0000');

        $pending = app(ListLegacyLedgerFxEntries::class)->pageData($workspace, $owner);
        $this->assertCount(1, $pending['entries']);
        $this->assertSame($entry->getKey(), $pending['entries'][0]['id']);
        $this->assertSame($rateId, $pending['entries'][0]['suggestedRateId']);

        $service = app(RecordLegacyLedgerFxSnapshot::class);
        $snapshotId = $service->execute(
            $workspace,
            $entry,
            $owner,
            $rateId,
            'تکمیل نرخ تاریخی براساس مرجع ثبت‌شده',
            'legacy-fx-snapshot-entry-0001',
        );

        $this->assertDatabaseHas('financial_legacy_ledger_fx_snapshots', [
            'id' => $snapshotId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $entry->getKey(),
            'source_exchange_rate_id' => $rateId,
            'base_currency' => 'USD',
            'quote_currency' => 'EUR',
            'exchange_rate' => '1.2500',
            'base_amount' => '125.0000',
            'source_effective_on' => '2026-12-01',
            'source_revision' => 1,
            'recorded_by' => $owner->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.legacy_fx_snapshot.recorded',
            'subject_type' => 'financial_legacy_ledger_fx_snapshot',
            'subject_id' => $snapshotId,
            'actor_user_id' => $owner->getKey(),
        ]);

        // The posted source ledger row itself remains byte-for-byte unchanged
        // in its FX fields; only the companion snapshot is appended.
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $entry->getKey(),
            'currency' => 'EUR',
            'base_currency' => null,
            'exchange_rate' => null,
            'base_amount' => null,
        ]);
        $pendingAfterSnapshot = app(ListLegacyLedgerFxEntries::class)->pageData($workspace, $owner);
        $this->assertSame([], $pendingAfterSnapshot['entries']);

        $report = app(BuildFinancialReport::class)->execute($workspace, $owner, []);
        $baseSummary = collect($report['baseSummaries'])->firstWhere('baseCurrency', 'USD');
        $this->assertNotNull($baseSummary);
        $this->assertSame('125.0000', $baseSummary['incomeTotal']);
        $this->assertSame(0, $baseSummary['missingConversionCount']);
        $this->assertSame(0, $baseSummary['assumedBaseCurrencyCount']);

        $replay = $service->execute(
            $workspace,
            $entry,
            $owner,
            $rateId,
            'تکمیل نرخ تاریخی براساس مرجع ثبت‌شده',
            'legacy-fx-snapshot-entry-0001',
        );
        $this->assertSame($snapshotId, $replay);
        $this->assertSame(1, DB::table('financial_legacy_ledger_fx_snapshots')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $entry->getKey())
            ->count());

        try {
            $service->execute(
                $workspace,
                $entry,
                $owner,
                $rateId,
                'دلیل متفاوت برای Snapshot موجود',
                'legacy-fx-snapshot-entry-0002',
            );
            $this->fail('A posted legacy FX snapshot cannot be replaced with a different payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        try {
            DB::table('financial_legacy_ledger_fx_snapshots')
                ->where('id', $snapshotId)
                ->update(['base_amount' => '999.0000']);
            $this->fail('Legacy FX snapshot rows must reject direct updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_legacy_ledger_fx_snapshots', [
                'id' => $snapshotId,
                'base_amount' => '125.0000',
            ]);
        }

        try {
            DB::table('financial_legacy_ledger_fx_snapshots')
                ->where('id', $snapshotId)
                ->delete();
            $this->fail('Legacy FX snapshot rows must reject direct deletes.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_legacy_ledger_fx_snapshots', [
                'id' => $snapshotId,
            ]);
        }

        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $entry,
            $owner,
            'برگشت در دوره باز جاری',
        );
        $reversedReport = app(BuildFinancialReport::class)->execute($workspace, $owner, []);
        $reversedBaseSummary = collect($reversedReport['baseSummaries'])->firstWhere('baseCurrency', 'USD');

        $this->assertNotNull($reversedBaseSummary);
        $this->assertSame('0.0000', $reversedBaseSummary['incomeTotal']);
        $this->assertSame(0, $reversedBaseSummary['missingConversionCount']);
        $this->assertSame(1, DB::table('financial_legacy_ledger_fx_snapshots')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $entry->getKey())
            ->count());
    }

    public function test_legacy_fx_review_backlog_is_paginated_without_skipping_rows(): void
    {
        [$owner, , $workspace, $branch, $account, $category] = $this->createLegacyForeignIncome();

        for ($index = 0; $index < 201; $index++) {
            $this->createLegacyEntry(
                $workspace,
                $owner,
                $account,
                $category,
                $branch,
                '1.0000',
            );
        }

        $service = app(ListLegacyLedgerFxEntries::class);
        $firstPage = $service->pageData($workspace, $owner);
        $secondPage = $service->pageData($workspace, $owner, 2);

        $this->assertCount(200, $firstPage['entries']);
        $this->assertTrue($firstPage['hasMore']);
        $this->assertSame(1, $firstPage['page']);
        $this->assertCount(1, $secondPage['entries']);
        $this->assertFalse($secondPage['hasMore']);
        $this->assertSame(2, $secondPage['page']);
        $this->assertNotSame(
            $firstPage['entries'][199]['id'],
            $secondPage['entries'][0]['id'],
        );
    }

    public function test_legacy_fx_snapshot_rejects_closed_period_and_non_legacy_or_wrong_currency_rows(): void
    {
        [$owner, $tenant, $workspace, $branch, $account, $category, $rateId] = $this->createLegacyForeignIncome();
        $entry = $this->createLegacyEntry($workspace, $owner, $account, $category, $branch, '40.0000');

        app(CloseFinancialAccountingPeriod::class)->execute($workspace, $owner, [
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-01',
            'idempotency_key' => 'legacy-fx-close-before-snapshot-0001',
        ]);

        try {
            app(RecordLegacyLedgerFxSnapshot::class)->execute(
                $workspace,
                $entry,
                $owner,
                $rateId,
                'تکمیل نرخ در دوره بسته',
                'legacy-fx-closed-period-0001',
            );
            $this->fail('A legacy entry inside a closed accounting period must not be restated.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('financial_legacy_ledger_fx_snapshots', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $entry->getKey(),
        ]);
    }

    public function test_legacy_fx_snapshot_rejects_rate_from_another_workspace_or_wrong_currency_pair(): void
    {
        [$owner, $tenant, $workspace, $branch, $account, $category, $rateId] = $this->createLegacyForeignIncome();
        $entry = $this->createLegacyEntry($workspace, $owner, $account, $category, $branch, '25.0000');

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری نرخ نامعتبر'],
            ['name' => 'سازمان نرخ نامعتبر', 'business_type' => 'retail'],
        );
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $otherWorkspace->getKey())
            ->update(['currency' => 'USD']);
        app(CurrentTenant::class)->set($tenant);
        $otherRate = app(ManageWorkspaceExchangeRates::class)->record($otherWorkspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.3000',
            'effective_on' => '2026-12-01',
            'source' => 'manual',
        ]);

        try {
            app(RecordLegacyLedgerFxSnapshot::class)->execute(
                $workspace,
                $entry,
                $owner,
                $otherRate,
                'نرخ فضای کاری دیگر نباید پذیرفته شود',
                'legacy-fx-wrong-workspace-0001',
            );
            $this->fail('An exchange-rate row from another Workspace must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('source_exchange_rate_id', $exception->errors());
        }

        $gbpRate = app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'GBP',
            'rate' => '1.4000',
            'effective_on' => '2026-12-01',
            'source' => 'manual',
        ]);

        try {
            app(RecordLegacyLedgerFxSnapshot::class)->execute(
                $workspace,
                $entry,
                $owner,
                $gbpRate,
                'ارز نرخ مرجع با ارز ثبت یکسان نیست',
                'legacy-fx-wrong-currency-0001',
            );
            $this->fail('An exchange-rate row with a different quote currency must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('source_exchange_rate_id', $exception->errors());
        }

        $this->assertDatabaseCount('financial_legacy_ledger_fx_snapshots', 0);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: FinancialAccount, 5: FinancialCategory, 6: int}
     */
    private function createLegacyForeignIncome(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری Snapshot ارزی'],
            ['name' => 'سازمان Snapshot ارزی', 'business_type' => 'retail'],
        );
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه Snapshot ارزی',
            'code' => 'LEGACY-FX',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یورویی تاریخی',
            'type' => 'bank',
            'currency' => 'EUR',
            'branch_id' => $branch->getKey(),
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد ارزی تاریخی',
        );
        $rateId = app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.2500',
            'effective_on' => '2026-12-01',
            'source' => 'manual',
        ]);

        return [$owner, $tenant, $workspace, $branch, $account, $category, $rateId];
    }

    private function createLegacyEntry(
        Workspace $workspace,
        User $owner,
        FinancialAccount $account,
        FinancialCategory $category,
        Branch $branch,
        string $amount,
    ): LedgerEntry {
        // Legacy ledger evidence must be born without FX snapshots. Do not
        // create a current immutable posting and then update it to simulate
        // historical data: posted ledger rows may never be changed.
        $chart = app(\App\Services\Financial\ChartOfAccounts::class);
        $chart->ensure($workspace, $owner);
        $cashChartId = $chart->idForFinancialAccount(
            (int) $workspace->tenant_id,
            (int) $workspace->getKey(),
            (int) $account->getKey(),
        );
        $incomeChartId = $chart->idForFinancialCategory(
            (int) $workspace->tenant_id,
            (int) $workspace->getKey(),
            (int) $category->getKey(),
        );

        $timestamp = '2026-12-01 12:00:00';
        $idempotencyKey = hash('sha256', 'legacy-ledger-fixture:'.bin2hex(random_bytes(16)));
        $entryId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'type' => 'income',
            'amount' => $amount,
            'currency' => 'EUR',
            'base_currency' => null,
            'exchange_rate' => null,
            'base_amount' => null,
            'description' => 'ثبت تاریخی برای تکمیل نرخ ارز',
            'occurred_at' => $timestamp,
            'created_by' => $owner->getKey(),
            'reversal_of_id' => null,
            'idempotency_key' => $idempotencyKey,
            'idempotency_hash' => hash('sha256', $idempotencyKey),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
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
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'tenant_id' => $workspace->tenant_id,
                'workspace_id' => $workspace->getKey(),
                'ledger_entry_id' => $entryId,
                'financial_account_id' => null,
                'category_id' => $category->getKey(),
                'cost_center_id' => null,
                'chart_account_id' => $incomeChartId,
                'line_number' => 2,
                'side' => 'credit',
                'amount' => $amount,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ]);

        return LedgerEntry::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($entryId)
            ->firstOrFail();
    }
}
