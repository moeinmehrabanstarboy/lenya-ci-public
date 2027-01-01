<?php

namespace Tests\Feature\Operations;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\InventoryTraceabilityService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryTraceabilityServiceTest extends TestCase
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
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD']);

        return [$owner, $tenant, $workspace];
    }

    private function product(User $owner, Workspace $workspace, string $sku): int
    {
        return app(SharedOperationsService::class)->storeProduct(
            $workspace->getKey(),
            $owner,
            [
                'idempotency_key' => 'traceability-product-'.$sku,
                'sku' => $sku,
                'name' => 'کالای قابل ردیابی '.$sku,
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
                'barcode' => '036000291452',
            ],
        );
    }

    private function purchase(
        User $owner,
        Workspace $workspace,
        int $productId,
        string $quantity,
        string $suffix,
    ): array {
        $operations = app(SharedOperationsService::class);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-WH-'.$suffix,
            'name' => 'انبار ردیابی '.$suffix,
        ]);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده ردیابی '.$suffix,
            'type' => 'supplier',
        ]);
        $orderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'traceability-order-'.$suffix,
            'items' => [[
                'product_id' => $productId,
                'quantity' => $quantity,
                'unit_price' => '2.0000',
            ]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->value('id');

        return [$operations, $warehouseId, $orderId, $itemId];
    }

    public function test_purchase_receipt_persists_multiple_lots_and_expiry_against_immutable_stock_movement(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ردیابی بچ‌های خرید');
        $productId = $this->product($owner, $workspace, 'TRACE-LOTS-001');
        [$operations, $warehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '5.0000',
            'LOTS-001',
        );

        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'traceability-receipt-lots-001',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '5.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-ALPHA(17)271231',
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-BETA(17)280229',
                        'quantity' => '3.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $movement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('type', 'purchase_receipt')
            ->where('reference_id', $itemId)
            ->first();

        self::assertNotNull($movement);
        self::assertSame('5.0000', Decimal::add((string) $movement->quantity, '0'));
        self::assertSame(2, DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'lot')
            ->count());

        $allocations = DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('movement_id', $movement->id)
            ->orderBy('id')
            ->get();

        self::assertCount(2, $allocations);
        self::assertSame(['2.0000', '3.0000'], $allocations->pluck('quantity')->map(
            static fn ($value): string => Decimal::add((string) $value, '0'),
        )->all());

        self::assertDatabaseHas('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'kind' => 'lot',
            'identifier' => 'LOT-ALPHA',
            'lot_code' => 'LOT-ALPHA',
            'expiry_ai' => '271231',
        ]);
        self::assertDatabaseHas('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'kind' => 'lot',
            'identifier' => 'LOT-BETA',
            'expiry_ai' => '280229',
        ]);

        $pageData = $operations->pageData($workspace->getKey(), $owner, 'inventory');
        $movementInHistory = collect($pageData['records']['movements']->items())
            ->firstWhere('id', $movement->id);
        self::assertNotNull($movementInHistory);
        self::assertSame(
            ['LOT-ALPHA', 'LOT-BETA'],
            collect($movementInHistory->traceability)->pluck('identifier')->all(),
        );
        self::assertSame(
            ['2.0000', '3.0000'],
            collect($movementInHistory->traceability)->pluck('quantity')->all(),
        );
        $visibleTraceabilityBalances = collect($pageData['records']['traceabilityBalances']->items())
            ->where('warehouse_id', $warehouseId)
            ->sortBy('identifier')
            ->values();
        self::assertSame(['LOT-ALPHA', 'LOT-BETA'], $visibleTraceabilityBalances->pluck('identifier')->all());
        self::assertSame(['2.0000', '3.0000'], $visibleTraceabilityBalances->pluck('on_hand_quantity')->map(
            static fn ($value): string => Decimal::add((string) $value, '0'),
        )->all());

        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
        ]);

        $unitId = (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('identifier', 'LOT-ALPHA')
            ->value('id');
        try {
            DB::table('operations_inventory_traceability_units')
                ->where('id', $unitId)
                ->update(['lot_code' => 'TAMPERED']);
            self::fail('Historical lot/expiry identity metadata must be immutable.');
        } catch (QueryException) {
            self::assertDatabaseHas('operations_inventory_traceability_units', [
                'id' => $unitId,
                'lot_code' => 'LOT-ALPHA',
                'expiry_ai' => '271231',
            ]);
        }

        try {
            DB::table('operations_inventory_movement_traceability')
                ->where('movement_id', $movement->id)
                ->where('traceability_unit_id', $unitId)
                ->delete();
            self::fail('Historical movement-to-lot allocations must be immutable.');
        } catch (QueryException) {
            self::assertSame(2, DB::table('operations_inventory_movement_traceability')
                ->where('movement_id', $movement->id)
                ->count());
        }
    }

    public function test_warehouse_transfers_move_fefo_lot_allocations_to_the_destination_warehouse(): void
    {
        [$owner, $tenant, $workspace] = $this->business('انتقال بچ بین انبارها');
        $productId = $this->product($owner, $workspace, 'TRACE-TRANSFER-LOTS-001');
        [$operations, $sourceWarehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '5.0000',
            'TRANSFER-LOTS-001',
        );

        $utcToday = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $earlyExpiry = $utcToday->modify('+30 days')->format('ymd');
        $lateExpiry = $utcToday->modify('+365 days')->format('ymd');

        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'traceability-transfer-receipt-001',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '5.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-EARLY(17)'.$earlyExpiry,
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-LATE(17)'.$lateExpiry,
                        'quantity' => '3.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $destinationWarehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-TRANSFER-DEST-001',
            'name' => 'انبار مقصد ردیابی',
        ]);
        $firstTransferId = $operations->transferInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'from_warehouse_id' => $sourceWarehouseId,
            'to_warehouse_id' => $destinationWarehouseId,
            'quantity' => '3.0000',
            'idempotency_key' => 'traceability-transfer-lots-001',
        ]);

        $out = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'warehouse_transfer')
            ->where('reference_id', $firstTransferId)
            ->where('type', 'transfer_out')
            ->first();
        $in = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'warehouse_transfer')
            ->where('reference_id', $firstTransferId)
            ->where('type', 'transfer_in')
            ->first();

        self::assertNotNull($out);
        self::assertNotNull($in);

        $readAllocations = static function (int $movementId) use ($tenant, $workspace): array {
            return DB::table('operations_inventory_movement_traceability as allocations')
                ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.movement_id', $movementId)
                ->orderBy('units.expiry_ai')
                ->orderBy('units.identifier')
                ->get(['units.identifier', 'allocations.quantity'])
                ->map(static fn ($row): array => [
                    'identifier' => (string) $row->identifier,
                    'quantity' => Decimal::add((string) $row->quantity, '0'),
                ])
                ->all();
        };

        $expectedFirstTransfer = [
            ['identifier' => 'LOT-EARLY', 'quantity' => '2.0000'],
            ['identifier' => 'LOT-LATE', 'quantity' => '1.0000'],
        ];
        self::assertSame($expectedFirstTransfer, $readAllocations((int) $out->id));
        self::assertSame($expectedFirstTransfer, $readAllocations((int) $in->id));

        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $sourceWarehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $destinationWarehouseId,
            'product_id' => $productId,
            'quantity' => '3.0000',
        ]);

        $secondTransferId = $operations->transferInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'from_warehouse_id' => $sourceWarehouseId,
            'to_warehouse_id' => $destinationWarehouseId,
            'quantity' => '2.0000',
            'idempotency_key' => 'traceability-transfer-lots-002',
        ]);
        $secondOutId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'warehouse_transfer')
            ->where('reference_id', $secondTransferId)
            ->where('type', 'transfer_out')
            ->value('id');
        $secondInId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'warehouse_transfer')
            ->where('reference_id', $secondTransferId)
            ->where('type', 'transfer_in')
            ->value('id');

        $expectedSecondTransfer = [
            ['identifier' => 'LOT-LATE', 'quantity' => '2.0000'],
        ];
        self::assertSame($expectedSecondTransfer, $readAllocations($secondOutId));
        self::assertSame($expectedSecondTransfer, $readAllocations($secondInId));

        $pageData = $operations->pageData($workspace->getKey(), $owner, 'inventory');
        $destinationTraceability = collect($pageData['records']['traceabilityBalances']->items())
            ->where('warehouse_id', $destinationWarehouseId)
            ->sortBy('identifier')
            ->values();
        self::assertSame(['LOT-EARLY', 'LOT-LATE'], $destinationTraceability->pluck('identifier')->all());
        self::assertSame(['2.0000', '3.0000'], $destinationTraceability->pluck('on_hand_quantity')->map(
            static fn ($value): string => Decimal::add((string) $value, '0'),
        )->all());
        self::assertSame(
            0,
            collect($pageData['records']['traceabilityBalances']->items())
                ->where('warehouse_id', $sourceWarehouseId)
                ->count(),
        );
    }

    public function test_purchase_returns_auto_allocate_the_oldest_available_tracked_lot(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تخصیص بچ در مرجوعی خرید');
        $productId = $this->product($owner, $workspace, 'TRACE-OUTFLOW-GUARD-001');
        [$operations, $warehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'OUTFLOW-GUARD-001',
        );

        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'traceability-outflow-receipt-01',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '2.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-OUTFLOW-GUARD',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        $returnKey = 'traceability-fefo-return-01';
        $operations->returnPurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => $returnKey,
            'reason' => 'مرجوعی خرید ثبت‌شده با تخصیص FEFO',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $returnId = (int) DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $returnKey)
            ->value('id');
        self::assertGreaterThan(0, $returnId);

        $movement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('type', 'purchase_return')
            ->where('reference_id', $returnId)
            ->firstOrFail();
        self::assertSame('-1.0000', Decimal::add((string) $movement->quantity, '0'));

        $allocation = DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
            ->where('allocations.tenant_id', $tenant->getKey())
            ->where('allocations.workspace_id', $workspace->getKey())
            ->where('allocations.movement_id', $movement->id)
            ->first(['units.identifier', 'allocations.quantity']);
        self::assertNotNull($allocation);
        self::assertSame('LOT-OUTFLOW-GUARD', $allocation->identifier);
        self::assertSame('1.0000', Decimal::add((string) $allocation->quantity, '0'));
        self::assertSame(1, DB::table('operations_purchase_return_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $returnId)
            ->count());
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '1.0000',
        ]);
    }
    public function test_serial_number_traceability_is_carried_through_warehouse_transfers(): void
    {
        [$owner, $tenant, $workspace] = $this->business('انتقال سریال بین انبارها');
        $productId = $this->product($owner, $workspace, 'TRACE-TRANSFER-SERIAL-001');
        [$operations, $sourceWarehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'TRANSFER-SERIAL-001',
        );

        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'traceability-transfer-serial-receipt',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '2.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(21)SERIAL-TRANSFER-001',
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(21)SERIAL-TRANSFER-002',
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $destinationWarehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-SERIAL-DEST-001',
            'name' => 'انبار مقصد سریال',
        ]);
        $transferId = $operations->transferInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'from_warehouse_id' => $sourceWarehouseId,
            'to_warehouse_id' => $destinationWarehouseId,
            'quantity' => '1.0000',
            'idempotency_key' => 'traceability-transfer-serial-01',
        ]);

        $outMovementId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'warehouse_transfer')
            ->where('reference_id', $transferId)
            ->where('type', 'transfer_out')
            ->value('id');
        $inMovementId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'warehouse_transfer')
            ->where('reference_id', $transferId)
            ->where('type', 'transfer_in')
            ->value('id');

        foreach ([$outMovementId, $inMovementId] as $movementId) {
            self::assertSame(
                ['SERIAL-TRANSFER-001'],
                DB::table('operations_inventory_movement_traceability as allocations')
                    ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
                    ->where('allocations.tenant_id', $tenant->getKey())
                    ->where('allocations.workspace_id', $workspace->getKey())
                    ->where('allocations.movement_id', $movementId)
                    ->pluck('units.identifier')
                    ->all(),
            );
        }
    }

    public function test_serial_numbers_are_unique_per_catalog_product_and_cannot_be_received_twice(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ردیابی سریال کالا');
        $productId = $this->product($owner, $workspace, 'TRACE-SERIAL-001');
        [$operations, , $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'SERIAL-001',
        );

        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'traceability-receipt-serial-01',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '1.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(21)SERIAL-UNIT-001',
                    'quantity' => '1.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        try {
            $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => 'traceability-receipt-serial-02',
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => '1.0000',
                    'traceability' => [[
                        'raw_value' => '(01)00036000291452(21)SERIAL-UNIT-001',
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ]],
                ]],
            ]);
            self::fail('A serial already attached to an inbound movement must not be received again.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertSame(1, DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        self::assertSame(1, DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->count());
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'quantity' => '1.0000',
        ]);
    }

    public function test_traceability_quantity_must_reconcile_exactly_to_the_receipt_movement_and_rolls_back(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق مقدار بچ با رسید');
        $productId = $this->product($owner, $workspace, 'TRACE-QUANTITY-001');
        [$operations, $warehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '5.0000',
            'QUANTITY-001',
        );

        try {
            $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => 'traceability-receipt-quantity-01',
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => '5.0000',
                    'traceability' => [[
                        'raw_value' => '(01)00036000291452(10)LOT-SHORT',
                        'quantity' => '4.0000',
                        'format' => 'GS1-128',
                    ]],
                ]],
            ]);
            self::fail('Traceability quantity must equal the actual inbound movement quantity.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertSame(0, DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->count());
        self::assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('type', 'purchase_receipt')
            ->count());
        self::assertSame(0, DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_gs1_gtin_must_belong_to_the_receipt_product_or_transaction_rolls_back(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق GTIN ردیابی');
        $productId = $this->product($owner, $workspace, 'TRACE-GTIN-001');
        [$operations, $warehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '1.0000',
            'GTIN-001',
        );

        try {
            $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => 'traceability-receipt-gtin-001',
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => '1.0000',
                    'traceability' => [[
                        'raw_value' => '(01)09506000134352(10)WRONG-GTIN-LOT',
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ]],
                ]],
            ]);
            self::fail('A GS1 GTIN that does not resolve to the receipt product must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('type', 'purchase_receipt')
            ->count());
    }

    public function test_serial_quantity_must_be_exactly_one_unit(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مقدار سریال');
        $productId = $this->product($owner, $workspace, 'TRACE-SERIAL-QTY-001');
        [$operations, $warehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'SERIAL-QTY-001',
        );

        try {
            $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => 'traceability-receipt-serial-qty-01',
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => '2.0000',
                    'traceability' => [[
                        'raw_value' => '(01)00036000291452(21)SERIAL-QTY-001',
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ]],
                ]],
            ]);
            self::fail('One serial number must not represent multiple physical units.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('type', 'purchase_receipt')
            ->count());
    }
    public function test_stocktake_reconciles_each_lot_without_losing_product_total_and_is_idempotent(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جرد مستقل بچ‌ها');
        $productId = $this->product($owner, $workspace, 'TRACE-STOCKTAKE-LOTS-001');
        [$operations, $warehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '5.0000',
            'STOCKTAKE-LOTS-001',
        );

        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'traceability-stocktake-receipt-01',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '5.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-STOCK-A(17)271231',
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-STOCK-B(17)280229',
                        'quantity' => '3.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $stocktakeData = [
            'warehouse_id' => $warehouseId,
            'reason' => 'شمارش مستقل بچ‌های کالا',
            'idempotency_key' => 'traceability-stocktake-lots-0001',
            'items' => [[
                'product_id' => $productId,
                'counted_quantity' => '5.0000',
                'note' => null,
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-STOCK-A(17)271231',
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-STOCK-B(17)280229',
                        'quantity' => '4.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ];

        $stocktakeId = $operations->recordStocktake($workspace->getKey(), $owner, $stocktakeData);
        self::assertSame(
            $stocktakeId,
            $operations->recordStocktake($workspace->getKey(), $owner, $stocktakeData),
        );

        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
        ]);

        $snapshots = DB::table('operations_stocktake_traceability_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $stocktakeId)
            ->orderBy('traceability_unit_id')
            ->get();
        self::assertCount(2, $snapshots);
        self::assertSame(
            ['2.0000', '3.0000'],
            $snapshots->pluck('system_quantity')->map(static fn ($value): string => Decimal::add((string) $value, '0'))->all(),
        );
        self::assertSame(
            ['1.0000', '4.0000'],
            $snapshots->pluck('counted_quantity')->map(static fn ($value): string => Decimal::add((string) $value, '0'))->all(),
        );
        self::assertSame(
            ['-1.0000', '1.0000'],
            $snapshots->pluck('difference_quantity')->map(static fn ($value): string => Decimal::add((string) $value, '0'))->all(),
        );
        self::assertSame(2, $snapshots->whereNotNull('adjustment_movement_id')->count());

        $adjustments = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'stocktake')
            ->where('reference_id', $stocktakeId)
            ->where('type', 'stocktake_adjustment')
            ->orderBy('quantity')
            ->pluck('quantity')
            ->map(static fn ($value): string => Decimal::add((string) $value, '0'))
            ->all();
        self::assertSame(['-1.0000', '1.0000'], $adjustments);

        $pageData = $operations->pageData($workspace->getKey(), $owner, 'inventory');
        $finalLots = collect($pageData['records']['traceabilityBalances']->items())
            ->where('warehouse_id', $warehouseId)
            ->sortBy('identifier')
            ->values();
        self::assertSame(['LOT-STOCK-A', 'LOT-STOCK-B'], $finalLots->pluck('identifier')->all());
        self::assertSame(
            ['1.0000', '4.0000'],
            $finalLots->pluck('on_hand_quantity')->map(static fn ($value): string => Decimal::add((string) $value, '0'))->all(),
        );
        self::assertSame(1, DB::table('operations_stocktakes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'traceability-stocktake-lots-0001')
            ->count());
    }

    public function test_stocktake_cannot_adjust_tracked_stock_without_explicit_lot_or_serial_counts(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جرد نیازمند اسکن بچ');
        $productId = $this->product($owner, $workspace, 'TRACE-STOCKTAKE-REQUIRED-001');
        [$operations, $warehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'STOCKTAKE-REQUIRED-001',
        );

        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'traceability-stocktake-required-receipt',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '2.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-STOCK-REQUIRED',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        try {
            $operations->recordStocktake($workspace->getKey(), $owner, [
                'warehouse_id' => $warehouseId,
                'reason' => 'جرد بدون شناسه بچ',
                'idempotency_key' => 'traceability-stocktake-no-scan-001',
                'items' => [[
                    'product_id' => $productId,
                    'counted_quantity' => '1.0000',
                    'note' => null,
                ]],
            ]);
            self::fail('Tracked stock must not be recounted through an aggregate-only quantity.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertSame(0, DB::table('operations_stocktakes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'traceability-stocktake-no-scan-001')
            ->count());
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
    }

    public function test_stocktake_requires_traceability_counts_to_equal_the_counted_product_quantity(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جرد با مقدار بچ ناقص');
        $productId = $this->product($owner, $workspace, 'TRACE-STOCKTAKE-MISMATCH-001');
        [$operations, $warehouseId, $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'STOCKTAKE-MISMATCH-001',
        );

        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'traceability-stocktake-mismatch-receipt',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '2.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-STOCK-MISMATCH',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        try {
            $operations->recordStocktake($workspace->getKey(), $owner, [
                'warehouse_id' => $warehouseId,
                'reason' => 'مقدار بچ کمتر از مقدار کل',
                'idempotency_key' => 'traceability-stocktake-mismatch-001',
                'items' => [[
                    'product_id' => $productId,
                    'counted_quantity' => '2.0000',
                    'note' => null,
                    'traceability' => [[
                        'raw_value' => '(01)00036000291452(10)LOT-STOCK-MISMATCH',
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ]],
                ]],
            ]);
            self::fail('Lot and serial counts must reconcile to the product count.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertSame(0, DB::table('operations_stocktakes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'traceability-stocktake-mismatch-001')
            ->count());
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
    }


    public function test_sale_consumes_fefo_lots_and_partial_returns_restore_the_original_lots(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مصرف و مرجوعی بچ‌های فروش');
        $productId = $this->product($owner, $workspace, 'TRACE-SALE-RETURN-001');
        [$operations, $warehouseId, $purchaseOrderId, $purchaseItemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '5.0000',
            'SALE-RETURN-001',
        );

        $utcToday = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $earlyExpiry = $utcToday->modify('+30 days')->format('ymd');
        $lateExpiry = $utcToday->modify('+60 days')->format('ymd');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'traceability-sale-return-receipt',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '5.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-SALE-EARLY(17)'.$earlyExpiry,
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-SALE-LATE(17)'.$lateExpiry,
                        'quantity' => '3.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'traceability-fefo-sale-order-001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '3.0000',
                'unit_price' => '5.0000',
            ]],
        ]);
        $saleItemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleOrderId)
            ->value('id');

        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);

        $saleMovementId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'sale')
            ->where('reference_type', 'sale_order')
            ->where('reference_id', $saleOrderId)
            ->where('idempotency_key', 'sale:'.$saleOrderId.':'.$saleItemId)
            ->value('id');

        $readAllocations = static function (int $movementId) use ($tenant, $workspace): array {
            return DB::table('operations_inventory_movement_traceability as allocations')
                ->join('operations_inventory_traceability_units as units', function ($join): void {
                    $join->on('units.id', '=', 'allocations.traceability_unit_id')
                        ->on('units.tenant_id', '=', 'allocations.tenant_id')
                        ->on('units.workspace_id', '=', 'allocations.workspace_id')
                        ->on('units.product_id', '=', 'allocations.product_id');
                })
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.movement_id', $movementId)
                ->orderBy('units.identifier')
                ->get(['units.identifier', 'allocations.quantity'])
                ->map(static fn (object $row): array => [
                    'identifier' => (string) $row->identifier,
                    'quantity' => Decimal::add((string) $row->quantity, '0'),
                ])
                ->all();
        };

        self::assertSame([
            ['identifier' => 'LOT-SALE-EARLY', 'quantity' => '2.0000'],
            ['identifier' => 'LOT-SALE-LATE', 'quantity' => '1.0000'],
        ], $readAllocations($saleMovementId));

        foreach ([
            ['idempotency_key' => 'traceability-sale-return-partial-001', 'expected_lot' => 'LOT-SALE-EARLY'],
            ['idempotency_key' => 'traceability-sale-return-partial-002', 'expected_lot' => 'LOT-SALE-EARLY'],
            ['idempotency_key' => 'traceability-sale-return-partial-003', 'expected_lot' => 'LOT-SALE-LATE'],
        ] as $index => $return) {
            $operations->returnSale($workspace->getKey(), $saleOrderId, $owner, [
                'idempotency_key' => $return['idempotency_key'],
                'reason' => 'مرجوعی جزئی بچ فروخته‌شده',
                'items' => [[
                    'order_item_id' => $saleItemId,
                    'quantity' => '1.0000',
                ]],
            ]);

            $returnHeader = DB::table('operations_sales_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $return['idempotency_key'])
                ->firstOrFail();
            $returnMovementId = (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('type', 'sale_return')
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $returnHeader->id)
                ->value('id');

            self::assertSame([
                ['identifier' => $return['expected_lot'], 'quantity' => '1.0000'],
            ], $readAllocations($returnMovementId));
        }

        $balances = DB::table('operations_inventory_traceability_units as units')
            ->join('operations_inventory_movement_traceability as allocations', function ($join): void {
                $join->on('allocations.traceability_unit_id', '=', 'units.id')
                    ->on('allocations.tenant_id', '=', 'units.tenant_id')
                    ->on('allocations.workspace_id', '=', 'units.workspace_id')
                    ->on('allocations.product_id', '=', 'units.product_id');
            })
            ->join('operations_inventory_movements as movements', function ($join): void {
                $join->on('movements.id', '=', 'allocations.movement_id')
                    ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                    ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                    ->on('movements.product_id', '=', 'allocations.product_id');
            })
            ->where('units.tenant_id', $tenant->getKey())
            ->where('units.workspace_id', $workspace->getKey())
            ->where('units.product_id', $productId)
            ->where('movements.warehouse_id', $warehouseId)
            ->groupBy('units.identifier')
            ->orderBy('units.identifier')
            ->select('units.identifier')
            ->selectRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) as quantity',
            )
            ->get()
            ->map(static fn (object $row): array => [
                'identifier' => (string) $row->identifier,
                'quantity' => Decimal::add((string) $row->quantity, '0'),
            ])
            ->all();

        self::assertSame([
            ['identifier' => 'LOT-SALE-EARLY', 'quantity' => '2.0000'],
            ['identifier' => 'LOT-SALE-LATE', 'quantity' => '3.0000'],
        ], $balances);
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
        ]);
    }

    public function test_sale_cannot_consume_a_mix_of_traced_and_untraced_on_hand_quantity(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ممانعت از فروش موجودی مختلط ردیابی');
        $productId = $this->product($owner, $workspace, 'TRACE-SALE-MIXED-001');
        [$operations, $warehouseId, $purchaseOrderId, $purchaseItemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'SALE-MIXED-001',
        );

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'traceability-sale-mixed-receipt',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '2.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-SALE-MIXED',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        $unitId = (int) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->value('unit_id');

        // Recreate a legacy aggregate-only inflow that predates lot tracking.
        // The normal adjustment API must reject this once a product has traceability history.
        DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->update([
                'quantity' => '3.0000',
                'average_unit_cost' => '2.0000',
                'valuation_currency' => 'USD',
                'updated_at' => now(),
            ]);

        DB::table('operations_inventory_movements')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'type' => 'adjustment',
            'reason' => 'legacy aggregate-only stock fixture',
            'quantity' => '1.0000',
            'reference_type' => 'manual_adjustment',
            'reference_id' => null,
            'entered_quantity' => '1.0000',
            'entered_unit_id' => $unitId,
            'unit_conversion_factor' => '1.0000',
            'unit_cost' => '2.0000',
            'total_cost' => '2.0000',
            'valuation_currency' => 'USD',
            'idempotency_key' => 'traceability-sale-mixed-legacy-stock',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'traceability-sale-mixed-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '3.0000',
                'unit_price' => '5.0000',
            ]],
        ]);

        try {
            $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);
            self::fail('A sale must not silently combine traced and untraced quantities.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertDatabaseHas('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $saleOrderId,
            'status' => 'draft',
        ]);
        self::assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'sale')
            ->where('reference_type', 'sale_order')
            ->where('reference_id', $saleOrderId)
            ->count());
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '3.0000',
        ]);
    }


    public function test_manufacturing_issue_reversal_mirrors_the_exact_original_lot_allocation(): void
    {
        [$owner, $tenant, $workspace] = $this->business('بازیابی بچ مصرف‌شده در تولید');
        $productId = $this->product($owner, $workspace, 'TRACE-MFG-ISSUE-REVERSAL-001');
        [$operations, $warehouseId, $purchaseOrderId, $purchaseItemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'MFG-ISSUE-REVERSAL-001',
        );

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'traceability-mfg-issue-receipt',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '2.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-MFG-ISSUE-REV',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        $traceability = app(InventoryTraceabilityService::class);
        $originalMovementId = 0;
        $reversalMovementId = 0;

        DB::transaction(function () use (
            $tenant,
            $workspace,
            $warehouseId,
            $productId,
            $owner,
            $traceability,
            &$originalMovementId,
            &$reversalMovementId,
        ): void {
            $originalMovementId = (int) DB::table('operations_inventory_movements')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'type' => 'manufacturing_consumption',
                'reason' => 'مصرف مواد اولیه آزمون',
                'quantity' => '-1.0000',
                'reference_type' => 'manufacturing_order',
                'reference_id' => 991001,
                'unit_cost' => '2.0000',
                'total_cost' => '2.0000',
                'valuation_currency' => 'USD',
                'idempotency_key' => 'traceability-mfg-original-consumption-001',
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $traceability->allocateOutboundMovementByFefo(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $warehouseId,
                $originalMovementId,
                $owner,
                'manufacturing_consumption',
            );

            $reversalMovementId = (int) DB::table('operations_inventory_movements')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'type' => 'manufacturing_consumption_reversal',
                'reason' => 'برگشت مصرف مواد آزمون',
                'quantity' => '1.0000',
                'reference_type' => 'manufacturing_material_issue_reversal',
                'reference_id' => 991002,
                'unit_cost' => '2.0000',
                'total_cost' => '2.0000',
                'valuation_currency' => 'USD',
                'idempotency_key' => 'traceability-mfg-reversal-movement-001',
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $traceability->mirrorReversalAllocations(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $warehouseId,
                $originalMovementId,
                $reversalMovementId,
                $owner,
                'manufacturing_consumption',
                'manufacturing_consumption_reversal',
                'manufacturing_material_issue_reversal',
                991002,
            );
        });

        $read = static function (int $movementId) use ($tenant, $workspace): array {
            return DB::table('operations_inventory_movement_traceability as allocations')
                ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.movement_id', $movementId)
                ->orderBy('units.identifier')
                ->get(['units.identifier', 'allocations.quantity'])
                ->map(static fn (object $row): array => [
                    'identifier' => (string) $row->identifier,
                    'quantity' => Decimal::add((string) $row->quantity, '0'),
                ])
                ->all();
        };

        $expected = [[
            'identifier' => 'LOT-MFG-ISSUE-REV',
            'quantity' => '1.0000',
        ]];
        self::assertSame($expected, $read($originalMovementId));
        self::assertSame($expected, $read($reversalMovementId));

        // A retry with the exact same immutable mapping is idempotent.
        $traceability->mirrorReversalAllocations(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $productId,
            $warehouseId,
            $originalMovementId,
            $reversalMovementId,
            $owner,
            'manufacturing_consumption',
            'manufacturing_consumption_reversal',
            'manufacturing_material_issue_reversal',
            991002,
        );
        self::assertSame(1, DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('movement_id', $reversalMovementId)
            ->count());
    }


    public function test_manufacturing_finished_output_persists_scanned_lot_and_rolls_back_mismatched_quantity(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ردیابی محصول نهایی تولید');
        $productId = $this->product($owner, $workspace, 'TRACE-MFG-OUTPUT-001');
        [$operations, $warehouseId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'MFG-OUTPUT-001',
        );

        $movementId = $operations->receiveManufacturingStock(
            $workspace->getKey(),
            $owner,
            $productId,
            $warehouseId,
            '2.0000',
            '3.0000',
            'USD',
            'traceability-manufacturing-output-001',
            880001,
            'رسید محصول نهایی آزمون',
            [[
                'raw_value' => '(01)00036000291452(10)LOT-FINISHED-001(17)271231',
                'quantity' => '2.0000',
                'format' => 'GS1-128',
            ]],
        );

        self::assertDatabaseHas('operations_inventory_movements', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $movementId,
            'type' => 'manufacturing_output',
            'reference_type' => 'manufacturing_order',
            'reference_id' => 880001,
            'quantity' => '2.0000',
        ]);

        $allocation = DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
            ->where('allocations.tenant_id', $tenant->getKey())
            ->where('allocations.workspace_id', $workspace->getKey())
            ->where('allocations.movement_id', $movementId)
            ->first(['units.identifier', 'units.expiry_ai', 'allocations.quantity']);
        self::assertNotNull($allocation);
        self::assertSame('LOT-FINISHED-001', $allocation->identifier);
        self::assertSame('271231', $allocation->expiry_ai);
        self::assertSame('2.0000', Decimal::add((string) $allocation->quantity, '0'));

        try {
            $operations->receiveManufacturingStock(
                $workspace->getKey(),
                $owner,
                $productId,
                $warehouseId,
                '1.0000',
                '3.0000',
                'USD',
                'traceability-manufacturing-output-002',
                880002,
                'رسید نامعتبر محصول نهایی',
                [[
                    'raw_value' => '(01)00036000291452(10)LOT-FINISHED-002',
                    'quantity' => '0.5000',
                    'format' => 'GS1-128',
                ]],
            );
            self::fail('A manufacturing output must not commit when scanned traceability quantity differs from the output movement.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertDatabaseMissing('operations_inventory_movements', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'idempotency_key' => 'traceability-manufacturing-output-002',
        ]);
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
    }


    public function test_manufacturing_output_reversals_restore_exact_fefo_lots_and_remain_idempotent_after_later_reversals(): void
    {
        [$owner, $tenant, $workspace] = $this->business('برگشت جزئی بچ خروجی تولید');
        $productId = $this->product($owner, $workspace, 'TRACE-MFG-OUTPUT-REVERSAL-001');
        $warehouseId = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-MFG-OUTPUT-WH-001',
            'name' => 'انبار خروجی تولید ردیابی',
        ]);

        $bomId = (int) DB::table('manufacturing_boms')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'version' => 1,
            'status' => 'approved',
            'idempotency_key' => 'trace-mfg-output-bom-000001',
            'payload_hash' => hash('sha256', 'trace-mfg-output-bom-000001'),
            'output_quantity' => '5.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = (int) DB::table('manufacturing_production_orders')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'order_number' => 'MFG-TRACE-OUTPUT-REV-001',
            'planned_quantity' => '5.0000',
            'produced_quantity' => '5.0000',
            'status' => 'completed',
            'idempotency_key' => 'trace-mfg-output-order-000001',
            'payload_hash' => hash('sha256', 'trace-mfg-output-order-000001'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $operations = app(SharedOperationsService::class);
        $originalMovementId = $operations->receiveManufacturingStock(
            $workspace->getKey(),
            $owner,
            $productId,
            $warehouseId,
            '5.0000',
            '2.0000',
            'USD',
            'trace-mfg-output-stock-000001',
            $orderId,
            'تولید کالای ردیابی‌شده',
            [
                [
                    'raw_value' => '(01)00036000291452(10)LOT-MFG-EARLY(17)271231',
                    'quantity' => '3.0000',
                    'format' => 'GS1-128',
                ],
                [
                    'raw_value' => '(01)00036000291452(10)LOT-MFG-LATE(17)280229',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ],
            ],
        );

        $outputId = (int) DB::table('manufacturing_production_outputs')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '5.0000',
            'scrap_quantity' => '0.0000',
            'inventory_movement_id' => $originalMovementId,
            'idempotency_key' => 'trace-mfg-output-row-000001',
            'payload_hash' => hash('sha256', 'trace-mfg-output-row-000001'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $createReversal = function (string $quantity, string $key) use (
            $tenant,
            $workspace,
            $productId,
            $warehouseId,
            $outputId,
            $owner,
        ): int {
            return (int) DB::table('operations_inventory_movements')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'type' => 'manufacturing_output_reversal',
                'reason' => 'برگشت جزئی خروجی تولید',
                'quantity' => '-'.$quantity,
                'reference_type' => 'manufacturing_output_reversal',
                'reference_id' => $outputId,
                'unit_cost' => '2.0000',
                'total_cost' => '-'.Decimal::multiply($quantity, '2.0000'),
                'valuation_currency' => 'USD',
                'idempotency_key' => $key,
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };

        $traceability = app(\App\Services\Operations\InventoryTraceabilityService::class);
        $firstReversalId = $createReversal('2.0000', 'trace-mfg-output-reversal-0001');
        $traceability->restoreManufacturingOutputReversal(
            $tenant->getKey(),
            $workspace->getKey(),
            $outputId,
            $originalMovementId,
            $firstReversalId,
            $owner,
        );

        self::assertSame(
            ['LOT-MFG-EARLY'],
            DB::table('operations_inventory_movement_traceability as allocations')
                ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.movement_id', $firstReversalId)
                ->pluck('units.identifier')
                ->all(),
        );

        $secondReversalId = $createReversal('2.0000', 'trace-mfg-output-reversal-0002');
        $traceability->restoreManufacturingOutputReversal(
            $tenant->getKey(),
            $workspace->getKey(),
            $outputId,
            $originalMovementId,
            $secondReversalId,
            $owner,
        );

        self::assertSame(
            ['LOT-MFG-EARLY', 'LOT-MFG-LATE'],
            DB::table('operations_inventory_movement_traceability as allocations')
                ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.movement_id', $secondReversalId)
                ->orderBy('units.identifier')
                ->pluck('units.identifier')
                ->all(),
        );
        self::assertSame(
            ['1.0000', '1.0000'],
            DB::table('operations_inventory_movement_traceability')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('movement_id', $secondReversalId)
                ->orderBy('traceability_unit_id')
                ->pluck('quantity')
                ->map(static fn ($value): string => Decimal::add((string) $value, '0'))
                ->all(),
        );

        // An older idempotency retry must still match its original persisted
        // allocation after a later reversal consumes the remaining early lot.
        $traceability->restoreManufacturingOutputReversal(
            $tenant->getKey(),
            $workspace->getKey(),
            $outputId,
            $originalMovementId,
            $firstReversalId,
            $owner,
        );
        $traceability->restoreManufacturingOutputReversal(
            $tenant->getKey(),
            $workspace->getKey(),
            $outputId,
            $originalMovementId,
            $secondReversalId,
            $owner,
        );

        try {
            DB::transaction(function () use ($createReversal, $traceability, $tenant, $workspace, $outputId, $originalMovementId, $owner): void {
                $thirdReversalId = $createReversal('2.0000', 'trace-mfg-output-reversal-0003');
                $traceability->restoreManufacturingOutputReversal(
                    $tenant->getKey(),
                    $workspace->getKey(),
                    $outputId,
                    $originalMovementId,
                    $thirdReversalId,
                    $owner,
                );
            });
            self::fail('A reversal must not exceed the remaining traceable finished-good output.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        $remaining = DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_traceability_units as units', function ($join): void {
                $join->on('units.id', '=', 'allocations.traceability_unit_id')
                    ->on('units.tenant_id', '=', 'allocations.tenant_id')
                    ->on('units.workspace_id', '=', 'allocations.workspace_id')
                    ->on('units.product_id', '=', 'allocations.product_id');
            })
            ->join('operations_inventory_movements as movements', function ($join): void {
                $join->on('movements.id', '=', 'allocations.movement_id')
                    ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                    ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                    ->on('movements.product_id', '=', 'allocations.product_id');
            })
            ->where('allocations.tenant_id', $tenant->getKey())
            ->where('allocations.workspace_id', $workspace->getKey())
            ->where('allocations.product_id', $productId)
            ->where('movements.warehouse_id', $warehouseId)
            ->groupBy('units.identifier')
            ->select('units.identifier')
            ->selectRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) as quantity',
            )
            ->havingRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) > 0',
            )
            ->orderBy('units.identifier')
            ->get()
            ->map(static fn ($row): array => [
                'identifier' => (string) $row->identifier,
                'quantity' => Decimal::add((string) $row->quantity, '0'),
            ])
            ->all();
        self::assertSame([
            ['identifier' => 'LOT-MFG-LATE', 'quantity' => '1.0000'],
        ], $remaining);
    }

    public function test_manufacturing_output_cannot_mix_traceable_stock_with_an_unlabelled_output(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جلوگیری از خروجی تولید بدون ردیابی');
        $productId = $this->product($owner, $workspace, 'TRACE-MFG-OUTPUT-GUARD-001');
        $warehouseId = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-MFG-OUTPUT-GUARD-WH',
            'name' => 'انبار بچ خروجی تولید',
        ]);
        [$operations, , $orderId, $itemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'MFG-OUTPUT-GUARD-001',
        );
        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'trace-mfg-output-guard-purchase-0001',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '2.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-MFG-OUTPUT',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        try {
            $operations->receiveManufacturingStock(
                $workspace->getKey(),
                $owner,
                $productId,
                (int) DB::table('operations_purchase_orders')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $orderId)
                    ->value('warehouse_id'),
                '1.0000',
                '2.0000',
                'USD',
                'trace-mfg-output-unlabelled-0001',
                991001,
                'خروجی بدون شماره بچ',
            );
            self::fail('Manufacturing must not add untracked output into an existing lot-tracked stock pool.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('traceability', $exception->errors());
        }

        self::assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('type', 'manufacturing_output')
            ->count());
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
    }



    public function test_untraced_legacy_returns_reversals_and_manual_inflows_fail_closed_after_traceability_history(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جلوگیری از برگشت و ورود بدون ردیابی');
        $productId = $this->product($owner, $workspace, 'TRACE-LEGACY-RETURN-GUARD-001');
        [$operations, $warehouseId, $purchaseOrderId, $purchaseItemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '4.0000',
            'LEGACY-RETURN-GUARD-001',
        );

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'traceability-legacy-return-guard-receipt',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '4.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-LEGACY-RETURN(17)271231',
                    'quantity' => '4.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        $insertMovement = static function (
            string $type,
            string $quantity,
            string $referenceType,
            int $referenceId,
            string $idempotencyKey,
        ) use ($tenant, $workspace, $productId, $warehouseId, $owner): int {
            return (int) DB::table('operations_inventory_movements')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'type' => $type,
                'reason' => 'گردش تاریخی بدون تخصیص ردیابی',
                'quantity' => $quantity,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };

        $saleMovementId = $insertMovement(
            'sale',
            '-1.0000',
            'sale_order',
            880001,
            'sale:880001:880002',
        );
        $saleReturnMovementId = $insertMovement(
            'sale_return',
            '1.0000',
            'sale_return',
            880003,
            'traceability-legacy-sale-return-0001',
        );

        try {
            app(InventoryTraceabilityService::class)->restoreSaleReturnMovement(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $warehouseId,
                880001,
                880002,
                $saleMovementId,
                880003,
                $saleReturnMovementId,
                $owner,
            );
            self::fail('A historical sale without lot allocations must not return unlabelled stock into a traceability-managed warehouse.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        $partialSaleMovementId = $insertMovement(
            'sale',
            '-1.0000',
            'sale_order',
            880006,
            'sale:880006:880008',
        );
        $partialSaleReturnMovementId = $insertMovement(
            'sale_return',
            '1.0000',
            'sale_return',
            880007,
            'traceability-partial-sale-return-0001',
        );
        $purchaseMovementIdForTest = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'purchase_receipt')
            ->where('reference_id', $purchaseItemId)
            ->value('id');
        $traceabilityUnitId = (int) DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('movement_id', $purchaseMovementIdForTest)
            ->value('traceability_unit_id');
        DB::table('operations_inventory_movement_traceability')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'movement_id' => $partialSaleMovementId,
            'traceability_unit_id' => $traceabilityUnitId,
            'quantity' => '0.5000',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
        ]);

        try {
            app(InventoryTraceabilityService::class)->restoreSaleReturnMovement(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $warehouseId,
                880006,
                880008,
                $partialSaleMovementId,
                880007,
                $partialSaleReturnMovementId,
                $owner,
            );
            self::fail('A sale movement with partial lot allocations must not restore a full untraced return.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        $issueMovementId = $insertMovement(
            'manufacturing_consumption',
            '-1.0000',
            'manufacturing_order',
            880004,
            'traceability-legacy-manufacturing-issue-0001',
        );
        $issueReversalMovementId = $insertMovement(
            'manufacturing_consumption_reversal',
            '1.0000',
            'manufacturing_material_issue_reversal',
            880005,
            'traceability-legacy-manufacturing-reversal-0001',
        );

        try {
            app(InventoryTraceabilityService::class)->mirrorReversalAllocations(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $warehouseId,
                $issueMovementId,
                $issueReversalMovementId,
                $owner,
                'manufacturing_consumption',
                'manufacturing_consumption_reversal',
                'manufacturing_material_issue_reversal',
                880005,
            );
            self::fail('A historical manufacturing issue without lot allocations must not restore unlabelled stock into a traceability-managed warehouse.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        try {
            $operations->adjustInventory($workspace->getKey(), $owner, [
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'direction' => 'in',
                'quantity' => '1.0000',
                'idempotency_key' => 'traceability-legacy-adjustment-in-0001',
            ]);
            self::fail('A manual positive adjustment must not add unlabelled stock after traceability history exists.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('quantity', $exception->errors());
        }

        $purchaseMovementId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'purchase_receipt')
            ->where('reference_id', $purchaseItemId)
            ->value('id');
        $traceableQuantity = DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('movement_id', $purchaseMovementId)
            ->sum('quantity');
        self::assertSame('4.0000', Decimal::add((string) $traceableQuantity, '0'));
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '4.0000',
        ]);
    }


    public function test_traced_receipt_cannot_be_added_on_top_of_preexisting_untraced_physical_stock(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مغایرت موجودی قدیمی با بچ جدید');
        $productId = $this->product($owner, $workspace, 'TRACE-LEGACY-PHYSICAL-POOL-001');
        $operations = app(SharedOperationsService::class);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-LEGACY-PHYSICAL-POOL-WH',
            'name' => 'انبار موجودی قدیمی بدون بچ',
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'trace-legacy-physical-opening-01',
        ]);

        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده بچ جدید',
            'type' => 'supplier',
        ]);
        $orderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'trace-legacy-physical-order-001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->value('id');

        try {
            $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => 'trace-legacy-physical-receipt-01',
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => '1.0000',
                    'traceability' => [[
                        'raw_value' => '(01)00036000291452(10)LOT-NEW-OLD-STOCK',
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ]],
                ]],
            ]);
            self::fail('A new lot cannot be attached while the previous physical stock has no matching lot ledger.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
        self::assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'purchase_receipt')
            ->where('reference_id', $itemId)
            ->count());
        self::assertSame(0, DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'trace-legacy-physical-receipt-01')
            ->count());
    }

    public function test_untraced_warehouse_transfer_cannot_enter_a_traceability_managed_destination(): void
    {
        [$owner, $tenant, $workspace] = $this->business('انتقال موجودی بدون بچ به انبار بچ‌دار');
        $productId = $this->product($owner, $workspace, 'TRACE-TRANSFER-UNLABELLED-001');
        $operations = app(SharedOperationsService::class);
        $sourceWarehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-TRANSFER-UNLABELLED-SOURCE',
            'name' => 'انبار مبدأ بدون ردیابی',
        ]);
        $destinationWarehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-TRANSFER-UNLABELLED-DEST',
            'name' => 'انبار مقصد دارای بچ',
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $sourceWarehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'trace-transfer-unlabelled-source-01',
        ]);

        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده موجودی مقصد',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $destinationWarehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'trace-transfer-destination-order-01',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $purchaseItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'trace-transfer-destination-receipt-01',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '2.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-TRANSFER-DEST',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        try {
            $operations->transferInventory($workspace->getKey(), $owner, [
                'product_id' => $productId,
                'from_warehouse_id' => $sourceWarehouseId,
                'to_warehouse_id' => $destinationWarehouseId,
                'quantity' => '1.0000',
                'idempotency_key' => 'trace-transfer-unlabelled-attempt-01',
            ]);
            self::fail('An untraced source movement must not create mixed inventory in a traceability-managed destination.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $sourceWarehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $destinationWarehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
        self::assertSame(0, DB::table('operations_inventory_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'trace-transfer-unlabelled-attempt-01')
            ->count());
    }


    public function test_stocktake_can_initialize_complete_lot_traceability_for_an_unchanged_legacy_balance(): void
    {
        [$owner, $tenant, $workspace] = $this->business('افتتاحیه ردیابی موجودی قدیمی');
        $productId = $this->product($owner, $workspace, 'TRACE-LEGACY-OPENING-001');
        $operations = app(SharedOperationsService::class);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-LEGACY-OPENING-WH',
            'name' => 'انبار قدیمی برای افتتاح ردیابی',
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'trace-legacy-opening-stock-0001',
        ]);

        $stocktakeData = [
            'warehouse_id' => $warehouseId,
            'reason' => 'افتتاح دفتر بچ و سریال موجودی قدیمی',
            'idempotency_key' => 'trace-legacy-opening-stocktake-0001',
            'items' => [[
                'product_id' => $productId,
                'counted_quantity' => '5.0000',
                'note' => 'مقدار فیزیکی بدون تغییر؛ شناسه‌های تاریخی ثبت شدند.',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-LEGACY-OPEN-A(17)281231',
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-LEGACY-OPEN-B(17)291231',
                        'quantity' => '3.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ];

        $stocktakeId = $operations->recordStocktake($workspace->getKey(), $owner, $stocktakeData);
        self::assertSame(
            $stocktakeId,
            $operations->recordStocktake($workspace->getKey(), $owner, $stocktakeData),
        );

        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
            'average_unit_cost' => '2.0000',
            'valuation_currency' => 'USD',
        ]);

        $opening = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'stocktake_traceability_opening')
            ->where('reference_id', $stocktakeId)
            ->first();
        $offset = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'stocktake_traceability_offset')
            ->where('reference_id', $stocktakeId)
            ->first();
        self::assertNotNull($opening);
        self::assertNotNull($offset);
        self::assertSame('5.0000', Decimal::add((string) $opening->quantity, '0'));
        self::assertSame('-5.0000', Decimal::add((string) $offset->quantity, '0'));

        $snapshots = DB::table('operations_stocktake_traceability_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $stocktakeId)
            ->orderBy('traceability_unit_id')
            ->get();
        self::assertCount(2, $snapshots);
        self::assertSame(
            ['2.0000', '3.0000'],
            $snapshots->pluck('system_quantity')->map(static fn ($value): string => Decimal::add((string) $value, '0'))->all(),
        );
        self::assertSame(
            ['2.0000', '3.0000'],
            $snapshots->pluck('counted_quantity')->map(static fn ($value): string => Decimal::add((string) $value, '0'))->all(),
        );
        self::assertSame(
            ['0.0000', '0.0000'],
            $snapshots->pluck('difference_quantity')->map(static fn ($value): string => Decimal::add((string) $value, '0'))->all(),
        );
        self::assertSame(0, $snapshots->whereNotNull('adjustment_movement_id')->count());

        $traceable = DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_traceability_units as units', function ($join): void {
                $join->on('units.id', '=', 'allocations.traceability_unit_id')
                    ->on('units.tenant_id', '=', 'allocations.tenant_id')
                    ->on('units.workspace_id', '=', 'allocations.workspace_id')
                    ->on('units.product_id', '=', 'allocations.product_id');
            })
            ->join('operations_inventory_movements as movements', function ($join): void {
                $join->on('movements.id', '=', 'allocations.movement_id')
                    ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                    ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                    ->on('movements.product_id', '=', 'allocations.product_id');
            })
            ->where('allocations.tenant_id', $tenant->getKey())
            ->where('allocations.workspace_id', $workspace->getKey())
            ->where('allocations.product_id', $productId)
            ->where('movements.warehouse_id', $warehouseId)
            ->groupBy('units.identifier')
            ->orderBy('units.identifier')
            ->select('units.identifier')
            ->selectRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) as quantity',
            )
            ->get()
            ->map(static fn (object $row): array => [
                'identifier' => (string) $row->identifier,
                'quantity' => Decimal::add((string) $row->quantity, '0'),
            ])
            ->all();
        self::assertSame([
            ['identifier' => 'LOT-LEGACY-OPEN-A', 'quantity' => '2.0000'],
            ['identifier' => 'LOT-LEGACY-OPEN-B', 'quantity' => '3.0000'],
        ], $traceable);

        self::assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'stocktake_traceability_opening')
            ->where('reference_id', $stocktakeId)
            ->count());
        self::assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'stocktake_traceability_offset')
            ->where('reference_id', $stocktakeId)
            ->count());

        try {
            $operations->adjustInventory($workspace->getKey(), $owner, [
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'direction' => 'in',
                'quantity' => '1.0000',
                'idempotency_key' => 'trace-legacy-opening-unlabelled-inflow',
            ]);
            self::fail('Unlabelled stock inflows must be blocked after traceability has been initialized.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('quantity', $exception->errors());
        }
    }

    public function test_legacy_traceability_initialization_requires_an_unchanged_physical_count(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جلوگیری از افتتاح ردیابی با اختلاف فیزیکی');
        $productId = $this->product($owner, $workspace, 'TRACE-LEGACY-OPENING-MISMATCH-001');
        $operations = app(SharedOperationsService::class);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRACE-LEGACY-OPENING-MISMATCH-WH',
            'name' => 'انبار قدیمی دارای اختلاف',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'trace-legacy-opening-mismatch-stock-001',
        ]);

        try {
            $operations->recordStocktake($workspace->getKey(), $owner, [
                'warehouse_id' => $warehouseId,
                'reason' => 'افتتاح ردیابی با مقدار نادرست',
                'idempotency_key' => 'trace-legacy-opening-mismatch-count-001',
                'items' => [[
                    'product_id' => $productId,
                    'counted_quantity' => '4.0000',
                    'note' => null,
                    'traceability' => [[
                        'raw_value' => '(01)00036000291452(10)LOT-OPEN-MISMATCH',
                        'quantity' => '4.0000',
                        'format' => 'GS1-128',
                    ]],
                ]],
            ]);
            self::fail('Legacy traceability initialization must not hide a physical stock discrepancy.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertSame(0, DB::table('operations_stocktakes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'trace-legacy-opening-mismatch-count-001')
            ->count());
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
            'average_unit_cost' => '2.0000',
            'valuation_currency' => 'USD',
        ]);
        self::assertSame(0, DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->count());
    }


    public function test_product_cannot_switch_from_lot_to_serial_tracking_in_another_warehouse(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مدل ردیابی ثابت هر کالا در همه انبارها');
        $productId = $this->product($owner, $workspace, 'TRACE-GLOBAL-KIND-001');
        [$operations, $lotWarehouseId, $lotOrderId, $lotItemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'GLOBAL-KIND-LOT',
        );
        $operations->receivePurchase($workspace->getKey(), $lotOrderId, $owner, [
            'idempotency_key' => 'trace-global-kind-lot-receipt',
            'items' => [[
                'order_item_id' => $lotItemId,
                'quantity' => '2.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-GLOBAL-KIND-001(17)281231',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        [$sameOperations, $serialWarehouseId, $serialOrderId, $serialItemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '1.0000',
            'GLOBAL-KIND-SERIAL',
        );

        try {
            $sameOperations->receivePurchase($workspace->getKey(), $serialOrderId, $owner, [
                'idempotency_key' => 'trace-global-kind-serial-receipt',
                'items' => [[
                    'order_item_id' => $serialItemId,
                    'quantity' => '1.0000',
                    'traceability' => [[
                        'raw_value' => '(01)00036000291452(21)SERIAL-GLOBAL-KIND-001',
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ]],
                ]],
            ]);
            self::fail('A product already tracked by lot must not switch to serial tracking in another warehouse.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $lotWarehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
        self::assertDatabaseMissing('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $serialWarehouseId,
            'product_id' => $productId,
        ]);
        self::assertDatabaseMissing('operations_purchase_receipts', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'idempotency_key' => 'trace-global-kind-serial-receipt',
        ]);
        self::assertSame(0, DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'serial')
            ->count());
    }


    public function test_fefo_skips_expired_lots_and_blocks_sales_when_only_expired_stock_remains(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جلوگیری از فروش بچ منقضی');
        $productId = $this->product($owner, $workspace, 'TRACE-EXPIRED-FEFO-001');
        [$operations, $warehouseId, $purchaseOrderId, $purchaseItemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '2.0000',
            'EXPIRED-FEFO-001',
        );

        $utcToday = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $expiredDate = $utcToday->modify('-1 day')->format('ymd');
        $availableDate = $utcToday->modify('+1 day')->format('ymd');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'trace-expired-fefo-receipt-001',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '2.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-ALREADY-EXPIRED(17)'.$expiredDate,
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-NOT-EXPIRED(17)'.$availableDate,
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'trace-expired-fefo-sale-001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '5.0000',
            ]],
        ]);
        $saleItemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleOrderId)
            ->value('id');

        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);

        $saleMovementId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'sale')
            ->where('reference_type', 'sale_order')
            ->where('reference_id', $saleOrderId)
            ->where('idempotency_key', 'sale:'.$saleOrderId.':'.$saleItemId)
            ->value('id');
        self::assertGreaterThan(0, $saleMovementId);

        $soldLots = DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
            ->where('allocations.tenant_id', $tenant->getKey())
            ->where('allocations.workspace_id', $workspace->getKey())
            ->where('allocations.movement_id', $saleMovementId)
            ->pluck('units.identifier')
            ->all();
        self::assertSame(['LOT-NOT-EXPIRED'], $soldLots);

        $secondSaleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'trace-expired-fefo-sale-002',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '5.0000',
            ]],
        ]);

        try {
            $operations->postSale($workspace->getKey(), $secondSaleId, $owner, []);
            self::fail('A sale must not consume stock when every remaining lot is expired.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertDatabaseHas('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $secondSaleId,
            'status' => 'draft',
        ]);
        self::assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'sale')
            ->where('reference_type', 'sale_order')
            ->where('reference_id', $secondSaleId)
            ->count());
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '1.0000',
        ]);
    }


    public function test_fefo_blocks_sale_of_a_lot_past_its_gs1_sell_by_date(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جلوگیری از فروش پس از تاریخ Sell-By');
        $productId = $this->product($owner, $workspace, 'TRACE-SELL-BY-FEFO-001');
        [$operations, $warehouseId, $purchaseOrderId, $purchaseItemId] = $this->purchase(
            $owner,
            $workspace,
            $productId,
            '1.0000',
            'SELL-BY-FEFO-001',
        );

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'trace-sell-by-fefo-receipt-001',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '1.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-PAST-SELL-BY(16)261226',
                    'quantity' => '1.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'trace-sell-by-fefo-sale-001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '5.0000',
            ]],
        ]);

        try {
            $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);
            self::fail('A sale must not allocate a lot that is past its GS1 sell-by date.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items', $exception->errors());
        }

        self::assertDatabaseHas('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $saleOrderId,
            'status' => 'draft',
        ]);
        self::assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '1.0000',
        ]);
    }

}