<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\PurchaseOrderDraftImportAdapter;
use App\Services\DataExchange\SalesOrderDraftImportAdapter;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\WarehousesExportAdapter;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrderDraftImportAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_and_purchase_adapters_create_unposted_single_line_drafts(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $catalog = app(\App\Services\DataExchange\ImportAdapterRegistry::class)->catalog();
        $this->assertArrayHasKey('sales_order_drafts', $catalog);
        $this->assertArrayHasKey('purchase_order_drafts', $catalog);
        $this->assertArrayHasKey('warehouses', app(DataExportService::class)->resourceCatalog());
        $operations = app(SharedOperationsService::class);

        $customer = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'عميل استيراد سفارش فروش',
            'type' => 'customer',
        ]);
        $supplier = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده استيراد سفارش خرید',
            'type' => 'supplier',
        ]);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'order-draft-import-product-0001',
            'sku' => 'ORDER-DRAFT-01',
            'name' => 'کالای پیش‌نویس',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار سفارش‌های واردشده',
        ]);
        $customerCode = (string) DB::table('operations_parties')->where('id', $customer)->value('code');
        $supplierCode = (string) DB::table('operations_parties')->where('id', $supplier)->value('code');
        $productSku = (string) DB::table('operations_products')->where('id', $product)->value('sku');
        $warehouseCode = (string) DB::table('operations_warehouses')->where('id', $warehouse)->value('code');
        $warehouseRows = iterator_to_array(app(WarehousesExportAdapter::class)->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));
        $this->assertCount(1, $warehouseRows);
        $this->assertSame($warehouseCode, $warehouseRows[0]['code']);

        $sales = new SalesOrderDraftImportAdapter();
        $salesRow = [
            'source_reference' => 'ERP-SALE-2026-001',
            'party_code' => $customerCode,
            'warehouse_code' => $warehouseCode,
            'currency' => 'USD',
            'product_sku' => $productSku,
            'quantity' => '2.0000',
            'unit_price' => '12.5000',
        ];

        $this->assertSame([], $sales->validateRow($salesRow, (int) $tenant->getKey(), (int) $workspace->getKey()));
        $saleResult = $sales->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            $salesRow,
            null,
            'reject',
            'data-import-sales-draft-row-001',
        );

        $this->assertSame('imported', $saleResult['status']);
        $this->assertDatabaseHas('operations_sales_orders', [
            'id' => $saleResult['resource_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'party_id' => $customer,
            'warehouse_id' => $warehouse,
            'source_reference' => 'ERP-SALE-2026-001',
            'status' => 'draft',
            'currency' => 'USD',
            'total_amount' => '25.0000',
            'ledger_entry_id' => null,
        ]);
        $this->assertDatabaseHas('operations_sales_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => $saleResult['resource_id'],
            'product_id' => $product,
            'quantity' => '2.0000',
            'unit_price' => '12.5000',
        ]);

        $duplicateSale = $sales->findDuplicate(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $salesRow,
        );
        $this->assertNotNull($duplicateSale);
        $skipped = $sales->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            $salesRow,
            $duplicateSale,
            'skip',
            'data-import-sales-draft-row-002',
        );
        $this->assertSame('skipped', $skipped['status']);
        $this->assertSame((int) $saleResult['resource_id'], (int) $skipped['resource_id']);

        $purchase = new PurchaseOrderDraftImportAdapter();
        $purchaseRow = [
            'source_reference' => 'ERP-PURCHASE-2026-001',
            'party_code' => $supplierCode,
            'warehouse_code' => $warehouseCode,
            'currency' => 'EUR',
            'product_sku' => $productSku,
            'quantity' => '4.0000',
            'unit_price' => '8.2500',
        ];

        $this->assertSame([], $purchase->validateRow($purchaseRow, (int) $tenant->getKey(), (int) $workspace->getKey()));
        $purchaseResult = $purchase->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            $purchaseRow,
            null,
            'reject',
            'data-import-purchase-draft-row-001',
        );

        $this->assertSame('imported', $purchaseResult['status']);
        $this->assertDatabaseHas('operations_purchase_orders', [
            'id' => $purchaseResult['resource_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'party_id' => $supplier,
            'warehouse_id' => $warehouse,
            'source_reference' => 'ERP-PURCHASE-2026-001',
            'status' => 'draft',
            'currency' => 'EUR',
            'total_amount' => '33.0000',
        ]);
        $this->assertDatabaseHas('operations_purchase_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'purchase_order_id' => $purchaseResult['resource_id'],
            'product_id' => $product,
            'quantity' => '4.0000',
            'unit_price' => '8.2500',
        ]);

        $this->assertSame(1, DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(1, DB::table('operations_purchase_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_sales_and_purchase_batch_adapters_create_single_multi_line_drafts(): void
    {
        [$owner, $tenant, $workspace] = $this->business('سفارش چندقلمی واردشده');
        $workspaceId = (int) $workspace->getKey();
        $operations = app(SharedOperationsService::class);

        $customerId = $operations->storeParty($workspaceId, $owner, [
            'name' => 'مشتری سفارش چندقلمی',
            'type' => 'customer',
        ]);
        $supplierId = $operations->storeParty($workspaceId, $owner, [
            'name' => 'تأمین‌کننده سفارش چندقلمی',
            'type' => 'supplier',
        ]);
        $firstProductId = $operations->storeProduct($workspaceId, $owner, [
            'idempotency_key' => 'multi-line-order-product-0001',
            'sku' => 'MULTI-LINE-01',
            'name' => 'قلم اول',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $secondProductId = $operations->storeProduct($workspaceId, $owner, [
            'idempotency_key' => 'multi-line-order-product-0002',
            'sku' => 'MULTI-LINE-02',
            'name' => 'قلم دوم',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspaceId, $owner, [
            'name' => 'انبار سفارش چندقلمی',
        ]);

        $customerCode = (string) DB::table('operations_parties')->where('id', $customerId)->value('code');
        $supplierCode = (string) DB::table('operations_parties')->where('id', $supplierId)->value('code');
        $warehouseCode = (string) DB::table('operations_warehouses')->where('id', $warehouseId)->value('code');
        $firstSku = (string) DB::table('operations_products')->where('id', $firstProductId)->value('sku');
        $secondSku = (string) DB::table('operations_products')->where('id', $secondProductId)->value('sku');

        $sales = new SalesOrderDraftImportAdapter();
        $salesRows = [
            [
                'source_reference' => 'ERP-MULTI-SALE-001',
                'party_code' => $customerCode,
                'warehouse_code' => $warehouseCode,
                'currency' => 'USD',
                'product_sku' => $firstSku,
                'quantity' => '2.0000',
                'unit_price' => '10.5000',
            ],
            [
                'source_reference' => 'ERP-MULTI-SALE-001',
                'party_code' => $customerCode,
                'warehouse_code' => $warehouseCode,
                'currency' => 'USD',
                'product_sku' => $secondSku,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ],
        ];

        $this->assertSame($sales->groupKey($salesRows[0]), $sales->groupKey($salesRows[1]));
        $this->assertSame([], $sales->validateGroup($salesRows, (int) $tenant->getKey(), $workspaceId));
        foreach ($salesRows as $row) {
            $this->assertSame([], $sales->validateRow($row, (int) $tenant->getKey(), $workspaceId));
        }

        $sale = $sales->importGroup(
            $operations,
            $workspaceId,
            $owner,
            $salesRows,
            null,
            'reject',
            'data-import:multi-line-sales:group:'.(string) $sales->groupKey($salesRows[0]),
        );

        $this->assertSame('imported', $sale['status']);
        $this->assertDatabaseHas('operations_sales_orders', [
            'id' => $sale['resource_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'source_reference' => 'ERP-MULTI-SALE-001',
            'status' => 'draft',
            'currency' => 'USD',
            'total_amount' => '25.0000',
            'ledger_entry_id' => null,
        ]);
        $this->assertSame(2, DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('sale_order_id', $sale['resource_id'])
            ->count());

        $salesDuplicate = $sales->findDuplicate((int) $tenant->getKey(), $workspaceId, $salesRows[0]);
        $skipped = $sales->importGroup(
            $operations,
            $workspaceId,
            $owner,
            $salesRows,
            $salesDuplicate,
            'skip',
            'data-import:multi-line-sales:duplicate',
        );
        $this->assertSame('skipped', $skipped['status']);
        $this->assertSame((int) $sale['resource_id'], (int) $skipped['resource_id']);
        $this->assertSame(1, DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('source_reference', 'ERP-MULTI-SALE-001')
            ->count());

        $purchases = new PurchaseOrderDraftImportAdapter();
        $purchaseRows = [
            [
                'source_reference' => 'ERP-MULTI-PURCHASE-001',
                'party_code' => $supplierCode,
                'warehouse_code' => $warehouseCode,
                'currency' => 'EUR',
                'product_sku' => $firstSku,
                'quantity' => '3.0000',
                'unit_price' => '8.0000',
            ],
            [
                'source_reference' => 'ERP-MULTI-PURCHASE-001',
                'party_code' => $supplierCode,
                'warehouse_code' => $warehouseCode,
                'currency' => 'EUR',
                'product_sku' => $secondSku,
                'quantity' => '2.0000',
                'unit_price' => '5.0000',
            ],
        ];

        $this->assertSame([], $purchases->validateGroup($purchaseRows, (int) $tenant->getKey(), $workspaceId));
        foreach ($purchaseRows as $row) {
            $this->assertSame([], $purchases->validateRow($row, (int) $tenant->getKey(), $workspaceId));
        }

        $purchase = $purchases->importGroup(
            $operations,
            $workspaceId,
            $owner,
            $purchaseRows,
            null,
            'reject',
            'data-import:multi-line-purchase:group:'.(string) $purchases->groupKey($purchaseRows[0]),
        );

        $this->assertSame('imported', $purchase['status']);
        $this->assertDatabaseHas('operations_purchase_orders', [
            'id' => $purchase['resource_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'source_reference' => 'ERP-MULTI-PURCHASE-001',
            'status' => 'draft',
            'currency' => 'EUR',
            'total_amount' => '34.0000',
        ]);
        $this->assertSame(2, DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('purchase_order_id', $purchase['resource_id'])
            ->count());
    }

    public function test_order_group_rejects_inconsistent_shared_fields_and_more_than_one_hundred_lines(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبارسنجی گروه سفارش');
        $adapter = new SalesOrderDraftImportAdapter();
        $base = [
            'source_reference' => 'ERP-GROUP-VALIDATION-001',
            'party_code' => 'CUSTOMER-1',
            'warehouse_code' => 'WAREHOUSE-1',
            'currency' => 'USD',
            'product_sku' => 'SKU-1',
            'quantity' => '1.0000',
            'unit_price' => '1.0000',
        ];
        $differentCurrency = [...$base, 'currency' => 'EUR'];

        $errors = $adapter->validateGroup(
            [$base, $differentCurrency],
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        );
        $this->assertArrayHasKey('currency', $errors);

        $tooMany = array_fill(0, 101, $base);
        $errors = $adapter->validateGroup(
            $tooMany,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        );
        $this->assertArrayHasKey('group', $errors);

        $this->assertSame(0, DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_order_import_rejects_cross_workspace_references_and_does_not_update_existing_orders(): void
    {
        [$owner, $tenant, $workspace] = $this->business('فضای کاری اول');
        [$otherOwner, $otherTenant, $otherWorkspace] = $this->business('فضای کاری دوم');
        $operations = app(SharedOperationsService::class);

        $otherProduct = $operations->storeProduct($otherWorkspace->getKey(), $otherOwner, [
            'idempotency_key' => 'other-workspace-order-product-0001',
            'sku' => 'OTHER-ORDER-01',
            'name' => 'کالای فضای دیگر',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $otherWarehouse = $operations->storeWarehouse($otherWorkspace->getKey(), $otherOwner, [
            'name' => 'انبار فضای دیگر',
        ]);
        $otherProductSku = (string) DB::table('operations_products')->where('id', $otherProduct)->value('sku');
        $otherWarehouseCode = (string) DB::table('operations_warehouses')->where('id', $otherWarehouse)->value('code');

        app(CurrentTenant::class)->set($tenant);
        $adapter = new SalesOrderDraftImportAdapter();
        $foreignRow = [
            'source_reference' => 'FOREIGN-ERP-SALE-001',
            'party_code' => '',
            'warehouse_code' => $otherWarehouseCode,
            'currency' => 'USD',
            'product_sku' => $otherProductSku,
            'quantity' => '1.0000',
            'unit_price' => '2.0000',
        ];

        $errors = $adapter->validateRow(
            $foreignRow,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        );
        $this->assertArrayHasKey('warehouse_code', $errors);
        $this->assertArrayHasKey('product_sku', $errors);

        $customer = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری فضای اول',
            'type' => 'customer',
        ]);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'local-order-product-0001',
            'sku' => 'LOCAL-ORDER-01',
            'name' => 'کالای فضای اول',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار فضای اول',
        ]);
        $customerCode = (string) DB::table('operations_parties')->where('id', $customer)->value('code');
        $productSku = (string) DB::table('operations_products')->where('id', $product)->value('sku');
        $warehouseCode = (string) DB::table('operations_warehouses')->where('id', $warehouse)->value('code');

        $row = [
            'source_reference' => 'ERP-SALE-REPEAT-001',
            'party_code' => $customerCode,
            'warehouse_code' => $warehouseCode,
            'currency' => 'USD',
            'product_sku' => $productSku,
            'quantity' => '1.0000',
            'unit_price' => '5.0000',
        ];
        $result = $adapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'reject',
            'data-import-order-repeat-001',
        );
        $existing = $adapter->findDuplicate(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $row,
        );

        $updateResult = $adapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            $row,
            $existing,
            'update',
            'data-import-order-repeat-002',
        );

        $this->assertSame('imported', $result['status']);
        $this->assertSame('rejected', $updateResult['status']);
        $this->assertArrayHasKey('source_reference', $updateResult['errors']);
        $this->assertDatabaseHas('operations_sales_orders', [
            'id' => $result['resource_id'],
            'status' => 'draft',
            'source_reference' => 'ERP-SALE-REPEAT-001',
        ]);
        $this->assertSame(1, DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertNotSame((int) $tenant->getKey(), (int) $otherTenant->getKey());
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function business(string $name = 'سفارش‌های واردشده'): array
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
}
