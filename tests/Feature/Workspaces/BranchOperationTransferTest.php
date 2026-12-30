<?php

namespace Tests\Feature\Workspaces;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\BranchOperationTransferService;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BranchOperationTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_transfer_runs_through_request_approval_dispatch_receipt_and_completion(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $workspace, $source, $destination, '10.0000');

        $service = app(BranchOperationTransferService::class);
        $data = $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '4.0000');
        $transferId = $service->createDraft($source, $owner, $data);

        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'organization_id' => $source->organization_id,
            'source_branch_id' => $source->getKey(),
            'destination_branch_id' => $destination->getKey(),
            'status' => 'draft',
        ]);

        $service->request($source, $owner, $transferId);
        $service->approve($destination, $admin, $transferId);
        $service->ship($source, $owner, $transferId);

        $transitWarehouseId = (int) DB::table('branch_operation_transfers')
            ->where('id', $transferId)
            ->value('transit_warehouse_id');

        $this->assertGreaterThan(0, $transitWarehouseId);
        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'in_transit',
        ]);
        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '6.0000');
        $this->assertStock($tenant, $workspace, $product, $transitWarehouseId, '4.0000');

        $service->receive($destination, $admin, $transferId);

        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'received',
        ]);
        $this->assertStock($tenant, $workspace, $product, $transitWarehouseId, '0.0000');
        $this->assertStock($tenant, $workspace, $product, $destinationWarehouse, '4.0000');

        $service->complete($destination, $admin, $transferId);

        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('operations_warehouses', [
            'id' => $transitWarehouseId,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseCount('operations_inventory_movements', 5);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'branch.operation_transfer.completed',
            'subject_id' => $transferId,
        ]);
    }

    public function test_traceable_lots_survive_both_phases_of_a_branch_transfer(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        $operations = app(SharedOperationsService::class);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-trace-product-seed-001',
            'sku' => 'BRANCH-TRACE-SKU',
            'name' => 'کالای دارای بچ قابل انتقال',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => '036000291452',
        ]);
        $sourceWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-TRACE-SOURCE-WH',
            'name' => 'انبار ردیابی مبدأ',
            'branch_id' => $source->getKey(),
        ]);
        $destinationWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-TRACE-DEST-WH',
            'name' => 'انبار ردیابی مقصد',
            'branch_id' => $destination->getKey(),
        ]);
        $supplier = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده کالای دارای بچ',
            'type' => 'supplier',
        ]);
        $purchaseOrder = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplier,
            'warehouse_id' => $sourceWarehouse,
            'currency' => 'IRR',
            'idempotency_key' => 'branch-trace-purchase-order-001',
            'items' => [[
                'product_id' => $product,
                'quantity' => '4.0000',
                'unit_price' => '1000.0000',
            ]],
        ]);
        $purchaseItem = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrder)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrder, $owner, [
            'idempotency_key' => 'branch-trace-purchase-receipt-001',
            'items' => [[
                'order_item_id' => $purchaseItem,
                'quantity' => '4.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-BRANCH-EARLY(17)770101',
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-BRANCH-LATE(17)280229',
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $transferService = app(BranchOperationTransferService::class);
        $transferId = $transferService->createDraft(
            $source,
            $owner,
            $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '3.0000'),
        );
        $transferService->request($source, $owner, $transferId);
        $transferService->approve($destination, $admin, $transferId);
        $transferService->ship($source, $owner, $transferId);

        $transitWarehouse = (int) DB::table('branch_operation_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $transferId)
            ->value('transit_warehouse_id');
        self::assertGreaterThan(0, $transitWarehouse);

        $movementAllocations = static function (int $movementId) use ($tenant, $workspace): array {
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
                ->map(static fn ($row): array => [
                    'identifier' => (string) $row->identifier,
                    'quantity' => \App\Support\Operations\Decimal::add((string) $row->quantity, '0'),
                ])
                ->all();
        };

        $movementId = static function (string $type) use ($tenant, $workspace, $transferId): int {
            return (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('reference_type', 'branch_operation_transfer')
                ->where('reference_id', $transferId)
                ->where('type', $type)
                ->value('id');
        };

        $expectedShipped = [
            ['identifier' => 'LOT-BRANCH-EARLY', 'quantity' => '2.0000'],
            ['identifier' => 'LOT-BRANCH-LATE', 'quantity' => '1.0000'],
        ];
        $sourceOutId = $movementId('branch_transfer_out');
        $transitInId = $movementId('branch_transfer_in_transit');
        self::assertGreaterThan(0, $sourceOutId);
        self::assertGreaterThan(0, $transitInId);
        self::assertSame($expectedShipped, $movementAllocations($sourceOutId));
        self::assertSame($expectedShipped, $movementAllocations($transitInId));

        $transferService->receive($destination, $admin, $transferId);
        $transitOutId = $movementId('branch_transfer_out_transit');
        $destinationInId = $movementId('branch_transfer_received');
        self::assertGreaterThan(0, $transitOutId);
        self::assertGreaterThan(0, $destinationInId);
        self::assertSame($expectedShipped, $movementAllocations($transitOutId));
        self::assertSame($expectedShipped, $movementAllocations($destinationInId));

        $traceableBalances = DB::table('operations_inventory_movement_traceability as allocations')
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
            ->where('allocations.product_id', $product)
            ->groupBy('movements.warehouse_id', 'units.identifier')
            ->select(['movements.warehouse_id', 'units.identifier'])
            ->selectRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) as on_hand_quantity',
            )
            ->havingRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) > 0',
            )
            ->orderBy('movements.warehouse_id')
            ->orderBy('units.identifier')
            ->get()
            ->map(static fn ($row): array => [
                'warehouse_id' => (int) $row->warehouse_id,
                'identifier' => (string) $row->identifier,
                'quantity' => \App\Support\Operations\Decimal::add((string) $row->on_hand_quantity, '0'),
            ])
            ->all();

        self::assertSame([
            [
                'warehouse_id' => $sourceWarehouse,
                'identifier' => 'LOT-BRANCH-LATE',
                'quantity' => '1.0000',
            ],
            [
                'warehouse_id' => $destinationWarehouse,
                'identifier' => 'LOT-BRANCH-EARLY',
                'quantity' => '2.0000',
            ],
            [
                'warehouse_id' => $destinationWarehouse,
                'identifier' => 'LOT-BRANCH-LATE',
                'quantity' => '1.0000',
            ],
        ], $traceableBalances);

        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '1.0000');
        $this->assertStock($tenant, $workspace, $product, $transitWarehouse, '0.0000');
        $this->assertStock($tenant, $workspace, $product, $destinationWarehouse, '3.0000');
    }

    public function test_explicitly_scanned_lot_is_preserved_instead_of_fefo_selection(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        $operations = app(SharedOperationsService::class);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-explicit-lot-product',
            'sku' => 'BRANCH-EXPLICIT-LOT',
            'name' => 'کالای دارای انتخاب بچ',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => '036000291452',
        ]);
        $sourceWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-EXPLICIT-LOT-SOURCE',
            'name' => 'انبار مبدأ انتخاب بچ',
            'branch_id' => $source->getKey(),
        ]);
        $destinationWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-EXPLICIT-LOT-DEST',
            'name' => 'انبار مقصد انتخاب بچ',
            'branch_id' => $destination->getKey(),
        ]);
        $supplier = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده انتخاب بچ',
            'type' => 'supplier',
        ]);
        $purchaseOrder = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplier,
            'warehouse_id' => $sourceWarehouse,
            'currency' => 'IRR',
            'idempotency_key' => 'branch-explicit-lot-po',
            'items' => [[
                'product_id' => $product,
                'quantity' => '4.0000',
                'unit_price' => '1000.0000',
            ]],
        ]);
        $purchaseItem = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrder)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrder, $owner, [
            'idempotency_key' => 'branch-explicit-lot-receipt',
            'items' => [[
                'order_item_id' => $purchaseItem,
                'quantity' => '4.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-EXPLICIT-EARLY(17)770101',
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-EXPLICIT-LATE(17)280229',
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $transferData = $this->transferData(
            $destination,
            $product,
            $sourceWarehouse,
            $destinationWarehouse,
            '1.0000',
        );
        $transferData['idempotency_key'] = 'branch-explicit-lot-transfer';
        $transferData['items'][0]['traceability'] = [[
            'raw_value' => '(01)00036000291452(10)LOT-EXPLICIT-LATE(17)280229',
            'quantity' => '1.0000',
            'format' => 'GS1-128',
        ]];

        $transferService = app(BranchOperationTransferService::class);
        $transferId = $transferService->createDraft($source, $owner, $transferData);
        $transferItem = DB::table('branch_operation_transfer_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('transfer_id', $transferId)
            ->first();

        self::assertNotNull($transferItem);
        $storedAllocations = json_decode(
            (string) $transferItem->traceability_units,
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertCount(1, $storedAllocations);
        $selectedUnit = DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $storedAllocations[0]['traceability_unit_id'])
            ->first();
        self::assertSame('LOT-EXPLICIT-LATE', $selectedUnit->identifier);

        $transferService->request($source, $owner, $transferId);
        $transferService->approve($destination, $admin, $transferId);
        $transferService->ship($source, $owner, $transferId);

        $movementAllocations = static function (string $idempotencyKey) use ($tenant, $workspace, $product): array {
            $movementId = (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->value('id');

            return DB::table('operations_inventory_movement_traceability as allocations')
                ->join('operations_inventory_traceability_units as units', function ($join): void {
                    $join->on('units.id', '=', 'allocations.traceability_unit_id')
                        ->on('units.tenant_id', '=', 'allocations.tenant_id')
                        ->on('units.workspace_id', '=', 'allocations.workspace_id')
                        ->on('units.product_id', '=', 'allocations.product_id');
                })
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.product_id', $product)
                ->where('allocations.movement_id', $movementId)
                ->get(['units.identifier', 'allocations.quantity'])
                ->map(static fn ($row): array => [
                    'identifier' => (string) $row->identifier,
                    'quantity' => \App\Support\Operations\Decimal::add((string) $row->quantity, '0'),
                ])
                ->all();
        };

        $baseKey = 'branch-transfer-'.$transferId.'-item-'.$transferItem->id;
        $expected = [[
            'identifier' => 'LOT-EXPLICIT-LATE',
            'quantity' => '1.0000',
        ]];
        self::assertSame($expected, $movementAllocations($baseKey.'-source-out'));
        self::assertSame($expected, $movementAllocations($baseKey.'-transit-in'));

        $transferService->receive($destination, $admin, $transferId);
        self::assertSame($expected, $movementAllocations($baseKey.'-transit-out'));
        self::assertSame($expected, $movementAllocations($baseKey.'-destination-in'));

        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '3.0000');
        $this->assertStock($tenant, $workspace, $product, $destinationWarehouse, '1.0000');
    }

    public function test_transfer_draft_rejects_a_lot_that_only_exists_in_another_source_branch_warehouse(): void
    {
        [$owner, , $tenant, $workspace, $source, $destination] = $this->scenario();
        $operations = app(SharedOperationsService::class);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-foreign-lot-product',
            'sku' => 'BRANCH-FOREIGN-LOT',
            'name' => 'کالای دارای بچ در انبار دیگر',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => '036000291452',
        ]);
        $sourceWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-FOREIGN-LOT-SOURCE',
            'name' => 'انبار مبدأ بدون بچ',
            'branch_id' => $source->getKey(),
        ]);
        $otherSourceWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-FOREIGN-LOT-OTHER',
            'name' => 'انبار دیگر همان شعبه',
            'branch_id' => $source->getKey(),
        ]);
        $destinationWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-FOREIGN-LOT-DEST',
            'name' => 'انبار مقصد',
            'branch_id' => $destination->getKey(),
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $sourceWarehouse,
            'direction' => 'in',
            'quantity' => '1.0000',
            'idempotency_key' => 'branch-foreign-lot-source-untracked-stock',
        ]);
        $supplier = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده بچ انبار دیگر',
            'type' => 'supplier',
        ]);
        $purchaseOrder = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplier,
            'warehouse_id' => $otherSourceWarehouse,
            'currency' => 'IRR',
            'idempotency_key' => 'branch-foreign-lot-po',
            'items' => [[
                'product_id' => $product,
                'quantity' => '2.0000',
                'unit_price' => '1000.0000',
            ]],
        ]);
        $purchaseItem = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrder)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrder, $owner, [
            'idempotency_key' => 'branch-foreign-lot-receipt',
            'items' => [[
                'order_item_id' => $purchaseItem,
                'quantity' => '2.0000',
                'traceability' => [[
                    'raw_value' => '(01)00036000291452(10)LOT-IN-OTHER-WAREHOUSE(17)280229',
                    'quantity' => '2.0000',
                    'format' => 'GS1-128',
                ]],
            ]],
        ]);

        $transferData = $this->transferData(
            $destination,
            $product,
            $sourceWarehouse,
            $destinationWarehouse,
            '1.0000',
        );
        $transferData['idempotency_key'] = 'branch-foreign-lot-transfer';
        $transferData['items'][0]['traceability'] = [[
            'raw_value' => '(01)00036000291452(10)LOT-IN-OTHER-WAREHOUSE(17)280229',
            'quantity' => '1.0000',
            'format' => 'GS1-128',
        ]];

        try {
            app(BranchOperationTransferService::class)->createDraft(
                $source,
                $owner,
                $transferData,
            );
            $this->fail('A lot held only in another warehouse must not be selectable for this source warehouse.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('branch_operation_transfers', 0);
        }

        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '1.0000');
        $this->assertStock($tenant, $workspace, $product, $otherSourceWarehouse, '2.0000');
    }

    public function test_dispatch_rolls_back_when_a_draft_selected_lot_was_consumed_before_shipment(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        $operations = app(SharedOperationsService::class);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-stale-lot-product',
            'sku' => 'BRANCH-STALE-LOT',
            'name' => 'کالای دارای بچ رزروشده در پیش‌نویس',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => '036000291452',
        ]);
        $sourceWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-STALE-LOT-SOURCE',
            'name' => 'انبار مبدأ بچ انتخابی',
            'branch_id' => $source->getKey(),
        ]);
        $destinationWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-STALE-LOT-DEST',
            'name' => 'انبار مقصد بچ انتخابی',
            'branch_id' => $destination->getKey(),
        ]);
        $supplier = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده بچ‌های انتقال',
            'type' => 'supplier',
        ]);
        $purchaseOrder = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplier,
            'warehouse_id' => $sourceWarehouse,
            'currency' => 'IRR',
            'idempotency_key' => 'branch-stale-lot-po',
            'items' => [[
                'product_id' => $product,
                'quantity' => '3.0000',
                'unit_price' => '1000.0000',
            ]],
        ]);
        $purchaseItem = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrder)
            ->value('id');
        $utcToday = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $earlyExpiry = $utcToday->modify('+30 days')->format('ymd');
        $lateExpiry = $utcToday->modify('+60 days')->format('ymd');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrder, $owner, [
            'idempotency_key' => 'branch-stale-lot-receipt',
            'items' => [[
                'order_item_id' => $purchaseItem,
                'quantity' => '3.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-SELECTED-THEN-SOLD(17)'.$earlyExpiry,
                        'quantity' => '1.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-REMAINING-IN-STOCK(17)'.$lateExpiry,
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $transferData = $this->transferData(
            $destination,
            $product,
            $sourceWarehouse,
            $destinationWarehouse,
            '1.0000',
        );
        $transferData['idempotency_key'] = 'branch-stale-lot-transfer';
        $transferData['items'][0]['traceability'] = [[
            'raw_value' => '(01)00036000291452(10)LOT-SELECTED-THEN-SOLD(17)'.$earlyExpiry,
            'quantity' => '1.0000',
            'format' => 'GS1-128',
        ]];

        $transferService = app(BranchOperationTransferService::class);
        $transferId = $transferService->createDraft($source, $owner, $transferData);
        $transferService->request($source, $owner, $transferId);
        $transferService->approve($destination, $admin, $transferId);

        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $sourceWarehouse,
            'currency' => 'IRR',
            'idempotency_key' => 'branch-stale-lot-sale',
            'items' => [[
                'product_id' => $product,
                'quantity' => '1.0000',
                'unit_price' => '1500.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);

        try {
            $transferService->ship($source, $owner, $transferId);
            $this->fail('A transfer must not ship a lot that was consumed after its draft was created.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('branch_operation_transfers', [
                'id' => $transferId,
                'status' => 'approved',
                'transit_warehouse_id' => null,
            ]);
        }

        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '2.0000');
        self::assertSame(0, DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $product)
            ->where('warehouse_id', $destinationWarehouse)
            ->where('quantity', '>', '0')
            ->count());
        self::assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'branch_operation_transfer')
            ->where('reference_id', $transferId)
            ->count());
    }

    public function test_transfer_dispatch_rejects_a_lot_that_was_consumed_after_draft_and_rolls_back(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        $operations = app(SharedOperationsService::class);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-stale-lot-product',
            'sku' => 'BRANCH-STALE-LOT',
            'name' => 'کالای دارای انتخاب بچ در پیش‌نویس',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => '036000291452',
        ]);
        $sourceWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-STALE-LOT-SOURCE',
            'name' => 'انبار مبدأ انتخاب منقضی',
            'branch_id' => $source->getKey(),
        ]);
        $destinationWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-STALE-LOT-DEST',
            'name' => 'انبار مقصد انتخاب منقضی',
            'branch_id' => $destination->getKey(),
        ]);
        $supplier = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده بچ‌های هم‌زمان',
            'type' => 'supplier',
        ]);
        $purchaseOrder = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplier,
            'warehouse_id' => $sourceWarehouse,
            'currency' => 'IRR',
            'idempotency_key' => 'branch-stale-lot-po',
            'items' => [[
                'product_id' => $product,
                'quantity' => '4.0000',
                'unit_price' => '1000.0000',
            ]],
        ]);
        $purchaseItem = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrder)
            ->value('id');
        $utcToday = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $earlyExpiry = $utcToday->modify('+30 days')->format('ymd');
        $lateExpiry = $utcToday->modify('+60 days')->format('ymd');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrder, $owner, [
            'idempotency_key' => 'branch-stale-lot-receipt',
            'items' => [[
                'order_item_id' => $purchaseItem,
                'quantity' => '4.0000',
                'traceability' => [
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-SELECTED-STALE(17)'.$earlyExpiry,
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                    [
                        'raw_value' => '(01)00036000291452(10)LOT-REMAINING-AVAILABLE(17)'.$lateExpiry,
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ],
                ],
            ]],
        ]);

        $transferService = app(BranchOperationTransferService::class);
        $createSelectedLotDraft = function (string $idempotencyKey) use (
            $transferService,
            $destination,
            $product,
            $sourceWarehouse,
            $destinationWarehouse,
            $source,
            $owner,
            $earlyExpiry,
        ): int {
            $data = $this->transferData(
                $destination,
                $product,
                $sourceWarehouse,
                $destinationWarehouse,
                '2.0000',
            );
            $data['idempotency_key'] = $idempotencyKey;
            $data['items'][0]['traceability'] = [[
                'raw_value' => '(01)00036000291452(10)LOT-SELECTED-STALE(17)'.$earlyExpiry,
                'quantity' => '2.0000',
                'format' => 'GS1-128',
            ]];

            return $transferService->createDraft($source, $owner, $data);
        };

        $staleTransferId = $createSelectedLotDraft('branch-stale-lot-transfer-a');
        $winningTransferId = $createSelectedLotDraft('branch-stale-lot-transfer-b');

        foreach ([$staleTransferId, $winningTransferId] as $transferId) {
            $transferService->request($source, $owner, $transferId);
            $transferService->approve($destination, $admin, $transferId);
        }

        $transferService->ship($source, $owner, $winningTransferId);

        $staleItemId = (int) DB::table('branch_operation_transfer_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('transfer_id', $staleTransferId)
            ->value('id');
        $staleMovementKey = 'branch-transfer-'.$staleTransferId.'-item-'.$staleItemId;

        try {
            $transferService->ship($source, $owner, $staleTransferId);
            $this->fail('A draft must not ship a selected lot after that lot has moved out of its source warehouse.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('branch_operation_transfers', [
                'id' => $staleTransferId,
                'status' => 'approved',
                'transit_warehouse_id' => null,
            ]);
        }

        $winningTransitWarehouseId = (int) DB::table('branch_operation_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $winningTransferId)
            ->value('transit_warehouse_id');

        $this->assertGreaterThan(0, $winningTransitWarehouseId);
        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '2.0000');
        $this->assertStock($tenant, $workspace, $product, $winningTransitWarehouseId, '2.0000');
        self::assertSame(0, DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $product)
            ->where('warehouse_id', $destinationWarehouse)
            ->where('quantity', '>', '0')
            ->count());
        $this->assertDatabaseMissing('operations_inventory_movements', [
            'idempotency_key' => $staleMovementKey.'-source-out',
        ]);
        $this->assertDatabaseMissing('operations_inventory_movements', [
            'idempotency_key' => $staleMovementKey.'-transit-in',
        ]);
        $this->assertDatabaseMissing('operations_warehouses', [
            'code' => 'BT-'.$staleTransferId,
        ]);
    }

    public function test_branch_receipt_keeps_each_item_bound_to_its_own_shipped_lots(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        $operations = app(SharedOperationsService::class);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-trace-isolation-product',
            'sku' => 'BRANCH-TRACE-ISOLATION',
            'name' => 'کالای دارای چند محموله بچ',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => '036000291452',
        ]);

        $sourceLate = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-TRACE-LATE-SOURCE',
            'name' => 'مبدأ محموله دیرتر',
            'branch_id' => $source->getKey(),
        ]);
        $sourceEarly = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-TRACE-EARLY-SOURCE',
            'name' => 'مبدأ محموله زودتر',
            'branch_id' => $source->getKey(),
        ]);
        $destinationLate = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-TRACE-LATE-DEST',
            'name' => 'مقصد محموله دیرتر',
            'branch_id' => $destination->getKey(),
        ]);
        $destinationEarly = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-TRACE-EARLY-DEST',
            'name' => 'مقصد محموله زودتر',
            'branch_id' => $destination->getKey(),
        ]);
        $supplier = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده دو محموله',
            'type' => 'supplier',
        ]);

        $receiveLot = function (
            int $warehouseId,
            string $suffix,
            string $lot,
            string $expiry,
        ) use ($operations, $owner, $workspace, $tenant, $supplier, $product): void {
            $orderId = $operations->createPurchase($workspace->getKey(), $owner, [
                'party_id' => $supplier,
                'warehouse_id' => $warehouseId,
                'currency' => 'IRR',
                'idempotency_key' => 'branch-trace-isolation-order-'.$suffix,
                'items' => [[
                    'product_id' => $product,
                    'quantity' => '2.0000',
                    'unit_price' => '1000.0000',
                ]],
            ]);
            $itemId = (int) DB::table('operations_purchase_order_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $orderId)
                ->value('id');
            $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => 'branch-trace-isolation-receipt-'.$suffix,
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => '2.0000',
                    'traceability' => [[
                        'raw_value' => '(01)00036000291452(10)'.$lot.'(17)'.$expiry,
                        'quantity' => '2.0000',
                        'format' => 'GS1-128',
                    ]],
                ]],
            ]);
        };

        // Item one is deliberately the later-expiring lot. Item two receives
        // the earlier-expiring lot after it has already entered the same transit
        // warehouse. Receiving item one must not steal item two's lot by FEFO.
        $receiveLot($sourceLate, 'LATE-001', 'LOT-DEST-LATE', '280229');
        $receiveLot($sourceEarly, 'EARLY-001', 'LOT-DEST-EARLY', '770101');

        $transferService = app(BranchOperationTransferService::class);
        $transferId = $transferService->createDraft($source, $owner, [
            'destination_branch_id' => (int) $destination->getKey(),
            'idempotency_key' => 'branch-trace-isolation-transfer-001',
            'reason' => 'حفظ ارتباط بچ هر قلم در حمل بین شعب',
            'notes' => null,
            'items' => [
                [
                    'product_id' => $product,
                    'source_warehouse_id' => $sourceLate,
                    'destination_warehouse_id' => $destinationLate,
                    'quantity' => '2.0000',
                ],
                [
                    'product_id' => $product,
                    'source_warehouse_id' => $sourceEarly,
                    'destination_warehouse_id' => $destinationEarly,
                    'quantity' => '2.0000',
                ],
            ],
        ]);
        $transferService->request($source, $owner, $transferId);
        $transferService->approve($destination, $admin, $transferId);
        $transferService->ship($source, $owner, $transferId);

        $transitWarehouseId = (int) DB::table('branch_operation_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $transferId)
            ->value('transit_warehouse_id');

        $transferService->receive($destination, $admin, $transferId);

        $items = DB::table('branch_operation_transfer_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('transfer_id', $transferId)
            ->orderBy('id')
            ->get();

        self::assertCount(2, $items);
        foreach ($items as $item) {
            $outKey = 'branch-transfer-'.$transferId.'-item-'.$item->id.'-transit-out';
            $outMovementId = (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $outKey)
                ->value('id');
            $inMovementId = (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('reference_type', 'branch_operation_transfer')
                ->where('reference_id', $transferId)
                ->where('warehouse_id', $item->destination_warehouse_id)
                ->where('type', 'branch_transfer_received')
                ->value('id');

            $expected = (int) $item->destination_warehouse_id === $destinationLate
                ? ['LOT-DEST-LATE']
                : ['LOT-DEST-EARLY'];

            self::assertSame($expected, DB::table('operations_inventory_movement_traceability as allocations')
                ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.movement_id', $outMovementId)
                ->pluck('units.identifier')
                ->all());
            self::assertSame($expected, DB::table('operations_inventory_movement_traceability as allocations')
                ->join('operations_inventory_traceability_units as units', 'units.id', '=', 'allocations.traceability_unit_id')
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.movement_id', $inMovementId)
                ->pluck('units.identifier')
                ->all());
        }

        $finalTraceabilityBalances = DB::table('operations_inventory_movement_traceability as allocations')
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
            ->where('allocations.product_id', $product)
            ->groupBy('movements.warehouse_id', 'units.identifier')
            ->select(['movements.warehouse_id', 'units.identifier'])
            ->selectRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) as quantity',
            )
            ->havingRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) > 0',
            )
            ->orderBy('movements.warehouse_id')
            ->orderBy('units.identifier')
            ->get()
            ->map(static fn ($row): array => [
                'warehouse_id' => (int) $row->warehouse_id,
                'identifier' => (string) $row->identifier,
                'quantity' => \App\Support\Operations\Decimal::add((string) $row->quantity, '0'),
            ])
            ->all();

        self::assertSame([
            [
                'warehouse_id' => $destinationLate,
                'identifier' => 'LOT-DEST-LATE',
                'quantity' => '2.0000',
            ],
            [
                'warehouse_id' => $destinationEarly,
                'identifier' => 'LOT-DEST-EARLY',
                'quantity' => '2.0000',
            ],
        ], $finalTraceabilityBalances);

        self::assertSame([], DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $transitWarehouseId)
            ->where('product_id', $product)
            ->where('quantity', '>', '0')
            ->limit(1)
            ->pluck('quantity')
            ->all());
    }

    public function test_workspace_member_without_branch_membership_cannot_view_transfer_history(): void
    {
        [$owner, , $tenant, $workspace, $source] = $this->scenario();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->expectException(AuthorizationException::class);

        app(BranchOperationTransferService::class)->pageData(
            $source,
            $member,
        );
    }

    public function test_new_transfer_cannot_be_created_for_an_inactive_organization(): void
    {
        [$owner, , $tenant, $workspace, $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory(
            $owner,
            $workspace,
            $source,
            $destination,
            '5.0000',
        );

        $workspace->organization()->update(['status' => 'inactive']);

        try {
            app(BranchOperationTransferService::class)->createDraft(
                $source,
                $owner,
                $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '1.0000'),
            );

            $this->fail('A new transfer must not start for an inactive organization.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('organization', $exception->errors());
        }

        $this->assertDatabaseCount('branch_operation_transfers', 0);
        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '5.0000');
    }

    public function test_transfer_idempotency_rejects_reuse_with_a_different_payload(): void
    {
        [$owner, , , , $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $source->workspace, $source, $destination, '10.0000');

        $service = app(BranchOperationTransferService::class);
        $data = $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '2.0000');
        $transferId = $service->createDraft($source, $owner, $data);

        $sameRequestId = $service->createDraft($source, $owner, $data);
        $this->assertSame($transferId, $sameRequestId);
        $this->assertSame(1, DB::table('branch_operation_transfers')->count());

        $data['items'][0]['quantity'] = '3.0000';

        try {
            $service->createDraft($source, $owner, $data);
            $this->fail('Reusing the same idempotency key with a different payload must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame(1, DB::table('branch_operation_transfers')->count());
    }

    public function test_insufficient_stock_rolls_back_dispatch_and_keeps_transfer_approved(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $workspace, $source, $destination, '1.0000');

        $service = app(BranchOperationTransferService::class);
        $transferId = $service->createDraft(
            $source,
            $owner,
            $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '5.0000'),
        );

        $service->request($source, $owner, $transferId);
        $service->approve($destination, $admin, $transferId);

        try {
            $service->ship($source, $owner, $transferId);
            $this->fail('A transfer cannot dispatch more stock than the source contains.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'approved',
            'transit_warehouse_id' => null,
        ]);
        $this->assertSame(2, DB::table('operations_warehouses')->count());
        $this->assertDatabaseCount('operations_inventory_movements', 1);
        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '1.0000');
    }

    public function test_transfer_cannot_cross_organization_boundaries(): void
    {
        [$owner, , , $workspace, $source, $destination] = $this->scenario();
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دوم'],
            ['name' => 'سازمان دوم', 'business_type' => 'retail'],
        );
        $otherBranch = app(CreateBranch::class)->execute(
            $otherWorkspace,
            $owner,
            ['name' => 'شعبه سازمان دوم', 'code' => 'OTHER-ORG', 'status' => 'active'],
        );

        $this->assertNotSame($source->organization_id, $otherBranch->organization_id);

        try {
            app(BranchOperationTransferService::class)->createDraft($source, $owner, [
                'destination_branch_id' => $otherBranch->getKey(),
                'idempotency_key' => 'cross-organization-transfer',
                'reason' => 'تست عدم عبور از سازمان',
                'items' => [],
            ]);

            $this->fail('Transfers between different organizations must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('destination_branch_id', $exception->errors());
        }
    }

    public function test_branch_manager_cannot_create_transfer_to_an_unmanaged_destination(): void
    {
        [$owner, , $tenant, $workspace, $source, $destination] = $this->scenario();
        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $source,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory(
            $owner,
            $workspace,
            $source,
            $destination,
            '5.0000',
        );

        try {
            app(BranchOperationTransferService::class)->createDraft(
                $source,
                $manager,
                $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '1.0000'),
            );

            $this->fail('A branch manager must be authorized for both source and destination.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('branch_operation_transfers', 0);
        }
    }

    public function test_destination_branch_manager_must_have_access_to_destination_before_approval(): void
    {
        [$owner, , $tenant, $workspace, $source, $destination] = $this->scenario();
        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $source,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $workspace, $source, $destination, '5.0000');
        $service = app(BranchOperationTransferService::class);
        $transferId = $service->createDraft(
            $source,
            $owner,
            $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '1.0000'),
        );
        $service->request($source, $owner, $transferId);

        $this->expectException(AuthorizationException::class);
        $service->approve($destination, $manager, $transferId);
    }

    public function test_creator_cannot_approve_their_own_branch_transfer(): void
    {
        [$owner, , , $workspace, $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $workspace, $source, $destination, '5.0000');
        $service = app(BranchOperationTransferService::class);
        $transferId = $service->createDraft(
            $source,
            $owner,
            $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '1.0000'),
        );

        $service->request($source, $owner, $transferId);

        $this->expectException(AuthorizationException::class);
        $service->approve($destination, $owner, $transferId);
    }

    /**
     * @return array{0: User, 1: User, 2: Tenant, 3: Workspace, 4: Branch, 5: Branch}
     */
    private function scenario(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری انتقال شعب'],
            ['name' => 'سازمان انتقال شعب', 'business_type' => 'retail'],
        );

        $admin = User::factory()->create();
        $tenant->users()->attach($admin->getKey(), ['role' => 'member']);
        $workspace->users()->attach($admin->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $source = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مبدأ',
            'code' => 'TRANSFER-SOURCE',
            'is_main' => true,
            'status' => 'active',
        ]);
        $destination = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مقصد',
            'code' => 'TRANSFER-DEST',
            'is_main' => false,
            'status' => 'active',
        ]);

        return [$owner, $admin, $tenant, $workspace, $source, $destination];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function inventory(
        User $owner,
        Workspace $workspace,
        Branch $source,
        Branch $destination,
        string $initialQuantity,
    ): array {
        $operations = app(SharedOperationsService::class);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-transfer-product-seed',
            'sku' => 'TRANSFER-SKU',
            'name' => 'کالای قابل انتقال',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $sourceWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRANSFER-SOURCE-WH',
            'name' => 'انبار مبدأ',
            'branch_id' => $source->getKey(),
        ]);
        $destinationWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRANSFER-DEST-WH',
            'name' => 'انبار مقصد',
            'branch_id' => $destination->getKey(),
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $sourceWarehouse,
            'direction' => 'in',
            'quantity' => $initialQuantity,
            'idempotency_key' => 'transfer-initial-stock',
        ]);

        return [$product, $sourceWarehouse, $destinationWarehouse];
    }

    private function transferData(
        Branch $destination,
        int $product,
        int $sourceWarehouse,
        int $destinationWarehouse,
        string $quantity,
    ): array {
        return [
            'destination_branch_id' => (int) $destination->getKey(),
            'idempotency_key' => 'transfer-idempotency-key',
            'reason' => 'تأمین موجودی شعبه مقصد',
            'notes' => null,
            'items' => [[
                'product_id' => $product,
                'source_warehouse_id' => $sourceWarehouse,
                'destination_warehouse_id' => $destinationWarehouse,
                'quantity' => $quantity,
            ]],
        ];
    }

    private function assertStock(
        Tenant $tenant,
        Workspace $workspace,
        int $product,
        int $warehouse,
        string $expected,
    ): void {
        $this->assertSame(
            $expected,
            \App\Support\Operations\Decimal::add('0', (string) DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $product)
                ->where('warehouse_id', $warehouse)
                ->value('quantity')),
        );
    }
}
