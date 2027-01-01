<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\User;
use App\Services\DataExchange\ImportAdapterRegistry;
use App\Services\DataExchange\WarehouseImportAdapter;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WarehouseImportAdapterTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    public function test_warehouse_import_creates_workspace_scoped_warehouse_and_handles_duplicates_without_mutating_history(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Warehouse import adapter');
        $workspaceId = (int) $workspace->getKey();
        $adapter = app(ImportAdapterRegistry::class)->get('warehouses');
        $this->assertInstanceOf(WarehouseImportAdapter::class, $adapter);
        $operations = app(SharedOperationsService::class);
        $row = [
            'name' => 'Main warehouse',
            'branch_code' => '',
        ];

        $this->assertSame([], $adapter->validateRow($row, (int) $tenant->getKey(), $workspaceId));

        $created = $adapter->importRow(
            $operations,
            $workspaceId,
            $owner,
            $row,
            null,
            'skip',
            'warehouse-import-create-001',
        );

        $this->assertSame('imported', $created['status']);
        $this->assertNotNull($created['resource_id']);
        $warehouse = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('id', $created['resource_id'])
            ->first();

        $this->assertNotNull($warehouse);
        $this->assertSame('Main warehouse', $warehouse->name);
        $this->assertSame('active', $warehouse->status);
        $this->assertNotSame('', (string) $warehouse->code);

        $duplicate = $adapter->findDuplicate((int) $tenant->getKey(), $workspaceId, $row);
        $this->assertNotNull($duplicate);
        $this->assertSame((int) $created['resource_id'], (int) $duplicate->id);

        $skipped = $adapter->importRow(
            $operations,
            $workspaceId,
            $owner,
            $row,
            $duplicate,
            'skip',
            'warehouse-import-duplicate-001',
        );
        $this->assertSame('skipped', $skipped['status']);
        $this->assertSame((int) $created['resource_id'], (int) $skipped['resource_id']);

        $updated = $adapter->importRow(
            $operations,
            $workspaceId,
            $owner,
            $row,
            $duplicate,
            'update',
            'warehouse-import-update-001',
        );
        $this->assertSame('skipped', $updated['status']);

        $rejected = $adapter->importRow(
            $operations,
            $workspaceId,
            $owner,
            $row,
            $duplicate,
            'reject',
            'warehouse-import-reject-001',
        );
        $this->assertSame('rejected', $rejected['status']);

        $this->assertSame(1, DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('name', 'Main warehouse')
            ->count());
        $this->assertSame((string) $warehouse->code, DB::table('operations_warehouses')
            ->where('id', $created['resource_id'])
            ->value('code'));
    }

    public function test_warehouse_import_maps_only_active_branches_inside_the_same_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Warehouse branch mapping');
        $workspaceId = (int) $workspace->getKey();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'North branch',
        ]);
        $adapter = new WarehouseImportAdapter();

        $row = [
            'name' => 'North branch warehouse',
            'branch_code' => $branch->code,
        ];

        $this->assertSame([], $adapter->validateRow($row, (int) $tenant->getKey(), $workspaceId));

        $created = $adapter->importRow(
            app(SharedOperationsService::class),
            $workspaceId,
            $owner,
            $row,
            null,
            'skip',
            'warehouse-import-branch-001',
        );

        $this->assertSame('imported', $created['status']);
        $this->assertDatabaseHas('operations_warehouses', [
            'id' => $created['resource_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'branch_id' => $branch->getKey(),
            'name' => 'North branch warehouse',
        ]);

        $invalid = $adapter->validateRow([
            'name' => 'Foreign branch warehouse',
            'branch_code' => 'BR-FOREIGN-999',
        ], (int) $tenant->getKey(), $workspaceId);

        $this->assertArrayHasKey('branch_code', $invalid);
        $this->assertSame(0, DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('name', 'Foreign branch warehouse')
            ->count());
    }
}
