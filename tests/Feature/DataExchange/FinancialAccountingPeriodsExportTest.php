<?php

namespace Tests\Feature\DataExchange;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\Financial\CloseFinancialAccountingPeriod;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FinancialAccountingPeriodsExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounting_period_export_is_finance_only_workspace_wide_snapshot_data(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد خروجی دوره',
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData($account, $category, $branch),
        );

        app(CloseFinancialAccountingPeriod::class)->execute($workspace, $owner, [
            'period_start' => now()->subDay()->toDateString(),
            'period_end' => now()->subDay()->toDateString(),
            'idempotency_key' => 'accounting-export-close-0001',
        ]);

        $registry = app(ExportAdapterRegistry::class);
        $catalog = $registry->catalog();
        $this->assertArrayHasKey('financial_accounting_periods', $catalog);
        $this->assertSame('finance.view', $catalog['financial_accounting_periods']['permission']);

        $rows = iterator_to_array($registry->get('financial_accounting_periods')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));

        $this->assertCount(1, $rows);
        $this->assertSame(now()->subDay()->toDateString(), $rows[0]['period_start']);
        $this->assertSame('USD', $rows[0]['currency']);
        $this->assertSame('10.0000', $rows[0]['debit_total']);
        $this->assertSame('10.0000', $rows[0]['credit_total']);
        $this->assertArrayHasKey('snapshot_hash', $rows[0]);
        $this->assertArrayNotHasKey('idempotency_key', $rows[0]);
        $this->assertArrayNotHasKey('payload_hash', $rows[0]);
        $this->assertArrayNotHasKey('closed_by', $rows[0]);

        $branchOnlyRows = iterator_to_array($registry->get('financial_accounting_periods')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [(int) $branch->getKey()],
        ));
        $this->assertCount(0, $branchOnlyRows);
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
            ['name' => 'فضای کاری خروجی دوره حسابداری'],
            ['name' => 'سازمان خروجی دوره حسابداری', 'business_type' => 'retail'],
        );

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'timezone' => 'UTC']);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خروجی دوره',
            'code' => 'PERIOD-EXP',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق خروجی دوره',
            'type' => 'cash',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace, $branch, $account];
    }

    private function transactionData(
        FinancialAccount $account,
        FinancialCategory $category,
        Branch $branch,
    ): array {
        return [
            'type' => 'income',
            'amount' => '10.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'ثبت خروجی دوره حسابداری',
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->subDay()->toDateTimeString(),
        ];
    }
}
