<?php

namespace Tests\Feature\Operations;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\WorkspaceCommerceSettlementService;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Procurement\WorkspaceProcurementService;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OperationsConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $exceptTables = ['plans', 'plan_entitlements', 'plan_quotas'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Independent request concurrency is verified against MySQL.');
        }

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('PHP proc_open is required for independent concurrent workers.');
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->truncateDatabaseTables();
        }

        parent::tearDown();
    }

    public function test_concurrent_sale_posting_depletes_inventory_and_posts_cost_once(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, , , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => $currency,
            'idempotency_key' => 'concurrent-sale-opening-stock',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'concurrent-sale-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '5.0000',
            ]],
        ]);

        $logs = $this->runWorkers(
            'sale-post',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['order_id' => $saleId],
                ['order_id' => $saleId],
            ],
        );

        $this->assertSame(
            1,
            count(array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS'))),
            'Exactly one concurrent sale posting must succeed:'.implode('---', $logs),
        );
        $this->assertSame(
            1,
            count(array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT'))),
            'The losing sale posting must observe the already-posted order:'.implode('---', $logs),
        );

        $this->assertDatabaseHas('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $saleId,
            'status' => 'posted',
        ]);
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'sale')
            ->where('reference_type', 'sale_order')
            ->where('reference_id', $saleId)
            ->count());
        $this->assertSame(1, DB::table('operations_inventory_cost_journal_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'sale_cogs')
            ->where('source_id', $saleId)
            ->count());
        $this->assertSame('3.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity'));
    }

    public function test_concurrent_purchase_receipt_does_not_duplicate_receipt_stock_or_payable(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, , , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent receipt supplier',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'concurrent-purchase-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $receiptPayload = [
            'idempotency_key' => 'concurrent-purchase-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '2.0000',
            ]],
        ];

        $logs = $this->runWorkers(
            'purchase-receipt',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['order_id' => $purchaseOrderId, 'receipt' => $receiptPayload],
                ['order_id' => $purchaseOrderId, 'receipt' => $receiptPayload],
            ],
        );

        $this->assertSame(
            1,
            count(array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS'))),
            'Exactly one concurrent receipt must succeed:'.implode('---', $logs),
        );
        $this->assertSame(
            1,
            count(array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT'))),
            'The losing receipt must observe the completed order:'.implode('---', $logs),
        );

        $this->assertDatabaseHas('operations_purchase_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $purchaseOrderId,
            'status' => 'received',
        ]);
        $this->assertSame(1, DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->count());
        $receiptId = (int) DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $this->assertSame(1, DB::table('operations_purchase_receipt_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receipt_id', $receiptId)
            ->count());
        $this->assertSame(1, DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_receipt_id', $receiptId)
            ->count());
        $this->assertSame('2.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity'));
    }

    public function test_concurrent_exact_sale_return_replay_creates_one_return_and_one_stock_movement(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, , , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => $currency,
            'idempotency_key' => 'concurrent-sale-return-opening-stock',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'concurrent-sale-return-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '5.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);
        $orderItemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        $returnPayload = [
            'idempotency_key' => 'concurrent-sale-return-exact-0001',
            'reason' => 'Concurrent exact return replay',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '1.0000',
            ]],
        ];

        $logs = $this->runWorkers(
            'sale-return',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['order_id' => $saleId, 'return' => $returnPayload],
                ['order_id' => $saleId, 'return' => $returnPayload],
            ],
        );

        $this->assertCount(
            2,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Both exact concurrent return requests should succeed through idempotent replay:'.implode('---', $logs),
        );
        $this->assertSame(1, DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->where('idempotency_key', $returnPayload['idempotency_key'])
            ->count());
        $returnId = (int) DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->where('idempotency_key', $returnPayload['idempotency_key'])
            ->value('id');
        $this->assertSame(1, DB::table('operations_sales_return_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_return_id', $returnId)
            ->count());
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'sale_return')
            ->where('reference_id', $returnId)
            ->count());
        $this->assertSame('1.0000', (string) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderItemId)
            ->value('returned_quantity'));
        $this->assertSame('4.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity'));
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.sale.returned')
            ->count());
    }

    public function test_concurrent_distinct_sale_returns_cannot_exceed_sold_quantity(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, , , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => $currency,
            'idempotency_key' => 'concurrent-distinct-return-opening-stock',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'concurrent-distinct-return-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '5.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);

        $orderItemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        $logs = $this->runWorkers(
            'sale-return',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                [
                    'order_id' => $saleId,
                    'return' => [
                        'idempotency_key' => 'concurrent-distinct-sale-return-0001',
                        'reason' => 'Concurrent distinct return one',
                        'items' => [['order_item_id' => $orderItemId, 'quantity' => '1.0000']],
                    ],
                ],
                [
                    'order_id' => $saleId,
                    'return' => [
                        'idempotency_key' => 'concurrent-distinct-sale-return-0002',
                        'reason' => 'Concurrent distinct return two',
                        'items' => [['order_item_id' => $orderItemId, 'quantity' => '1.0000']],
                    ],
                ],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Only one distinct concurrent return can consume the single sold unit:'.implode('---', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT')),
            'The second distinct return must be rejected after the order lock is released:'.implode('---', $logs),
        );

        $this->assertSame(1, DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->count());
        $returnId = (int) DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        $this->assertSame(1, DB::table('operations_sales_return_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_return_id', $returnId)
            ->count());
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'sale_return')
            ->where('reference_id', $returnId)
            ->count());
        $this->assertSame('1.0000', (string) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderItemId)
            ->value('returned_quantity'));
        $this->assertSame('5.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity'));
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.sale.returned')
            ->count());
    }

    public function test_concurrent_exact_purchase_return_replay_creates_one_refund_and_one_stock_movement(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, $cashAccountId, , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent return supplier',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'concurrent-purchase-return-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'concurrent-purchase-return-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '2.0000',
            ]],
        ]);

        $returnPayload = [
            'idempotency_key' => 'concurrent-purchase-return-exact-0001',
            'reason' => 'Concurrent exact supplier return replay',
            'refund_amount' => '4.0000',
            'financial_account_id' => $cashAccountId,
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '1.0000',
            ]],
        ];

        $logs = $this->runWorkers(
            'purchase-return',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['order_id' => $purchaseOrderId, 'return' => $returnPayload],
                ['order_id' => $purchaseOrderId, 'return' => $returnPayload],
            ],
        );

        $this->assertCount(
            2,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Both exact concurrent purchase-return requests should succeed through idempotent replay:'.implode('---', $logs),
        );
        $this->assertSame(1, DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->where('idempotency_key', $returnPayload['idempotency_key'])
            ->count());
        $returnId = (int) DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->where('idempotency_key', $returnPayload['idempotency_key'])
            ->value('id');

        $return = DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $returnId)
            ->firstOrFail();
        $refundEvidence = DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $returnId)
            ->firstOrFail();

        $this->assertNotNull($return->ledger_entry_id);
        $this->assertSame((int) $return->ledger_entry_id, (int) $refundEvidence->journal_entry_id);
        $this->assertSame($cashAccountId, (int) $refundEvidence->financial_account_id);
        $this->assertSame('4.0000', (string) $refundEvidence->amount);
        $this->assertSame(1, DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $returnId)
            ->count());
        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $refundEvidence->journal_entry_id)
            ->count());
        $this->assertSame(1, DB::table('operations_purchase_return_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $returnId)
            ->count());
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'purchase_return')
            ->where('reference_id', $returnId)
            ->count());
        $this->assertSame('1.0000', (string) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderItemId)
            ->value('returned_quantity'));
        $this->assertSame('1.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity'));
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.purchase.returned')
            ->count());
    }

    public function test_concurrent_distinct_purchase_returns_cannot_exceed_received_quantity(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, , , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent distinct return supplier',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'concurrent-distinct-purchase-return-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'concurrent-distinct-purchase-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $logs = $this->runWorkers(
            'purchase-return',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                [
                    'order_id' => $purchaseOrderId,
                    'return' => [
                        'idempotency_key' => 'concurrent-distinct-purchase-return-0001',
                        'reason' => 'Concurrent distinct supplier return one',
                        'items' => [['order_item_id' => $orderItemId, 'quantity' => '1.0000']],
                    ],
                ],
                [
                    'order_id' => $purchaseOrderId,
                    'return' => [
                        'idempotency_key' => 'concurrent-distinct-purchase-return-0002',
                        'reason' => 'Concurrent distinct supplier return two',
                        'items' => [['order_item_id' => $orderItemId, 'quantity' => '1.0000']],
                    ],
                ],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Only one distinct concurrent return can consume the single received unit:'.implode('---', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT')),
            'The competing purchase return must be rejected when no received quantity remains:'.implode('---', $logs),
        );

        $this->assertSame(1, DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->count());
        $returnId = (int) DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $this->assertSame(1, DB::table('operations_purchase_return_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $returnId)
            ->count());
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'purchase_return')
            ->where('reference_id', $returnId)
            ->count());
        $this->assertSame('1.0000', (string) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderItemId)
            ->value('returned_quantity'));
        $this->assertSame('0.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity'));
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.purchase.returned')
            ->count());
    }

    public function test_concurrent_partial_settlements_across_batches_cannot_exceed_a_posted_sale(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, , , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '2.0000',
            'currency' => $currency,
            'idempotency_key' => 'cross-batch-settlement-opening-stock-0001',
        ]);

        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent settlement customer',
            'type' => 'customer',
        ]);
        $sourceReference = 'EXT-CROSS-BATCH-SETTLEMENT-0001';
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'source_reference' => $sourceReference,
            'idempotency_key' => 'cross-batch-settlement-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);

        $bankAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Concurrent channel settlement bank',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);
        $settlements = app(WorkspaceCommerceSettlementService::class);
        $date = now('UTC')->toDateString();
        $batchIds = [];
        $lineIds = [];

        foreach ([1, 2] as $index) {
            $amount = '6.0000';
            $batch = $settlements->ingest((int) $workspace->getKey(), $owner, [
                'provider' => 'test_marketplace',
                'provider_account_reference' => 'TEST-ACCOUNT-CROSS-BATCH',
                'settlement_reference' => sprintf('CROSS-BATCH-SETTLEMENT-%04d', $index),
                'financial_account_id' => (int) $bankAccount->getKey(),
                'period_start' => $date,
                'period_end' => $date,
                'currency' => $currency,
                'gross_total' => $amount,
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => $amount,
                'idempotency_key' => sprintf('cross-batch-settlement-idem-%04d', $index),
                'lines' => [[
                    'line_type' => 'sale',
                    'line_reference' => sprintf('CROSS-BATCH-SALE-LINE-%04d', $index),
                    'external_order_reference' => $sourceReference,
                    'gross_amount' => $amount,
                    'discount_amount' => '0.0000',
                ]],
            ]);

            $batchIds[] = (int) $batch['id'];
            $lineIds[] = (int) DB::table('financial_commerce_settlement_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('batch_id', $batch['id'])
                ->value('id');
        }

        $ledgerEntryCountBeforeMatches = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $logs = $this->runWorkers(
            'settlement-sale-match',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                [
                    'batch_id' => $batchIds[0],
                    'line_id' => $lineIds[0],
                    'sale_order_id' => $saleId,
                ],
                [
                    'batch_id' => $batchIds[1],
                    'line_id' => $lineIds[1],
                    'sale_order_id' => $saleId,
                ],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Only one cross-batch partial settlement can consume the remaining sale value:'.implode('---', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT')),
            'The second settlement batch must observe the first committed match and reject the over-allocation:'.implode('---', $logs),
        );

        $matches = DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'sale')
            ->where('sale_order_id', $saleId)
            ->orderBy('id')
            ->get(['matched_amount', 'batch_id']);

        $this->assertCount(1, $matches);
        $this->assertSame('6.0000', (string) $matches->first()->matched_amount);
        $this->assertContains((int) $matches->first()->batch_id, $batchIds);
        $this->assertSame(
            $ledgerEntryCountBeforeMatches,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Settlement evidence matching must not create another financial ledger entry.',
        );
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.commerce.settlement.sale_line_matched')
            ->count());
    }

    public function test_concurrent_inventory_adjustments_preserve_both_stock_movements(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId] = $this->createScenario();

        $payloads = [
            [
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'direction' => 'in',
                'quantity' => '1.0000',
                'idempotency_key' => 'inventory-race-worker-0001',
                'reason' => 'Concurrent receipt A',
            ],
            [
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'direction' => 'in',
                'quantity' => '1.0000',
                'idempotency_key' => 'inventory-race-worker-0002',
                'reason' => 'Concurrent receipt B',
            ],
        ];

        $logs = $this->runWorkers('inventory', $tenant->getKey(), $owner->getKey(), $workspace->getKey(), $payloads);

        $this->assertCount(2, array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')));
        $this->assertSame(
            '2.0000',
            (string) DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->value('quantity'),
        );
        $this->assertSame(
            2,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->count(),
        );
    }

    public function test_cash_shift_close_serializes_with_a_concurrent_cash_movement(): void
    {
        [$owner, $tenant, $workspace, $branch, , , $accountId, $incomeCategoryId, $currency] = $this->createScenario();
        $shiftId = app(SharedOperationsService::class)->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $accountId,
            'branch_id' => $branch->getKey(),
            'opening_amount' => '0.0000',
        ]);

        $movement = [
            'direction' => 'in',
            'amount' => '15.0000',
            'currency' => $currency,
            'category_id' => $incomeCategoryId,
            'reason' => 'Concurrent close movement',
            'idempotency_key' => 'cash-close-race-movement-0001',
        ];

        $logs = $this->runWorkers(
            'mixed',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['_scenario' => 'cash', 'shift_id' => $shiftId, 'movement' => $movement],
                [
                    '_scenario' => 'cash-close',
                    'shift_id' => $shiftId,
                    'closing' => [
                        'closing_amount' => '0.0000',
                        'discrepancy_reason' => 'مغایرت رقابت بستن صندوق',
                    ],
                ],
            ],
        );

        $this->assertCount(2, $logs);
        foreach ($logs as $log) {
            $this->assertTrue(
                str_contains($log, 'SUCCESS') || str_contains($log, 'EXPECTED_CONFLICT'),
                'Concurrent cash close/movement returned an unexpected outcome: '.$log,
            );
        }

        $shift = DB::table('operations_cash_shifts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $shiftId)
            ->first();
        $this->assertNotNull($shift);
        $this->assertSame('closed', $shift->status);

        $movementCount = DB::table('operations_cash_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('shift_id', $shiftId)
            ->count();
        $ledgerMovementCount = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $this->assertLessThanOrEqual(1, $movementCount);
        $this->assertSame($movementCount, $ledgerMovementCount);
        $this->assertSame(
            $movementCount === 1 ? '15.0000' : '0.0000',
            (string) $shift->expected_closing_amount,
        );
        $this->assertSame(
            $movementCount === 1 ? '15.0000' : '0.0000',
            Decimal::add('0.0000', (string) DB::table('operations_cash_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('shift_id', $shiftId)
                ->sum('amount')),
        );
    }

    public function test_payable_payment_serializes_with_cash_shift_close_without_deadlock(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, $accountId, , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);

        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent payable supplier',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'payable-shift-race-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'payable-shift-race-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $this->assertGreaterThan(0, $payableId);

        app(FinancialDocumentService::class)->postPayable(
            (int) $workspace->getKey(),
            $payableId,
            $owner,
            [],
        );

        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $accountId,
            'branch_id' => $branch->getKey(),
            'opening_amount' => '2.0000',
        ]);

        $logs = $this->runWorkers(
            'mixed',
            (int) $tenant->getKey(),
            (int) $owner->getKey(),
            (int) $workspace->getKey(),
            [
                [
                    '_scenario' => 'payable-payment',
                    'payable_id' => $payableId,
                    'payment' => [
                        'amount' => '2.0000',
                        'financial_account_id' => $accountId,
                        'idempotency_key' => 'payable-shift-race-payment-0001',
                    ],
                ],
                [
                    '_scenario' => 'cash-close',
                    'shift_id' => $shiftId,
                    'closing' => [
                        'closing_amount' => '0.0000',
                        'discrepancy_reason' => 'رقابت پرداخت بدهی با بستن شیفت صندوق',
                    ],
                ],
            ],
        );

        $this->assertCount(2, $logs);
        foreach ($logs as $log) {
            $this->assertStringContainsString(
                'SUCCESS',
                $log,
                'Payable payment and cash-shift close must finish without deadlock: '.implode('---', $logs),
            );
        }

        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $payableId)
            ->first();
        $this->assertNotNull($payment);

        $shift = DB::table('operations_cash_shifts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $shiftId)
            ->first();
        $this->assertNotNull($shift);
        $this->assertSame('closed', $shift->status);

        $paymentEntry = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payment->journal_entry_id)
            ->first();
        $this->assertNotNull($paymentEntry);

        // closeShift includes entries created at or before closed_at. Some
        // MySQL installations store timestamps at second precision, so equal
        // values cannot distinguish the lock winner; either valid snapshot is
        // accepted in that tie case.
        $paymentCreatedAt = (string) $paymentEntry->created_at;
        $shiftClosedAt = (string) $shift->closed_at;
        $expectedSnapshotAmounts = ['0.0000', '2.0000'];
        $this->assertContains((string) $shift->expected_closing_amount, $expectedSnapshotAmounts);
        if ($paymentCreatedAt < $shiftClosedAt) {
            $this->assertSame('0.0000', (string) $shift->expected_closing_amount);
        } elseif ($paymentCreatedAt > $shiftClosedAt) {
            $this->assertSame('2.0000', (string) $shift->expected_closing_amount);
        }
        $this->assertSame(1, DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'payable-shift-race-payment-0001')
            ->count());
    }

    public function test_concurrent_distinct_payable_payments_cannot_overpay_a_single_supplier_payable(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, $cashAccountId, , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);

        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent direct-payment supplier',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'concurrent-direct-payable-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'concurrent-direct-payable-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '2.0000',
            ]],
        ]);

        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $this->assertGreaterThan(0, $payableId);

        app(FinancialDocumentService::class)->postPayable(
            (int) $workspace->getKey(),
            $payableId,
            $owner,
            [],
        );

        $logs = $this->runWorkers(
            'payable-payment',
            (int) $tenant->getKey(),
            (int) $owner->getKey(),
            (int) $workspace->getKey(),
            [
                [
                    'payable_id' => $payableId,
                    'payment' => [
                        'amount' => '5.0000',
                        'financial_account_id' => $cashAccountId,
                        'idempotency_key' => 'concurrent-direct-payable-payment-0001',
                    ],
                ],
                [
                    'payable_id' => $payableId,
                    'payment' => [
                        'amount' => '5.0000',
                        'financial_account_id' => $cashAccountId,
                        'idempotency_key' => 'concurrent-direct-payable-payment-0002',
                    ],
                ],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Only one distinct payment may consume the initially available 8.0000 payable balance: '.implode('---', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT')),
            'The second payment must be rejected after the first commits: '.implode('---', $logs),
        );

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->firstOrFail();
        $this->assertSame('8.0000', Decimal::add('0.0000', (string) $payable->total_amount));
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $payable->paid_amount));
        $this->assertSame('partially_paid', $payable->status);
        $this->assertSame(
            '3.0000',
            Decimal::subtract((string) $payable->total_amount, (string) $payable->paid_amount),
        );

        $payments = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $payableId)
            ->get(['id', 'amount', 'journal_entry_id']);

        $this->assertCount(1, $payments);
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $payments->first()->amount));
        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payments->first()->journal_entry_id)
            ->where('type', 'journal')
            ->count());
    }

    public function test_supplier_credit_note_and_payable_payment_race_never_overconsume_open_payable_balance(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, $cashAccountId, , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);

        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent supplier credit race',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'supplier-credit-race-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'supplier-credit-race-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '2.0000',
            ]],
        ]);

        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $this->assertGreaterThan(0, $payableId);

        app(FinancialDocumentService::class)->postPayable(
            (int) $workspace->getKey(),
            $payableId,
            $owner,
            [],
        );

        // Both operations are valid against the original 8.0000 balance, but
        // their combined 9.0000 consumption must serialize and reject one side.
        $logs = $this->runWorkers(
            'mixed',
            (int) $tenant->getKey(),
            (int) $owner->getKey(),
            (int) $workspace->getKey(),
            [
                [
                    '_scenario' => 'purchase-return',
                    'order_id' => $purchaseOrderId,
                    'return' => [
                        'idempotency_key' => 'concurrent-supplier-credit-return-0001',
                        'reason' => 'Concurrent supplier credit return',
                        'supplier_credit_note_payable_id' => $payableId,
                        'items' => [[
                            'order_item_id' => $orderItemId,
                            'quantity' => '1.0000',
                        ]],
                    ],
                ],
                [
                    '_scenario' => 'payable-payment',
                    'payable_id' => $payableId,
                    'payment' => [
                        'amount' => '5.0000',
                        'financial_account_id' => $cashAccountId,
                        'idempotency_key' => 'concurrent-supplier-credit-payment-0001',
                    ],
                ],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Only one operation may consume the initially available payable balance: '.implode('---', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT')),
            'The competing operation must be rejected without a deadlock: '.implode('---', $logs),
        );

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->firstOrFail();
        $this->assertContains((string) $payable->total_amount, ['4.0000', '8.0000']);
        $this->assertContains((string) $payable->paid_amount, ['0.0000', '5.0000']);
        $this->assertGreaterThanOrEqual(
            0,
            Decimal::compare(
                Decimal::subtractSigned((string) $payable->total_amount, (string) $payable->paid_amount),
                '0.0000',
            ),
            'A concurrent return credit and payment must never create a negative payable balance.',
        );

        $creditNoteCount = DB::table('financial_payable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', function ($query) use ($tenant, $workspace, $purchaseOrderId): void {
                $query->select('id')
                    ->from('operations_purchase_returns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('purchase_order_id', $purchaseOrderId)
                    ->limit(1);
            })
            ->count();
        $paymentCount = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $payableId)
            ->where('idempotency_key', 'concurrent-supplier-credit-payment-0001')
            ->count();

        $this->assertSame(1, $creditNoteCount + $paymentCount);
        if ($creditNoteCount === 1) {
            $this->assertSame('4.0000', (string) $payable->total_amount);
            $this->assertSame('0.0000', (string) $payable->paid_amount);
            $this->assertSame('open', $payable->status);
            $this->assertSame(1, DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $purchaseOrderId)
                ->count());
        } else {
            $this->assertSame('8.0000', (string) $payable->total_amount);
            $this->assertSame('5.0000', (string) $payable->paid_amount);
            $this->assertSame('partially_paid', $payable->status);
            $this->assertSame(0, DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $purchaseOrderId)
                ->count());
        }
    }

    public function test_receivable_payment_serializes_with_cash_shift_close_without_deadlock(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, $accountId, , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.0000',
            'currency' => $currency,
            'idempotency_key' => 'receivable-shift-race-stock-0001',
        ]);
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent receivable customer',
            'type' => 'customer',
        ]);
        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'receivable-shift-race-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);

        $receivableId = (int) DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleOrderId)
            ->value('id');
        $this->assertGreaterThan(0, $receivableId);

        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $accountId,
            'branch_id' => $branch->getKey(),
            'opening_amount' => '2.0000',
        ]);

        $logs = $this->runWorkers(
            'mixed',
            (int) $tenant->getKey(),
            (int) $owner->getKey(),
            (int) $workspace->getKey(),
            [
                [
                    '_scenario' => 'receivable-payment',
                    'receivable_id' => $receivableId,
                    'payment' => [
                        'amount' => '2.0000',
                        'financial_account_id' => $accountId,
                        'idempotency_key' => 'receivable-shift-race-payment-0001',
                    ],
                ],
                [
                    '_scenario' => 'cash-close',
                    'shift_id' => $shiftId,
                    'closing' => [
                        'closing_amount' => '0.0000',
                        'discrepancy_reason' => 'رقابت دریافت طلب با بستن شیفت صندوق',
                    ],
                ],
            ],
        );

        $this->assertCount(2, $logs);
        foreach ($logs as $log) {
            $this->assertStringContainsString(
                'SUCCESS',
                $log,
                'Receivable payment and cash-shift close must finish without deadlock: '.implode('---', $logs),
            );
        }

        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivableId)
            ->first();
        $this->assertNotNull($payment);

        $shift = DB::table('operations_cash_shifts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $shiftId)
            ->first();
        $this->assertNotNull($shift);
        $this->assertSame('closed', $shift->status);

        $paymentEntry = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payment->journal_entry_id)
            ->first();
        $this->assertNotNull($paymentEntry);

        // The shift opens with 2.00; a customer receivable payment adds
        // another 2.00 to the cash account when it commits before the close.
        $this->assertContains((string) $shift->expected_closing_amount, ['2.0000', '4.0000']);
        if ((string) $paymentEntry->created_at < (string) $shift->closed_at) {
            $this->assertSame('4.0000', (string) $shift->expected_closing_amount);
        } elseif ((string) $paymentEntry->created_at > (string) $shift->closed_at) {
            $this->assertSame('2.0000', (string) $shift->expected_closing_amount);
        }

        $this->assertSame(1, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'receivable-shift-race-payment-0001')
            ->count());
    }

    public function test_concurrent_distinct_receivable_payments_cannot_overcollect_a_single_customer_receivable(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, $cashAccountId, , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '1.0000',
            'currency' => $currency,
            'idempotency_key' => 'concurrent-direct-receivable-stock-0001',
        ]);

        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent direct-payment customer',
            'type' => 'customer',
        ]);
        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'concurrent-direct-receivable-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);

        $receivableId = (int) DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleOrderId)
            ->value('id');
        $this->assertGreaterThan(0, $receivableId);

        $logs = $this->runWorkers(
            'receivable-payment',
            (int) $tenant->getKey(),
            (int) $owner->getKey(),
            (int) $workspace->getKey(),
            [
                [
                    'receivable_id' => $receivableId,
                    'payment' => [
                        'amount' => '5.0000',
                        'financial_account_id' => $cashAccountId,
                        'idempotency_key' => 'concurrent-direct-receivable-payment-0001',
                    ],
                ],
                [
                    'receivable_id' => $receivableId,
                    'payment' => [
                        'amount' => '5.0000',
                        'financial_account_id' => $cashAccountId,
                        'idempotency_key' => 'concurrent-direct-receivable-payment-0002',
                    ],
                ],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Only one distinct payment may consume the initially available 8.0000 customer receivable: '.implode('---', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT')),
            'The second receipt must be rejected after the first commits: '.implode('---', $logs),
        );

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivableId)
            ->firstOrFail();
        $this->assertSame('8.0000', Decimal::add('0.0000', (string) $receivable->total_amount));
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $receivable->received_amount));
        $this->assertSame('partially_paid', $receivable->status);
        $this->assertSame(
            '3.0000',
            Decimal::subtract(
                (string) $receivable->total_amount,
                Decimal::add(
                    (string) $receivable->received_amount,
                    (string) ($receivable->credited_amount ?? '0.0000'),
                ),
            ),
        );

        $payments = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivableId)
            ->get(['id', 'amount', 'journal_entry_id']);

        $this->assertCount(1, $payments);
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $payments->first()->amount));
        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payments->first()->journal_entry_id)
            ->count());
    }

    public function test_concurrent_cash_movements_with_the_same_key_create_one_financial_entry(): void
    {
        [$owner, $tenant, $workspace, $branch, , , $accountId, $incomeCategoryId, $currency] = $this->createScenario();
        app(CurrentTenant::class)->set($tenant);

        $shiftId = app(SharedOperationsService::class)->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $accountId,
            'branch_id' => $branch->getKey(),
            'opening_amount' => '0.0000',
        ]);

        $movement = [
            'direction' => 'in',
            'amount' => '15.0000',
            'currency' => $currency,
            'category_id' => $incomeCategoryId,
            'reason' => 'Concurrent cash receipt',
            'idempotency_key' => 'cash-movement-race-0001',
        ];

        $logs = $this->runWorkers(
            'cash',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['shift_id' => $shiftId, 'movement' => $movement],
                ['shift_id' => $shiftId, 'movement' => $movement],
            ],
        );

        // An identical idempotent replay is acknowledged as success by the
        // service; the unique source movement and journal are still posted once.
        $this->assertSame(2, count(array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS'))));
        $this->assertSame(0, count(array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT'))));
        $this->assertSame(1, DB::table('operations_cash_movements')->where('shift_id', $shiftId)->count());
        $this->assertSame(1, DB::table('ledger_entries')->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(2, DB::table('ledger_lines')->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_concurrent_cash_movements_with_distinct_keys_preserve_both_postings(): void
    {
        [$owner, $tenant, $workspace, $branch, , , $accountId, $incomeCategoryId, $currency] = $this->createScenario();
        app(CurrentTenant::class)->set($tenant);

        $shiftId = app(SharedOperationsService::class)->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $accountId,
            'branch_id' => $branch->getKey(),
            'opening_amount' => '0.0000',
        ]);

        $movementA = [
            'direction' => 'in',
            'amount' => '15.0000',
            'currency' => $currency,
            'category_id' => $incomeCategoryId,
            'reason' => 'Concurrent cash receipt A',
            'idempotency_key' => 'cash-movement-distinct-0001',
        ];
        $movementB = [
            ...$movementA,
            'amount' => '17.0000',
            'reason' => 'Concurrent cash receipt B',
            'idempotency_key' => 'cash-movement-distinct-0002',
        ];

        $logs = $this->runWorkers(
            'cash',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['shift_id' => $shiftId, 'movement' => $movementA],
                ['shift_id' => $shiftId, 'movement' => $movementB],
            ],
        );

        $this->assertCount(
            2,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Concurrent cash movement workers did not both succeed:'.implode('---', $logs),
        );
        $this->assertSame(2, DB::table('operations_cash_movements')->where('shift_id', $shiftId)->count());
        $this->assertSame(2, DB::table('ledger_entries')->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(4, DB::table('ledger_lines')->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_accounting_period_close_serializes_with_a_concurrent_ledger_transaction(): void
    {
        [$owner, $tenant, $workspace, $branch, , , $accountId, $incomeCategoryId, $currency] = $this->createScenario();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['timezone' => 'UTC']);

        $periodDate = now('UTC')->subDay()->toDateString();
        $periodEndExclusive = CarbonImmutable::createFromFormat('!Y-m-d', $periodDate, 'UTC')
            ->addDay()
            ->toDateTimeString();
        $occurredAt = $periodDate.' 12:00:00';

        // Seed an existing, balanced posting so both possible race outcomes
        // produce a non-empty closure snapshot.
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '10.0000',
            'currency' => $currency,
            'financial_account_id' => $accountId,
            'category_id' => $incomeCategoryId,
            'branch_id' => $branch->getKey(),
            'description' => 'Posting before accounting close race',
            'occurred_at' => $occurredAt,
            'idempotency_key' => 'accounting-period-race-seed-0001',
        ]);

        $transactionPayload = [
            'type' => 'income',
            'amount' => '7.0000',
            'currency' => $currency,
            'financial_account_id' => $accountId,
            'category_id' => $incomeCategoryId,
            'branch_id' => $branch->getKey(),
            'description' => 'Concurrent period posting',
            'occurred_at' => $occurredAt,
            'idempotency_key' => 'accounting-period-race-transaction-0001',
        ];
        $closePayload = [
            'period_start' => $periodDate,
            'period_end' => $periodDate,
            'idempotency_key' => 'accounting-period-race-close-0001',
        ];

        $logs = $this->runWorkers(
            'transaction',
            (int) $tenant->getKey(),
            (int) $owner->getKey(),
            (int) $workspace->getKey(),
            [
                $transactionPayload,
                ['_scenario' => 'accounting-period-close', ...$closePayload],
            ],
        );

        // The close must always succeed. The transaction may also succeed
        // only when it acquires the shared Workspace lock before the close.
        $this->assertTrue(
            str_contains($logs[0], 'SUCCESS') || str_contains($logs[0], 'EXPECTED_CONFLICT'),
            'The posting worker must either commit before close or be rejected by the closed-period guard:'.implode('---', $logs),
        );
        $this->assertStringContainsString(
            'SUCCESS',
            $logs[1],
            'The accounting period close must serialize after/before the competing post and complete:'.implode('---', $logs),
        );

        $closure = DB::table('financial_accounting_period_closures')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('period_start', $periodDate)
            ->where('period_end', $periodDate)
            ->first();

        $this->assertNotNull($closure);

        $entriesInPeriod = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('occurred_at', '>=', $periodDate.' 00:00:00')
            ->where('occurred_at', '<', $periodEndExclusive)
            ->count();
        $linesInPeriod = DB::table('ledger_lines')
            ->join('ledger_entries', function ($join): void {
                $join->on('ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
                    ->on('ledger_entries.tenant_id', '=', 'ledger_lines.tenant_id')
                    ->on('ledger_entries.workspace_id', '=', 'ledger_lines.workspace_id');
            })
            ->where('ledger_lines.tenant_id', $tenant->getKey())
            ->where('ledger_lines.workspace_id', $workspace->getKey())
            ->where('ledger_entries.occurred_at', '>=', $periodDate.' 00:00:00')
            ->where('ledger_entries.occurred_at', '<', $periodEndExclusive)
            ->count();

        $this->assertSame($entriesInPeriod, (int) $closure->entry_count);
        $this->assertSame($linesInPeriod, (int) $closure->line_count);
        $this->assertContains($entriesInPeriod, [1, 2]);
        $this->assertContains($linesInPeriod, [2, 4]);

        $transactionExists = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $transactionPayload['idempotency_key'])
            ->exists();

        $this->assertSame(str_contains($logs[0], 'SUCCESS'), $transactionExists);

        $currencySnapshot = collect(
            json_decode((string) $closure->currency_totals, true, 512, JSON_THROW_ON_ERROR),
        )->firstWhere('currency', $currency);

        $this->assertNotNull($currencySnapshot);
        $this->assertSame($currencySnapshot['debit_total'], $currencySnapshot['credit_total']);

        if ($transactionExists) {
            $this->assertSame(2, $entriesInPeriod);
            $this->assertSame('17.0000', (string) $currencySnapshot['debit_total']);
        } else {
            $this->assertSame(1, $entriesInPeriod);
            $this->assertSame('10.0000', (string) $currencySnapshot['debit_total']);
        }
    }

    public function test_accounting_period_close_serializes_with_supplier_payable_payment(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, $accountId, , $currency] = $this->createScenario();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['timezone' => 'UTC']);

        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent period-close supplier',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'period-payable-race-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'period-payable-race-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $documents = app(FinancialDocumentService::class);
        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $this->assertGreaterThan(0, $payableId);
        $documents->postPayable((int) $workspace->getKey(), $payableId, $owner, []);

        $periodDate = now('UTC')->subDay()->toDateString();
        $periodEndExclusive = CarbonImmutable::createFromFormat('!Y-m-d', $periodDate, 'UTC')
            ->addDay()
            ->toDateTimeString();
        $paymentPayload = [
            'amount' => '2.0000',
            'financial_account_id' => $accountId,
            'paid_at' => $periodDate.' 12:00:00',
            'idempotency_key' => 'period-payable-race-payment-0001',
        ];

        $logs = $this->runWorkers(
            'mixed',
            (int) $tenant->getKey(),
            (int) $owner->getKey(),
            (int) $workspace->getKey(),
            [
                [
                    '_scenario' => 'payable-payment',
                    'payable_id' => $payableId,
                    'payment' => $paymentPayload,
                ],
                [
                    '_scenario' => 'accounting-period-close',
                    'period_start' => $periodDate,
                    'period_end' => $periodDate,
                    'idempotency_key' => 'period-payable-race-close-0001',
                ],
            ],
        );

        $this->assertTrue(
            str_contains($logs[0], 'SUCCESS') || str_contains($logs[0], 'EXPECTED_CONFLICT'),
            'The payable payment must either commit before close or be rejected by the closed-period guard:'.implode('---', $logs),
        );
        $this->assertStringContainsString(
            'SUCCESS',
            $logs[1],
            'The accounting period close must complete under the shared Workspace lock:'.implode('---', $logs),
        );

        $closure = DB::table('financial_accounting_period_closures')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('period_start', $periodDate)
            ->where('period_end', $periodDate)
            ->first();
        $this->assertNotNull($closure);

        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $payableId)
            ->where('idempotency_key', $paymentPayload['idempotency_key'])
            ->first();

        $periodEntries = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('occurred_at', '>=', $periodDate.' 00:00:00')
            ->where('occurred_at', '<', $periodEndExclusive)
            ->get(['id']);
        $periodEntryIds = $periodEntries->pluck('id')->all();
        $periodLineCount = $periodEntryIds === []
            ? 0
            : DB::table('ledger_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('ledger_entry_id', $periodEntryIds)
                ->count();

        $this->assertSame((int) $closure->entry_count, $periodEntries->count());
        $this->assertSame((int) $closure->line_count, $periodLineCount);

        if ($payment !== null) {
            $this->assertStringContainsString('SUCCESS', $logs[0]);
            $this->assertSame(1, $periodEntries->count());
            $currencySnapshot = collect(json_decode(
                (string) $closure->currency_totals,
                true,
                512,
                JSON_THROW_ON_ERROR,
            ))->firstWhere('currency', $currency);
            $this->assertNotNull($currencySnapshot);
            $this->assertSame($currencySnapshot['debit_total'], $currencySnapshot['credit_total']);
            $this->assertDatabaseHas('ledger_entries', [
                'id' => $payment->journal_entry_id,
                'occurred_at' => $periodDate.' 12:00:00',
            ]);
        } else {
            $this->assertStringContainsString('EXPECTED_CONFLICT', $logs[0]);
            $this->assertSame(0, $periodEntries->count());
            $this->assertSame(0, $periodLineCount);
            $this->assertSame(0, DB::table('financial_payable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('payable_id', $payableId)
                ->where('idempotency_key', $paymentPayload['idempotency_key'])
                ->count());
        }
    }

    public function test_concurrent_financial_transactions_with_the_same_key_are_idempotent(): void
    {
        [$owner, $tenant, $workspace, $branch, , , $accountId, $incomeCategoryId, $currency] = $this->createScenario();

        $payload = [
            'type' => 'income',
            'amount' => '21.5000',
            'currency' => $currency,
            'financial_account_id' => $accountId,
            'category_id' => $incomeCategoryId,
            'branch_id' => $branch->getKey(),
            'description' => 'Concurrent financial transaction',
            'occurred_at' => now()->toDateTimeString(),
            'idempotency_key' => 'ledger-transaction-race-0001',
        ];

        $logs = $this->runWorkers(
            'transaction',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [$payload, $payload],
        );

        $this->assertCount(2, array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')));
        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $payload['idempotency_key'])
            ->count());
        $this->assertSame(2, DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_concurrent_financial_transactions_with_distinct_keys_preserve_both_entries(): void
    {
        [$owner, $tenant, $workspace, $branch, , , $accountId, $incomeCategoryId, $currency] = $this->createScenario();

        $payloadA = [
            'type' => 'income',
            'amount' => '21.5000',
            'currency' => $currency,
            'financial_account_id' => $accountId,
            'category_id' => $incomeCategoryId,
            'branch_id' => $branch->getKey(),
            'description' => 'Concurrent transaction A',
            'occurred_at' => now()->toDateTimeString(),
            'idempotency_key' => 'ledger-transaction-distinct-0001',
        ];
        $payloadB = [
            ...$payloadA,
            'amount' => '22.5000',
            'description' => 'Concurrent transaction B',
            'idempotency_key' => 'ledger-transaction-distinct-0002',
        ];

        $logs = $this->runWorkers(
            'transaction',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [$payloadA, $payloadB],
        );

        $this->assertCount(2, array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')));
        $this->assertSame(2, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(4, DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_concurrent_manufacturing_reservations_never_reserve_the_same_material_twice(): void
    {
        [$owner, $tenant, $workspace, $branch, , $warehouseId] = $this->createScenario('industrial.factory');
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $owner->getKey(),
            'branch_manager',
        );
        $operations = app(SharedOperationsService::class);
        $manufacturing = app(ManufacturingService::class);

        $finishedProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'concurrent-mfg-finished-0001',
            'sku' => 'RACE-MFG-FINISHED',
            'name' => 'Concurrent manufacturing output',
            'type' => 'product',
            'unit' => 'piece',
            'track_inventory' => true,
        ]);
        $rawMaterialId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'concurrent-mfg-raw-0001',
            'sku' => 'RACE-MFG-RAW',
            'name' => 'Concurrent manufacturing raw material',
            'type' => 'product',
            'unit' => 'piece',
            'track_inventory' => true,
        ]);
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();

        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '2.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'concurrent-mfg-bom-0001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '10.0000',
            'idempotency_key' => 'concurrent-mfg-stock-0001',
        ]);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '5.0000',
            'idempotency_key' => 'concurrent-mfg-order-0001',
        ]);
        $material = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();
        $this->assertSame('10.0000', (string) $material->required_quantity);

        $logs = $this->runWorkers(
            'manufacturing-reserve',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                [
                    'order_id' => $orderId,
                    'idempotency_key' => 'concurrent-mfg-reserve-worker-0001',
                ],
                [
                    'order_id' => $orderId,
                    'idempotency_key' => 'concurrent-mfg-reserve-worker-0002',
                ],
            ],
        );

        $this->assertCount(
            2,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Both reservation requests should complete without duplicate stock reservation: '.implode(' | ', $logs),
        );
        $this->assertSame(1, DB::table('manufacturing_material_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->where('order_material_id', $material->id)
            ->where('status', 'reserved')
            ->count());
        $this->assertDatabaseHas('manufacturing_production_order_materials', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $material->id,
            'required_quantity' => '10.0000',
            'reserved_quantity' => '10.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $rawMaterialId,
            'quantity' => '10.0000',
            'reserved_quantity' => '10.0000',
        ]);
    }

    public function test_concurrent_operator_time_logs_across_orders_reject_overlaps(): void
    {
        [$owner, $tenant, $workspace, $branch, , $warehouseId] = $this->createScenario('industrial.factory');
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $owner->getKey(),
            'branch_manager',
        );

        $operations = app(SharedOperationsService::class);
        $manufacturing = app(ManufacturingService::class);
        $finishedProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'concurrent-time-finished-0001',
            'sku' => 'RACE-TIME-FINISHED',
            'name' => 'Concurrent time-log finished item',
            'type' => 'product',
            'unit' => 'piece',
            'track_inventory' => true,
        ]);
        $rawMaterialId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'concurrent-time-raw-0001',
            'sku' => 'RACE-TIME-RAW',
            'name' => 'Concurrent time-log raw material',
            'type' => 'product',
            'unit' => 'piece',
            'track_inventory' => true,
        ]);
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();

        $centerId = $manufacturing->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'RACE-TIME-CENTER',
            'name' => 'Concurrent time-log work center',
            'branch_id' => $branch->getKey(),
            'idempotency_key' => 'concurrent-time-center-0001',
        ]);
        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'concurrent-time-bom-0001',
        ]);
        $manufacturing->addBomOperation($workspace->getKey(), $owner, $bomId, [
            'work_center_id' => $centerId,
            'name' => 'Concurrent time-log operation',
            'standard_minutes' => '30.0000',
            'labor_rate' => '0.0000',
            'overhead_rate' => '0.0000',
            'idempotency_key' => 'concurrent-time-bom-operation',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '10.0000',
            'idempotency_key' => 'concurrent-time-stock-receipt',
        ]);

        $operationIds = [];
        foreach (['A', 'B'] as $suffix) {
            $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
                'product_id' => $finishedProductId,
                'bom_id' => $bomId,
                'warehouse_id' => $warehouseId,
                'work_center_id' => $centerId,
                'planned_quantity' => '1.0000',
                'idempotency_key' => 'concurrent-time-order-'.$suffix,
            ]);
            $manufacturing->reserveMaterials($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => 'concurrent-time-reserve-'.$suffix,
            ]);
            $manufacturing->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
                'idempotency_key' => 'concurrent-time-start-'.$suffix,
            ]);
            $orderOperation = DB::table('manufacturing_production_order_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->firstOrFail();
            $manufacturing->updateOperationStatus(
                $workspace->getKey(),
                $orderId,
                (int) $orderOperation->id,
                $owner,
                'start',
                ['idempotency_key' => 'concurrent-time-operation-start-'.$suffix],
            );
            $operationIds[] = [
                'order_id' => $orderId,
                'operation_id' => (int) $orderOperation->id,
            ];
        }

        $logs = $this->runWorkers(
            'manufacturing-time-log',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                [
                    ...$operationIds[0],
                    'operator_user_id' => $owner->getKey(),
                    'started_at' => '2026-06-15 11:00:00',
                    'ended_at' => '2026-06-15 11:30:00',
                    'idempotency_key' => 'concurrent-time-log-worker-0001',
                ],
                [
                    ...$operationIds[1],
                    'operator_user_id' => $owner->getKey(),
                    'started_at' => '2026-06-15 11:00:00',
                    'ended_at' => '2026-06-15 11:30:00',
                    'idempotency_key' => 'concurrent-time-log-worker-0002',
                ],
            ],
        );

        $this->assertSame(
            1,
            count(array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS'))),
            'Only one overlapping operator time-log request may succeed: '.implode(' | ', $logs),
        );
        $this->assertSame(
            1,
            count(array_filter($logs, static fn (string $log): bool => str_contains($log, 'EXPECTED_CONFLICT'))),
            'The competing time-log request must return a validation conflict: '.implode(' | ', $logs),
        );
        $this->assertSame(1, DB::table('manufacturing_operation_time_logs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('operator_user_id', $owner->getKey())
            ->where('started_at', '2026-06-15 11:00:00')
            ->where('ended_at', '2026-06-15 11:30:00')
            ->count());

        $actualMinutes = DB::table('manufacturing_production_order_operations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', array_column($operationIds, 'operation_id'))
            ->pluck('actual_minutes')
            ->map(static fn ($minutes): string => (string) $minutes)
            ->all();
        sort($actualMinutes);
        $this->assertSame(['0.0000', '30.0000'], $actualMinutes);
    }

    public function test_concurrent_retries_create_only_one_wbs_revision(): void
    {
        [$owner, $tenant, $workspace] = $this->createProjectScenario();
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent WBS client',
            'type' => 'customer',
        ]);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'WBS-RACE-01',
            'title' => 'Concurrent WBS revision',
            'client_party_id' => $clientId,
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'wbs-race-project-0001',
        ]);
        $revisionData = [
            'reason' => 'تغییر هم‌زمان ساختار شکست پروژه',
            'idempotency_key' => 'wbs-race-revision-same-key',
        ];
        $logs = $this->runWorkers(
            'wbs-revision',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['project_id' => $projectId, 'data' => $revisionData],
                ['project_id' => $projectId, 'data' => $revisionData],
            ],
        );

        $this->assertCount(
            2,
            array_filter($logs, static fn (string $log): bool => str_contains($log, 'SUCCESS')),
            'Both concurrent WBS revision retries should resolve successfully: '.implode(' | ', $logs),
        );
        $this->assertSame(1, DB::table('project_accounting_wbs_revisions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('idempotency_key', $revisionData['idempotency_key'])
            ->count());
        $this->assertDatabaseHas('project_accounting_wbs_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'revision_number' => 1,
            'status' => 'draft',
            'idempotency_key' => $revisionData['idempotency_key'],
        ]);
    }

    public function test_concurrent_procurement_submissions_cannot_overcommit_a_shared_budget(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, , , $currency] = $this->createScenario();
        $operations = app(SharedOperationsService::class);
        $unitId = (int) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->value('unit_id');
        $this->assertGreaterThan(0, $unitId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '5.0000',
            'currency' => $currency,
            'idempotency_key' => 'procurement-budget-race-stock-01',
        ]);

        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'Concurrent procurement budget expense',
        );
        $budget = app(CreateFinancialBudget::class)->execute($workspace, $owner, [
            'name' => 'Concurrent procurement budget',
            'category_id' => $expenseCategory->getKey(),
            'target_amount' => '100.0000',
            'currency' => $currency,
            'starts_on' => now()->subDay()->toDateString(),
            'ends_on' => now()->addDays(30)->toDateString(),
            'branch_id' => $branch->getKey(),
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $procurement->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => true,
        ]);

        $makeDraft = fn (string $key, string $purpose): int => $procurement->createDraft(
            $workspace,
            $owner,
            [
                'idempotency_key' => $key,
                'warehouse_id' => $warehouseId,
                'budget_id' => $budget->getKey(),
                'required_by' => now()->addWeek()->toDateString(),
                'purpose' => $purpose,
                'justification' => 'هم‌زمانی نباید باعث عبور تعهدها از سقف بودجه شود.',
                'items' => [[
                    'product_id' => $productId,
                    'unit_id' => $unitId,
                    'quantity' => '1.0000',
                    'estimated_unit_price' => '60.0000',
                ]],
            ],
        );

        $firstRequestId = $makeDraft(
            'procurement-budget-race-request-0001',
            'First concurrent procurement commitment',
        );
        $secondRequestId = $makeDraft(
            'procurement-budget-race-request-0002',
            'Second concurrent procurement commitment',
        );

        $logs = $this->runWorkers(
            'procurement-submit',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['request_id' => $firstRequestId],
                ['request_id' => $secondRequestId],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'SUCCESS'),
            'Exactly one request must reserve the remaining shared budget: '.implode(' | ', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'BUDGET_REJECTED'),
            'The competing request must be rejected by the locked budget balance: '.implode(' | ', $logs),
        );

        $requests = DB::table('procurement_requests')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', [$firstRequestId, $secondRequestId])
            ->get(['id', 'status']);
        $this->assertSame(1, $requests->where('status', 'awaiting_approval')->count());
        $this->assertSame(1, $requests->where('status', 'draft')->count());

        $commitments = DB::table('procurement_budget_commitments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('budget_id', $budget->getKey())
            ->whereIn('procurement_request_id', [$firstRequestId, $secondRequestId])
            ->get();
        $this->assertCount(1, $commitments);
        $commitment = $commitments->first();
        $this->assertSame('60.0000', Decimal::add('0.0000', (string) $commitment->amount));
        $this->assertSame('held', $commitment->status);
        $this->assertSame(
            'awaiting_approval',
            $requests->firstWhere('id', (int) $commitment->procurement_request_id)->status,
        );
    }

    public function test_concurrent_settlement_batches_cannot_match_one_credit_note_twice(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, $cashAccountId, , $currency] = $this->createScenario();
        $evidence = $this->createConcurrentRefundSettlementEvidence(
            $owner,
            $tenant,
            $workspace,
            $branch,
            $productId,
            $warehouseId,
            $cashAccountId,
            $currency,
            'CREDIT-NOTE',
            false,
        );

        $logs = $this->runWorkers(
            'settlement-credit-note-match',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                [
                    'batch_id' => $evidence['batch_ids'][0],
                    'line_id' => $evidence['line_ids'][0],
                    'credit_note_id' => $evidence['credit_note_id'],
                ],
                [
                    'batch_id' => $evidence['batch_ids'][1],
                    'line_id' => $evidence['line_ids'][1],
                    'credit_note_id' => $evidence['credit_note_id'],
                ],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'SUCCESS'),
            'Only one distinct settlement batch may consume one immutable credit note: '.implode(' | ', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'EXPECTED_CONFLICT: credit_note_id'),
            'The competing batch must receive the precise credit-note uniqueness conflict: '.implode(' | ', $logs),
        );

        $matches = DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('credit_note_id', $evidence['credit_note_id'])
            ->get(['batch_id', 'matched_amount']);

        $this->assertCount(1, $matches);
        $this->assertContains((int) $matches->first()->batch_id, $evidence['batch_ids']);
        $this->assertSame('3.0000', (string) $matches->first()->matched_amount);
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.commerce.settlement.refund_line_matched')
            ->count());
    }

    public function test_concurrent_settlement_batches_cannot_match_one_refund_record_twice(): void
    {
        [$owner, $tenant, $workspace, $branch, $productId, $warehouseId, $cashAccountId, , $currency] = $this->createScenario();
        $evidence = $this->createConcurrentRefundSettlementEvidence(
            $owner,
            $tenant,
            $workspace,
            $branch,
            $productId,
            $warehouseId,
            $cashAccountId,
            $currency,
            'REFUND-RECORD',
            true,
        );

        $this->assertNotNull($evidence['refund_record_id']);

        $logs = $this->runWorkers(
            'settlement-refund-record-match',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                [
                    'batch_id' => $evidence['batch_ids'][0],
                    'line_id' => $evidence['line_ids'][0],
                    'refund_record_id' => $evidence['refund_record_id'],
                ],
                [
                    'batch_id' => $evidence['batch_ids'][1],
                    'line_id' => $evidence['line_ids'][1],
                    'refund_record_id' => $evidence['refund_record_id'],
                ],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'SUCCESS'),
            'Only one distinct settlement batch may consume one immutable refund record: '.implode(' | ', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'EXPECTED_CONFLICT: refund_record_id'),
            'The competing batch must receive the precise refund-record uniqueness conflict: '.implode(' | ', $logs),
        );

        $matches = DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('credit_note_refund_id', $evidence['refund_record_id'])
            ->get(['batch_id', 'matched_amount']);

        $this->assertCount(1, $matches);
        $this->assertContains((int) $matches->first()->batch_id, $evidence['batch_ids']);
        $this->assertSame('3.0000', (string) $matches->first()->matched_amount);
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.commerce.settlement.refund_record_matched')
            ->count());
    }

    public function test_concurrent_settlement_batches_cannot_reuse_one_bank_payout_transaction(): void
    {
        [$owner, $tenant, $workspace, $branch, , , , , $currency] = $this->createScenario();
        $bankAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Concurrent settlement payout bank account',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);

        $settlements = app(WorkspaceCommerceSettlementService::class);
        $date = now('UTC')->toDateString();
        $payoutReference = 'CONCURRENT-SETTLEMENT-PAYOUT-0001';
        $batchIds = [];

        for ($index = 1; $index <= 2; $index++) {
            $batch = $settlements->ingest(
                (int) $workspace->getKey(),
                $owner,
                [
                    'provider' => 'test_marketplace',
                    'provider_account_reference' => 'TEST-ACCOUNT-CONCURRENT-PAYOUT-01',
                    'settlement_reference' => 'CONCURRENT-SETTLEMENT-PAYOUT-BATCH-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                    'payout_reference' => $payoutReference,
                    'financial_account_id' => (int) $bankAccount->getKey(),
                    'period_start' => $date,
                    'period_end' => $date,
                    'currency' => $currency,
                    'gross_total' => '10.0000',
                    'discount_total' => '0.0000',
                    'fee_total' => '4.0000',
                    'refund_total' => '0.0000',
                    'adjustment_total' => '0.0000',
                    'net_payout' => '6.0000',
                    'idempotency_key' => 'concurrent-settlement-payout-batch-idem-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                    'lines' => [
                        [
                            'line_type' => 'sale',
                            'line_reference' => 'CONCURRENT-SETTLEMENT-PAYOUT-SALE-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                            'external_order_reference' => 'EXT-CONCURRENT-SETTLEMENT-PAYOUT-0001',
                            'gross_amount' => '10.0000',
                            'discount_amount' => '0.0000',
                        ],
                        [
                            'line_type' => 'fee',
                            'line_reference' => 'CONCURRENT-SETTLEMENT-PAYOUT-FEE-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                            'fee_amount' => '4.0000',
                        ],
                    ],
                ],
            );
            $batchIds[] = (int) $batch['id'];
        }

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',6.0000,'.$currency.',Concurrent settlement payout,'.$payoutReference,
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('concurrent-settlement-payout.csv', $csv),
            (int) $bankAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $logs = $this->runWorkers(
            'settlement-bank-payout',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [
                ['batch_id' => $batchIds[0], 'bank_transaction_id' => $bankTransactionId],
                ['batch_id' => $batchIds[1], 'bank_transaction_id' => $bankTransactionId],
            ],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'SUCCESS'),
            'Only one settlement batch may consume a bank payout transaction: '.implode(' | ', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'EXPECTED_CONFLICT: bank_transaction_id'),
            'The competing batch must receive the precise bank-transaction validation conflict: '.implode(' | ', $logs),
        );

        $matches = DB::table('financial_commerce_settlement_bank_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bank_transaction_id', $bankTransactionId)
            ->get(['batch_id', 'matched_amount', 'currency']);

        $this->assertCount(1, $matches);
        $this->assertContains((int) $matches->first()->batch_id, $batchIds);
        $this->assertSame('6.0000', (string) $matches->first()->matched_amount);
        $this->assertSame($currency, $matches->first()->currency);
        $this->assertSame('unmatched', DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $bankTransactionId)
            ->value('status'));
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.commerce.settlement.payout_matched')
            ->count());
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_concurrent_settlement_ingest_replays_same_idempotency_key_without_duplicate_evidence(): void
    {
        [$owner, $tenant, $workspace, $branch, , , , , $currency] = $this->createScenario();
        $bankAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Concurrent settlement ingest bank account',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);

        $date = now('UTC')->toDateString();
        $payload = [
            'provider' => 'test_marketplace',
            'provider_account_reference' => 'TEST-ACCOUNT-CONCURRENT-INGEST-01',
            'settlement_reference' => 'CONCURRENT-SETTLEMENT-INGEST-0001',
            'payout_reference' => null,
            'financial_account_id' => (int) $bankAccount->getKey(),
            'period_start' => $date,
            'period_end' => $date,
            'currency' => $currency,
            'gross_total' => '10.0000',
            'discount_total' => '0.0000',
            'fee_total' => '0.0000',
            'refund_total' => '0.0000',
            'adjustment_total' => '0.0000',
            'net_payout' => '10.0000',
            'idempotency_key' => 'concurrent-settlement-ingest-idem-0001',
            'lines' => [[
                'line_type' => 'sale',
                'line_reference' => 'CONCURRENT-SETTLEMENT-INGEST-LINE-0001',
                'external_order_reference' => 'EXT-CONCURRENT-SETTLEMENT-INGEST-0001',
                'gross_amount' => '10.0000',
                'discount_amount' => '0.0000',
            ]],
        ];

        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $logs = $this->runWorkers(
            'settlement-ingest',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [$payload, $payload],
        );

        $this->assertCount(
            2,
            array_filter($logs, static fn (string $log): bool => $log === 'SUCCESS'),
            'Concurrent identical settlement imports must both resolve successfully: '.implode(' | ', $logs),
        );

        $batches = DB::table('financial_commerce_settlement_batches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('provider', $payload['provider'])
            ->where('settlement_reference', $payload['settlement_reference'])
            ->get(['id', 'idempotency_key', 'payload_hash', 'line_count', 'net_payout']);

        $this->assertCount(1, $batches);
        $batch = $batches->first();
        $this->assertSame($payload['idempotency_key'], (string) $batch->idempotency_key);
        $this->assertSame(1, (int) $batch->line_count);
        $this->assertSame('10.0000', (string) $batch->net_payout);
        $this->assertSame(1, DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch->id)
            ->count());
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.commerce.settlement.imported')
            ->count());
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_concurrent_distinct_settlement_payloads_cannot_reuse_one_idempotency_key_across_accounts(): void
    {
        [$owner, $tenant, $workspace, $branch, , , , , $currency] = $this->createScenario();
        $accountA = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Concurrent idempotency bank account A',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);
        $accountB = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Concurrent idempotency bank account B',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);

        $date = now('UTC')->toDateString();
        $idempotencyKey = 'concurrent-settlement-idem-conflict-0001';
        $buildPayload = static fn (int $accountId, string $reference, string $lineReference): array => [
            'provider' => 'test_marketplace',
            'provider_account_reference' => 'TEST-ACCOUNT-CONCURRENT-IDEM-CONFLICT',
            'settlement_reference' => $reference,
            'payout_reference' => null,
            'financial_account_id' => $accountId,
            'period_start' => $date,
            'period_end' => $date,
            'currency' => $currency,
            'gross_total' => '10.0000',
            'discount_total' => '0.0000',
            'fee_total' => '0.0000',
            'refund_total' => '0.0000',
            'adjustment_total' => '0.0000',
            'net_payout' => '10.0000',
            'idempotency_key' => $idempotencyKey,
            'lines' => [[
                'line_type' => 'sale',
                'line_reference' => $lineReference,
                'external_order_reference' => 'EXT-CONCURRENT-IDEM-CONFLICT-0001',
                'gross_amount' => '10.0000',
                'discount_amount' => '0.0000',
            ]],
        ];

        $payloadA = $buildPayload(
            (int) $accountA->getKey(),
            'CONCURRENT-IDEM-CONFLICT-BATCH-A-0001',
            'CONCURRENT-IDEM-CONFLICT-LINE-A-0001',
        );
        $payloadB = $buildPayload(
            (int) $accountB->getKey(),
            'CONCURRENT-IDEM-CONFLICT-BATCH-B-0001',
            'CONCURRENT-IDEM-CONFLICT-LINE-B-0001',
        );
        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $logs = $this->runWorkers(
            'settlement-ingest',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [$payloadA, $payloadB],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'SUCCESS'),
            'Only one distinct provider payload may win a workspace-scoped idempotency key: '.implode(' | ', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'EXPECTED_CONFLICT: idempotency_key'),
            'The competing account/payload must receive the precise idempotency conflict: '.implode(' | ', $logs),
        );

        $batches = DB::table('financial_commerce_settlement_batches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $idempotencyKey)
            ->get(['id', 'financial_account_id', 'settlement_reference', 'line_count', 'net_payout']);

        $this->assertCount(1, $batches);
        $batch = $batches->first();
        $this->assertContains((int) $batch->financial_account_id, [
            (int) $accountA->getKey(),
            (int) $accountB->getKey(),
        ]);
        $this->assertContains((string) $batch->settlement_reference, [
            'CONCURRENT-IDEM-CONFLICT-BATCH-A-0001',
            'CONCURRENT-IDEM-CONFLICT-BATCH-B-0001',
        ]);
        $this->assertSame(1, (int) $batch->line_count);
        $this->assertSame('10.0000', (string) $batch->net_payout);
        $this->assertSame(1, DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch->id)
            ->count());
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.commerce.settlement.imported')
            ->count());
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_concurrent_distinct_settlement_payloads_cannot_reuse_one_provider_reference(): void
    {
        [$owner, $tenant, $workspace, $branch, , , , , $currency] = $this->createScenario();
        $accountA = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Concurrent provider-reference bank account A',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);
        $accountB = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Concurrent provider-reference bank account B',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);

        $date = now('UTC')->toDateString();
        $providerReference = 'CONCURRENT-PROVIDER-REFERENCE-UNIQUE-0001';
        $buildPayload = static fn (int $accountId, string $idempotencyKey, string $lineReference): array => [
            'provider' => 'test_marketplace',
            'provider_account_reference' => 'TEST-ACCOUNT-CONCURRENT-REFERENCE-UNIQUE',
            'settlement_reference' => $providerReference,
            'payout_reference' => null,
            'financial_account_id' => $accountId,
            'period_start' => $date,
            'period_end' => $date,
            'currency' => $currency,
            'gross_total' => '10.0000',
            'discount_total' => '0.0000',
            'fee_total' => '0.0000',
            'refund_total' => '0.0000',
            'adjustment_total' => '0.0000',
            'net_payout' => '10.0000',
            'idempotency_key' => $idempotencyKey,
            'lines' => [[
                'line_type' => 'sale',
                'line_reference' => $lineReference,
                'external_order_reference' => 'EXT-CONCURRENT-PROVIDER-REFERENCE-0001',
                'gross_amount' => '10.0000',
                'discount_amount' => '0.0000',
            ]],
        ];

        $payloadA = $buildPayload(
            (int) $accountA->getKey(),
            'concurrent-provider-reference-idem-a-0001',
            'CONCURRENT-PROVIDER-REFERENCE-LINE-A-0001',
        );
        $payloadB = $buildPayload(
            (int) $accountB->getKey(),
            'concurrent-provider-reference-idem-b-0001',
            'CONCURRENT-PROVIDER-REFERENCE-LINE-B-0001',
        );
        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $logs = $this->runWorkers(
            'settlement-ingest-reference',
            $tenant->getKey(),
            $owner->getKey(),
            $workspace->getKey(),
            [$payloadA, $payloadB],
        );

        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'SUCCESS'),
            'Only one distinct batch may claim a Provider settlement reference: '.implode(' | ', $logs),
        );
        $this->assertCount(
            1,
            array_filter($logs, static fn (string $log): bool => $log === 'EXPECTED_CONFLICT: settlement_reference'),
            'The competing batch must receive the precise Provider reference conflict: '.implode(' | ', $logs),
        );

        $batches = DB::table('financial_commerce_settlement_batches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('provider', 'test_marketplace')
            ->where('settlement_reference', $providerReference)
            ->get(['id', 'financial_account_id', 'idempotency_key', 'line_count', 'net_payout']);

        $this->assertCount(1, $batches);
        $batch = $batches->first();
        $this->assertContains((int) $batch->financial_account_id, [
            (int) $accountA->getKey(),
            (int) $accountB->getKey(),
        ]);
        $this->assertContains((string) $batch->idempotency_key, [
            'concurrent-provider-reference-idem-a-0001',
            'concurrent-provider-reference-idem-b-0001',
        ]);
        $this->assertSame(1, (int) $batch->line_count);
        $this->assertSame('10.0000', (string) $batch->net_payout);
        $this->assertSame(1, DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch->id)
            ->count());
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.commerce.settlement.imported')
            ->count());
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    /**
     * Build two independent Provider batches that both target the same immutable
     * customer refund evidence. The race itself is executed by separate workers.
     *
     * @return array{
     *     credit_note_id:int,
     *     refund_record_id:int|null,
     *     batch_ids:array{0:int,1:int},
     *     line_ids:array{0:int,1:int}
     * }
     */
    private function createConcurrentRefundSettlementEvidence(
        User $owner,
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        int $productId,
        int $warehouseId,
        int $cashAccountId,
        string $currency,
        string $key,
        bool $separateRefundRecord,
    ): array {
        $operations = app(SharedOperationsService::class);
        $sourceReference = 'EXT-CONCURRENT-REFUND-'.$key.'-001';

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '2.0000',
            'currency' => $currency,
            'idempotency_key' => 'concurrent-refund-'.$key.'-stock-0001',
        ]);

        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Concurrent settlement refund customer '.$key,
            'type' => 'customer',
        ]);
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'source_reference' => $sourceReference,
            'idempotency_key' => 'concurrent-refund-'.$key.'-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();
        app(FinancialDocumentService::class)->recordReceivablePayment(
            (int) $workspace->getKey(),
            (int) $receivable->id,
            $owner,
            [
                'amount' => '10.0000',
                'financial_account_id' => $cashAccountId,
                'idempotency_key' => 'concurrent-refund-'.$key.'-payment-0001',
            ],
        );

        $orderItemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        $returnPayload = [
            'idempotency_key' => 'concurrent-refund-'.$key.'-return-0001',
            'reason' => 'Concurrent settlement refund fixture',
            'items' => [['order_item_id' => $orderItemId, 'quantity' => '1.0000']],
        ];
        if (! $separateRefundRecord) {
            $returnPayload['refund_amount'] = '3.0000';
            $returnPayload['financial_account_id'] = $cashAccountId;
        }
        $operations->returnSale($workspace->getKey(), $saleId, $owner, $returnPayload);

        $saleReturnId = (int) DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        $creditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_return_id', $saleReturnId)
            ->firstOrFail();

        $refundRecordId = null;
        if ($separateRefundRecord) {
            $refundRecordId = app(FinancialDocumentService::class)->refundCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $receivable->id,
                (int) $creditNote->id,
                $owner,
                [
                    'amount' => '3.0000',
                    'financial_account_id' => $cashAccountId,
                    'reason' => 'Concurrent settlement refund record fixture',
                    'idempotency_key' => 'concurrent-refund-'.$key.'-record-0001',
                ],
            );
        }

        $bankAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Concurrent settlement bank account '.$key,
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);

        $settlements = app(WorkspaceCommerceSettlementService::class);
        $date = now('UTC')->toDateString();
        $batchIds = [];
        $lineIds = [];
        for ($index = 1; $index <= 2; $index++) {
            $batch = $settlements->ingest(
                (int) $workspace->getKey(),
                $owner,
                [
                    'provider' => 'test_marketplace',
                    'provider_account_reference' => 'TEST-ACCOUNT-CONCURRENT-REFUND-'.$key,
                    'settlement_reference' => 'CONCURRENT-REFUND-'.$key.'-BATCH-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                    'payout_reference' => null,
                    'financial_account_id' => (int) $bankAccount->getKey(),
                    'period_start' => $date,
                    'period_end' => $date,
                    'currency' => $currency,
                    'gross_total' => '0.0000',
                    'discount_total' => '0.0000',
                    'fee_total' => '0.0000',
                    'refund_total' => '3.0000',
                    'adjustment_total' => '0.0000',
                    'net_payout' => '-3.0000',
                    'idempotency_key' => 'concurrent-refund-'.$key.'-batch-idem-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                    'lines' => [[
                        'line_type' => 'refund',
                        'line_reference' => 'CONCURRENT-REFUND-'.$key.'-LINE-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                        'external_order_reference' => $sourceReference,
                        'refund_amount' => '3.0000',
                    ]],
                ],
            );
            $batchId = (int) $batch['id'];
            $batchIds[] = $batchId;
            $lineIds[] = (int) DB::table('financial_commerce_settlement_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('batch_id', $batchId)
                ->value('id');
        }

        return [
            'credit_note_id' => (int) $creditNote->id,
            'refund_record_id' => $refundRecordId,
            'batch_ids' => $batchIds,
            'line_ids' => $lineIds,
        ];
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: int, 5: int, 6: int, 7: int, 8: string}
     */
    private function createScenario(string $workspaceProfile = 'commercial.retail'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        app(CurrentTenant::class)->set($tenant);

        $workspaceData = [
            'name' => 'Concurrent operations workspace',
            'workspace_profile' => $workspaceProfile,
        ];
        $organizationData = match ($workspaceProfile) {
            'industrial.factory' => [
                'name' => 'Concurrent industrial organization',
                'industry_type' => 'factory',
            ],
            default => [
                'name' => 'Concurrent operations organization',
                'business_type' => 'retail',
            ],
        };

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            $workspaceData,
            $organizationData,
        );

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'Concurrent operations branch',
            'code' => 'RACE-MAIN',
            'status' => 'active',
        ]);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'concurrent-product-0001',
            'sku' => 'RACE-SKU',
            'name' => 'Concurrent product',
            'type' => 'product',
            'unit' => 'piece',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'RACE-WH',
            'name' => 'Concurrent warehouse',
            'branch_id' => $branch->getKey(),
        ]);

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Concurrent cash account',
            'type' => 'cash',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'Concurrent income',
        );

        return [
            $owner,
            $tenant,
            $workspace,
            $branch,
            $productId,
            $warehouseId,
            (int) $account->getKey(),
            (int) $category->getKey(),
            $currency,
        ];
    }

    /**
     * Create a project-domain fixture with the matching contracting profile.
     *
     * Project accounting must not be exercised on a commercial retail profile;
     * keeping this fixture separate also avoids granting unrelated inventory
     * capabilities to contracting workspaces.
     *
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createProjectScenario(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growth->getKey(),
        ]);
        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'Concurrent contracting workspace',
                'workspace_profile' => 'contracting.company',
            ],
            [
                'name' => 'Concurrent contracting organization',
                'contracting_type' => 'company',
            ],
        );

        return [$owner, $tenant, $workspace];
    }

    /**
     * Start independent Laravel application processes behind one release barrier.
     *
     * @param  list<array<string, mixed>>  $payloads
     * @return list<string>
     */
    private function runWorkers(
        string $scenario,
        int $tenantId,
        int $userId,
        int $workspaceId,
        array $payloads,
    ): array {
        $barrierPath = tempnam(sys_get_temp_dir(), 'lenya-operations-race-');
        $this->assertNotFalse($barrierPath);
        @unlink($barrierPath);
        $this->assertTrue(
            @mkdir($barrierPath, 0700),
            'Could not create the operations concurrency barrier directory.',
        );

        $processes = [];
        $workerLogPaths = [];
        $logs = [];

        try {
            foreach ($payloads as $index => $payload) {
                $workerScenario = is_string($payload['_scenario'] ?? null)
                    ? $payload['_scenario']
                    : $scenario;
                unset($payload['_scenario']);

                $workerLogPath = $barrierPath.'.worker-'.$index.'.log';
                $workerLogPaths[] = $workerLogPath;

                $process = new Process(
                    [
                        PHP_BINARY,
                        base_path('tests/Support/OperationsMutationWorker.php'),
                        $workerScenario,
                        (string) $tenantId,
                        (string) $userId,
                        (string) $workspaceId,
                        json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        $barrierPath,
                        $workerLogPath,
                    ],
                    base_path(),
                    ['LENYA_OPERATIONS_WORKER_COUNT' => (string) count($payloads)],
                );

                $process->setTimeout(90);
                $process->start();
                $processes[] = $process;
            }

            foreach ($processes as $index => $process) {
                $process->wait();
                $workerLogPath = $workerLogPaths[$index];
                $log = is_file($workerLogPath)
                    ? trim((string) file_get_contents($workerLogPath))
                    : 'Worker did not create its diagnostic log.';
                $logs[] = $log;

                $this->assertTrue(
                    $process->isSuccessful(),
                    sprintf(
                        "Concurrent worker %d exited with code %s.\n%s",
                        $index + 1,
                        (string) $process->getExitCode(),
                        $log,
                    ),
                );

                $this->assertStringNotContainsString('UNEXPECTED_ERROR', $log);
            }
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }

            foreach (glob($barrierPath.DIRECTORY_SEPARATOR.'*.ready') ?: [] as $readyPath) {
                @unlink($readyPath);
            }

            @rmdir($barrierPath);

            foreach ($workerLogPaths as $workerLogPath) {
                @unlink($workerLogPath);
            }
        }

        return $logs;
    }
}
