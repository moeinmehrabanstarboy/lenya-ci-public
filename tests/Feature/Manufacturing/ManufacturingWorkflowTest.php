<?php

namespace Tests\Feature\Manufacturing;

use App\Models\Plan;
use App\Models\User;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManufacturingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function product(User $owner, int $workspaceId, string $sku): int
    {
        return app(SharedOperationsService::class)->storeProduct($workspaceId, $owner, [
            'idempotency_key' => 'manufacturing-product-'.$sku,
            'sku' => $sku,
            'name' => 'کالای '.$sku,
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
    }

    public function test_bom_order_reservation_consumption_and_output_use_shared_inventory(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کارخانه آزمون');
        $service = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'FINISHED-001');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'RAW-001');
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'MFG-WH-01',
            'name' => 'انبار تولید',
        ]);
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();

        $centerId = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'LINE-01',
            'name' => 'خط تولید یک',
            'idempotency_key' => 'mfg-center-test-0001',
        ]);
        $stationId = $service->storeWorkStation($workspace->getKey(), $centerId, $owner, [
            'code' => 'ST-01',
            'name' => 'ایستگاه مونتاژ',
            'idempotency_key' => 'mfg-station-test-0001',
        ]);
        $this->assertDatabaseHas('manufacturing_work_stations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $stationId,
            'work_center_id' => $centerId,
        ]);

        $bomId = $service->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '10.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '5.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '2.0000',
                'scrap_percent' => '2.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-bom-test-000001',
        ]);

        $this->assertSame(
            $bomId,
            $service->storeBom($workspace->getKey(), $owner, [
                'product_id' => $finishedProductId,
                'output_quantity' => '10.0000',
                'yield_percent' => '100.0000',
                'allowed_scrap_percent' => '5.0000',
                'items' => [[
                    'product_id' => $rawMaterialId,
                    'unit_id' => (int) $rawProduct->unit_id,
                    'quantity' => '2.0000',
                    'scrap_percent' => '2.0000',
                    'supply_mode' => 'stock',
                ]],
                'idempotency_key' => 'mfg-bom-test-000001',
            ]),
            'Retrying the same BOM request must return the original BOM.',
        );

        $service->approveBom($workspace->getKey(), $owner, $bomId);
        $this->assertDatabaseHas('manufacturing_boms', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $bomId,
            'status' => 'approved',
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '100.0000',
            'idempotency_key' => 'mfg-stock-receipt-0001',
        ]);

        $orderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'work_center_id' => $centerId,
            'planned_quantity' => '20.0000',
            'idempotency_key' => 'mfg-order-test-000001',
        ]);

        $material = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        // Two batches of ten, two units per batch, plus the 7% approved scrap.
        $this->assertSame(0, Decimal::compare((string) $material->required_quantity, '4.2800'));
        $this->assertSame(0, Decimal::compare((string) $material->allowed_scrap_quantity, '0.2800'));

        $service->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-reserve-test-0001',
        ]);
        $service->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-reserve-test-0001',
        ]);

        $this->assertDatabaseHas('manufacturing_production_order_materials', [
            'id' => $material->id,
            'reserved_quantity' => '4.2800',
        ]);

        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-start-test-000001',
        ]);

        $issueData = [
            'quantity' => '4.2800',
            'scrap_quantity' => '0.1000',
            'idempotency_key' => 'mfg-issue-test-000001',
            'note' => 'مصرف آزمون',
        ];
        $issueId = $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, $issueData);
        $retryIssueId = $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, $issueData);
        $this->assertSame($issueId, $retryIssueId);
        $this->assertSame(1, DB::table('manufacturing_material_issues')->where('id', $issueId)->count());

        $outputId = $service->recordOutput($workspace->getKey(), $orderId, $owner, [
            'quantity' => '20.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-output-test-000001',
        ]);
        $movementId = (int) DB::table('manufacturing_production_outputs')->where('id', $outputId)->value('inventory_movement_id');
        $this->assertGreaterThan(0, $movementId);
        $this->assertDatabaseHas('operations_inventory_movements', ['id' => $movementId]);

        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'complete', [
            'idempotency_key' => 'mfg-complete-test-00001',
        ]);

        // Retrying completed operations after a lost response must return the original records.
        $this->assertSame(
            $issueId,
            $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, $issueData),
        );
        $this->assertSame(
            $outputId,
            $service->recordOutput($workspace->getKey(), $orderId, $owner, [
                'quantity' => '20.0000',
                'scrap_quantity' => '0.0000',
                'idempotency_key' => 'mfg-output-test-000001',
            ]),
        );
        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'complete', [
            'idempotency_key' => 'mfg-complete-test-00001',
        ]);

        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $orderId,
            'status' => 'completed',
            'produced_quantity' => '20.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'quantity' => '95.7200',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $finishedProductId,
            'warehouse_id' => $warehouseId,
            'quantity' => '20.0000',
        ]);
    }

    public function test_manufacturing_isolation_rejects_another_tenants_workspace(): void
    {
        [$ownerA, $tenantA, $workspaceA] = $this->business('کارخانه الف');
        [, , $workspaceB] = $this->business('کارخانه ب');
        app(CurrentTenant::class)->set($tenantA);

        $this->expectException(ModelNotFoundException::class);
        app(ManufacturingService::class)->pageData($workspaceB->getKey(), $ownerA);
    }

    public function test_member_without_manufacturing_permission_cannot_create_work_center(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کنترل مجوز تولید');
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        try {
            app(ManufacturingService::class)->storeWorkCenter($workspace->getKey(), $member, [
                'code' => 'DENIED-LINE',
                'name' => 'خط غیرمجاز',
                'idempotency_key' => 'mfg-denied-test-0001',
            ]);
            $this->fail('A member without manufacturing.manage must not create factory work centers.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_work_centers', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'DENIED-LINE',
            ]);
        }
    }
}
