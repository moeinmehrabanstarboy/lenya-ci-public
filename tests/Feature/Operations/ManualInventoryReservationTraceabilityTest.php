<?php

namespace Tests\Feature\Operations;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManualInventoryReservationTraceabilityTest extends TestCase
{
    use RefreshDatabase;

    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'رزرو رهگیری انبار'],
            ['name' => 'سازمان رزرو رهگیری', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function gtin13(string $seed): string
    {
        $body = sprintf(
            '%012d',
            (int) (hexdec(substr(hash('sha256', $seed), 0, 10)) % 1_000_000_000_000),
        );
        $sum = 0;
        $weight = 3;
        for ($index = 11; $index >= 0; $index--) {
            $sum += ((int) $body[$index]) * $weight;
            $weight = $weight === 3 ? 1 : 3;
        }

        return $body.(string) ((10 - ($sum % 10)) % 10);
    }

    private function product(
        SharedOperationsService $service,
        User $owner,
        Workspace $workspace,
        string $sku,
        string $trackingMode,
    ): array {
        $barcode = $this->gtin13($sku);
        $productId = $service->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'manual-reservation-product-'.$sku,
            'sku' => $sku,
            'barcode' => $barcode,
            'name' => 'کالای رهگیری '.$sku,
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);

        DB::table('operations_products')
            ->where('tenant_id', app(CurrentTenant::class)->require()->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->update([
                'tracking_mode' => $trackingMode,
                'requires_expiry_date' => $trackingMode === 'lot',
            ]);

        return [$productId, '0'.$barcode];
    }

    private function seedLot(
        SharedOperationsService $service,
        User $owner,
        Workspace $workspace,
        int $productId,
        int $warehouseId,
        string $gtin14,
        string $lot,
        string $quantity,
        string $expiry,
    ): int {
        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => $quantity,
            'idempotency_key' => 'manual-reservation-lot-stock-'.$lot,
        ]);
        $service->recordStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'ثبت مبنای بچ برای آزمون رزرو',
            'idempotency_key' => 'manual-reservation-lot-baseline-'.$lot,
            'items' => [[
                'product_id' => $productId,
                'counted_quantity' => $quantity,
                'traceability' => [[
                    'raw_value' => '(01)'.$gtin14.'(10)'.$lot.'(17)'.$expiry,
                    'quantity' => $quantity,
                ]],
                'note' => 'ثبت هویت بچ',
            ]],
        ]);

        return (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', app(CurrentTenant::class)->require()->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'lot')
            ->where('identifier_hash', hash('sha256', $lot))
            ->value('id');
    }

    private function seedSerials(
        SharedOperationsService $service,
        User $owner,
        Workspace $workspace,
        int $productId,
        int $warehouseId,
        string $gtin14,
        array $serials,
    ): array {
        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => (string) count($serials).'.0000',
            'idempotency_key' => 'manual-reservation-serial-stock-'.$productId,
        ]);
        $scans = array_map(
            static fn (string $serial): array => [
                'raw_value' => '(01)'.$gtin14.'(21)'.$serial,
                'quantity' => '1.0000',
            ],
            $serials,
        );
        $service->recordStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'ثبت مبنای شماره‌سریال برای آزمون رزرو',
            'idempotency_key' => 'manual-reservation-serial-baseline-'.$productId,
            'items' => [[
                'product_id' => $productId,
                'counted_quantity' => (string) count($serials).'.0000',
                'traceability' => $scans,
                'note' => 'ثبت هویت شماره‌سریال‌ها',
            ]],
        ]);

        return DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', app(CurrentTenant::class)->require()->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'serial')
            ->whereIn('identifier', $serials)
            ->orderBy('identifier')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function warehouse(SharedOperationsService $service, User $owner, Workspace $workspace): int
    {
        return $service->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'MANUAL-TRACE-'.strtoupper(substr(hash('sha256', (string) $workspace->getKey()), 0, 8)),
            'name' => 'انبار رهگیری رزرو',
        ]);
    }

    public function test_lot_reservations_are_exclusive_replayable_and_released_back_to_available_stock(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $service = app(SharedOperationsService::class);
        $warehouseId = $this->warehouse($service, $owner, $workspace);
        [$productId, $gtin14] = $this->product(
            $service,
            $owner,
            $workspace,
            'MANUAL-TRACE-LOT-'.strtoupper(substr(hash('sha256', (string) $workspace->getKey()), 0, 6)),
            'lot',
        );
        $unitId = $this->seedLot(
            $service,
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            $gtin14,
            'MANUAL-LOT-001',
            '5.0000',
            '281231',
        );

        $payload = [
            'warehouse_id' => $warehouseId,
            'reference' => 'REQ-TRACE-LOT-001',
            'reason' => 'رزرو دقیق بچ برای سفارش',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '3.0000',
                'lot_number' => 'MANUAL-LOT-001',
            ]],
            'idempotency_key' => 'manual-trace-lot-reserve-0001',
        ];

        $created = $service->reserveManualInventory($workspace->getKey(), $owner, $payload);
        $replayed = $service->reserveManualInventory($workspace->getKey(), $owner, $payload);
        $this->assertCount(1, $created);
        $this->assertSame($created, $replayed);
        $this->assertDatabaseHas('operations_stock_reservation_traceability_allocations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'reservation_id' => $created[0]['id'],
            'traceability_unit_id' => $unitId,
            'quantity' => '3.0000',
        ]);

        try {
            $service->reserveManualInventory($workspace->getKey(), $owner, [
                ...$payload,
                'reference' => 'REQ-TRACE-LOT-002',
                'idempotency_key' => 'manual-trace-lot-reserve-0002',
            ]);
            $this->fail('A second reservation must not allocate stock already held by an active lot reservation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stock', $exception->errors());
        }

        $service->releaseManualInventoryReservation(
            $workspace->getKey(),
            (int) $created[0]['id'],
            $owner,
            'manual-trace-lot-release-0001',
        );
        $this->assertDatabaseHas('operations_stock_reservations', [
            'id' => $created[0]['id'],
            'status' => 'released',
        ]);

        $reallocated = $service->reserveManualInventory($workspace->getKey(), $owner, [
            ...$payload,
            'reference' => 'REQ-TRACE-LOT-003',
            'idempotency_key' => 'manual-trace-lot-reserve-0003',
        ]);
        $this->assertCount(1, $reallocated);
        $this->assertSame($unitId, (int) DB::table('operations_stock_reservation_traceability_allocations')
            ->where('reservation_id', $reallocated[0]['id'])
            ->value('traceability_unit_id'));
    }

    public function test_serial_reservation_consumes_the_exact_reserved_identity_once(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $service = app(SharedOperationsService::class);
        $warehouseId = $this->warehouse($service, $owner, $workspace);
        [$productId, $gtin14] = $this->product(
            $service,
            $owner,
            $workspace,
            'MANUAL-TRACE-SERIAL-'.strtoupper(substr(hash('sha256', (string) $workspace->getKey()), 0, 6)),
            'serial',
        );
        $serials = ['MANUAL-SERIAL-001', 'MANUAL-SERIAL-002'];
        $unitIds = $this->seedSerials(
            $service,
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            $gtin14,
            $serials,
        );

        $created = $service->reserveManualInventory($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reference' => 'REQ-TRACE-SERIAL-001',
            'reason' => 'رزرو شماره‌سریال‌های مشخص',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'serial_numbers' => $serials,
            ]],
            'idempotency_key' => 'manual-trace-serial-reserve-0001',
        ]);
        $this->assertCount(1, $created);
        $this->assertSame(2, DB::table('operations_stock_reservation_traceability_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('reservation_id', $created[0]['id'])
            ->count());

        try {
            $service->reserveManualInventory($workspace->getKey(), $owner, [
                'warehouse_id' => $warehouseId,
                'reference' => 'REQ-TRACE-SERIAL-002',
                'reason' => 'تلاش برای رزرو دوباره سریال',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '2.0000',
                    'serial_numbers' => $serials,
                ]],
                'idempotency_key' => 'manual-trace-serial-reserve-0002',
            ]);
            $this->fail('A serial identity already held by an active reservation cannot be reserved twice.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('serial_numbers', $exception->errors());
        }

        $service->consumeManualInventoryReservation(
            $workspace->getKey(),
            (int) $created[0]['id'],
            $owner,
            'manual-trace-serial-consume-0001',
        );
        $service->consumeManualInventoryReservation(
            $workspace->getKey(),
            (int) $created[0]['id'],
            $owner,
            'manual-trace-serial-consume-0001',
        );

        $this->assertDatabaseHas('operations_stock_reservations', [
            'id' => $created[0]['id'],
            'status' => 'consumed',
        ]);
        $movementId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'manual_stock_reservation')
            ->where('reference_id', $created[0]['id'])
            ->value('id');
        $this->assertGreaterThan(0, $movementId);
        $this->assertSame(2, DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('movement_id', $movementId)
            ->whereIn('traceability_unit_id', $unitIds)
            ->count());

        foreach ($unitIds as $unitId) {
            $remaining = DB::table('operations_inventory_movement_traceability as allocations')
                ->join('operations_inventory_movements as movements', function ($join): void {
                    $join->on('movements.id', '=', 'allocations.movement_id')
                        ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                        ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                        ->on('movements.product_id', '=', 'allocations.product_id');
                })
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.product_id', $productId)
                ->where('allocations.traceability_unit_id', $unitId)
                ->selectRaw('SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) AS remaining')
                ->value('remaining');

            $this->assertSame('0.0000', (string) $remaining);
        }
    }
}
