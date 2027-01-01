<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\ImportAdapterRegistry;
use App\Services\DataExchange\DataImportService;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FinancialCategoryImportAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_category_import_creates_chart_mapping_and_rechecks_duplicates_at_apply_time(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $registry = app(ImportAdapterRegistry::class);
        $catalog = $registry->catalog();
        $this->assertArrayHasKey('financial_categories', $catalog);

        $adapter = $registry->get('financial_categories');
        $row = [
            'type' => 'income',
            'name' => 'درآمد خدمات واردشده',
            'icon' => 'wallet',
            'color' => '#123abc',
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
            'financial-category-import-row-0001',
        );

        $this->assertSame('imported', $result['status']);
        $categoryId = (int) $result['resource_id'];

        $this->assertDatabaseHas('financial_categories', [
            'id' => $categoryId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'type' => 'income',
            'name' => 'درآمد خدمات واردشده',
            'icon' => 'wallet',
            'color' => '#123ABC',
        ]);
        $this->assertDatabaseHas('financial_chart_accounts', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'financial_category_id' => $categoryId,
            'account_type' => 'income',
        ]);

        // Simulate a stale Dry Run snapshot: no duplicate was passed, but the
        // live Workspace contains the category before this row is applied.
        $replay = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'skip',
            'financial-category-import-row-0002',
        );

        $this->assertSame('skipped', $replay['status']);
        $this->assertSame($categoryId, (int) $replay['resource_id']);
        $this->assertSame(1, DB::table('financial_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'income')
            ->where('name', 'درآمد خدمات واردشده')
            ->count());

        $rejectedUpdate = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'update',
            'financial-category-import-row-0003',
        );

        $this->assertSame('rejected', $rejectedUpdate['status']);
        $this->assertSame(1, DB::table('financial_categories')
            ->where('id', $categoryId)
            ->count());
    }

    public function test_financial_category_export_is_finance_only_workspace_scoped_reference_data(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $importAdapter = app(ImportAdapterRegistry::class)->get('financial_categories');

        $importAdapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            ['type' => 'income', 'name' => 'درآمد صادرات مالی'],
            null,
            'reject',
            'financial-category-export-income-0001',
        );
        $importAdapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            ['type' => 'expense', 'name' => 'هزینه صادرات مالی'],
            null,
            'reject',
            'financial-category-export-expense-0001',
        );

        $exports = app(ExportAdapterRegistry::class);
        $catalog = $exports->catalog();
        $this->assertArrayHasKey('financial_categories', $catalog);
        $this->assertSame('finance.view', $catalog['financial_categories']['permission']);

        $allRows = iterator_to_array($exports->get('financial_categories')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));
        $this->assertCount(2, $allRows);

        $incomeRows = iterator_to_array($exports->get('financial_categories')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            ['type' => 'income'],
            null,
        ));
        $this->assertCount(1, $incomeRows);
        $this->assertSame('income', $incomeRows[0]['type']);

        $branchOnlyRows = iterator_to_array($exports->get('financial_categories')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [999],
        ));
        $this->assertCount(0, $branchOnlyRows);
    }

    public function test_financial_import_sources_require_finance_manage_beyond_operations_manage(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'ورود عملیات بدون دسترسی مالی',
            ['operations.view', 'operations.manage'],
        );
        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'ورود عملیات بدون دسترسی مالی')
            ->firstOrFail();

        $importer = User::factory()->create();
        $tenant->users()->attach($importer->getKey(), ['role' => 'member']);
        $workspace->users()->attach($importer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $role->role_key,
            'status' => 'active',
        ]);

        $dashboard = app(DataImportService::class)->dashboard(
            (int) $workspace->getKey(),
            $importer,
        );
        $this->assertArrayNotHasKey('financial_categories', $dashboard['resources']);
        $this->assertArrayNotHasKey('financial_budgets', $dashboard['resources']);

        try {
            app(DataImportService::class)->upload(
                (int) $workspace->getKey(),
                $importer,
                UploadedFile::fake()->createWithContent(
                    'financial-categories.csv',
                    "type,name\nincome,درآمد غیرمجاز\n",
                ),
                'financial_categories',
                'financial-import-denied-0001',
            );
            $this->fail('operations.manage without finance.manage must not allow financial reference imports.');
        } catch (AuthorizationException) {
            $this->assertSame(0, DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count());
        }
    }

    public function test_financial_category_import_rejects_invalid_type_name_icon_and_color(): void
    {
        [, $tenant, $workspace] = $this->business();
        $adapter = app(ImportAdapterRegistry::class)->get('financial_categories');

        $errors = $adapter->validateRow([
            'type' => 'asset',
            'name' => str_repeat('x', 181),
            'icon' => str_repeat('i', 41),
            'color' => 'red',
        ], (int) $tenant->getKey(), (int) $workspace->getKey());

        $this->assertArrayHasKey('type', $errors);
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('icon', $errors);
        $this->assertArrayHasKey('color', $errors);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ورود دسته مالی'],
            [
                'name' => 'سازمان ورود دسته مالی',
                'business_type' => 'retail',
            ],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}
