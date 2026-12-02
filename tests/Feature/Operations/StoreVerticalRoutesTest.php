<?php

namespace Tests\Feature\Operations;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreVerticalRoutesTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name = 'فروشگاه آزمایشی'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );

        return [$owner, $tenant, $workspace];
    }

    public function test_store_purchase_receipt_route_increases_workspace_stock(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        app(CurrentTenant::class)->set($tenant);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'store-purchase-product-0001',
            'sku' => 'PO-100',
            'name' => 'کالای خرید',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->id, $owner, [
            'code' => 'PO-WH',
            'name' => 'انبار خرید',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.purchases.store', ['workspace' => $workspace->id]), [
                'party_id' => null,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'store-purchase-order',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '4.0000',
                    'unit_price' => '3.0000',
                ]],
            ])
            ->assertRedirect();

        $order = DB::table('operations_purchase_orders')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('idempotency_key', 'store-purchase-order')
            ->firstOrFail();
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('purchase_order_id', $order->id)
            ->value('id');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.purchases.receive', [
                'workspace' => $workspace->id,
                'order' => $order->id,
            ]), [
                'idempotency_key' => 'store-purchase-receipt',
                'items' => [['order_item_id' => $orderItemId, 'quantity' => '4.0000']],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('operations_purchase_orders', [
            'id' => $order->id,
            'status' => 'received',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '4.0000',
        ]);
    }

    public function test_store_pos_sale_updates_inventory_and_posts_income_to_shared_ledger(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        app(CurrentTenant::class)->set($tenant);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'store-pos-product-0001',
            'sku' => 'POS-100',
            'name' => 'کالای POS',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->id, $owner, [
            'code' => 'POS-WH',
            'name' => 'انبار POS',
        ]);
        $operations->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'idempotency_key' => 'store-pos-opening-stock',
        ]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق فروشگاه',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $incomeCategory = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'فروش کالا');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.sales.store', ['workspace' => $workspace->id]), [
                'party_id' => null,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'store-pos-sale-order',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '2.0000',
                    'unit_price' => '10.0000',
                ]],
            ])
            ->assertRedirect();

        $order = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('idempotency_key', 'store-pos-sale-order')
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.pos.post', [
                'workspace' => $workspace->id,
                'order' => $order->id,
            ]), [
                'payment_amount' => '20.0000',
                'financial_account_id' => $account->id,
                'category_id' => $incomeCategory->id,
            ])
            ->assertRedirect();

        $postedOrder = DB::table('operations_sales_orders')->where('id', $order->id)->firstOrFail();

        $this->assertSame('posted', $postedOrder->status);
        $this->assertNotNull($postedOrder->ledger_entry_id);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $postedOrder->ledger_entry_id,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'type' => 'income',
            'amount' => '20.0000',
            'currency' => 'USD',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '3.0000',
        ]);
    }

    public function test_store_products_page_uses_workspace_scoped_live_operations_data(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id, 'page' => 'products']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/live/products/index')
                ->where('workspace.id', $workspace->id)
                ->where('section', 'catalog')
                ->where('canManage', true)
                ->has('records.products.data')
                ->has('records.warehouses')
            );
    }

    public function test_all_supported_store_sections_resolve_to_their_live_page_components(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $pages = [
            ['products', 'verticals/store/live/products/index', 'catalog'],
            ['inventory', 'verticals/store/live/inventory/index', 'inventory'],
            ['purchases', 'verticals/store/live/purchases/index', 'purchasing'],
            ['sales', 'verticals/store/live/sales/index', 'pos'],
            ['orders', 'verticals/store/live/orders/index', 'sales'],
            ['customers', 'verticals/store/live/customers/index', 'parties'],
            ['suppliers', 'verticals/store/live/suppliers/index', 'parties'],
        ];

        foreach ($pages as [$slug, $component, $section]) {
            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->id])
                ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id, 'page' => $slug]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component)
                    ->where('workspace.id', $workspace->id)
                    ->where('section', $section)
                );
        }
    }

    public function test_unknown_store_vertical_page_returns_not_found(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get('/workspaces/'.$workspace->id.'/store/not-a-module')
            ->assertNotFound();
    }

    public function test_store_pages_allow_active_members_to_read_but_not_manage_operations(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $member = User::factory()->create();
        $tenant->users()->attach($member->id, ['role' => 'member']);
        $workspace->users()->attach($member->id, [
            'tenant_id' => $tenant->id,
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id, 'page' => 'inventory']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/live/inventory/index')
                ->where('canManage', false)
            );

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.products.store', ['workspace' => $workspace->id]), [
                'idempotency_key' => 'store-denied-product-0001',
                'sku' => 'DENIED-1',
                'name' => 'کالای غیرمجاز',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
            ])
            ->assertForbidden();
    }

    public function test_store_vertical_route_cannot_read_another_tenants_workspace(): void
    {
        [$owner, $tenant] = $this->business('فروشگاه مالک');
        [, , $foreignWorkspace] = $this->business('فروشگاه دیگر');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $foreignWorkspace->id, 'page' => 'products']))
            ->assertNotFound();
    }

    public function test_store_overview_is_available_without_a_page_suffix(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/live/index')
                ->where('workspace.id', $workspace->id)
                ->where('section', 'catalog')
            );
    }
}
