<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\SharedOperationsActionToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SharedOperationsActionToolProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_shared_operations_drafts_and_setup_require_the_approved_action_lifecycle(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ابزارهای عملیات'],
            [
                'name' => 'سازمان ابزارهای عملیات',
                'business_type' => 'retail',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $context = [
            'request_id' => 'operations-action-provider-test',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];

        $provider = app(SharedOperationsActionToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');

        $this->assertSame([
            'operations.party.create',
            'operations.category.create',
            'operations.warehouse.create',
            'operations.unit.create',
            'operations.product.create',
            'operations.purchase.draft.create',
            'operations.sale.draft.create',
            'operations.party.update',
            'operations.unit.update',
            'operations.product.update',
            'operations.product.unit_conversion.set',
            'operations.category.update',
            'operations.warehouse.update',
            'operations.party.status.set',
            'operations.category.status.set',
            'operations.warehouse.status.set',
            'operations.unit.status.set',
            'operations.product.status.set',
            'operations.inventory.adjust.create',
            'operations.inventory.transfer.create',
            'operations.inventory.stocktake.record',
            'operations.purchase.return.create',
        ], $keys);

        foreach ([
            ['operations.party.update', ['party_id' => 1, 'expected_revision' => 1, 'name' => 'طرف اصلاح‌شده', 'type' => 'supplier']],
            ['operations.unit.update', ['unit_id' => 1, 'name' => 'واحد اصلاح‌شده', 'category' => 'custom']],
            ['operations.product.update', ['product_id' => 1, 'name' => 'کالای اصلاح‌شده', 'type' => 'product', 'unit_id' => 1, 'expected_revision' => 1, 'category_id' => null]],
            ['operations.product.unit_conversion.set', ['product_id' => 1, 'from_unit_id' => 2, 'purpose' => 'purchase', 'factor' => 12]],
            ['operations.category.update', ['category_id' => 1, 'name' => 'دسته ویرایش‌شده']],
            ['operations.warehouse.update', ['warehouse_id' => 1, 'name' => 'انبار ویرایش‌شده', 'branch_id' => null]],
            ['operations.party.status.set', ['party_id' => 1, 'status' => 'inactive']],
            ['operations.category.status.set', ['category_id' => 1, 'status' => 'inactive']],
            ['operations.warehouse.status.set', ['warehouse_id' => 1, 'status' => 'inactive']],
            ['operations.unit.status.set', ['unit_id' => 1, 'status' => 'inactive']],
            ['operations.product.status.set', ['product_id' => 1, 'status' => 'inactive']],
            ['operations.inventory.adjust.create', ['warehouse_id' => 1, 'product_id' => 1, 'quantity' => 2, 'direction' => 'in', 'reason' => 'اصلاح آزمایشی']],
            ['operations.inventory.transfer.create', ['from_warehouse_id' => 1, 'to_warehouse_id' => 2, 'product_id' => 1, 'quantity' => 2, 'reason' => 'انتقال آزمایشی']],
            ['operations.inventory.stocktake.record', ['warehouse_id' => 1, 'reason' => 'انبارگردانی آزمایشی', 'items' => [['product_id' => 1, 'counted_quantity' => 2]]]],
            ['operations.purchase.return.create', ['order_id' => 1, 'reason' => 'برگشت آزمایشی', 'items' => [['order_item_id' => 1, 'quantity' => 1]]]],
        ] as [$toolKey, $arguments]) {
            $preview = $provider->preview($toolKey, $arguments, $context);
            $this->assertSame($toolKey, $preview['operation']);
            $this->assertNotSame('', $preview['subject_name']);
            if (str_ends_with($toolKey, '.status.set')) {
                $this->assertStringContainsString('inactive', $preview['summary']);
            } elseif (str_ends_with($toolKey, '.update')) {
                $this->assertStringContainsString('ویرایش', $preview['summary']);
            } elseif ($toolKey === 'operations.product.unit_conversion.set') {
                $this->assertStringContainsString('ضریب تبدیل', $preview['summary']);
            } else {
                $this->assertNotSame('', $preview['summary']);
            }
        }

        $partyArguments = [
            'name' => 'تأمین‌کننده آزمایشی',
            'type' => 'supplier',
        ];

        $partyAction = app(ActionLifecycleService::class)->createPreview(
            'operations.party.create',
            $partyArguments,
            'operations-party-create-0001',
            $context,
        );

        $this->assertDatabaseMissing('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $partyArguments['name'],
        ]);

        app(ActionLifecycleService::class)->approve(
            (string) $partyAction->public_id,
            (string) $partyAction->snapshot_hash,
            $context,
        );
        $completedParty = app(ActionLifecycleService::class)->execute(
            (string) $partyAction->public_id,
            (string) $partyAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedParty->status);
        $this->assertDatabaseHas('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $partyArguments['name'],
            'type' => 'supplier',
        ]);

        $unitArguments = [
            'name' => 'واحد سفارشی هوش مصنوعی',
            'category' => 'custom',
            'symbol' => 'ai-unit-test',
        ];

        $unitAction = app(ActionLifecycleService::class)->createPreview(
            'operations.unit.create',
            $unitArguments,
            'operations-unit-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $unitAction->public_id,
            (string) $unitAction->snapshot_hash,
            $context,
        );
        $completedUnit = app(ActionLifecycleService::class)->execute(
            (string) $unitAction->public_id,
            (string) $unitAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedUnit->status);
        $this->assertDatabaseHas('operations_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $unitArguments['name'],
        ]);

        $categoryArguments = ['name' => 'دسته‌بندی آزمایشی'];
        $categoryAction = app(ActionLifecycleService::class)->createPreview(
            'operations.category.create',
            $categoryArguments,
            'operations-category-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $categoryAction->public_id,
            (string) $categoryAction->snapshot_hash,
            $context,
        );
        $completedCategory = app(ActionLifecycleService::class)->execute(
            (string) $categoryAction->public_id,
            (string) $categoryAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedCategory->status);
        $this->assertDatabaseHas('operations_categories', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $categoryArguments['name'],
        ]);

        $warehouseArguments = ['name' => 'انبار آزمایشی دستیار'];
        $warehouseAction = app(ActionLifecycleService::class)->createPreview(
            'operations.warehouse.create',
            $warehouseArguments,
            'operations-warehouse-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $warehouseAction->public_id,
            (string) $warehouseAction->snapshot_hash,
            $context,
        );
        $completedWarehouse = app(ActionLifecycleService::class)->execute(
            (string) $warehouseAction->public_id,
            (string) $warehouseAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedWarehouse->status);
        $this->assertDatabaseHas('operations_warehouses', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $warehouseArguments['name'],
        ]);

        $productArguments = [
            'name' => 'کالای آزمایشی دستیار',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ];

        $productAction = app(ActionLifecycleService::class)->createPreview(
            'operations.product.create',
            $productArguments,
            'operations-product-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $productAction->public_id,
            (string) $productAction->snapshot_hash,
            $context,
        );
        $completedProduct = app(ActionLifecycleService::class)->execute(
            (string) $productAction->public_id,
            (string) $productAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedProduct->status);
        $this->assertDatabaseHas('operations_products', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $productArguments['name'],
            'type' => 'product',
        ]);

        $warehouseId = (int) DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', $warehouseArguments['name'])
            ->value('id');
        $productId = (int) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', $productArguments['name'])
            ->value('id');
        $supplierId = (int) DB::table('operations_parties')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', $partyArguments['name'])
            ->value('id');

        $purchaseArguments = [
            'warehouse_id' => $warehouseId,
            'party_id' => $supplierId,
            'currency' => 'IRR',
            'items' => [[
                'product_id' => $productId,
                'quantity' => 2,
                'unit_price' => 12000,
            ]],
        ];
        $purchaseAction = app(ActionLifecycleService::class)->createPreview(
            'operations.purchase.draft.create',
            $purchaseArguments,
            'operations-purchase-draft-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $purchaseAction->public_id,
            (string) $purchaseAction->snapshot_hash,
            $context,
        );
        $completedPurchase = app(ActionLifecycleService::class)->execute(
            (string) $purchaseAction->public_id,
            (string) $purchaseAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedPurchase->status);
        $this->assertDatabaseHas('operations_purchase_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'status' => 'draft',
            'currency' => 'IRR',
        ]);
        $this->assertDatabaseHas('operations_purchase_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);

        $saleArguments = [
            'warehouse_id' => $warehouseId,
            'currency' => 'IRR',
            'items' => [[
                'product_id' => $productId,
                'quantity' => 1,
                'unit_price' => 15000,
            ]],
        ];
        $saleAction = app(ActionLifecycleService::class)->createPreview(
            'operations.sale.draft.create',
            $saleArguments,
            'operations-sale-draft-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $saleAction->public_id,
            (string) $saleAction->snapshot_hash,
            $context,
        );
        $completedSale = app(ActionLifecycleService::class)->execute(
            (string) $saleAction->public_id,
            (string) $saleAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedSale->status);
        $this->assertDatabaseHas('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'status' => 'draft',
            'currency' => 'IRR',
        ]);
        $this->assertDatabaseHas('operations_sales_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'quantity' => '1.0000',
        ]);
    }

    public function test_shared_operations_actions_are_not_available_without_operations_manage_permission(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری کنترل مجوز'],
            [
                'name' => 'سازمان کنترل مجوز',
                'business_type' => 'retail',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $context = [
            'request_id' => 'operations-action-permission-test',
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];

        $available = app(\App\Ai\Actions\ToolRegistry::class)->availableTo($context);
        $keys = array_column($available, 'key');

        $this->assertNotContains('operations.party.create', $keys);
        $this->assertNotContains('operations.unit.create', $keys);
        $this->assertNotContains('operations.product.create', $keys);
        $this->assertNotContains('operations.purchase.draft.create', $keys);
        $this->assertNotContains('operations.sale.draft.create', $keys);
        $this->assertNotContains('operations.product.unit_conversion.set', $keys);
        $this->assertNotContains('operations.party.update', $keys);
        $this->assertNotContains('operations.unit.update', $keys);
        $this->assertNotContains('operations.product.update', $keys);
        $this->assertNotContains('operations.category.update', $keys);
        $this->assertNotContains('operations.warehouse.update', $keys);
        $this->assertNotContains('operations.party.status.set', $keys);
        $this->assertNotContains('operations.category.status.set', $keys);
        $this->assertNotContains('operations.warehouse.status.set', $keys);
        $this->assertNotContains('operations.unit.status.set', $keys);
        $this->assertNotContains('operations.product.status.set', $keys);
        $this->assertNotContains('operations.inventory.adjust.create', $keys);
        $this->assertNotContains('operations.inventory.transfer.create', $keys);
        $this->assertNotContains('operations.inventory.stocktake.record', $keys);
        $this->assertNotContains('operations.purchase.return.create', $keys);
    }

    public function test_inventory_adjustment_transfer_and_stocktake_execute_only_after_approval_and_replay_safely(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری انبارگردانی'],
            ['name' => 'سازمان انبارگردانی', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $context = [
            'request_id' => 'inventory-action-lifecycle-test',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];

        $operations = app(\App\Services\Operations\SharedOperationsService::class);
        $workspaceId = (int) $workspace->getKey();
        $sourceWarehouseId = $operations->storeWarehouse($workspaceId, $owner, ['name' => 'انبار مبدأ تست']);
        $targetWarehouseId = $operations->storeWarehouse($workspaceId, $owner, ['name' => 'انبار مقصد تست']);
        $productId = $operations->storeProduct($workspaceId, $owner, [
            'name' => 'کالای موجودی تست',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'idempotency_key' => 'inventory-test-product-0001',
        ]);

        $lifecycle = app(ActionLifecycleService::class);
        $adjustArguments = [
            'warehouse_id' => $sourceWarehouseId,
            'product_id' => $productId,
            'quantity' => 10,
            'direction' => 'in',
            'reason' => 'موجودی افتتاحی آزمایش',
        ];
        $adjust = $lifecycle->createPreview('operations.inventory.adjust.create', $adjustArguments, 'inventory-adjust-preview-0001', $context);
        $this->assertDatabaseMissing('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $sourceWarehouseId,
            'product_id' => $productId,
        ]);
        $lifecycle->approve((string) $adjust->public_id, (string) $adjust->snapshot_hash, $context);
        $completedAdjust = $lifecycle->execute((string) $adjust->public_id, (string) $adjust->snapshot_hash, $context);
        $this->assertSame('completed', $completedAdjust->status);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $sourceWarehouseId,
            'product_id' => $productId,
            'quantity' => '10.0000',
        ]);

        $transferArguments = [
            'from_warehouse_id' => $sourceWarehouseId,
            'to_warehouse_id' => $targetWarehouseId,
            'product_id' => $productId,
            'quantity' => 3,
            'reason' => 'انتقال برای آزمایش',
        ];
        $transfer = $lifecycle->createPreview('operations.inventory.transfer.create', $transferArguments, 'inventory-transfer-preview-0001', $context);
        $this->assertDatabaseMissing('operations_inventory_transfers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $lifecycle->approve((string) $transfer->public_id, (string) $transfer->snapshot_hash, $context);
        $completedTransfer = $lifecycle->execute((string) $transfer->public_id, (string) $transfer->snapshot_hash, $context);
        $this->assertSame('completed', $completedTransfer->status);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $sourceWarehouseId, 'product_id' => $productId, 'quantity' => '7.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $targetWarehouseId, 'product_id' => $productId, 'quantity' => '3.0000',
        ]);

        $stocktakeArguments = [
            'warehouse_id' => $targetWarehouseId,
            'reason' => 'شمارش فیزیکی آزمایش',
            'items' => [['product_id' => $productId, 'counted_quantity' => 2]],
        ];
        $stocktake = $lifecycle->createPreview('operations.inventory.stocktake.record', $stocktakeArguments, 'inventory-stocktake-preview-0001', $context);
        $this->assertDatabaseMissing('operations_stocktakes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $lifecycle->approve((string) $stocktake->public_id, (string) $stocktake->snapshot_hash, $context);
        $completedStocktake = $lifecycle->execute((string) $stocktake->public_id, (string) $stocktake->snapshot_hash, $context);
        $this->assertSame('completed', $completedStocktake->status);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $targetWarehouseId, 'product_id' => $productId, 'quantity' => '2.0000',
        ]);

        $lifecycle->execute((string) $stocktake->public_id, (string) $stocktake->snapshot_hash, $context);
        $this->assertSame(1, DB::table('operations_stocktakes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $targetWarehouseId, 'product_id' => $productId, 'quantity' => '2.0000',
        ]);
    }


    public function test_purchase_return_is_previewed_approved_and_idempotent_without_financial_refund(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری برگشت خرید'],
            ['name' => 'سازمان برگشت خرید', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $context = [
            'request_id' => 'purchase-return-action-lifecycle-test',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];

        $operations = app(SharedOperationsService::class);
        $workspaceId = (int) $workspace->getKey();
        $warehouseId = $operations->storeWarehouse($workspaceId, $owner, ['name' => 'انبار برگشت خرید']);
        $productId = $operations->storeProduct($workspaceId, $owner, [
            'name' => 'خدمت خرید آزمایشی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
            'idempotency_key' => 'purchase-return-service-product-001',
        ]);
        $orderId = $operations->createPurchase($workspaceId, $owner, [
            'warehouse_id' => $warehouseId,
            'currency' => 'IRR',
            'idempotency_key' => 'purchase-return-action-order-001',
            'items' => [['product_id' => $productId, 'quantity' => 2, 'unit_price' => 5000]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('purchase_order_id', $orderId)
            ->value('id');

        $operations->receivePurchase($workspaceId, $orderId, $owner, [
            'idempotency_key' => 'purchase-return-action-receipt-001',
            'items' => [['order_item_id' => $itemId, 'quantity' => 2]],
        ]);

        $lifecycle = app(ActionLifecycleService::class);
        $arguments = [
            'order_id' => $orderId,
            'reason' => 'برگشت بخشی از خرید',
            'items' => [['order_item_id' => $itemId, 'quantity' => 1]],
        ];
        $action = $lifecycle->createPreview(
            'operations.purchase.return.create',
            $arguments,
            'purchase-return-action-preview-001',
            $context,
        );

        $this->assertDatabaseMissing('operations_purchase_returns', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
        ]);
        $this->assertDatabaseHas('operations_purchase_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'id' => $itemId,
            'returned_quantity' => '0.0000',
        ]);

        $lifecycle->approve((string) $action->public_id, (string) $action->snapshot_hash, $context);
        $completed = $lifecycle->execute((string) $action->public_id, (string) $action->snapshot_hash, $context);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('purchase_return', $completed->result['kind']);
        $this->assertDatabaseHas('operations_purchase_returns', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'purchase_order_id' => $orderId,
            'reason' => 'برگشت بخشی از خرید',
            'ledger_entry_id' => null,
        ]);
        $this->assertDatabaseHas('operations_purchase_return_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'purchase_order_item_id' => $itemId,
            'quantity' => '1.0000',
        ]);
        $this->assertDatabaseHas('operations_purchase_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'id' => $itemId,
            'returned_quantity' => '1.0000',
        ]);

        $lifecycle->execute((string) $action->public_id, (string) $action->snapshot_hash, $context);
        $this->assertSame(1, DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('purchase_order_id', $orderId)
            ->count());
    }

}
