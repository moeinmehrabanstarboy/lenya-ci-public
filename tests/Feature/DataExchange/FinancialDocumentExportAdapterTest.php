<?php

namespace Tests\Feature\DataExchange;

use Carbon\CarbonImmutable;
use App\Models\Plan;
use App\Models\User;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\DataExchange\ImportAdapterRegistry;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Operations\SharedOperationsService;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;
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
        $this->assertArrayHasKey('credited_amount', $catalog['financial_receivables']['columns']);
    }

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
        $this->assertSame('1200.0000', Decimal::add('0.0000', (string) $branchRows[0]['target_amount']));
        $this->assertSame((string) $branch->code, $branchRows[0]['branch_code']);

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
    public function test_export_service_persists_only_supported_financial_filters_and_normalizes_values(): void
    {
        Bus::fake();

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Export filter workspace'],
            ['name' => 'Export filter organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $budgetExportId = app(DataExportService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'financial_budgets',
            'csv',
            [
                'from' => '2026-01-01',
                'is_active' => 'false',
                'currency' => 'eur',
                'category_name' => 'هزینه جاری',
                'type' => 'income',
                'unknown_filter' => 'must-not-persist',
            ],
            [],
            'financial-budget-filter-export-0001',
        );

        $budgetFilters = json_decode(
            (string) DB::table('data_exports')->where('id', $budgetExportId)->value('filters'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('2026-01-01', $budgetFilters['from']);
        $this->assertFalse($budgetFilters['is_active']);
        $this->assertSame('EUR', $budgetFilters['currency']);
        $this->assertSame('هزینه جاری', $budgetFilters['category_name']);
        $this->assertArrayNotHasKey('type', $budgetFilters);
        $this->assertArrayNotHasKey('unknown_filter', $budgetFilters);

        $categoryExportId = app(DataExportService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'financial_categories',
            'csv',
            [
                'type' => 'income',
                'is_active' => false,
                'currency' => 'EUR',
            ],
            [],
            'financial-category-filter-export-0001',
        );

        $categoryFilters = json_decode(
            (string) DB::table('data_exports')->where('id', $categoryExportId)->value('filters'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $this->assertSame('income', $categoryFilters['type']);
        $this->assertFalse($categoryFilters['is_active']);
        $this->assertArrayNotHasKey('currency', $categoryFilters);

        try {
            app(DataExportService::class)->create(
                (int) $workspace->getKey(),
                $owner,
                'financial_budgets',
                'csv',
                ['is_active' => 'not-a-boolean'],
                [],
                'financial-budget-filter-export-0002',
            );
            $this->fail('Invalid boolean export filters must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('is_active', $exception->errors());
        }
    }

    public function test_financial_budget_import_creates_approved_policy_and_skips_overlapping_periods(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Budget import workspace'],
            ['name' => 'Budget import organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه بودجه واردشده',
            'code' => 'BUDGET-IMPORT-01',
            'is_main' => true,
        ]);
        app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه نگهداری واردشده',
        );

        $adapter = app(ImportAdapterRegistry::class)->get('financial_budgets');
        $this->assertArrayHasKey('financial_budgets', app(ImportAdapterRegistry::class)->catalog());

        $row = [
            'name' => 'بودجه نگهداری سالانه',
            'category_name' => 'هزینه نگهداری واردشده',
            'branch_code' => (string) $branch->code,
            'currency' => 'EUR',
            'target_amount' => '1800.0000',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ];
        $this->assertSame([], $adapter->validateRow(
            $row,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        ));

        $result = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'reject',
            'financial-budget-import-row-0001',
        );
        $this->assertSame('imported', $result['status']);
        $budgetId = (int) $result['resource_id'];

        $this->assertDatabaseHas('financial_budgets', [
            'id' => $budgetId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => 'بودجه نگهداری سالانه',
            'currency' => 'EUR',
            'is_active' => 1,
        ]);
        $importedBudget = DB::table('financial_budgets')->where('id', $budgetId)->firstOrFail();
        $this->assertSame('1800.0000', Decimal::add('0.0000', (string) $importedBudget->target_amount));
        $this->assertSame('2026-01-01', CarbonImmutable::parse($importedBudget->starts_on)->toDateString());
        $this->assertSame('2026-12-31', CarbonImmutable::parse($importedBudget->ends_on)->toDateString());

        // The Dry Run lookup may be stale. The application path must find the
        // overlap again, even if the caller passes no duplicate snapshot.
        $replay = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            [...$row, 'name' => 'داده با نام متفاوت'],
            null,
            'skip',
            'financial-budget-import-row-0002',
        );
        $this->assertSame('skipped', $replay['status']);
        $this->assertSame($budgetId, (int) $replay['resource_id']);

        $rejectedUpdate = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            [...$row, 'target_amount' => '1900.0000'],
            null,
            'update',
            'financial-budget-import-row-0003',
        );
        $this->assertSame('rejected', $rejectedUpdate['status']);

        $invalid = $adapter->validateRow([
            ...$row,
            'starts_on' => '2026-02-31',
            'ends_on' => '2026-01-01',
            'target_amount' => '0',
            'branch_code' => 'NO-SUCH-BRANCH',
        ], (int) $tenant->getKey(), (int) $workspace->getKey());
        $this->assertArrayHasKey('starts_on', $invalid);
        $this->assertArrayHasKey('target_amount', $invalid);
        $this->assertArrayHasKey('branch_code', $invalid);
        $this->assertSame(1, DB::table('financial_budgets')->where('id', $budgetId)->count());
    }

    public function test_receivables_export_subtracts_applied_customer_credit_notes_from_balance(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Receivable credit export workspace'],
            ['name' => 'Receivable credit export organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری خروجی دریافتنی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ar-credit-export-product-01',
            'sku' => 'AR-CREDIT-EXPORT-01',
            'name' => 'کالای خروجی دریافتنی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'AR-CREDIT-EXPORT-WH',
            'name' => 'انبار خروجی دریافتنی',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'ar-credit-export-stock',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'ar-credit-export-sale',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);
        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        $operations->returnSale($workspace->getKey(), $saleId, $owner, [
            'idempotency_key' => 'ar-credit-export-return-0001',
            'reason' => 'صدور اعتبار برای آزمون خروجی',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);

        $adapter = app(ExportAdapterRegistry::class)->get('financial_receivables');
        $rows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));

        $this->assertCount(1, $rows);
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $rows[0]['total_amount']));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $rows[0]['received_amount']));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $rows[0]['credited_amount']));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $rows[0]['remaining_amount']));
        $this->assertSame('USD', $rows[0]['base_currency']);
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $rows[0]['base_remaining_amount']));
    }

}
