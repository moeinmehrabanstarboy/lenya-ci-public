<?php

namespace Tests\Feature\Operations;

use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Operations\BusinessFinancialIntegrationService;
use App\Services\Manufacturing\ManufacturingLedgerAccountMappingService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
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

    public function test_workspace_operations_dashboard_uses_live_workspace_scoped_data(): void
    {
        [$owner, $tenant, $workspace] = $this->business('نمای کلی عملیات زنده');
        app(CurrentTenant::class)->set($tenant);

        $operations = app(SharedOperationsService::class);
        $operations->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'operations-dashboard-product-0001',
            'sku' => 'DASH-001',
            'name' => 'کالای داشبورد',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $operations->storeWarehouse($workspace->id, $owner, [
            'code' => 'DASH-WH',
            'name' => 'انبار داشبورد',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.operations.dashboard', [
                'workspace' => $workspace->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/operations/index')
                ->where('workspace.id', $workspace->id)
                ->where('canManageCustomerModules', true)
                ->where('canViewApiTokens', true)
                ->where('metrics.products', 1)
                ->where('metrics.warehouses', 1)
                ->has('recentSales')
                ->has('recentPurchases')
                ->has('recentMovements'));
    }

    public function test_workspace_operations_dashboard_cannot_cross_tenant_boundary(): void
    {
        [, , $workspace] = $this->business('فضای کاری محرمانه');
        [$otherOwner, $otherTenant] = $this->business('مستأجر دیگر');

        $this->actingAs($otherOwner)
            ->withSession(['current_tenant_id' => $otherTenant->id])
            ->get(route('workspaces.operations.dashboard', [
                'workspace' => $workspace->id,
            ]))
            ->assertNotFound();
    }

    public function test_received_inventory_purchase_creates_supplier_payable_and_posts_inventory_value_to_ledger(): void
    {
        [$owner, $tenant, $workspace] = $this->business('فروشگاه بهای تمام‌شده');
        app(CurrentTenant::class)->set($tenant);

        $operations = app(SharedOperationsService::class);
        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->value('currency');

        $supplierId = $operations->storeParty($workspace->id, $owner, [
            'name' => 'تأمین‌کننده آزمون حسابداری',
            'type' => 'supplier',
        ]);
        $productId = $operations->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'store-cost-product-0001',
            'sku' => 'COST-001',
            'name' => 'کالای دارای بهای تمام‌شده',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->id, $owner, [
            'code' => 'COST-WH',
            'name' => 'انبار بهای تمام‌شده',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.purchases.store', ['workspace' => $workspace->id]), [
                'party_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'currency' => $currency,
                'idempotency_key' => 'store-cost-purchase-order',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '4.0000',
                    'unit_price' => '3.2500',
                ]],
            ])
            ->assertRedirect();

        $order = DB::table('operations_purchase_orders')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('idempotency_key', 'store-cost-purchase-order')
            ->firstOrFail();
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('purchase_order_id', $order->id)
            ->value('id');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.purchases.receive', [
                'workspace' => $workspace->id,
                'order' => $order->id,
            ]), [
                'idempotency_key' => 'store-cost-purchase-receipt',
                'items' => [['order_item_id' => $orderItemId, 'quantity' => '4.0000']],
            ])
            ->assertRedirect();

        $receiptId = (int) DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('idempotency_key', 'store-cost-purchase-receipt')
            ->value('id');

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('purchase_receipt_id', $receiptId)
            ->first();

        $this->assertNotNull($payable);
        $this->assertSame('draft', $payable->status);
        $this->assertSame('13.0000', Decimal::add('0.0000', (string) $payable->total_amount));
        $this->assertSame((string) $supplierId, (string) $payable->supplier_party_id);
        $this->assertDatabaseHas('financial_payable_items', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'payable_id' => $payable->id,
            'product_id' => $productId,
            'quantity' => '4.0000',
            'unit_price' => '3.2500',
            'total_amount' => '13.0000',
            'is_inventory' => true,
        ]);

        // Request middleware clears the tenant context after every HTTP request.
        app(CurrentTenant::class)->set($tenant);
        $documents = app(FinancialDocumentService::class);
        $journalEntryId = $documents->postPayable($workspace->id, (int) $payable->id, $owner, []);
        $replayedJournalEntryId = $documents->postPayable($workspace->id, (int) $payable->id, $owner, []);

        $this->assertSame($journalEntryId, $replayedJournalEntryId);
        $this->assertDatabaseHas('financial_payables', [
            'id' => $payable->id,
            'status' => 'open',
            'journal_entry_id' => $journalEntryId,
            'base_total' => '13.0000',
        ]);

        $inventoryAccountId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('code', '1200')
            ->value('id');
        $payablesAccountId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('code', '2000')
            ->value('id');

        $this->assertGreaterThan(0, $inventoryAccountId);
        $this->assertGreaterThan(0, $payablesAccountId);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'ledger_entry_id' => $journalEntryId,
            'chart_account_id' => $inventoryAccountId,
            'side' => 'debit',
            'amount' => '13.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'ledger_entry_id' => $journalEntryId,
            'chart_account_id' => $payablesAccountId,
            'side' => 'credit',
            'amount' => '13.0000',
        ]);
        $this->assertSame(
            1,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $journalEntryId)
                ->count(),
        );
    }

    public function test_store_purchase_receipt_route_increases_workspace_stock(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD']);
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

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $chartAccounts = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))
            ->keyBy('code');
        $mappingService = app(ManufacturingLedgerAccountMappingService::class);
        foreach ([
            ['inventory_asset', '1200', 'store-pos-inventory-map-0001'],
            ['cost_of_goods_sold_expense', '5000', 'store-pos-cogs-map-000001'],
        ] as [$role, $code, $idempotencyKey]) {
            $account = $chartAccounts->get($code);
            if (! $account) {
                throw new \RuntimeException('Required POS chart account '.$code.' is missing.');
            }

            $mappingService->createRevision($workspace->getKey(), $owner, [
                'mapping_role' => $role,
                'chart_account_id' => (int) $account->id,
                'reason' => 'Explicit POS inventory costing test mapping',
                'idempotency_key' => $idempotencyKey,
            ]);
        }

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
            'unit_cost' => '2.0000',
            'currency' => 'USD',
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
                'exchange_rate' => '1.0000',
            ])
            ->assertRedirect();

        $postedOrder = DB::table('operations_sales_orders')->where('id', $order->id)->firstOrFail();

        $this->assertSame('posted', $postedOrder->status);
        $this->assertNotNull($postedOrder->ledger_entry_id);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $postedOrder->ledger_entry_id,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'type' => 'journal',
            'amount' => '20.0000',
            'currency' => (string) DB::table('organizations')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->value('currency'),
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

    public function test_store_customer_and_supplier_pages_filter_shared_parties_and_include_both_type(): void
    {
        [$owner, $tenant, $workspace] = $this->business('فهرست تفکیک‌شده طرف‌های تجاری');
        app(CurrentTenant::class)->set($tenant);

        $operations = app(SharedOperationsService::class);
        $operations->storeParty($workspace->id, $owner, ['name' => 'A customer', 'type' => 'customer']);
        $operations->storeParty($workspace->id, $owner, ['name' => 'B shared', 'type' => 'both']);
        $operations->storeParty($workspace->id, $owner, ['name' => 'C supplier', 'type' => 'supplier']);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id, 'page' => 'customers']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/live/customers/index')
                ->where('partyKind', 'customer')
                ->has('records.parties.data', 2)
                ->where('records.parties.data.0.type', 'customer')
                ->where('records.parties.data.1.type', 'both'));

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id, 'page' => 'suppliers']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/live/suppliers/index')
                ->where('partyKind', 'supplier')
                ->has('records.parties.data', 2)
                ->where('records.parties.data.0.type', 'both')
                ->where('records.parties.data.1.type', 'supplier'));
    }

    public function test_store_customer_filter_is_applied_before_pagination_and_search_stays_server_side(): void
    {
        [$owner, $tenant, $workspace] = $this->business('فیلتر سروری مشتریان');
        app(CurrentTenant::class)->set($tenant);

        $operations = app(SharedOperationsService::class);
        for ($index = 1; $index <= 25; $index++) {
            $operations->storeParty($workspace->id, $owner, [
                'name' => sprintf('A supplier %02d', $index),
                'type' => 'supplier',
            ]);
        }
        $operations->storeParty($workspace->id, $owner, [
            'name' => 'Z customer match',
            'type' => 'customer',
        ]);
        $operations->storeParty($workspace->id, $owner, [
            'name' => 'ZZ shared match',
            'type' => 'both',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', [
                'workspace' => $workspace->id,
                'page' => 'customers',
                'search' => 'match',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('partyKind', 'customer')
                ->where('filters.search', 'match')
                ->has('records.parties.data', 2)
                ->where('records.parties.total', 2)
                ->where('records.parties.data.0.type', 'customer')
                ->where('records.parties.data.1.type', 'both'));

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', [
                'workspace' => $workspace->id,
                'page' => 'suppliers',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('partyKind', 'supplier')
                ->where('filters.search', '')
                ->has('records.parties.data', 20)
                ->where('records.parties.total', 26)
                ->where('records.parties.current_page', 1));
    }

    public function test_store_party_update_is_workspace_scoped_authorized_and_audited(): void
    {
        [$owner, $tenant, $workspace] = $this->business('فروشگاه ویرایش طرف تجاری');
        app(CurrentTenant::class)->set($tenant);
        $partyId = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, [
            'name' => 'مشتری اولیه',
            'code' => 'CUST-001',
            'type' => 'customer',
            'phone' => '09120000000',
            'email' => 'old@example.test',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->patch(route('workspaces.operations.parties.update', [
                'workspace' => $workspace->id,
                'party' => $partyId,
            ]), [
                'name' => 'مشتری به‌روزشده',
                'code' => 'CUST-002',
                'type' => 'both',
                'phone' => '09121111111',
                'email' => 'new@example.test',
                'expected_revision' => 1,
                'idempotency_key' => 'party-update-request-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Replaying the same request must not increment the revision or append
        // a second immutable history event.
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->patch(route('workspaces.operations.parties.update', [
                'workspace' => $workspace->id,
                'party' => $partyId,
            ]), [
                'name' => 'مشتری به‌روزشده',
                'code' => 'CUST-002',
                'type' => 'both',
                'phone' => '09121111111',
                'email' => 'new@example.test',
                'expected_revision' => 1,
                'idempotency_key' => 'party-update-request-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('operations_parties', [
            'id' => $partyId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'name' => 'مشتری به‌روزشده',
            'code' => 'PTY-01',
            'type' => 'both',
            'phone' => '09121111111',
            'email' => 'new@example.test',
            'revision' => 2,
        ]);
        $this->assertDatabaseCount('operations_party_events', 1);
        $this->assertDatabaseHas('operations_party_events', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'party_id' => $partyId,
            'event_key' => 'party_updated',
            'from_revision' => 1,
            'to_revision' => 2,
            'idempotency_key' => 'party-update-request-0001',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->patch(route('workspaces.operations.parties.update', [
                'workspace' => $workspace->id,
                'party' => $partyId,
            ]), [
                'name' => 'تغییر با نسخه قدیمی',
                'code' => 'CUST-STALE',
                'type' => 'customer',
                'expected_revision' => 1,
                'idempotency_key' => 'party-stale-request-0001',
            ])
            ->assertSessionHasErrors('expected_revision');

        $this->assertDatabaseHas('operations_parties', [
            'id' => $partyId,
            'name' => 'مشتری به‌روزشده',
            'code' => 'PTY-01',
            'revision' => 2,
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'event_key' => 'operations.party.updated',
            'subject_type' => 'operations_party',
            'subject_id' => $partyId,
        ]);

        $member = User::factory()->create();
        $tenant->users()->attach($member->id, ['role' => 'member']);
        $workspace->users()->attach($member->id, [
            'tenant_id' => $tenant->id,
            'role' => 'member',
            'status' => 'active',
        ]);
        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->patch(route('workspaces.operations.parties.update', [
                'workspace' => $workspace->id,
                'party' => $partyId,
            ]), [
                'name' => 'تغییر غیرمجاز',
                'type' => 'supplier',
                'expected_revision' => 2,
                'idempotency_key' => 'party-denied-request-0001',
            ])
            ->assertForbidden();

        [$foreignOwner, $foreignTenant, $foreignWorkspace] = $this->business('فروشگاه خارجی');
        app(CurrentTenant::class)->set($foreignTenant);
        $foreignPartyId = app(SharedOperationsService::class)->storeParty($foreignWorkspace->id, $foreignOwner, [
            'name' => 'طرف فضای کاری خارجی',
            'type' => 'supplier',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->patch(route('workspaces.operations.parties.update', [
                'workspace' => $workspace->id,
                'party' => $foreignPartyId,
            ]), [
                'name' => 'تغییر بین فضای کاری',
                'type' => 'supplier',
                'expected_revision' => 1,
                'idempotency_key' => 'party-foreign-request-0001',
            ])
            ->assertNotFound();
    }

    public function test_branch_scoped_store_member_cannot_read_or_update_workspace_party_directory(): void
    {
        [$owner, $tenant, $workspace] = $this->business('فروشگاه محدود به شعبه');
        app(CurrentTenant::class)->set($tenant);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه محدود',
            'code' => 'LIMITED',
            'is_main' => true,
            'status' => 'active',
        ]);
        $partyId = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, [
            'name' => 'مشتری محرمانه Workspace',
            'type' => 'customer',
        ]);

        $branchMember = User::factory()->create();
        $tenant->users()->attach($branchMember->id, ['role' => 'member']);
        $workspace->users()->attach($branchMember->id, [
            'tenant_id' => $tenant->id,
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $branchMember->id, 'branch_manager');

        $this->actingAs($branchMember)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', [
                'workspace' => $workspace->id,
                'page' => 'customers',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('partyKind', 'customer')
                ->has('records.parties.data', 0)
                ->where('records.parties.total', 0));

        $this->actingAs($branchMember)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->patch(route('workspaces.operations.parties.update', [
                'workspace' => $workspace->id,
                'party' => $partyId,
            ]), [
                'name' => 'تغییر غیرمجاز از شعبه',
                'type' => 'supplier',
                'expected_revision' => 1,
                'idempotency_key' => 'party-branch-denied-0001',
            ])
            ->assertForbidden();
    }

    public function test_first_store_product_can_register_with_a_new_unit_without_prior_unit_setup(): void
    {
        [$owner, $tenant, $workspace] = $this->business('فروشگاه بدون واحد اولیه');

        $this->assertDatabaseCount('operations_units', 0);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.products.store', [
                'workspace' => $workspace->id,
            ]), [
                'sku' => 'FIRST-UNIT-001',
                'name' => 'اولین کالای فروشگاه',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
                'idempotency_key' => 'first-product-with-unit-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $unit = DB::table('operations_units')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('name', 'عدد')
            ->firstOrFail();

        $this->assertSame('active', $unit->status);
        $this->assertSame('SYS-COUNT-EACH', $unit->code);
        $this->assertTrue((bool) $unit->is_system);
        $this->assertDatabaseHas('operations_products', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'sku' => 'SKU-01',
            'name' => 'اولین کالای فروشگاه',
            'unit_id' => $unit->id,
            'type' => 'product',
            'track_inventory' => true,
        ]);
        $this->assertDatabaseHas('operations_product_catalog_events', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'event_key' => 'product_created',
            'idempotency_key' => 'first-product-with-unit-0001',
        ]);
    }

    public function test_branch_finance_member_cannot_replay_purchase_payment_or_reversal_outside_assigned_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدودیت شعبه در بازپخش پرداخت خرید');
        app(CurrentTenant::class)->set($tenant);

        $assignedBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز پرداخت',
            'code' => 'PAYMENT-ALLOWED',
            'is_main' => true,
            'status' => 'active',
        ]);
        $orderBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه سفارش خرید',
            'code' => 'PAYMENT-ORDER',
            'is_main' => false,
            'status' => 'active',
        ]);

        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->id, $owner, [
            'name' => 'تأمین‌کننده سفارش محدود شعبه',
            'type' => 'supplier',
        ]);
        $serviceProductId = $operations->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'branch-payment-service-product-001',
            'sku' => 'BRANCH-PAYMENT-SERVICE',
            'name' => 'خدمت سفارش شعبه',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->id, $owner, [
            'code' => 'PAYMENT-ORDER-WH',
            'name' => 'انبار شعبه سفارش',
            'branch_id' => $orderBranch->getKey(),
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->id, $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => (string) DB::table('organizations')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->value('currency'),
            'idempotency_key' => 'branch-payment-purchase-order-001',
            'items' => [[
                'product_id' => $serviceProductId,
                'quantity' => '1.0000',
                'unit_price' => '9.0000',
            ]],
        ]);
        $purchaseItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $operations->receivePurchase($workspace->id, $purchaseOrderId, $owner, [
            'idempotency_key' => 'branch-payment-purchase-receipt-001',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->value('currency');
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت شعبه سفارش',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $orderBranch->getKey(),
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه خدمات شعبه',
        );

        $branchManager = User::factory()->create();
        $tenant->users()->attach($branchManager->getKey(), ['role' => 'member']);
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'branch-finance-operations',
            'name' => 'Branch finance operations',
            'permissions' => json_encode(
                ['finance.view', 'finance.manage', 'operations.manage'],
                JSON_THROW_ON_ERROR,
            ),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $workspace->users()->attach($branchManager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'branch-finance-operations',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $orderBranch,
            $owner,
            (int) $branchManager->getKey(),
            'branch_manager',
        );

        $finance = app(BusinessFinancialIntegrationService::class);
        $paymentPayload = [
            'amount' => '4.0000',
            'financial_account_id' => $account->getKey(),
            'category_id' => $category->getKey(),
            'idempotency_key' => 'branch-payment-replay-key-0001',
            'note' => 'پرداخت ثبت‌شده برای شعبه دیگر',
        ];
        $paymentId = $finance->recordPurchasePayment(
            $workspace->getKey(),
            $purchaseOrderId,
            $branchManager,
            $paymentPayload,
        );
        $reversalPayload = [
            'reason' => 'برگشت پرداخت ثبت‌شده شعبه سفارش',
            'idempotency_key' => 'branch-payment-reversal-key-001',
        ];
        $reversalId = $finance->reversePurchasePayment(
            $workspace->getKey(),
            $purchaseOrderId,
            $paymentId,
            $branchManager,
            $reversalPayload,
        );

        // The same actor later loses access to the order branch but retains
        // finance/operations permissions and membership in the other branch.
        DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $branchManager->getKey())
            ->where('branch_id', $orderBranch->getKey())
            ->delete();
        app(ManageBranchMembers::class)->add(
            $assignedBranch,
            $owner,
            (int) $branchManager->getKey(),
            'branch_manager',
        );

        app(CurrentTenant::class)->set($tenant);
        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            $finance->recordPurchasePayment(
                $workspace->getKey(),
                $purchaseOrderId,
                $branchManager,
                $paymentPayload,
            );
            $this->fail('A branch manager whose branch access changed must not replay a payment outside the newly assigned branch.');
        } catch (AuthorizationException) {
            $this->assertSame(1, DB::table('operations_purchase_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $paymentId)
                ->count());
        }

        try {
            $finance->reversePurchasePayment(
                $workspace->getKey(),
                $purchaseOrderId,
                $paymentId,
                $branchManager,
                $reversalPayload,
            );
            $this->fail('A branch manager whose branch access changed must not replay a reversal outside the newly assigned branch.');
        } catch (AuthorizationException) {
            $this->assertSame(1, DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reversalId)
                ->where('reversal_of_id', DB::table('operations_purchase_payments')
                    ->where('id', $paymentId)
                    ->value('ledger_entry_id'))
                ->count());
        }

        $this->assertSame(
            $ledgerCountBefore,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
    }

    public function test_non_inventory_purchase_payment_can_be_reversed_once_with_a_balanced_ledger_snapshot(): void
    {
        [$owner, $tenant, $workspace] = $this->business('برگشت پرداخت خرید خدمات');
        app(CurrentTenant::class)->set($tenant);

        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->value('currency');

        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->id, $owner, [
            'name' => 'تأمین‌کننده خدمات',
            'type' => 'supplier',
        ]);
        $serviceId = $operations->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'reverse-purchase-service-product',
            'sku' => 'REV-SVC-001',
            'name' => 'خدمت خریداری‌شده',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->id, $owner, [
            'code' => 'REV-SVC-WH',
            'name' => 'انبار اسناد خدمات',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.purchases.store', ['workspace' => $workspace->id]), [
                'party_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'currency' => $currency,
                'idempotency_key' => 'reverse-purchase-service-order',
                'items' => [[
                    'product_id' => $serviceId,
                    'quantity' => '1.0000',
                    'unit_price' => '13.0000',
                ]],
            ])
            ->assertRedirect();

        $order = DB::table('operations_purchase_orders')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('idempotency_key', 'reverse-purchase-service-order')
            ->firstOrFail();
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('purchase_order_id', $order->id)
            ->value('id');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.purchases.receive', [
                'workspace' => $workspace->id,
                'order' => $order->id,
            ]), [
                'idempotency_key' => 'reverse-purchase-service-receipt',
                'items' => [['order_item_id' => $orderItemId, 'quantity' => '1.0000']],
            ])
            ->assertRedirect();

        app(CurrentTenant::class)->set($tenant);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'بانک خدمات',
            'type' => 'bank',
            'currency' => $currency,
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه خدمات',
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.store.purchase-payments.store', [
                'workspace' => $workspace->id,
                'order' => $order->id,
            ]), [
                'amount' => '4.0000',
                'financial_account_id' => $account->id,
                'category_id' => $category->id,
                'idempotency_key' => 'purchase-service-payment-0001',
                'note' => 'پرداخت نخست',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $payment = DB::table('operations_purchase_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('purchase_order_id', $order->id)
            ->firstOrFail();

        $original = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('id', $payment->ledger_entry_id)
            ->firstOrFail();

        $this->assertSame('expense', $original->type);
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $original->amount));

        // Replaying the persisted payment remains valid after its historical
        // bank account is deactivated; a new payment on that account is refused.
        DB::table('financial_accounts')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('id', $account->id)
            ->update(['is_active' => false, 'updated_at' => now()]);
        $ledgerCountBeforeInactivePaymentRetry = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.store.purchase-payments.store', [
                'workspace' => $workspace->id,
                'order' => $order->id,
            ]), [
                'amount' => '4.0000',
                'financial_account_id' => $account->id,
                'category_id' => $category->id,
                'idempotency_key' => 'purchase-service-payment-0001',
                'note' => 'پرداخت نخست',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($ledgerCountBeforeInactivePaymentRetry, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.store.purchase-payments.store', [
                'workspace' => $workspace->id,
                'order' => $order->id,
            ]), [
                'amount' => '1.0000',
                'financial_account_id' => $account->id,
                'category_id' => $category->id,
                'idempotency_key' => 'purchase-service-payment-new-inactive-account-0001',
                'note' => 'پرداخت تازه با حساب غیرفعال',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('financial_account_id');

        $this->assertSame($ledgerCountBeforeInactivePaymentRetry, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.store.purchase-payments.reverse', [
                'workspace' => $workspace->id,
                'order' => $order->id,
                'payment' => $payment->id,
            ]), [
                'reason' => 'پرداخت از حساب اشتباه انجام شد',
                'idempotency_key' => 'purchase-service-payment-reverse-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $reversedPayment = DB::table('operations_purchase_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('id', $payment->id)
            ->firstOrFail();

        $this->assertNotNull($reversedPayment->reversed_at);
        $this->assertSame('purchase-service-payment-reverse-01', $reversedPayment->reversal_idempotency_key);
        $this->assertSame('پرداخت از حساب اشتباه انجام شد', $reversedPayment->reversal_reason);
        $this->assertGreaterThan(0, (int) $reversedPayment->reversal_journal_entry_id);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $reversedPayment->reversal_journal_entry_id,
            'reversal_of_id' => $payment->ledger_entry_id,
            'type' => 'reversal',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'event_key' => 'operations.purchase.payment_reversed',
            'subject_type' => 'operations_purchase_payment',
            'subject_id' => $payment->id,
        ]);

        $this->assertSame(
            0,
            DB::table('operations_purchase_payments')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_id', $order->id)
                ->whereNull('reversed_at')
                ->count(),
        );

        app(CurrentTenant::class)->set($tenant);
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.purchase-payments.index', ['workspace' => $workspace->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/live/purchase-payments/index')
                ->where('orders.0.paidAmount', '0.0000')
                ->where('orders.0.remainingAmount', '13.0000')
                ->where('orders.0.payments.0.reversalReason', 'پرداخت از حساب اشتباه انجام شد')
                ->where('orders.0.payments.0.reversedAt', fn ($value) => is_string($value) && $value !== ''));

        $ledgerCountBeforeInactiveAccountReplay = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count();

        // A committed reversal must remain idempotent even if the purchase
        // order later moves to a state that would block a new payment action.
        DB::table('operations_purchase_orders')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('id', $order->id)
            ->update(['status' => 'ordered', 'updated_at' => now()]);

        // Replaying the original payment request after the order transition
        // must return the committed payment instead of creating another entry.
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.store.purchase-payments.store', [
                'workspace' => $workspace->id,
                'order' => $order->id,
            ]), [
                'amount' => '4.0000',
                'financial_account_id' => $account->id,
                'category_id' => $category->id,
                'idempotency_key' => 'purchase-service-payment-0001',
                'note' => 'پرداخت نخست',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            1,
            DB::table('operations_purchase_payments')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_id', $order->id)
                ->count(),
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.store.purchase-payments.reverse', [
                'workspace' => $workspace->id,
                'order' => $order->id,
                'payment' => $payment->id,
            ]), [
                'reason' => 'پرداخت از حساب اشتباه انجام شد',
                'idempotency_key' => 'purchase-service-payment-reverse-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($ledgerCountBeforeInactiveAccountReplay, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());

        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('reversal_of_id', $payment->ledger_entry_id)
            ->count());

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.store.purchase-payments.reverse', [
                'workspace' => $workspace->id,
                'order' => $order->id,
                'payment' => $payment->id,
            ]), [
                'reason' => 'دلیل متفاوت برای همان برگشت',
                'idempotency_key' => 'purchase-service-payment-reverse-01',
            ])
            ->assertSessionHasErrors('payment');

        app(CurrentTenant::class)->set($tenant);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(\App\Services\Financial\ReverseFinancialTransaction::class)->execute(
            $workspace,
            \App\Models\LedgerEntry::query()->findOrFail($payment->ledger_entry_id),
            $owner,
            'generic reversal must be blocked',
        );
    }

}
