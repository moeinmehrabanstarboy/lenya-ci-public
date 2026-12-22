<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\User;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FinancialDocumentExportAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_payables_and_receivables_are_registered_as_finance_only_exports(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Financial export catalog'],
            ['name' => 'Financial export organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $catalog = app(DataExportService::class)->resourceCatalog();

        $this->assertArrayHasKey('financial_payables', $catalog);
        $this->assertArrayHasKey('financial_receivables', $catalog);
        $this->assertSame('finance.view', $catalog['financial_payables']['permission']);
        $this->assertSame('finance.view', $catalog['financial_receivables']['permission']);
        $this->assertArrayHasKey('remaining_amount', $catalog['financial_payables']['columns']);
        $this->assertArrayHasKey('due_date', $catalog['financial_receivables']['columns']);
    public function test_financial_budgets_export_is_finance_only_and_obeys_branch_and_date_filters(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Budget export workspace'],
            ['name' => 'Budget export organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'بودجه شعبه',
            'code' => 'BUDGET-01',
            'is_main' => true,
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه عملیاتی بودجه',
        );

        $service = app(CreateFinancialBudget::class);
        $workspaceBudget = $service->execute($workspace, $owner, [
            'category_id' => $category->getKey(),
            'branch_id' => null,
            'name' => 'بودجه عمومی',
            'target_amount' => '2500.0000',
            'currency' => 'EUR',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);
        $branchBudget = $service->execute($workspace, $owner, [
            'category_id' => $category->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => 'بودجه شعبه اصلی',
            'target_amount' => '1200.0000',
            'currency' => 'EUR',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);

        $catalog = app(DataExportService::class)->resourceCatalog();
        $this->assertArrayHasKey('financial_budgets', $catalog);
        $this->assertSame('finance.view', $catalog['financial_budgets']['permission']);
        $this->assertArrayHasKey('target_amount', $catalog['financial_budgets']['columns']);

        $adapter = app(ExportAdapterRegistry::class)->get('financial_budgets');
        $allRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));
        $this->assertCount(2, $allRows);

        $branchRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            ['branch_id' => (string) $branch->getKey(), 'from' => '2026-06-01', 'to' => '2026-06-30'],
            [(int) $branch->getKey()],
        ));
        $this->assertCount(1, $branchRows);
        $this->assertSame('بودجه شعبه اصلی', $branchRows[0]['name']);
        $this->assertSame('EUR', $branchRows[0]['currency']);
        $this->assertSame('1200.0000', $branchRows[0]['target_amount']);
        $this->assertSame('BUDGET-01', $branchRows[0]['branch_code']);

        $noBranchRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [],
        ));
        $this->assertCount(0, $noBranchRows);

        $outOfPeriod = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            ['from' => '2027-01-01'],
            null,
        ));
        $this->assertCount(0, $outOfPeriod);
        $this->assertNotSame((int) $workspaceBudget->getKey(), (int) $branchBudget->getKey());
    }
    }
}
