<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\ImportAdapterRegistry;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\DataExchange\DataImportService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CostCenterImportAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_cost_center_import_creates_workspace_and_branch_scoped_centers_with_generated_codes(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->business();
        $registry = app(ImportAdapterRegistry::class);
        $catalog = $registry->catalog();

        $this->assertArrayHasKey('cost_centers', $catalog);
        $adapter = $registry->get('cost_centers');
        $operations = app(SharedOperationsService::class);

        $workspaceRow = ['name' => 'مرکز هزینه عمومی'];
        $this->assertSame([], $adapter->validateRow(
            $workspaceRow,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        ));

        $workspaceResult = $adapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            $workspaceRow,
            null,
            'reject',
            'cost-center-import-workspace-0001',
        );
        $this->assertSame('imported', $workspaceResult['status']);
        $this->assertDatabaseHas('cost_centers', [
            'id' => $workspaceResult['resource_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'name' => 'مرکز هزینه عمومی',
        ]);
        $this->assertNotEmpty(DB::table('cost_centers')->where('id', $workspaceResult['resource_id'])->value('code'));

        $branchRow = [
            'name' => 'مرکز هزینه شعبه',
            'branch_code' => $branch->code,
        ];
        $this->assertSame([], $adapter->validateRow(
            $branchRow,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        ));

        $branchResult = $adapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            $branchRow,
            null,
            'reject',
            'cost-center-import-branch-0001',
        );
        $this->assertSame('imported', $branchResult['status']);
        $this->assertDatabaseHas('cost_centers', [
            'id' => $branchResult['resource_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => 'مرکز هزینه شعبه',
        ]);

        // Simulate a stale Dry Run snapshot and verify the duplicate is
        // re-read under the Workspace lock at application time.
        $replay = $adapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            $branchRow,
            null,
            'skip',
            'cost-center-import-branch-0002',
        );
        $this->assertSame('skipped', $replay['status']);
        $this->assertSame((int) $branchResult['resource_id'], (int) $replay['resource_id']);

        $rejectedUpdate = $adapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            $branchRow,
            null,
            'update',
            'cost-center-import-branch-0003',
        );
        $this->assertSame('rejected', $rejectedUpdate['status']);
    }

    public function test_cost_center_export_uses_finance_permission_catalog_and_branch_scope(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->business();
        $importAdapter = app(ImportAdapterRegistry::class)->get('cost_centers');
        $operations = app(SharedOperationsService::class);

        $importAdapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            ['name' => 'مرکز عمومی خروجی'],
            null,
            'reject',
            'cost-center-export-workspace-0001',
        );
        $importAdapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            ['name' => 'مرکز شعبه خروجی', 'branch_code' => $branch->code],
            null,
            'reject',
            'cost-center-export-branch-0001',
        );

        $exports = app(ExportAdapterRegistry::class);
        $catalog = $exports->catalog();
        $this->assertArrayHasKey('cost_centers', $catalog);
        $this->assertSame('finance.view', $catalog['cost_centers']['permission']);

        $allRows = iterator_to_array($exports->get('cost_centers')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));
        $this->assertCount(2, $allRows);

        $branchRows = iterator_to_array($exports->get('cost_centers')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [(int) $branch->getKey()],
        ));
        $this->assertCount(1, $branchRows);
        $this->assertSame('مرکز شعبه خروجی', $branchRows[0]['name']);
        $this->assertSame($branch->code, $branchRows[0]['branch_code']);

        $noBranchAccess = iterator_to_array($exports->get('cost_centers')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [],
        ));
        $this->assertCount(0, $noBranchAccess);
    }

    public function test_cost_center_import_requires_finance_manage_even_when_operations_manage_is_granted(): void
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
        $this->assertArrayNotHasKey('cost_centers', $dashboard['resources']);

        try {
            app(DataImportService::class)->upload(
                (int) $workspace->getKey(),
                $importer,
                UploadedFile::fake()->createWithContent(
                    'cost-centers.csv',
                    "name\nمرکز هزینه غیرمجاز\n",
                ),
                'cost_centers',
                'cost-center-import-denied-0001',
            );
            $this->fail('operations.manage without finance.manage must not allow cost center imports.');
        } catch (AuthorizationException) {
            $this->assertSame(0, DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count());
        }
    }

    public function test_cost_center_import_rejects_foreign_or_inactive_branch_codes(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->business();
        $adapter = app(ImportAdapterRegistry::class);

        $errors = $adapter->get('cost_centers')->validateRow([
            'name' => 'مرکز نامعتبر',
            'branch_code' => 'FOREIGN-BRANCH',
        ], (int) $tenant->getKey(), (int) $workspace->getKey());

        $this->assertArrayHasKey('branch_code', $errors);

        $row = [
            'name' => 'مرکز شعبه غیرفعال',
            'branch_code' => $branch->code,
        ];
        $this->assertSame([], $adapter->get('cost_centers')->validateRow(
            $row,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        ));

        DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branch->getKey())
            ->update(['status' => 'inactive']);

        try {
            $adapter->get('cost_centers')->importRow(
                app(SharedOperationsService::class),
                (int) $workspace->getKey(),
                $owner,
                $row,
                null,
                'reject',
                'cost-center-import-inactive-0001',
            );
            $this->fail('A branch deactivated after Dry Run must not receive imported cost centers.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_code', $exception->errors());
        }

        $this->assertDatabaseMissing('cost_centers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'مرکز شعبه غیرفعال',
        ]);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: \App\Models\Branch}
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
            ['name' => 'فضای کاری مراکز هزینه'],
            [
                'name' => 'سازمان مراکز هزینه',
                'business_type' => 'retail',
            ],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه ورود مراکز هزینه',
            'code' => 'COST-IMP',
            'is_main' => true,
        ]);

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace, $branch];
    }
}
