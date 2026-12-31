<?php

namespace Tests\Feature\Operations;

use App\Models\AuditEvent;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Manufacturing\ManufacturingLedgerAccountMappingService;
use App\Services\Operations\BusinessFinancialIntegrationService;
use App\Services\Operations\MeasurementUnitConversionService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Operations\StoreCatalogExtensionService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Operations\Decimal;
use App\Support\Operations\MeasurementUnitCatalog;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SharedOperationsServiceTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name = 'عملیات آزمایشی'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute($owner, ['name' => $name], ['name' => $name.' سازمان', 'business_type' => 'retail']);
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function product(
        User $owner,
        Workspace $workspace,
        string $sku = 'SKU-1',
        string $trackingMode = 'none',
        bool $requiresExpiryDate = false,
    ): int {
        return app(SharedOperationsService::class)->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'test-product-'.$sku,
            'sku' => $sku,
            'name' => 'کالای آزمایشی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'tracking_mode' => $trackingMode,
            'requires_expiry_date' => $requiresExpiryDate,
        ]);
    }

    private function warehouse(User $owner, Workspace $workspace, string $code = 'WH-1'): int
    {
        return app(SharedOperationsService::class)->storeWarehouse($workspace->id, $owner, [
            'code' => $code, 'name' => 'انبار آزمایشی',
        ]);
    }

    public function test_shared_operations_generate_party_unit_sku_variant_warehouse_and_price_list_codes(): void
    {
        [$owner, $tenant, $workspace] = $this->business('شناسه‌های خودکار عملیات');
        app(CurrentTenant::class)->set($tenant);

        $service = app(SharedOperationsService::class);
        $unitId = $service->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $partyId = $service->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری با شناسه خودکار',
            'type' => 'customer',
        ]);
        $productId = $service->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'auto-generated-product-sku-0001',
            'name' => 'کالای پایه با شناسه خودکار',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $variantId = app(StoreCatalogExtensionService::class)->createVariant(
            $workspace->getKey(),
            $productId,
            $owner,
            [
                'name' => 'رنگ قرمز',
                'attributes' => ['رنگ' => 'قرمز'],
                'idempotency_key' => 'auto-generated-variant-sku-0001',
            ],
        );
        $warehouseId = $service->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار با شناسه خودکار',
        ]);
        $priceListId = app(StoreCatalogExtensionService::class)->createPriceList(
            $workspace->getKey(),
            $owner,
            [
                'name' => 'فهرست قیمت خودکار',
                'currency' => 'IRR',
                'idempotency_key' => 'auto-generated-price-list-0001',
            ],
        );

        $this->assertDatabaseHas('operations_units', [
            'id' => $unitId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'SYS-COUNT-EACH',
        ]);
        $this->assertDatabaseHas('operations_parties', [
            'id' => $partyId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'PTY-01',
        ]);
        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sku' => 'SKU-01',
        ]);
        $this->assertDatabaseHas('operations_products', [
            'id' => $variantId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sku' => 'SKU-02',
        ]);
        $this->assertDatabaseHas('operations_warehouses', [
            'id' => $warehouseId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'WH-01',
        ]);
        $this->assertDatabaseHas('operations_price_lists', [
            'id' => $priceListId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'PL-01',
        ]);
    }

    public function test_shared_operations_rejects_disabled_accounts_at_the_service_boundary(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کاربر غیرفعال عملیات');
        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale Operations User instance.');
        $this->expectException(AuthorizationException::class);

        app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'نباید ذخیره شود',
            'type' => 'customer',
        ]);
    }

    public function test_disabled_account_cannot_read_purchase_payment_data_through_service(): void
    {
        [$owner, , $workspace] = $this->business('حساب غیرفعال پرداخت خرید');
        DB::table('users')->where('id', $owner->getKey())->update(['disabled_at' => now()]);
        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale purchase-payment User instance.');

        $this->expectException(AuthorizationException::class);

        app(BusinessFinancialIntegrationService::class)
            ->purchasePaymentsPageData((int) $workspace->getKey(), $owner);
    }

    public function test_operations_records_are_restricted_to_active_tenant_and_workspace(): void
    {
        [$owner, $tenantA, $workspaceA] = $this->business('فضای الف');
        [, $tenantB, $workspaceB] = $this->business('فضای ب');
        app(CurrentTenant::class)->set($tenantA);

        $this->expectException(ModelNotFoundException::class);
        app(SharedOperationsService::class)->storeParty($workspaceB->id, $owner, [
            'name' => 'نباید ثبت شود', 'type' => 'customer',
        ]);
    }

    public function test_member_without_management_role_cannot_write_operations(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $member = User::factory()->create();
        $tenant->users()->attach($member->id, ['role' => 'member']);
        $workspace->users()->attach($member->id, ['tenant_id' => $tenant->id, 'role' => 'member', 'status' => 'active']);

        $this->expectException(AuthorizationException::class);
        app(SharedOperationsService::class)->storeParty($workspace->id, $member, [
            'name' => 'ثبت غیرمجاز', 'type' => 'customer',
        ]);
    }

    public function test_branch_manager_cannot_post_sale_payment_without_finance_permission(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کنترل مجوز پرداخت شعبه');

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مدیر',
            'code' => 'FINANCE-BRANCH',
            'is_main' => true,
            'status' => 'active',
        ]);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $product = $this->product($owner, $workspace, 'FINANCE-BRANCH-SKU');
        $party = app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری فروش شعبه',
            'type' => 'customer',
        ]);
        $warehouse = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'FINANCE-BRANCH-WH',
            'name' => 'انبار فروش شعبه',
            'branch_id' => $branch->getKey(),
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق شعبه',
            'type' => 'cash',
            'currency' => 'EUR',
            'branch_id' => $branch->getKey(),
        ]);
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'فروش شعبه',
        );

        app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '3.0000',
            'idempotency_key' => 'finance-branch-stock',
        ]);

        $saleId = app(SharedOperationsService::class)->createSale($workspace->getKey(), $manager, [
            'party_id' => $party,
            'warehouse_id' => $warehouse,
            'currency' => 'EUR',
            'idempotency_key' => 'finance-branch-sale',
            'items' => [[
                'product_id' => $product,
                'quantity' => '1.0000',
                'unit_price' => '12.0000',
            ]],
        ]);

        try {
            app(SharedOperationsService::class)->postSale($workspace->getKey(), $saleId, $manager, [
                'payment_amount' => '12.0000',
                'financial_account_id' => $account->getKey(),
                'category_id' => $incomeCategory->getKey(),
                'exchange_rate' => '1.0000',
            ]);

            $this->fail('A branch manager without finance.manage must not post a financial payment.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('operations_sales_orders', [
                'id' => $saleId,
                'status' => 'draft',
                'ledger_entry_id' => null,
            ]);
        }

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'quantity' => '3.0000',
        ]);
    }

    public function test_branch_manager_only_reads_and_adjusts_inventory_in_assigned_branches(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدوده عملیات شعب');

        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز',
            'code' => 'OPS-ALLOWED',
            'is_main' => true,
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه غیرمجاز',
            'code' => 'OPS-DENIED',
            'is_main' => false,
            'status' => 'active',
        ]);

        $branchC = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترس',
            'code' => 'OPS-HIDDEN',
            'is_main' => false,
            'status' => 'active',
        ]);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $branchA,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );
        app(ManageBranchMembers::class)->add(
            $branchB,
            $owner,
            (int) $manager->getKey(),
            'viewer',
        );

        $product = $this->product($owner, $workspace, 'BRANCH-SCOPE-SKU');
        $warehouseA = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-SCOPE-A',
            'name' => 'انبار شعبه مجاز',
            'branch_id' => $branchA->getKey(),
        ]);
        $warehouseB = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-SCOPE-B',
            'name' => 'انبار شعبه غیرمجاز',
            'branch_id' => $branchB->getKey(),
        ]);

        $warehouseC = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'BRANCH-SCOPE-C',
            'name' => 'انبار شعبه خارج از دسترس',
            'branch_id' => $branchC->getKey(),
        ]);

        app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouseA,
            'direction' => 'in',
            'quantity' => '5.0000',
            'idempotency_key' => 'branch-scope-stock-a',
        ]);
        app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouseB,
            'direction' => 'in',
            'quantity' => '9.0000',
            'idempotency_key' => 'branch-scope-stock-b',
        ]);

        $traceProduct = $this->product($owner, $workspace, 'BRANCH-TRACE-SKU', 'lot');

        $traceFixtures = [
            [
                'warehouse_id' => $warehouseA,
                'idempotency_key' => 'branch-scope-trace-a',
                'lot_code' => 'LOT-VISIBLE-A',
                'lot_number' => 'LOT-VISIBLE-A',
                'quantity' => '2.0000',
            ],
            [
                'warehouse_id' => $warehouseC,
                'idempotency_key' => 'branch-scope-trace-c',
                'lot_code' => 'LOT-HIDDEN-C',
                'lot_number' => 'LOT-HIDDEN-C',
                'quantity' => '7.0000',
            ],
        ];
        // Each opening movement carries its lot identity in the same service transaction.
        foreach ($traceFixtures as $traceFixture) {
            app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $owner, [
                'product_id' => $traceProduct,
                'warehouse_id' => $traceFixture['warehouse_id'],
                'direction' => 'in',
                'quantity' => $traceFixture['quantity'],
                'lot_number' => $traceFixture['lot_number'],
                'idempotency_key' => $traceFixture['idempotency_key'],
            ]);
        }

        // The development candidate still exposes the immutable movement-allocation
        // read model. Seed that legacy bridge only when its schema is present; the
        // feature schema is event-ledger based and is populated by the service above.
        if (Schema::hasTable('operations_inventory_movement_traceability')) {
            foreach ($traceFixtures as $traceFixture) {
                $movementId = DB::table('operations_inventory_movements')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $traceProduct)
                    ->where('warehouse_id', $traceFixture['warehouse_id'])
                    ->where('idempotency_key', $traceFixture['idempotency_key'])
                    ->value('id');

                $identifierHash = hash('sha256', $traceFixture['lot_code']);
                $unitId = DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $traceProduct)
                    ->where('kind', 'lot')
                    ->where('identifier_hash', $identifierHash)
                    ->value('id');

                if ($unitId === null) {
                    $unitId = DB::table('operations_inventory_traceability_units')->insertGetId([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'product_id' => $traceProduct,
                        'kind' => 'lot',
                        'identifier' => $traceFixture['lot_code'],
                        'identifier_hash' => $identifierHash,
                        'lot_code' => $traceFixture['lot_code'],
                        'expiry_ai' => null,
                        'production_ai' => null,
                        'packaging_ai' => null,
                        'best_before_ai' => null,
                        'sell_by_ai' => null,
                        'created_by' => $owner->getKey(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $allocationExists = DB::table('operations_inventory_movement_traceability')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('movement_id', $movementId)
                    ->where('traceability_unit_id', $unitId)
                    ->exists();

                if (! $allocationExists) {
                    DB::table('operations_inventory_movement_traceability')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'product_id' => $traceProduct,
                        'movement_id' => $movementId,
                        'traceability_unit_id' => $unitId,
                        'quantity' => $traceFixture['quantity'],
                        'created_by' => $owner->getKey(),
                        'created_at' => now(),
                    ]);
                }
            }
        }

        $manualReservation = app(SharedOperationsService::class)->reserveManualInventory(
            $workspace->getKey(),
            $manager,
            [
                'warehouse_id' => $warehouseA,
                'reference' => 'REQ-BRANCH-A-001',
                'reason' => 'رزرو برای سفارش داخلی شعبه مجاز',
                'items' => [[
                    'product_id' => $product,
                    'quantity' => '2.0000',
                ]],
                'idempotency_key' => 'branch-manual-reserve-a-0001',
            ],
        );
        $this->assertCount(1, $manualReservation);

        try {
            app(SharedOperationsService::class)->reserveManualInventory(
                $workspace->getKey(),
                $manager,
                [
                    'warehouse_id' => $warehouseB,
                    'reference' => 'REQ-BRANCH-B-001',
                    'reason' => 'رزرو خارج از محدوده مدیریت',
                    'items' => [[
                        'product_id' => $product,
                        'quantity' => '1.0000',
                    ]],
                    'idempotency_key' => 'branch-manual-reserve-b-0001',
                ],
            );
            $this->fail('A branch manager cannot reserve stock in a branch where they only have viewer access.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('operations_stock_reservations', 1);
        }

        $page = app(SharedOperationsService::class)->pageData(
            $workspace->getKey(),
            $manager,
            'inventory',
        );

        $this->assertFalse($page['canManage']);
        $this->assertTrue($page['canManageInventory']);
        $this->assertSame([$branchA->getKey()], $page['inventoryManageBranchIds']);
        $this->assertSame(2, $page['guideCounts']['activeCatalogItems']);
        $this->assertSame(2, $page['guideCounts']['activeInventoryProducts']);
        $this->assertSame(1, $page['guideCounts']['activeWarehouses'], 'A branch manager must see only the one warehouse they manage in guide counts.');
        $this->assertSame(0, $page['guideCounts']['activeParties']);
        $this->assertSame(
            [$warehouseA, $warehouseB],
            $page['records']['warehouses']->pluck('id')->map(static fn ($id): int => (int) $id)->sort()->values()->all(),
        );
        $this->assertSame(
            [$branchA->getKey(), $branchB->getKey()],
            $page['records']['branches']->pluck('id')->map(static fn ($id): int => (int) $id)->sort()->values()->all(),
        );
        $this->assertSame(3, $page['records']['balances']->total());
        $this->assertSame(3, $page['records']['movements']->total());
        $this->assertSame(1, $page['records']['manualReservations']->total(), 'The manually created reservation in the assigned branch must appear in the inventory read model.');
        $this->assertSame($warehouseA, (int) $page['records']['manualReservations']->items()[0]->warehouse_id);
        if (array_key_exists('traceabilityBalances', $page['records'])) {
            $traceabilityRows = $page['records']['traceabilityBalances'];
            $this->assertSame(1, $traceabilityRows->total(), 'Only the traceability balance from the assigned branch may be visible.');
            $visibleTrace = $traceabilityRows->items()[0];
            $this->assertSame('LOT-VISIBLE-A', $visibleTrace->lot_code);
            $this->assertSame($warehouseA, (int) $visibleTrace->warehouse_id);
            $this->assertNotSame($warehouseC, (int) $visibleTrace->warehouse_id);
            $this->assertSame(
                ['LOT-VISIBLE-A'],
                $traceabilityRows->getCollection()->pluck('lot_code')->all(),
            );
        } else {
            $traceabilityUnits = $page['records']['traceabilityUnits'];
            $this->assertSame(1, $traceabilityUnits->total(), 'Only the traceability unit from the assigned branch may be visible.');
            $visibleTrace = $traceabilityUnits->items()[0];
            $this->assertSame('LOT-VISIBLE-A', $visibleTrace->lot_number);
            $this->assertSame($warehouseA, (int) $visibleTrace->warehouse_id);
            $this->assertFalse(
                $traceabilityUnits->getCollection()->contains(
                    static fn (object $unit): bool => (int) $unit->warehouse_id === $warehouseC,
                ),
            );
        }
        $this->assertSame(0, $page['records']['accounts']->count());
        $this->assertSame(0, $page['records']['parties']->total());

        app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $manager, [
            'product_id' => $product,
            'warehouse_id' => $warehouseA,
            'direction' => 'in',
            'quantity' => '1.0000',
            'idempotency_key' => 'branch-manager-stock-a',
        ]);

        $this->expectException(AuthorizationException::class);
        app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $manager, [
            'product_id' => $product,
            'warehouse_id' => $warehouseB,
            'direction' => 'in',
            'quantity' => '1.0000',
            'idempotency_key' => 'branch-manager-stock-b',
        ]);
    }

    public function test_inventory_never_goes_negative_and_failed_adjustment_rolls_back(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        DB::table('organizations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->update(['currency' => 'USD']);
        $product = $this->product($owner, $workspace);
        $warehouse = $this->warehouse($owner, $workspace);

        try {
            app(SharedOperationsService::class)->adjustInventory($workspace->id, $owner, [
                'product_id' => $product, 'warehouse_id' => $warehouse, 'direction' => 'out',
                'quantity' => '0.5000', 'idempotency_key' => 'negative-stock',
            ]);
            $this->fail('Negative stock must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseCount('operations_stock_balances', 0);
        $this->assertDatabaseCount('operations_inventory_movements', 0);
    }

    public function test_transfer_rolls_back_both_legs_when_destination_is_invalid(): void
    {
        [$owner, , $workspace] = $this->business();
        $product = $this->product($owner, $workspace);
        $source = $this->warehouse($owner, $workspace, 'SRC');

        app(SharedOperationsService::class)->adjustInventory($workspace->id, $owner, [
            'product_id' => $product, 'warehouse_id' => $source, 'direction' => 'in',
            'quantity' => '10.0000', 'idempotency_key' => 'initial-stock',
        ]);

        try {
            app(SharedOperationsService::class)->transferInventory($workspace->id, $owner, [
                'product_id' => $product, 'from_warehouse_id' => $source, 'to_warehouse_id' => 999999,
                'quantity' => '4.0000', 'idempotency_key' => 'bad-transfer',
            ]);
            $this->fail('An invalid destination must roll back a transfer.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('operations_stock_balances', [
                'tenant_id' => $workspace->tenant_id, 'workspace_id' => $workspace->id,
                'product_id' => $product, 'warehouse_id' => $source, 'quantity' => '10.0000',
            ]);
        }

        $this->assertDatabaseCount('operations_inventory_movements', 1);
    }

    public function test_immediate_inventory_transfer_cannot_cross_branch_boundaries(): void
    {
        [$owner, , $workspace] = $this->business('جلوگیری از دور زدن انتقال شعب');

        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مبدأ',
            'code' => 'DIRECT-TRANSFER-A',
            'is_main' => true,
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مقصد',
            'code' => 'DIRECT-TRANSFER-B',
            'is_main' => false,
            'status' => 'active',
        ]);

        $product = $this->product($owner, $workspace, 'DIRECT-TRANSFER-SKU');
        $source = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'DIRECT-TRANSFER-SOURCE',
            'name' => 'انبار مبدأ',
            'branch_id' => $branchA->getKey(),
        ]);
        $destination = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'DIRECT-TRANSFER-DEST',
            'name' => 'انبار مقصد',
            'branch_id' => $branchB->getKey(),
        ]);

        app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $source,
            'direction' => 'in',
            'quantity' => '7.0000',
            'idempotency_key' => 'direct-transfer-initial',
        ]);

        try {
            app(SharedOperationsService::class)->transferInventory($workspace->getKey(), $owner, [
                'product_id' => $product,
                'from_warehouse_id' => $source,
                'to_warehouse_id' => $destination,
                'quantity' => '3.0000',
                'idempotency_key' => 'direct-cross-branch-transfer',
            ]);

            $this->fail('Cross-branch stock movement must use the approval-based branch transfer workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('to_warehouse_id', $exception->errors());
        }

        $this->assertSame(
            '7.0000',
            Decimal::add('0', (string) DB::table('operations_stock_balances')
                ->where('warehouse_id', $source)
                ->value('quantity')),
        );
        $this->assertDatabaseCount('operations_inventory_movements', 1);
    }

    public function test_legacy_stock_can_receive_one_controlled_opening_valuation_without_quantity_change(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ارزش‌گذاری افتتاحیه موجودی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency_precision' => 4]);
        $chartAccounts = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $mappingService = app(ManufacturingLedgerAccountMappingService::class);
        $mappingService->createRevision($workspace->getKey(), $owner, [
            'mapping_role' => 'inventory_asset',
            'chart_account_id' => (int) $chartAccounts->get('1200')->id,
            'reason' => 'نگاشت صریح دارایی موجودی برای آزمون افتتاحیه',
            'idempotency_key' => 'ops-opening-inventory-map-01',
        ]);
        $mappingService->createRevision($workspace->getKey(), $owner, [
            'mapping_role' => 'opening_balance_equity',
            'chart_account_id' => (int) $chartAccounts->get('3000')->id,
            'reason' => 'نگاشت صریح حقوق مالکانه افتتاحیه آزمون',
            'idempotency_key' => 'ops-opening-equity-map-001',
        ]);
        $product = $this->product($owner, $workspace, 'OPENING-VALUATION-PRODUCT');
        $warehouse = $this->warehouse($owner, $workspace, 'OPENING-VALUATION-WH');
        $operations = app(SharedOperationsService::class);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '5.0000',
            'reason' => 'ثبت موجودی فیزیکی قدیمی',
            'idempotency_key' => 'opening-stock-physical-0001',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouse,
            'product_id' => $product,
            'quantity' => '5.0000',
            'average_unit_cost' => null,
            'valuation_currency' => null,
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'opening_valuation' => true,
            'unit_cost' => '2.5000',
            'currency' => 'IRR',
            'reason' => 'ارزش‌گذاری افتتاحیه با تأیید مالی',
            'idempotency_key' => 'opening-stock-valuation-0001',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'opening_valuation' => true,
            'unit_cost' => '2.5000',
            'currency' => 'IRR',
            'reason' => 'ارزش‌گذاری افتتاحیه با تأیید مالی',
            'idempotency_key' => 'opening-stock-valuation-0001',
        ]);

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouse,
            'product_id' => $product,
            'quantity' => '5.0000',
            'average_unit_cost' => '2.5000',
            'valuation_currency' => 'IRR',
        ]);
        $this->assertDatabaseHas('operations_inventory_movements', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouse,
            'product_id' => $product,
            'type' => 'opening_valuation',
            'quantity' => '0.0000',
            'unit_cost' => '2.5000',
            'total_cost' => '12.5000',
            'valuation_currency' => 'IRR',
        ]);
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'opening_valuation')
            ->count());

        $openingMovement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'opening_valuation')
            ->firstOrFail();
        $openingLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'opening_valuation')
            ->where('source_id', $openingMovement->id)
            ->firstOrFail();
        $this->assertSame('12.5000', Decimal::add('0.0000', (string) $openingLink->amount));
        $this->assertSame('IRR', (string) $openingLink->currency);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $openingLink->ledger_entry_id,
            'chart_account_id' => $openingLink->debit_chart_account_id,
            'side' => 'debit',
            'amount' => '12.5000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $openingLink->ledger_entry_id,
            'chart_account_id' => $openingLink->credit_chart_account_id,
            'side' => 'credit',
            'amount' => '12.5000',
        ]);
        $this->assertSame(2, DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $openingLink->ledger_entry_id)
            ->count());
    }

    public function test_purchase_receipts_update_perpetual_moving_weighted_average_cost(): void
    {
        [$owner, $tenant, $workspace] = $this->business('میانگین موزون موجودی');
        DB::table('organizations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->update(['currency' => 'USD']);
        $product = $this->product($owner, $workspace, 'MOVING-AVERAGE-PRODUCT');
        $warehouse = $this->warehouse($owner, $workspace, 'MOVING-AVERAGE-WH');
        $supplier = app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده میانگین موزون',
            'type' => 'supplier',
        ]);
        $operations = app(SharedOperationsService::class);

        foreach ([
            ['quantity' => '2.0000', 'unit_price' => '2.0000', 'order_key' => 'moving-average-order-001', 'receipt_key' => 'moving-average-receipt-001'],
            ['quantity' => '2.0000', 'unit_price' => '4.0000', 'order_key' => 'moving-average-order-002', 'receipt_key' => 'moving-average-receipt-002'],
        ] as $purchase) {
            $orderId = $operations->createPurchase($workspace->getKey(), $owner, [
                'party_id' => $supplier,
                'warehouse_id' => $warehouse,
                'currency' => 'USD',
                'idempotency_key' => $purchase['order_key'],
                'items' => [[
                    'product_id' => $product,
                    'quantity' => $purchase['quantity'],
                    'unit_price' => $purchase['unit_price'],
                ]],
            ]);
            $itemId = (int) DB::table('operations_purchase_order_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $orderId)
                ->value('id');
            $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => $purchase['receipt_key'],
                'items' => [['order_item_id' => $itemId, 'quantity' => $purchase['quantity']]],
            ]);
        }

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouse,
            'product_id' => $product,
            'quantity' => '4.0000',
            'average_unit_cost' => '3.0000',
            'valuation_currency' => 'USD',
        ]);
        $movements = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $product)
            ->where('type', 'purchase_receipt')
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $movements);
        $this->assertSame(0, Decimal::compare((string) $movements[0]->total_cost, '4.0000'));
        $this->assertSame(0, Decimal::compare((string) $movements[1]->total_cost, '8.0000'));
        $this->assertSame('USD', $movements[1]->valuation_currency);

        $destinationWarehouse = $this->warehouse($owner, $workspace, 'MOVING-AVERAGE-DEST');
        $operations->transferInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'from_warehouse_id' => $warehouse,
            'to_warehouse_id' => $destinationWarehouse,
            'quantity' => '1.0000',
            'idempotency_key' => 'moving-average-transfer-0001',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $destinationWarehouse,
            'product_id' => $product,
            'quantity' => '1.0000',
            'average_unit_cost' => '3.0000',
            'valuation_currency' => 'USD',
        ]);
        $this->assertDatabaseHas('operations_inventory_movements', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $destinationWarehouse,
            'product_id' => $product,
            'type' => 'transfer_in',
            'total_cost' => '3.0000',
            'valuation_currency' => 'USD',
        ]);
    }

    public function test_purchase_receipts_are_partial_idempotent_and_returns_cannot_exceed_received_quantity(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        DB::table('organizations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->update(['currency' => 'USD']);
        $product = $this->product($owner, $workspace);
        $warehouse = $this->warehouse($owner, $workspace);
        $party = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, ['name' => 'تأمین‌کننده', 'type' => 'supplier']);
        $orderId = app(SharedOperationsService::class)->createPurchase($workspace->id, $owner, [
            'party_id' => $party, 'warehouse_id' => $warehouse, 'currency' => 'USD', 'idempotency_key' => 'purchase-order-1',
            'items' => [['product_id' => $product, 'quantity' => '5.0000', 'unit_price' => '2.0000']],
        ]);
        $item = (int) DB::table('operations_purchase_order_items')->where('purchase_order_id', $orderId)->value('id');

        // A catalog deactivation must not block receipt of an already accepted purchase.
        app(SharedOperationsService::class)->setProductStatus($workspace->id, $product, $owner, 'inactive');

        $receive = ['idempotency_key' => 'receipt-1', 'items' => [['order_item_id' => $item, 'quantity' => '2.0000']]];
        app(SharedOperationsService::class)->receivePurchase($workspace->id, $orderId, $owner, $receive);
        $this->assertDatabaseHas('operations_purchase_receipt_items', [
            'workspace_id' => $workspace->id,
            'purchase_order_item_id' => $item,
            'quantity' => '2.0000',
            'unit_cost_snapshot' => '2.0000',
            'currency' => 'USD',
        ]);
        try {
            DB::table('operations_purchase_receipt_items')
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_item_id', $item)
                ->update(['unit_cost_snapshot' => '999.0000']);

            $this->fail('A historical receipt cost snapshot must be immutable.');
        } catch (QueryException $exception) {
            $this->assertDatabaseHas('operations_purchase_receipt_items', [
                'workspace_id' => $workspace->id,
                'purchase_order_item_id' => $item,
                'unit_cost_snapshot' => '2.0000',
                'currency' => 'USD',
            ]);
        }

        try {
            DB::table('operations_purchase_receipt_items')
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_item_id', $item)
                ->update(['currency' => 'EUR']);

            $this->fail('A historical receipt currency snapshot must be immutable.');
        } catch (QueryException $exception) {
            $this->assertDatabaseHas('operations_purchase_receipt_items', [
                'workspace_id' => $workspace->id,
                'purchase_order_item_id' => $item,
                'unit_cost_snapshot' => '2.0000',
                'currency' => 'USD',
            ]);
        }

        $this->assertDatabaseHas('operations_purchase_orders', ['id' => $orderId, 'status' => 'partially_received']);

        try {
            DB::table('operations_purchase_receipt_items')
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_item_id', $item)
                ->update(['quantity' => '4.0000']);

            $this->fail('A historical receipt quantity must be immutable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('operations_purchase_receipt_items', [
                'workspace_id' => $workspace->id,
                'purchase_order_item_id' => $item,
                'quantity' => '2.0000',
                'unit_cost_snapshot' => '2.0000',
                'currency' => 'USD',
            ]);
        }

        try {
            DB::table('operations_purchase_receipt_items')
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_item_id', $item)
                ->delete();

            $this->fail('Historical purchase receipt rows must not be deletable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('operations_purchase_receipt_items', [
                'workspace_id' => $workspace->id,
                'purchase_order_item_id' => $item,
                'quantity' => '2.0000',
                'unit_cost_snapshot' => '2.0000',
                'currency' => 'USD',
            ]);
        }

        try {
            app(SharedOperationsService::class)->receivePurchase($workspace->id, $orderId, $owner, $receive);
            $this->fail('Duplicate receipt key must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        app(SharedOperationsService::class)->receivePurchase($workspace->id, $orderId, $owner, [
            'idempotency_key' => 'receipt-2', 'items' => [['order_item_id' => $item, 'quantity' => '3.0000']],
        ]);

        DB::table('operations_purchase_order_items')
            ->where('id', $item)
            ->update(['unit_price' => '9.0000']);

        $this->assertSame(
            ['2.0000', '2.0000'],
            DB::table('operations_purchase_receipt_items')
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_item_id', $item)
                ->orderBy('id')
                ->pluck('unit_cost_snapshot')
                ->map(static fn ($value): string => Decimal::add($value, '0'))
                ->all(),
        );
        $this->assertSame(
            ['USD', 'USD'],
            DB::table('operations_purchase_receipt_items')
                ->where('workspace_id', $workspace->id)
                ->where('purchase_order_item_id', $item)
                ->orderBy('id')
                ->pluck('currency')
                ->all(),
        );

        $this->assertDatabaseHas('operations_purchase_orders', ['id' => $orderId, 'status' => 'received']);
        $this->assertDatabaseHas('operations_stock_balances', ['product_id' => $product, 'warehouse_id' => $warehouse, 'quantity' => '5.0000']);

        try {
            app(SharedOperationsService::class)->returnPurchase($workspace->id, $orderId, $owner, [
                'idempotency_key' => 'return-too-much-0001', 'reason' => 'مقدار بیش از دریافت', 'items' => [['order_item_id' => $item, 'quantity' => '6.0000']],
            ]);
            $this->fail('Purchase returns must not exceed received quantity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }
    }

    public function test_purchase_receipt_item_must_belong_to_its_receipt_purchase_order(): void
    {
        [$owner, $tenant, $workspace] = $this->business('صحت ارتباط رسید خرید');
        DB::table('organizations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->update(['currency' => 'USD']);
        $product = $this->product($owner, $workspace);
        $warehouse = $this->warehouse($owner, $workspace);
        $party = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, [
            'name' => 'تأمین‌کننده کنترل ارتباط رسید',
            'type' => 'supplier',
        ]);
        $operations = app(SharedOperationsService::class);

        $firstOrder = $operations->createPurchase($workspace->id, $owner, [
            'party_id' => $party,
            'warehouse_id' => $warehouse,
            'currency' => 'USD',
            'idempotency_key' => 'receipt-parent-order-0001',
            'items' => [[
                'product_id' => $product,
                'quantity' => '2.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $secondOrder = $operations->createPurchase($workspace->id, $owner, [
            'party_id' => $party,
            'warehouse_id' => $warehouse,
            'currency' => 'USD',
            'idempotency_key' => 'receipt-parent-order-0002',
            'items' => [[
                'product_id' => $product,
                'quantity' => '2.0000',
                'unit_price' => '9.0000',
            ]],
        ]);

        $firstOrderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $firstOrder)
            ->value('id');
        $secondOrderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $secondOrder)
            ->value('id');

        $operations->receivePurchase($workspace->id, $firstOrder, $owner, [
            'idempotency_key' => 'receipt-parent-valid-0001',
            'items' => [[
                'order_item_id' => $firstOrderItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $receiptId = (int) DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $firstOrder)
            ->value('id');
        $before = DB::table('operations_purchase_receipt_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            DB::table('operations_purchase_receipt_items')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'receipt_id' => $receiptId,
                'purchase_order_item_id' => $secondOrderItemId,
                'quantity' => '1.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->fail('A receipt cannot reference an item from another purchase order.');
        } catch (QueryException) {
            $this->assertSame(
                $before,
                DB::table('operations_purchase_receipt_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
            );
        }
    }

    public function test_supplier_payables_use_immutable_receipt_cost_and_currency_snapshots(): void
    {
        [$owner, $tenant, $workspace] = $this->business('پرداختنی بر پایه رسید');
        DB::table('organizations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->update(['currency' => 'USD']);

        $product = $this->product($owner, $workspace, 'SNAPSHOT-PAYABLE-PRODUCT');
        $warehouse = $this->warehouse($owner, $workspace, 'SNAPSHOT-PAYABLE-WAREHOUSE');
        $supplierId = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, [
            'name' => 'تأمین‌کننده Snapshot',
            'type' => 'supplier',
        ]);

        $orderId = app(SharedOperationsService::class)->createPurchase($workspace->id, $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouse,
            'currency' => 'USD',
            'idempotency_key' => 'snapshot-payable-order-0001',
            'items' => [[
                'product_id' => $product,
                'quantity' => '2.0000',
                'unit_price' => '2.0000',
            ]],
        ]);

        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->value('id');

        app(SharedOperationsService::class)->receivePurchase($workspace->id, $orderId, $owner, [
            'idempotency_key' => 'snapshot-payable-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '2.0000',
            ]],
        ]);

        $receiptId = (int) DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->value('id');

        $initialPayable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_receipt_id', $receiptId)
            ->firstOrFail();

        $this->assertSame('USD', $initialPayable->currency);
        $this->assertSame(0, Decimal::compare((string) $initialPayable->total_amount, '4.0000'));

        DB::table('financial_payable_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $initialPayable->id)
            ->delete();

        DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $initialPayable->id)
            ->where('status', 'draft')
            ->whereNull('journal_entry_id')
            ->delete();

        DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->where('id', $orderItemId)
            ->update(['unit_price' => '9.0000']);

        DB::table('operations_purchase_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderId)
            ->update(['currency' => 'EUR']);

        $payableId = app(FinancialDocumentService::class)->createDraftPayableForReceipt(
            $workspace->getKey(),
            $owner,
            $orderId,
            $receiptId,
        );

        $this->assertNotNull($payableId);
        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->firstOrFail();

        $this->assertSame('USD', $payable->currency);
        $this->assertSame(0, Decimal::compare((string) $payable->total_amount, '4.0000'));

        $this->assertDatabaseHas('financial_payable_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'payable_id' => $payableId,
            'purchase_receipt_item_id' => DB::table('operations_purchase_receipt_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('receipt_id', $receiptId)
                ->value('id'),
            'unit_price' => '2.0000',
            'total_amount' => '4.0000',
        ]);

        $this->assertDatabaseHas('operations_purchase_receipt_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'receipt_id' => $receiptId,
            'unit_cost_snapshot' => '2.0000',
            'currency' => 'USD',
        ]);
    }

    public function test_sale_finalization_is_single_use_and_sale_return_restores_stock(): void
    {
        [$owner, , $workspace] = $this->business();
        DB::table('organizations')
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2]);
        $product = $this->product($owner, $workspace);
        $warehouse = $this->warehouse($owner, $workspace);
        $party = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, ['name' => 'مشتری', 'type' => 'customer']);
        app(SharedOperationsService::class)->adjustInventory($workspace->id, $owner, [
            'product_id' => $product, 'warehouse_id' => $warehouse, 'direction' => 'in',
            'quantity' => '5.0000', 'unit_cost' => '2.0000', 'currency' => 'USD', 'idempotency_key' => 'stock-before-sale',
        ]);
        $orderId = app(SharedOperationsService::class)->createSale($workspace->id, $owner, [
            'party_id' => $party, 'warehouse_id' => $warehouse, 'currency' => 'USD', 'idempotency_key' => 'sale-order-1',
            'items' => [['product_id' => $product, 'quantity' => '2.0000', 'unit_price' => '3.0000']],
        ]);
        app(SharedOperationsService::class)->postSale($workspace->id, $orderId, $owner, []);
        $saleCostLink = DB::table('operations_inventory_cost_journal_links')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->where('source_type', 'sale_cogs')
            ->where('source_id', $orderId)
            ->firstOrFail();
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $saleCostLink->amount));
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $saleCostLink->ledger_entry_id,
            'type' => 'journal',
            'amount' => '4.0000',
            'idempotency_key' => hash('sha256', 'financial.sale.inventory-cost:'.$orderId),
        ]);
        $this->assertDatabaseHas('operations_stock_balances', ['product_id' => $product, 'warehouse_id' => $warehouse, 'quantity' => '3.0000']);

        try {
            app(SharedOperationsService::class)->postSale($workspace->id, $orderId, $owner, []);
            $this->fail('Posted sales cannot be posted twice.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('order', $exception->errors());
        }

        $item = (int) DB::table('operations_sales_order_items')->where('sale_order_id', $orderId)->value('id');
        // Historical returns must remain possible after the catalog item is deactivated.
        app(SharedOperationsService::class)->setProductStatus($workspace->id, $product, $owner, 'inactive');
        app(SharedOperationsService::class)->returnSale($workspace->id, $orderId, $owner, [
            'idempotency_key' => 'sale-return-0001', 'reason' => 'مرجوعی کالای معیوب', 'items' => [['order_item_id' => $item, 'quantity' => '1.0000']],
        ]);
        $saleReturn = DB::table('operations_sales_returns')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->where('idempotency_key', 'sale-return-0001')
            ->firstOrFail();
        $returnCostLink = DB::table('operations_inventory_cost_journal_links')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->where('source_type', 'sale_return_cogs')
            ->where('source_id', $saleReturn->id)
            ->firstOrFail();
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $returnCostLink->amount));
        $this->assertSame($saleCostLink->inventory_chart_account_id, $returnCostLink->inventory_chart_account_id);
        $this->assertSame($saleCostLink->cost_chart_account_id, $returnCostLink->cost_chart_account_id);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $returnCostLink->ledger_entry_id,
            'type' => 'journal',
            'amount' => '2.0000',
            'idempotency_key' => hash('sha256', 'financial.sale.return.inventory-cost:'.$saleReturn->id),
        ]);
        $this->assertDatabaseHas('operations_stock_balances', ['product_id' => $product, 'warehouse_id' => $warehouse, 'quantity' => '4.0000']);
        $this->assertSame(1, AuditEvent::query()->where('event_key', 'operations.sale.returned')->count());
    }

    public function test_inactive_service_cannot_be_finalized_from_an_existing_sale_draft(): void
    {
        [$owner, , $workspace] = $this->business();
        $service = app(SharedOperationsService::class)->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'inactive-service-product',
            'sku' => 'SERVICE-1',
            'name' => 'خدمت آزمایشی',
            'type' => 'service',
            'unit' => 'ساعت',
            'track_inventory' => false,
        ]);
        $warehouse = $this->warehouse($owner, $workspace);
        $party = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, [
            'name' => 'مشتری خدمت',
            'type' => 'customer',
        ]);
        $orderId = app(SharedOperationsService::class)->createSale($workspace->id, $owner, [
            'party_id' => $party,
            'warehouse_id' => $warehouse,
            'currency' => 'USD',
            'idempotency_key' => 'inactive-service-order',
            'items' => [[
                'product_id' => $service,
                'quantity' => '1.0000',
                'unit_price' => '25.0000',
            ]],
        ]);

        app(SharedOperationsService::class)->setProductStatus(
            $workspace->id,
            $service,
            $owner,
            'inactive',
        );

        try {
            app(SharedOperationsService::class)->postSale($workspace->id, $orderId, $owner, []);
            $this->fail('A draft containing an inactive service must not be finalized.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $this->assertDatabaseHas('operations_sales_orders', [
            'id' => $orderId,
            'status' => 'draft',
            'ledger_entry_id' => null,
        ]);
        $this->assertDatabaseCount('operations_inventory_movements', 0);
    }

    public function test_pos_sale_and_sale_refund_use_the_existing_financial_ledger(): void
    {
        [$owner, , $workspace] = $this->business();
        DB::table('organizations')
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2]);
        $product = $this->product($owner, $workspace);
        $warehouse = $this->warehouse($owner, $workspace);
        $party = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, ['name' => 'مشتری POS', 'type' => 'customer']);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق POS', 'type' => 'cash', 'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'دریافت فروش');
        $expense = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'expense', 'بازپرداخت مشتری');
        app(SharedOperationsService::class)->adjustInventory($workspace->id, $owner, [
            'product_id' => $product, 'warehouse_id' => $warehouse, 'direction' => 'in',
            'quantity' => '2.0000', 'unit_cost' => '3.0000', 'currency' => 'USD', 'idempotency_key' => 'pos-stock',
        ]);
        $order = app(SharedOperationsService::class)->createSale($workspace->id, $owner, [
            'party_id' => $party, 'warehouse_id' => $warehouse, 'currency' => 'USD', 'idempotency_key' => 'pos-order',
            'items' => [['product_id' => $product, 'quantity' => '1.0000', 'unit_price' => '4.0000']],
        ]);
        app(SharedOperationsService::class)->postSale($workspace->id, $order, $owner, [
            'payment_amount' => '4.0000', 'financial_account_id' => $account->id, 'category_id' => $income->id,
        ]);

        $sale = DB::table('operations_sales_orders')->where('id', $order)->first();
        $this->assertNotNull($sale->ledger_entry_id);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $sale->ledger_entry_id,
            'type' => 'journal',
            'amount' => '4.0000',
            'currency' => 'USD',
            'idempotency_key' => hash('sha256', 'financial.sale.post:'.$order),
        ]);
        $this->assertDatabaseHas('financial_receivables', [
            'sale_order_id' => $order,
            'journal_entry_id' => $sale->ledger_entry_id,
            'total_amount' => '4.0000',
            'received_amount' => '4.0000',
            'status' => 'paid',
        ]);
        $this->assertSame(
            1,
            DB::table('ledger_entries')
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->id)
                ->where('idempotency_key', hash('sha256', 'financial.sale.post:'.$order))
                ->count(),
        );

        $saleCostLink = DB::table('operations_inventory_cost_journal_links')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->where('source_type', 'sale_cogs')
            ->where('source_id', $order)
            ->firstOrFail();
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) $saleCostLink->amount));

        $item = (int) DB::table('operations_sales_order_items')->where('sale_order_id', $order)->value('id');
        app(SharedOperationsService::class)->returnSale($workspace->id, $order, $owner, [
            'idempotency_key' => 'pos-return-00000001', 'reason' => 'درخواست بازپرداخت مشتری', 'refund_amount' => '4.0000',
            'financial_account_id' => $account->id, 'category_id' => $expense->id,
            'items' => [['order_item_id' => $item, 'quantity' => '1.0000']],
        ]);
        $return = DB::table('operations_sales_returns')->where('idempotency_key', 'pos-return-00000001')->first();
        $this->assertNotNull($return->ledger_entry_id);
        $this->assertDatabaseHas('ledger_entries', ['id' => $return->ledger_entry_id, 'type' => 'expense', 'amount' => '4.0000']);
        $returnCostLink = DB::table('operations_inventory_cost_journal_links')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->where('source_type', 'sale_return_cogs')
            ->where('sale_return_id', $return->id)
            ->firstOrFail();
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) $returnCostLink->amount));
        $this->assertSame($saleCostLink->inventory_chart_account_id, $returnCostLink->inventory_chart_account_id);
        $this->assertSame($saleCostLink->cost_chart_account_id, $returnCostLink->cost_chart_account_id);
    }

    public function test_duplicate_order_idempotency_key_is_rejected(): void
    {
        [$owner, , $workspace] = $this->business();
        $product = $this->product($owner, $workspace);
        $warehouse = $this->warehouse($owner, $workspace);
        $data = [
            'warehouse_id' => $warehouse, 'currency' => 'USD', 'idempotency_key' => 'same-order-key',
            'items' => [['product_id' => $product, 'quantity' => '1.0000', 'unit_price' => '1.0000']],
        ];
        app(SharedOperationsService::class)->createSale($workspace->id, $owner, $data);
        $this->expectException(ValidationException::class);
        app(SharedOperationsService::class)->createSale($workspace->id, $owner, $data);
    }

    public function test_warehouse_rejects_a_branch_from_another_workspace(): void
    {
        [$owner, $tenant, $workspaceA] = $this->business('انبار الف');
        $workspaceB = app(CreateBusinessWorkspace::class)->execute($owner, ['name' => 'انبار ب'], [
            'name' => 'سازمان انبار ب', 'business_type' => 'retail',
        ]);
        $branch = app(CreateBranch::class)->execute($workspaceB, $owner, [
            'name' => 'شعبه انبار ب', 'code' => 'BR-WH-B',
        ]);

        app(CurrentTenant::class)->set($tenant);
        $this->expectException(ValidationException::class);
        app(SharedOperationsService::class)->storeWarehouse($workspaceA->id, $owner, [
            'code' => 'BAD-BRANCH', 'name' => 'انبار نامعتبر', 'branch_id' => $branch->id,
        ]);
    }

    public function test_party_audit_contains_only_minimal_non_sensitive_metadata(): void
    {
        [$owner, , $workspace] = $this->business();
        app(SharedOperationsService::class)->storeParty($workspace->id, $owner, [
            'name' => 'طرف نمونه', 'type' => 'supplier', 'phone' => '+491234567',
        ]);

        $event = AuditEvent::query()->where('event_key', 'operations.party.created')->firstOrFail();
        $this->assertSame(['type' => 'supplier'], $event->metadata);
        $this->assertStringNotContainsString('1234567', json_encode($event->metadata, JSON_THROW_ON_ERROR));
    }

    public function test_purchase_return_financial_mismatch_rolls_back_stock_and_return_records(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        DB::table('organizations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->update(['currency' => 'USD']);
        $product = $this->product($owner, $workspace);
        $warehouse = $this->warehouse($owner, $workspace);
        $party = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, [
            'name' => 'تأمین‌کننده برگشت', 'type' => 'supplier',
        ]);
        $orderId = app(SharedOperationsService::class)->createPurchase($workspace->id, $owner, [
            'party_id' => $party, 'warehouse_id' => $warehouse, 'currency' => 'USD',
            'idempotency_key' => 'purchase-return-rollback-order',
            'items' => [['product_id' => $product, 'quantity' => '2.0000', 'unit_price' => '2.0000']],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('purchase_order_id', $orderId)->value('id');

        app(SharedOperationsService::class)->receivePurchase($workspace->id, $orderId, $owner, [
            'idempotency_key' => 'purchase-return-rollback-receipt',
            'items' => [['order_item_id' => $itemId, 'quantity' => '2.0000']],
        ]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب برگشت خرید', 'type' => 'cash', 'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'دریافت از تأمین‌کننده');

        try {
            app(SharedOperationsService::class)->returnPurchase($workspace->id, $orderId, $owner, [
                'idempotency_key' => 'purchase-return-rollback',
                'reason' => 'اقلام آسیب‌دیده',
                'refund_amount' => '3.0000',
                'financial_account_id' => $account->id,
                'category_id' => $income->id,
                'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
            ]);
            $this->fail('A mismatched refund amount must abort the complete return.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('refund_amount', $exception->errors());
        }

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $workspace->tenant_id, 'workspace_id' => $workspace->id,
            'product_id' => $product, 'warehouse_id' => $warehouse, 'quantity' => '2.0000',
        ]);
        $this->assertDatabaseHas('operations_purchase_order_items', [
            'id' => $itemId, 'returned_quantity' => '0.0000',
        ]);
        $this->assertDatabaseMissing('operations_purchase_returns', [
            'idempotency_key' => 'purchase-return-rollback',
        ]);
        $this->assertDatabaseCount('operations_inventory_movements', 1);
    }

    public function test_product_rejects_category_from_another_workspace(): void
    {
        [$owner, $tenant, $workspaceA] = $this->business('کاتالوگ الف');
        $workspaceB = app(CreateBusinessWorkspace::class)->execute($owner, ['name' => 'کاتالوگ ب'], [
            'name' => 'سازمان کاتالوگ ب', 'business_type' => 'retail',
        ]);
        app(CurrentTenant::class)->set($tenant);
        $category = app(SharedOperationsService::class)->storeCategory($workspaceB->id, $owner, 'دسته خصوصی ب');

        $this->expectException(ValidationException::class);
        app(SharedOperationsService::class)->storeProduct($workspaceA->id, $owner, [
            'idempotency_key' => 'cross-workspace-product',
            'sku' => 'SKU-CROSS-WORKSPACE',
            'name' => 'کالای نامعتبر',
            'type' => 'product',
            'unit' => 'عدد',
            'category_id' => $category,
        ]);
    }

    public function test_cash_movement_idempotency_prevents_duplicate_ledger_entries(): void
    {
        [$owner, , $workspace] = $this->business();
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق یکتا', 'type' => 'cash', 'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'دریافت نقدی');
        $service = app(SharedOperationsService::class);
        $shiftId = $service->openShift($workspace->id, $owner, [
            'financial_account_id' => $account->id,
            'opening_amount' => '0.0000',
        ]);
        $movement = [
            'direction' => 'in',
            'amount' => '10.0000',
            'currency' => 'USD',
            'category_id' => $income->id,
            'reason' => 'دریافت آزمایشی',
            'idempotency_key' => 'cash-movement-once',
        ];

        $service->cashMovement($workspace->id, $shiftId, $owner, $movement);

        try {
            $service->cashMovement($workspace->id, $shiftId, $owner, $movement);
            $this->fail('A repeated cash movement must not create another ledger entry.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertDatabaseCount('operations_cash_movements', 1);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertSame(1, AuditEvent::query()->where('event_key', 'operations.cash_movement.recorded')->count());
    }

    public function test_legacy_product_units_are_workspace_scoped_and_catalog_retries_remain_compatible(): void
    {
        [$owner, $tenant, $workspace] = $this->business('واحدهای سازگار');
        $service = app(SharedOperationsService::class);
        $legacyCountId = (int) DB::table('operations_units')->insertGetId([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'code' => 'legacy-count-each',
            'name' => 'عدد',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'idempotency_key' => 'legacy-unit-product-once',
            'sku' => 'LEGACY-UNIT-1',
            'name' => 'کالای دارای واحد قدیمی',
            'type' => 'product',
            'unit' => 'واحد سفارشی',
            'track_inventory' => true,
        ];

        $productId = $service->storeProduct($workspace->id, $owner, $payload);
        $unitId = (int) DB::table('operations_products')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('id', $productId)
            ->value('unit_id');

        $service->setUnitStatus($workspace->id, $unitId, $owner, 'inactive');
        $replayedId = $service->storeProduct($workspace->id, $owner, $payload);

        $legacyUpdate = [
            'idempotency_key' => 'legacy-unit-update-once',
            'sku' => 'LEGACY-UNIT-1',
            'name' => 'کالای دارای واحد قدیمی',
            'type' => 'product',
            'unit' => 'واحد سفارشی',
            'description' => 'توضیح ثبت‌شده با واحد قدیمی',
            'track_inventory' => true,
        ];
        $service->updateProduct($workspace->id, $productId, $owner, $legacyUpdate);
        $service->updateProduct($workspace->id, $productId, $owner, $legacyUpdate);

        $this->assertSame($productId, $replayedId);
        $this->assertGreaterThan(0, $unitId);
        $this->assertDatabaseHas('operations_units', [
            'id' => $legacyCountId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'code' => 'SYS-COUNT-EACH',
            'name' => 'عدد',
            'is_system' => true,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('operations_units', [
            'id' => $unitId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'name' => 'واحد سفارشی',
            'status' => 'inactive',
            'is_system' => false,
        ]);
        $this->assertDatabaseCount('operations_product_catalog_events', 2);
        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'description' => 'توضیح ثبت‌شده با واحد قدیمی',
            'revision' => 2,
        ]);
    }

    public function test_product_updates_create_revisioned_idempotent_catalog_events(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ویرایش کاتالوگ');
        $service = app(SharedOperationsService::class);
        $unitId = $service->storeUnit($workspace->id, $owner, [
            'code' => 'kg',
            'name' => 'کیلوگرم',
        ]);
        $productId = $service->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'catalog-product-create',
            'sku' => 'CATALOG-REV-1',
            'name' => 'محصول نسخه‌دار',
            'type' => 'product',
            'unit_id' => $unitId,
            'description' => 'توضیح اولیه',
            'attributes' => ['color' => 'black'],
            'track_inventory' => true,
        ]);

        $update = [
            'idempotency_key' => 'catalog-product-update',
            'sku' => 'CATALOG-REV-1',
            'name' => 'محصول نسخه‌دار',
            'type' => 'product',
            'unit_id' => $unitId,
            'description' => 'توضیح اصلاح‌شده',
            'attributes' => ['color' => 'blue'],
            'track_inventory' => true,
        ];

        $service->updateProduct($workspace->id, $productId, $owner, $update);
        $service->updateProduct($workspace->id, $productId, $owner, $update);

        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'description' => 'توضیح اصلاح‌شده',
            'revision' => 2,
        ]);
        $this->assertSame(2, (int) DB::table('operations_product_catalog_events')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->count());

        $update['description'] = 'محتوای متفاوت با کلید قبلی';
        try {
            $service->updateProduct($workspace->id, $productId, $owner, $update);
            $this->fail('An idempotency key cannot be reused for a different product revision payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }
    }

    public function test_internal_inventory_transfer_is_atomic_documented_and_idempotent(): void
    {
        [$owner, $tenant, $workspace] = $this->business('انتقال انبار');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'TRANSFER-PRODUCT');
        $sourceId = $this->warehouse($owner, $workspace, 'TRANSFER-SOURCE');
        $destinationId = $this->warehouse($owner, $workspace, 'TRANSFER-DEST');

        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $sourceId,
            'direction' => 'in',
            'quantity' => '10.0000',
            'idempotency_key' => 'transfer-initial-stock',
        ]);

        DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->where('warehouse_id', $sourceId)
            ->update(['reserved_quantity' => '8.0000']);

        $transfer = [
            'product_id' => $productId,
            'from_warehouse_id' => $sourceId,
            'to_warehouse_id' => $destinationId,
            'quantity' => '3.0000',
            'reason' => 'انتقال برای تکمیل موجودی',
            'idempotency_key' => 'warehouse-transfer-once',
        ];

        try {
            $service->transferInventory($workspace->id, $owner, $transfer);
            $this->fail('A warehouse transfer cannot reduce stock below the reserved quantity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseCount('operations_inventory_transfers', 0);
        $this->assertDatabaseCount('operations_inventory_movements', 1);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'warehouse_id' => $sourceId,
            'quantity' => '10.0000',
            'reserved_quantity' => '8.0000',
        ]);

        DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->where('warehouse_id', $sourceId)
            ->update(['reserved_quantity' => '2.0000']);

        $transferId = $service->transferInventory($workspace->id, $owner, $transfer);
        // Numerically equivalent decimal formats must replay the same event.
        $transfer['quantity'] = '3';
        $replayedId = $service->transferInventory($workspace->id, $owner, $transfer);

        $this->assertSame($transferId, $replayedId);
        $this->assertDatabaseCount('operations_inventory_transfers', 1);
        $this->assertSame(2, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('reference_type', 'warehouse_transfer')
            ->where('reference_id', $transferId)
            ->count());
        $this->assertDatabaseHas('operations_inventory_movements', [
            'reference_type' => 'warehouse_transfer',
            'reference_id' => $transferId,
            'reason' => 'انتقال برای تکمیل موجودی',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'warehouse_id' => $sourceId,
            'quantity' => '7.0000',
            'reserved_quantity' => '2.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'warehouse_id' => $destinationId,
            'quantity' => '3.0000',
        ]);

        $transfer['quantity'] = '4.0000';
        try {
            $service->transferInventory($workspace->id, $owner, $transfer);
            $this->fail('A transfer key cannot be replayed with a different quantity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->where('warehouse_id', $sourceId)
            ->update(['reserved_quantity' => '0.0000']);
        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $sourceId,
            'direction' => 'out',
            'quantity' => '7.0000',
            'idempotency_key' => 'transfer-cleanup-source',
        ]);
        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $destinationId,
            'direction' => 'out',
            'quantity' => '3.0000',
            'idempotency_key' => 'transfer-cleanup-destination',
        ]);
        $service->setWarehouseStatus($workspace->id, $sourceId, $owner, 'inactive');
        $service->setWarehouseStatus($workspace->id, $destinationId, $owner, 'inactive');

        $transfer['quantity'] = '3';
        $this->assertSame($transferId, $service->transferInventory($workspace->id, $owner, $transfer));
        $this->assertDatabaseCount('operations_inventory_transfers', 1);
        $this->assertSame(2, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('reference_type', 'warehouse_transfer')
            ->where('reference_id', $transferId)
            ->count());
    }

    public function test_stocktake_stores_system_snapshot_and_replays_without_duplicate_movements(): void
    {
        [$owner, $tenant, $workspace] = $this->business('موجودی‌گیری');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'STOCKTAKE-PRODUCT');
        $warehouseId = $this->warehouse($owner, $workspace, 'STOCKTAKE-WH');

        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'idempotency_key' => 'stocktake-initial-quantity',
        ]);

        $stocktake = [
            'warehouse_id' => $warehouseId,
            'reason' => 'شمارش پایان دوره',
            'idempotency_key' => 'stocktake-document-once',
            'items' => [[
                'product_id' => $productId,
                'counted_quantity' => '7.0000',
                'note' => 'دو قلم اضافه یافت شد',
            ]],
        ];

        $stocktakeId = $service->recordStocktake($workspace->id, $owner, $stocktake);
        // The same count expressed without trailing zeroes is an exact retry.
        $stocktake['items'][0]['counted_quantity'] = '7';
        $replayedId = $service->recordStocktake($workspace->id, $owner, $stocktake);

        $this->assertSame($stocktakeId, $replayedId);
        $this->assertDatabaseCount('operations_stocktakes', 1);
        $this->assertDatabaseCount('operations_stocktake_items', 1);
        $this->assertDatabaseHas('operations_stocktake_items', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'stocktake_id' => $stocktakeId,
            'product_id' => $productId,
            'system_quantity' => '5.0000',
            'counted_quantity' => '7.0000',
            'difference_quantity' => '2.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '7.0000',
        ]);
        $this->assertSame(2, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());

        $stocktake['items'][0]['counted_quantity'] = '8.0000';
        try {
            $service->recordStocktake($workspace->id, $owner, $stocktake);
            $this->fail('A stocktake key cannot be replayed with different counted quantities.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $stocktake['items'][0]['counted_quantity'] = '7';
        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'out',
            'quantity' => '7.0000',
            'idempotency_key' => 'stocktake-cleanup-empty-warehouse',
        ]);
        $service->setWarehouseStatus($workspace->id, $warehouseId, $owner, 'inactive');

        $this->assertSame($stocktakeId, $service->recordStocktake($workspace->id, $owner, $stocktake));
        $this->assertDatabaseCount('operations_stocktakes', 1);
        $this->assertDatabaseCount('operations_stocktake_items', 1);
        $this->assertSame(3, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());
    }

    public function test_stocktake_cannot_reduce_on_hand_quantity_below_reservations(): void
    {
        [$owner, $tenant, $workspace] = $this->business('موجودی رزروشده');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'STOCKTAKE-RESERVED');
        $warehouseId = $this->warehouse($owner, $workspace, 'STOCKTAKE-RESERVED-WH');

        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '10.0000',
            'idempotency_key' => 'stocktake-reserved-opening',
        ]);
        DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->update(['reserved_quantity' => '8.0000']);

        try {
            $service->recordStocktake($workspace->id, $owner, [
                'warehouse_id' => $warehouseId,
                'reason' => 'کنترل رزروها',
                'idempotency_key' => 'stocktake-reserved-guard',
                'items' => [['product_id' => $productId, 'counted_quantity' => '7.0000']],
            ]);
            $this->fail('A stocktake must not consume reserved inventory.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseCount('operations_stocktakes', 0);
        $this->assertDatabaseCount('operations_stocktake_items', 0);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '10.0000',
            'reserved_quantity' => '8.0000',
        ]);
    }

    public function test_warehouse_identity_and_status_are_protected_by_existing_stock_history(): void
    {
        [$owner, $tenant, $workspace] = $this->business('حفاظت انبار');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'WAREHOUSE-HISTORY-PRODUCT');
        $warehouseId = $this->warehouse($owner, $workspace, 'WAREHOUSE-HISTORY');

        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'idempotency_key' => 'warehouse-history-opening',
        ]);

        try {
            $service->updateWarehouse($workspace->id, $warehouseId, $owner, [
                'code' => 'WAREHOUSE-RENAMED',
                'name' => 'انبار تغییرنام‌یافته',
                'branch_id' => null,
            ]);
            $this->fail('A warehouse with stock history cannot be renamed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        try {
            $service->setWarehouseStatus($workspace->id, $warehouseId, $owner, 'inactive');
            $this->fail('A warehouse with positive stock cannot be deactivated.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'out',
            'quantity' => '2.0000',
            'idempotency_key' => 'warehouse-history-clear-stock',
        ]);
        $service->setWarehouseStatus($workspace->id, $warehouseId, $owner, 'inactive');

        $this->assertDatabaseHas('operations_warehouses', [
            'id' => $warehouseId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'status' => 'inactive',
        ]);
    }

    public function test_inventory_page_data_includes_catalog_units_and_scoped_stock_documents(): void
    {
        [$owner, $tenant, $workspace] = $this->business('داده صفحه موجودی');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'INVENTORY-PAGE-PRODUCT');
        $sourceId = $this->warehouse($owner, $workspace, 'INVENTORY-PAGE-SOURCE');
        $destinationId = $this->warehouse($owner, $workspace, 'INVENTORY-PAGE-DEST');

        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $sourceId,
            'direction' => 'in',
            'quantity' => '4.0000',
            'idempotency_key' => 'inventory-page-opening',
        ]);
        $transferId = $service->transferInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'from_warehouse_id' => $sourceId,
            'to_warehouse_id' => $destinationId,
            'quantity' => '1.0000',
            'reason' => 'تأمین انبار دوم',
            'idempotency_key' => 'inventory-page-transfer',
        ]);
        $stocktakeId = $service->recordStocktake($workspace->id, $owner, [
            'warehouse_id' => $destinationId,
            'reason' => 'کنترل انبار دوم',
            'idempotency_key' => 'inventory-page-stocktake',
            'items' => [['product_id' => $productId, 'counted_quantity' => '1.0000']],
        ]);

        $page = $service->pageData($workspace->id, $owner, 'inventory');

        $this->assertNotEmpty($page['records']['units']);
        $this->assertSame($productId, (int) $page['records']['products']->items()[0]->id);
        $this->assertSame('عدد', $page['records']['products']->items()[0]->unit_name);
        $this->assertSame($transferId, (int) $page['records']['transfers']->items()[0]->id);
        $this->assertSame($stocktakeId, (int) $page['records']['stocktakes']->items()[0]->id);
        $this->assertSame($stocktakeId, (int) $page['records']['stocktakeItems'][0]->stocktake_id);
    }

    public function test_product_can_retain_inactive_unit_and_category_for_historical_catalog_edits(): void
    {
        [$owner, $tenant, $workspace] = $this->business('حفظ وابستگی تاریخی کالا');
        $service = app(SharedOperationsService::class);
        $unitId = $service->storeUnit($workspace->id, $owner, [
            'name' => 'بسته سفارشی تاریخی',
            'category' => 'packaging',
            'symbol' => 'HIST-BOX',
            'ucum_code' => null,
            'description' => 'واحد بسته‌بندی سفارشی برای حفظ سابقه',
            'factor_to_base' => null,
        ]);
        $categoryId = $service->storeCategory($workspace->id, $owner, 'دسته قدیمی');
        $productId = $service->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'historical-catalog-create',
            'sku' => 'HISTORICAL-CATALOG-1',
            'name' => 'کالای دارای سابقه',
            'type' => 'product',
            'unit_id' => $unitId,
            'category_id' => $categoryId,
            'track_inventory' => true,
        ]);

        $service->setUnitStatus($workspace->id, $unitId, $owner, 'inactive');
        $service->setCategoryStatus($workspace->id, $categoryId, $owner, 'inactive');

        $service->updateProduct($workspace->id, $productId, $owner, [
            'idempotency_key' => 'historical-catalog-update',
            'sku' => 'HISTORICAL-CATALOG-1',
            'name' => 'کالای دارای سابقه',
            'type' => 'product',
            'unit_id' => $unitId,
            'category_id' => $categoryId,
            'description' => 'توضیحات تکمیل‌شده پس از غیرفعال‌سازی واحد',
            'track_inventory' => true,
        ]);

        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'unit_id' => $unitId,
            'category_id' => $categoryId,
            'description' => 'توضیحات تکمیل‌شده پس از غیرفعال‌سازی واحد',
            'revision' => 2,
        ]);

        $newProduct = [
            'idempotency_key' => 'historical-catalog-new-product',
            'sku' => 'HISTORICAL-CATALOG-2',
            'name' => 'کالای جدید',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ];

        try {
            $service->storeProduct($workspace->id, $owner, $newProduct);
            $this->fail('A new product cannot select an inactive unit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('unit_id', $exception->errors());
        }
    }

    public function test_inventory_movements_transfers_and_stocktake_documents_are_immutable(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اسناد تغییرناپذیر');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'IMMUTABLE-PRODUCT');
        $sourceId = $this->warehouse($owner, $workspace, 'IMMUTABLE-SOURCE');
        $destinationId = $this->warehouse($owner, $workspace, 'IMMUTABLE-DESTINATION');

        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $sourceId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'idempotency_key' => 'immutable-opening-stock',
        ]);
        $transferId = $service->transferInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'from_warehouse_id' => $sourceId,
            'to_warehouse_id' => $destinationId,
            'quantity' => '1.0000',
            'reason' => 'انتقال برای آزمون تغییرناپذیری',
            'idempotency_key' => 'immutable-transfer-document',
        ]);
        $stocktakeId = $service->recordStocktake($workspace->id, $owner, [
            'warehouse_id' => $destinationId,
            'reason' => 'شمارش برای آزمون تغییرناپذیری',
            'idempotency_key' => 'immutable-stocktake-document',
            'items' => [[
                'product_id' => $productId,
                'counted_quantity' => '1.0000',
            ]],
        ]);

        $movementId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('type', 'adjustment')
            ->value('id');
        $stocktakeItemId = (int) DB::table('operations_stocktake_items')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('stocktake_id', $stocktakeId)
            ->value('id');
        $catalogEventId = (int) DB::table('operations_product_catalog_events')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->value('id');
        $saleId = $service->createSale($workspace->id, $owner, [
            'party_id' => null,
            'warehouse_id' => $destinationId,
            'currency' => 'USD',
            'idempotency_key' => 'immutable-reservation-sale',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $reservations = app(StoreCatalogExtensionService::class)->reserveSaleOrder(
            $workspace->id,
            $saleId,
            $owner,
            'immutable-reservation-request',
        );
        $reservationEventId = (int) DB::table('operations_stock_reservation_events')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('reservation_id', $reservations[0]['id'])
            ->value('id');

        foreach ([
            static fn () => DB::table('operations_inventory_movements')
                ->where('id', $movementId)->update(['reason' => 'دستکاری‌شده']),
            static fn () => DB::table('operations_inventory_transfers')
                ->where('id', $transferId)->update(['reason' => 'دستکاری‌شده']),
            static fn () => DB::table('operations_stocktakes')
                ->where('id', $stocktakeId)->update(['reason' => 'دستکاری‌شده']),
            static fn () => DB::table('operations_stocktake_items')
                ->where('id', $stocktakeItemId)->delete(),
            static fn () => DB::table('operations_product_catalog_events')
                ->where('id', $catalogEventId)->update(['event_key' => 'tampered']),
            static fn () => DB::table('operations_product_catalog_events')
                ->where('id', $catalogEventId)->delete(),
            static fn () => DB::table('operations_stock_reservation_events')
                ->where('id', $reservationEventId)->update(['event_key' => 'tampered']),
            static fn () => DB::table('operations_stock_reservation_events')
                ->where('id', $reservationEventId)->delete(),
        ] as $mutation) {
            try {
                $mutation();
                $this->fail('Inventory source documents must reject direct mutation.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }

        $this->assertDatabaseHas('operations_inventory_movements', [
            'id' => $movementId,
            'reason' => null,
        ]);
        $this->assertDatabaseHas('operations_inventory_transfers', [
            'id' => $transferId,
            'reason' => 'انتقال برای آزمون تغییرناپذیری',
        ]);
        $this->assertDatabaseHas('operations_stocktakes', [
            'id' => $stocktakeId,
            'reason' => 'شمارش برای آزمون تغییرناپذیری',
        ]);
        $this->assertDatabaseHas('operations_stocktake_items', [
            'id' => $stocktakeItemId,
            'stocktake_id' => $stocktakeId,
        ]);
        $this->assertDatabaseHas('operations_product_catalog_events', [
            'id' => $catalogEventId,
            'event_key' => 'product_created',
        ]);
        $this->assertDatabaseHas('operations_stock_reservation_events', [
            'id' => $reservationEventId,
            'event_key' => 'reserved',
        ]);
    }

    public function test_shared_operations_rejects_inactive_tenant_membership_even_with_active_workspace_membership(): void
    {
        [$owner, $tenant, $workspace] = $this->business('عضویت غیرفعال Tenant');

        app(CurrentTenant::class)->set($tenant);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'ثبت با عضویت غیرفعال',
            'type' => 'customer',
        ]);
    }

    public function test_store_catalog_requires_both_active_tenant_and_workspace_membership(): void
    {
        [$owner, $tenant, $workspace] = $this->business('عضویت دوبل کاتالوگ');
        app(CurrentTenant::class)->set($tenant);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $owner->id)
            ->delete();

        try {
            app(StoreCatalogExtensionService::class)->catalogData($workspace->id, $owner);
            $this->fail('A stale workspace membership cannot bypass revoked tenant membership.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('عضویت فعال', $exception->getMessage());
        }
    }

    public function test_generic_catalog_edits_cannot_break_parent_product_variant_consistency(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ثبات تنوع کالا');
        app(CurrentTenant::class)->set($tenant);
        $service = app(SharedOperationsService::class);
        $productId = $service->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'variant-base-create-0001',
            'sku' => 'VARIANT-BASE',
            'name' => 'کالای پایه تنوع‌دار',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $unitId = (int) DB::table('operations_products')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('id', $productId)
            ->value('unit_id');

        $variantId = app(StoreCatalogExtensionService::class)->createVariant(
            $workspace->id,
            $productId,
            $owner,
            [
                'name' => 'قرمز',
                'sku' => 'VARIANT-BASE-RED',
                'barcode' => null,
                'attributes' => ['color' => 'red'],
                'idempotency_key' => 'variant-base-create-variant-1',
            ],
        );

        try {
            $service->updateProduct($workspace->id, $productId, $owner, [
                'idempotency_key' => 'variant-base-rename-attempt',
                'sku' => 'VARIANT-BASE',
                'name' => 'نام پایه تغییر یافته',
                'type' => 'product',
                'unit_id' => $unitId,
                'category_id' => null,
                'description' => 'تغییر توضیح',
                'attributes' => ['material' => 'steel'],
                'track_inventory' => true,
            ]);
            $this->fail('Generic catalog updates must not rename a parent without updating its variants.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'name' => 'کالای پایه تنوع‌دار',
            'unit_id' => $unitId,
        ]);
        $this->assertDatabaseHas('operations_products', [
            'id' => $variantId,
            'parent_product_id' => $productId,
            'unit_id' => $unitId,
            'name' => 'کالای پایه تنوع‌دار — قرمز',
        ]);
    }

    public function test_catalog_unit_and_product_update_http_routes_use_the_revisioned_contract(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مسیرهای کاتالوگ');
        $session = ['current_tenant_id' => $tenant->id];

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.operations.units.store', ['workspace' => $workspace->id]), [
                'name' => 'بسته آزمایشی',
                'symbol' => 'PKG-HTTP',
                'category' => 'packaging',
                'ucum_code' => null,
                'description' => 'واحد بسته‌بندی آزمون مسیر HTTP',
                'factor_to_base' => null,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $unitId = (int) DB::table('operations_units')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('name', 'بسته آزمایشی')
            ->value('id');
        $this->assertGreaterThan(0, $unitId);

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.operations.products.store', ['workspace' => $workspace->id]), [
                'idempotency_key' => 'catalog-http-product-create',
                'sku' => 'CATALOG-HTTP-1',
                'barcode' => '900000000001',
                'name' => 'محصول مسیر HTTP',
                'description' => 'توضیح اولیه',
                'type' => 'product',
                'unit_id' => $unitId,
                'attributes' => ['color' => 'black'],
                'track_inventory' => true,
            ])->assertRedirect();

        $productId = (int) DB::table('operations_products')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('barcode', '900000000001')
            ->value('id');
        $this->assertGreaterThan(0, $productId);

        $this->actingAs($owner)->withSession($session)
            ->patch(route('workspaces.operations.products.update', [
                'workspace' => $workspace->id,
                'product' => $productId,
            ]), [
                'idempotency_key' => 'catalog-http-missing-revision',
                'sku' => 'CATALOG-HTTP-1',
                'barcode' => '900000000001',
                'name' => 'محصول مسیر HTTP',
                'description' => 'توضیح اولیه',
                'type' => 'product',
                'unit_id' => $unitId,
                'attributes' => ['color' => 'black'],
                'track_inventory' => true,
            ])
            ->assertSessionHasErrors('expected_revision');

        $this->actingAs($owner)->withSession($session)
            ->patch(route('workspaces.operations.products.update', [
                'workspace' => $workspace->id,
                'product' => $productId,
            ]), [
                'idempotency_key' => 'catalog-http-product-update',
                'expected_revision' => 1,
                'sku' => 'CATALOG-HTTP-1',
                'barcode' => '900000000001',
                'name' => 'محصول مسیر HTTP',
                'description' => 'توضیح تکمیل‌شده',
                'type' => 'product',
                'unit_id' => $unitId,
                'attributes' => ['color' => 'blue'],
                'track_inventory' => true,
            ])->assertRedirect();

        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'unit_id' => $unitId,
            'description' => 'توضیح تکمیل‌شده',
            'revision' => 2,
        ]);
        $this->assertDatabaseCount('operations_product_catalog_events', 2);
    }

    public function test_inventory_transfer_and_stocktake_http_routes_create_audited_documents(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مسیرهای موجودی');
        $session = ['current_tenant_id' => $tenant->id];
        $productId = $this->product($owner, $workspace, 'INVENTORY-HTTP-1');
        $sourceId = $this->warehouse($owner, $workspace, 'INVENTORY-HTTP-SOURCE');
        $destinationId = $this->warehouse($owner, $workspace, 'INVENTORY-HTTP-DEST');

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.operations.inventory.adjust', ['workspace' => $workspace->id]), [
                'product_id' => $productId,
                'warehouse_id' => $sourceId,
                'direction' => 'in',
                'quantity' => '5.0000',
                'reason' => 'موجودی آغازین',
                'idempotency_key' => 'inventory-http-opening-stock',
            ])->assertRedirect();

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.operations.inventory.transfer', ['workspace' => $workspace->id]), [
                'product_id' => $productId,
                'from_warehouse_id' => $sourceId,
                'to_warehouse_id' => $destinationId,
                'quantity' => '1.0000',
                'reason' => 'انتقال برای آزمون مسیر',
                'idempotency_key' => 'inventory-http-transfer-01',
            ])->assertRedirect();

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.operations.inventory.stocktakes', ['workspace' => $workspace->id]), [
                'warehouse_id' => $sourceId,
                'reason' => 'شمارش پایان شیفت',
                'idempotency_key' => 'inventory-http-stocktake-01',
                'items' => [[
                    'product_id' => $productId,
                    'counted_quantity' => '4.0000',
                    'note' => 'تطبیق با مانده پس از انتقال',
                ]],
            ])->assertRedirect();

        $this->assertDatabaseCount('operations_inventory_transfers', 1);
        $this->assertDatabaseCount('operations_stocktakes', 1);
        $this->assertDatabaseCount('operations_stocktake_items', 1);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'warehouse_id' => $sourceId,
            'quantity' => '4.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'warehouse_id' => $destinationId,
            'quantity' => '1.0000',
        ]);
        // HTTP middleware clears CurrentTenant after each request to avoid
        // leaking tenancy context in long-running workers. Query the audit
        // table directly here so this assertion verifies persisted events
        // rather than the model's intentionally fail-closed global scope.
        $this->assertSame(2, DB::table('audit_events')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->whereIn('event_key', [
                'operations.inventory.transferred',
                'operations.inventory.stocktake_recorded',
            ])
            ->count());
    }

    public function test_branch_scoped_inventory_audit_events_carry_valid_branch_references(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ممیزی موجودی شعبه');
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه انبار',
            'code' => 'OPS-AUDIT-BRANCH',
            'status' => 'active',
        ]);
        $session = ['current_tenant_id' => $tenant->getKey()];
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'OPS-AUDIT-PRODUCT');
        $sourceId = $service->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'OPS-AUDIT-SOURCE',
            'name' => 'انبار مبدأ شعبه',
            'branch_id' => $branch->getKey(),
        ]);
        $destinationId = $service->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'OPS-AUDIT-DEST',
            'name' => 'انبار مقصد شعبه',
            'branch_id' => $branch->getKey(),
        ]);

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.operations.inventory.adjust', ['workspace' => $workspace->getKey()]), [
                'product_id' => $productId,
                'warehouse_id' => $sourceId,
                'direction' => 'in',
                'quantity' => '5.0000',
                'reason' => 'ورود موجودی شعبه',
                'idempotency_key' => 'ops-audit-inventory-adjust-01',
            ])->assertRedirect();

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.operations.inventory.transfer', ['workspace' => $workspace->getKey()]), [
                'product_id' => $productId,
                'from_warehouse_id' => $sourceId,
                'to_warehouse_id' => $destinationId,
                'quantity' => '1.0000',
                'reason' => 'انتقال درون شعبه',
                'idempotency_key' => 'ops-audit-inventory-transfer-01',
            ])->assertRedirect();

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.operations.inventory.stocktakes', ['workspace' => $workspace->getKey()]), [
                'warehouse_id' => $sourceId,
                'reason' => 'شمارش شعبه',
                'idempotency_key' => 'ops-audit-stocktake-0001',
                'items' => [[
                    'product_id' => $productId,
                    'counted_quantity' => '4.0000',
                    'note' => 'تطبیق پس از انتقال',
                ]],
            ])->assertRedirect();

        $events = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('event_key', [
                'operations.inventory.adjusted',
                'operations.inventory.transferred',
                'operations.inventory.stocktake_recorded',
            ])
            ->get()
            ->keyBy('event_key');

        $this->assertCount(3, $events);
        $adjusted = json_decode((string) $events['operations.inventory.adjusted']->metadata, true, flags: JSON_THROW_ON_ERROR);
        $transferred = json_decode((string) $events['operations.inventory.transferred']->metadata, true, flags: JSON_THROW_ON_ERROR);
        $stocktake = json_decode((string) $events['operations.inventory.stocktake_recorded']->metadata, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame((int) $branch->getKey(), (int) $adjusted['branch_id']);
        $this->assertSame([(int) $branch->getKey()], array_map('intval', $transferred['branch_ids']));
        $this->assertSame([(int) $branch->getKey()], array_map('intval', $stocktake['branch_ids']));
    }

    public function test_product_edit_revision_conflicts_are_rejected_without_breaking_idempotent_retries(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تعارض نسخه کالا');
        $service = app(SharedOperationsService::class);
        $unitId = $service->storeUnit($workspace->id, $owner, [
            'code' => 'REV',
            'name' => 'نسخه',
        ]);
        $productId = $service->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'revision-guard-create',
            'sku' => 'REVISION-GUARD-1',
            'name' => 'کالای نسخه‌دار',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);

        $update = [
            'idempotency_key' => 'revision-guard-update',
            'expected_revision' => 1,
            'sku' => 'REVISION-GUARD-1',
            'name' => 'کالای نسخه‌دار',
            'type' => 'product',
            'unit_id' => $unitId,
            'description' => 'ویرایش موفق نسخه اول',
            'track_inventory' => true,
        ];

        $service->updateProduct($workspace->id, $productId, $owner, $update);
        // A retry with the same key and payload is accepted even though the
        // persisted revision has advanced, because the exact event exists.
        $service->updateProduct($workspace->id, $productId, $owner, $update);

        $staleUpdate = $update;
        $staleUpdate['idempotency_key'] = 'revision-guard-stale';
        $staleUpdate['description'] = 'نباید روی نسخه جدید نوشته شود';

        try {
            $service->updateProduct($workspace->id, $productId, $owner, $staleUpdate);
            $this->fail('Stale product edits must not overwrite a newer revision.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('expected_revision', $exception->errors());
        }

        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'description' => 'ویرایش موفق نسخه اول',
            'revision' => 2,
        ]);
        $this->assertSame(2, (int) DB::table('operations_product_catalog_events')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->count());
    }

    public function test_measurement_unit_names_cannot_exceed_legacy_product_unit_width(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدودیت طول واحد');
        $service = app(SharedOperationsService::class);

        try {
            $service->storeProduct($workspace->id, $owner, [
                'idempotency_key' => 'unit-width-guard-0001',
                'sku' => 'UNIT-WIDTH-1',
                'name' => 'کالای واحد بلند',
                'type' => 'product',
                'unit' => str_repeat('ا', 33),
                'track_inventory' => true,
            ]);
            $this->fail('Legacy product unit values must fit the 32-character column.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('unit', $exception->errors());
        }

        $this->assertDatabaseCount('operations_units', 0);
        $this->assertDatabaseCount('operations_products', 0);
    }

    public function test_catalog_update_retry_uses_the_unit_reference_from_its_original_event(): void
    {
        [$owner, $tenant, $workspace] = $this->business('بازپخش واحد تاریخی');
        $service = app(SharedOperationsService::class);
        $unitA = $service->storeUnit($workspace->id, $owner, ['code' => 'UNIT-A', 'name' => 'واحد الف']);
        $unitB = $service->storeUnit($workspace->id, $owner, ['code' => 'UNIT-B', 'name' => 'واحد ب']);
        $productId = $service->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'historical-unit-product',
            'sku' => 'HISTORICAL-UNIT-1',
            'name' => 'کالای واحددار',
            'type' => 'product',
            'unit_id' => $unitA,
            'track_inventory' => true,
        ]);

        $firstUpdate = [
            'idempotency_key' => 'historical-unit-update-a',
            'expected_revision' => 1,
            'sku' => 'HISTORICAL-UNIT-1',
            'name' => 'کالای واحددار',
            'type' => 'product',
            'unit_id' => $unitA,
            'description' => 'ویرایش با واحد الف',
            'track_inventory' => true,
        ];
        $service->updateProduct($workspace->id, $productId, $owner, $firstUpdate);

        $secondUpdate = [
            'idempotency_key' => 'historical-unit-update-b',
            'expected_revision' => 2,
            'sku' => 'HISTORICAL-UNIT-1',
            'name' => 'کالای واحددار',
            'type' => 'product',
            'unit_id' => $unitB,
            'description' => 'ویرایش جدیدتر با واحد ب',
            'track_inventory' => true,
        ];
        $service->updateProduct($workspace->id, $productId, $owner, $secondUpdate);
        $service->setUnitStatus($workspace->id, $unitA, $owner, 'inactive');

        // Delayed delivery of the exact first update must replay against the
        // immutable event's unit reference, not the product's newer unit.
        $service->updateProduct($workspace->id, $productId, $owner, $firstUpdate);

        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'unit_id' => $unitB,
            'description' => 'ویرایش جدیدتر با واحد ب',
            'revision' => 3,
        ]);
        $this->assertSame(3, (int) DB::table('operations_product_catalog_events')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->count());
    }

    public function test_catalog_categories_and_product_assignments_remain_stable_after_operational_history(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ثبات تاریخچه دسته‌بندی');
        $service = app(SharedOperationsService::class);
        $categoryA = $service->storeCategory($workspace->id, $owner, 'دسته تاریخی الف');
        $categoryB = $service->storeCategory($workspace->id, $owner, 'دسته تاریخی ب');
        $productId = $service->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'category-history-product',
            'sku' => 'CATEGORY-HISTORY-1',
            'name' => 'کالای دسته تاریخی',
            'type' => 'product',
            'unit' => 'عدد',
            'category_id' => $categoryA,
            'track_inventory' => true,
        ]);
        $warehouseId = $this->warehouse($owner, $workspace, 'CATEGORY-HISTORY-WH');
        $service->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'idempotency_key' => 'category-history-stock',
        ]);

        try {
            $service->updateProduct($workspace->id, $productId, $owner, [
                'idempotency_key' => 'category-history-product-edit',
                'expected_revision' => 1,
                'sku' => 'CATEGORY-HISTORY-1',
                'name' => 'کالای دسته تاریخی',
                'type' => 'product',
                'unit' => 'عدد',
                'category_id' => $categoryB,
                'track_inventory' => true,
            ]);
            $this->fail('A product category cannot be reassigned after operational history exists.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('category_id', $exception->errors());
        }

        try {
            $service->updateCategory($workspace->id, $categoryA, $owner, 'نام جدید دسته تاریخی');
            $this->fail('A category name cannot rewrite the history of products already assigned to it.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        try {
            app(StoreCatalogExtensionService::class)->updateBaseProduct(
                $workspace->id,
                $productId,
                $owner,
                1,
                [
                    'idempotency_key' => 'category-history-store-update',
                    'name' => 'کالای دسته تاریخی',
                    'sku' => 'CATEGORY-HISTORY-1',
                    'barcode' => null,
                    'unit' => 'عدد',
                    'category_id' => $categoryB,
                    'attributes' => [],
                ],
            );
            $this->fail('Store catalog base-product edits must preserve historical category assignments too.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('category_id', $exception->errors());
        }

        $this->assertDatabaseHas('operations_categories', [
            'id' => $categoryA,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'name' => 'دسته تاریخی الف',
        ]);
        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'category_id' => $categoryA,
            'revision' => 1,
        ]);
    }

    public function test_catalog_update_retries_keep_original_category_after_later_reassignment_and_deactivation(): void
    {
        [$owner, $tenant, $workspace] = $this->business('بازپخش دسته تاریخی');
        $service = app(SharedOperationsService::class);
        $categoryA = $service->storeCategory($workspace->id, $owner, 'دسته اولیه');
        $categoryB = $service->storeCategory($workspace->id, $owner, 'دسته دوم');
        $productId = $service->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'category-replay-product',
            'sku' => 'CATEGORY-REPLAY-1',
            'name' => 'کالای قابل بازپخش',
            'type' => 'product',
            'unit' => 'عدد',
            'category_id' => $categoryA,
            'track_inventory' => true,
        ]);

        $firstUpdate = [
            'idempotency_key' => 'category-replay-update-a',
            'expected_revision' => 1,
            'sku' => 'CATEGORY-REPLAY-1',
            'name' => 'کالای قابل بازپخش',
            'type' => 'product',
            'unit' => 'عدد',
            'category_id' => $categoryB,
            'description' => 'نسخه دسته دوم',
            'track_inventory' => true,
        ];
        $service->updateProduct($workspace->id, $productId, $owner, $firstUpdate);

        $secondUpdate = $firstUpdate;
        $secondUpdate['idempotency_key'] = 'category-replay-update-b';
        $secondUpdate['expected_revision'] = 2;
        $secondUpdate['category_id'] = $categoryA;
        $secondUpdate['description'] = 'بازگشت به دسته اولیه';
        $service->updateProduct($workspace->id, $productId, $owner, $secondUpdate);
        $service->setCategoryStatus($workspace->id, $categoryB, $owner, 'inactive');

        // Delayed exact replay must resolve against the immutable event even
        // though its former category is now inactive and no longer assigned.
        $service->updateProduct($workspace->id, $productId, $owner, $firstUpdate);

        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'category_id' => $categoryA,
            'description' => 'بازگشت به دسته اولیه',
            'revision' => 3,
        ]);
        $this->assertSame(3, (int) DB::table('operations_product_catalog_events')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->count());
    }

    public function test_store_catalog_base_product_retries_preserve_original_inactive_unit_and_category(): void
    {
        [$owner, $tenant, $workspace] = $this->business('بازپخش واحد و دسته فروشگاهی');
        $operations = app(SharedOperationsService::class);
        $storeCatalog = app(StoreCatalogExtensionService::class);

        $unitA = $operations->storeUnit($workspace->id, $owner, [
            'code' => 'STORE-UNIT-A',
            'name' => 'واحد فروشگاهی الف',
        ]);
        $unitB = $operations->storeUnit($workspace->id, $owner, [
            'code' => 'STORE-UNIT-B',
            'name' => 'واحد فروشگاهی ب',
        ]);
        $categoryA = $operations->storeCategory($workspace->id, $owner, 'دسته فروشگاهی الف');
        $categoryB = $operations->storeCategory($workspace->id, $owner, 'دسته فروشگاهی ب');
        $productId = $operations->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'store-base-replay-product',
            'sku' => 'STORE-BASE-REPLAY-1',
            'name' => 'کالای پایه فروشگاهی',
            'type' => 'product',
            'unit_id' => $unitA,
            'category_id' => $categoryA,
            'track_inventory' => true,
        ]);

        $firstUpdate = [
            'idempotency_key' => 'store-base-replay-update-a',
            'name' => 'کالای پایه فروشگاهی',
            'sku' => 'STORE-BASE-REPLAY-1',
            'barcode' => null,
            'unit' => 'واحد فروشگاهی ب',
            'category_id' => $categoryB,
            'attributes' => ['finish' => 'matte'],
        ];
        $storeCatalog->updateBaseProduct($workspace->id, $productId, $owner, 1, $firstUpdate);

        $secondUpdate = [
            'idempotency_key' => 'store-base-replay-update-b',
            'name' => 'کالای پایه فروشگاهی',
            'sku' => 'STORE-BASE-REPLAY-1',
            'barcode' => null,
            'unit' => 'واحد فروشگاهی الف',
            'category_id' => $categoryA,
            'attributes' => ['finish' => 'gloss'],
        ];
        $storeCatalog->updateBaseProduct($workspace->id, $productId, $owner, 2, $secondUpdate);

        $operations->setUnitStatus($workspace->id, $unitB, $owner, 'inactive');
        $operations->setCategoryStatus($workspace->id, $categoryB, $owner, 'inactive');

        // Create operational history after the later update. A delayed exact
        // retry must return its immutable event without re-running unit guards.
        $warehouseId = $this->warehouse($owner, $workspace, 'STORE-BASE-REPLAY-WH');
        $operations->adjustInventory($workspace->id, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'idempotency_key' => 'store-base-replay-stock',
        ]);

        // Delayed exact replay must resolve against event metadata and must
        // not restore the older unit/category over the current product state.
        $storeCatalog->updateBaseProduct($workspace->id, $productId, $owner, 1, $firstUpdate);

        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'unit_id' => $unitA,
            'category_id' => $categoryA,
            'revision' => 3,
        ]);
        $storedAttributes = DB::table('operations_products')
            ->where('id', $productId)
            ->value('attributes');
        $this->assertJsonStringEqualsJsonString(
            json_encode(['finish' => 'gloss'], JSON_UNESCAPED_UNICODE),
            (string) $storedAttributes,
        );
        $this->assertSame(3, (int) DB::table('operations_product_catalog_events')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('product_id', $productId)
            ->count());
        $this->assertDatabaseHas('operations_product_catalog_events', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'product_id' => $productId,
            'idempotency_key' => 'store-base-replay-update-a',
        ]);
    }

    public function test_organization_manager_can_manage_price_lists_across_all_active_organization_branches(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مدیریت قیمت‌نامه سازمان');
        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مدیر سازمان',
            'is_main' => true,
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم سازمان',
            'is_main' => false,
            'status' => 'active',
        ]);

        $organizationManager = User::factory()->create();
        $tenant->users()->attach($organizationManager->id, ['role' => 'member']);
        $workspace->users()->attach($organizationManager->id, [
            'tenant_id' => $tenant->id,
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branchA,
            $owner,
            (int) $organizationManager->id,
            'organization_manager',
        );

        $catalog = app(StoreCatalogExtensionService::class);
        $priceListId = $catalog->createPriceList($workspace->id, $organizationManager, [
            'name' => 'قیمت‌نامه شعبه دوم',
            'currency' => 'USD',
            'branch_id' => $branchB->id,
            'valid_from' => null,
            'valid_until' => null,
            'idempotency_key' => 'org-price-list-branch-b',
        ]);

        $page = $catalog->catalogData($workspace->id, $organizationManager);
        $this->assertContains((int) $branchB->id, $page['manageableBranchIds']);
        $this->assertTrue($page['canManagePriceLists']);
        $this->assertDatabaseHas('operations_price_lists', [
            'id' => $priceListId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branchB->id,
            'code' => 'PL-01',
        ]);
    }

    public function test_branch_viewer_cannot_create_or_edit_a_branch_price_list(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدودیت قیمت‌نامه شعبه');
        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مدیر',
            'code' => 'BRANCH-PRICE-A',
            'is_main' => true,
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه فقط مشاهده',
            'code' => 'BRANCH-PRICE-B',
            'is_main' => false,
            'status' => 'active',
        ]);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->id, ['role' => 'member']);
        $workspace->users()->attach($manager->id, [
            'tenant_id' => $tenant->id,
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add($branchA, $owner, (int) $manager->id, 'branch_manager');
        app(ManageBranchMembers::class)->add($branchB, $owner, (int) $manager->id, 'viewer');

        $catalog = app(StoreCatalogExtensionService::class);
        $page = $catalog->catalogData($workspace->id, $manager);
        $this->assertSame([(int) $branchA->id], $page['manageableBranchIds']);

        try {
            $catalog->createPriceList($workspace->id, $manager, [
                'code' => 'DENIED-PRICE-B',
                'name' => 'نباید ایجاد شود',
                'currency' => 'USD',
                'branch_id' => $branchB->id,
                'idempotency_key' => 'denied-price-list-branch-b',
            ]);
            $this->fail('A branch viewer cannot manage another branch price list.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('operations_price_lists', [
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'code' => 'DENIED-PRICE-B',
            ]);
        }
    }

    public function test_legacy_product_unit_contract_reuses_an_existing_active_catalog_unit(): void
    {
        [$owner, $tenant, $workspace] = $this->business('واحد یکسان سازگار');
        $service = app(SharedOperationsService::class);
        $unitId = $service->storeUnit($workspace->id, $owner, [
            'code' => 'PCS-LEGACY',
            'name' => 'عدد',
        ]);

        $productId = $service->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'legacy-existing-unit-reuse',
            'sku' => 'LEGACY-UNIT-REUSE',
            'name' => 'کالای واحد موجود',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);

        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'unit_id' => $unitId,
            'unit' => 'عدد',
        ]);
        $this->assertDatabaseHas('operations_units', [
            'id' => $unitId,
            'code' => 'SYS-COUNT-EACH',
            'is_system' => true,
            'dimension' => 'count',
        ]);
        $this->assertSame(
            count(MeasurementUnitCatalog::defaults()),
            DB::table('operations_units')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->count(),
        );
    }

    public function test_system_measurement_units_remain_active_and_immutable(): void
    {
        [$owner, $tenant, $workspace] = $this->business('واحدهای استاندارد محافظت‌شده');
        $service = app(SharedOperationsService::class);
        $unitId = $service->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);

        try {
            $service->setUnitStatus($workspace->getKey(), $unitId, $owner, 'inactive');
            $this->fail('A standard system unit must remain active.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        try {
            $service->updateUnit($workspace->getKey(), $unitId, $owner, [
                'name' => 'قطعه',
                'category' => 'count',
                'symbol' => 'قطعه',
                'ucum_code' => null,
                'description' => null,
                'factor_to_base' => '1',
            ]);
            $this->fail('A standard system unit must not be editable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('unit', $exception->errors());
        }

        $this->assertDatabaseHas('operations_units', [
            'id' => $unitId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'SYS-COUNT-EACH',
            'status' => 'active',
            'is_system' => true,
            'name' => 'عدد',
        ]);
    }

    public function test_legacy_unit_abbreviation_retries_against_the_canonical_system_unit(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تکرار واحد قدیمی');
        $service = app(SharedOperationsService::class);
        $payload = [
            'idempotency_key' => 'legacy-kg-product-once',
            'sku' => 'LEGACY-KG-01',
            'name' => 'کالای واحد کیلوگرم',
            'type' => 'product',
            'unit' => 'kg',
            'track_inventory' => true,
        ];

        $productId = $service->storeProduct($workspace->getKey(), $owner, $payload);
        $replayedId = $service->storeProduct($workspace->getKey(), $owner, $payload);
        $unitId = (int) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->value('unit_id');

        $this->assertSame($productId, $replayedId);
        $this->assertDatabaseHas('operations_units', [
            'id' => $unitId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'SYS-MASS-KG',
            'name' => 'کیلوگرم',
            'ucum_code' => 'kg',
            'is_system' => true,
            'status' => 'active',
        ]);
    }

    public function test_standard_and_product_specific_unit_conversions_preserve_workspace_scope(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تبدیل واحدها');
        $service = app(SharedOperationsService::class);
        $service->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);

        $each = DB::table('operations_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', 'SYS-COUNT-EACH')
            ->first();
        $kilogram = DB::table('operations_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', 'SYS-MASS-KG')
            ->first();
        $milligram = DB::table('operations_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', 'SYS-MASS-MG')
            ->first();

        $massProductId = $service->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'measurement-mass-product-create',
            'sku' => 'UNIT-MASS-01',
            'name' => 'محصول جرمی',
            'type' => 'product',
            'unit_id' => $kilogram->id,
            'track_inventory' => true,
        ]);
        $massProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $massProductId)
            ->first();

        $metric = app(MeasurementUnitConversionService::class)->toStockUnit(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $massProduct,
            '1000000',
            (int) $milligram->id,
            'purchase',
        );

        $this->assertSame('1.0000', $metric['quantity']);
        $this->assertSame('0.0000010000', $metric['factor']);

        $carton = $service->storeUnit($workspace->getKey(), $owner, [
            'name' => 'کارتن آزمایشی',
            'category' => 'packaging',
            'symbol' => 'CTN-TEST',
            'ucum_code' => null,
            'description' => 'واحد بسته‌بندی مخصوص آزمایش',
            'factor_to_base' => null,
        ]);
        $countProductId = $service->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'measurement-count-product-create',
            'sku' => 'UNIT-COUNT-01',
            'name' => 'محصول شمارشی',
            'type' => 'product',
            'unit_id' => $each->id,
            'track_inventory' => true,
        ]);

        $service->storeProductUnitConversion($workspace->getKey(), $countProductId, $owner, [
            'from_unit_id' => $carton,
            'purpose' => 'purchase',
            'factor' => '24',
        ]);

        $countProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $countProductId)
            ->first();
        $pack = app(MeasurementUnitConversionService::class)->toStockUnit(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $countProduct,
            '2',
            $carton,
            'purchase',
        );

        $this->assertSame('48.0000', $pack['quantity']);
        $this->assertSame('24.0000', $pack['factor']);

        $hand = $service->storeUnit($workspace->getKey(), $owner, [
            'name' => 'دست آزمایشی',
            'category' => 'count',
            'symbol' => 'HAND-TEST',
            'ucum_code' => null,
            'description' => 'واحد شمارشی با ضریب اختصاصی محصول',
            'factor_to_base' => null,
        ]);
        $service->storeProductUnitConversion($workspace->getKey(), $countProductId, $owner, [
            'from_unit_id' => $hand,
            'purpose' => 'consumption',
            'factor' => '5',
        ]);
        $handConversion = app(MeasurementUnitConversionService::class)->toStockUnit(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $countProduct,
            '3',
            $hand,
            'consumption',
        );
        $this->assertSame('15.0000', $handConversion['quantity']);

        $this->assertDatabaseHas('operations_product_unit_conversions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $countProductId,
            'from_unit_id' => $carton,
            'to_unit_id' => $each->id,
            'factor' => '24.0000000000',
            'purpose' => 'purchase',
            'status' => 'active',
        ]);

        [$otherOwner, $otherTenant, $otherWorkspace] = $this->business('فضای کاری جداگانه');
        $this->expectException(ValidationException::class);
        app(MeasurementUnitConversionService::class)->toStockUnit(
            (int) $otherTenant->getKey(),
            (int) $otherWorkspace->getKey(),
            $countProduct,
            '1',
            $carton,
            'purchase',
        );
    }

    public function test_store_catalog_base_and_variant_identity_cannot_change_after_variant_inventory_history(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ثبات شناسه تنوع');
        $operations = app(SharedOperationsService::class);
        $catalog = app(StoreCatalogExtensionService::class);
        $baseProductId = $operations->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'variant-history-base-product',
            'name' => 'کالای پایه تاریخی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $variantId = $catalog->createVariant($workspace->id, $baseProductId, $owner, [
            'name' => 'قرمز',
            'barcode' => null,
            'attributes' => ['color' => 'red'],
            'idempotency_key' => 'variant-history-create-red',
        ]);
        $warehouseId = $this->warehouse($owner, $workspace, 'VARIANT-HISTORY-WH');
        $operations->adjustInventory($workspace->id, $owner, [
            'product_id' => $variantId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '3.0000',
            'idempotency_key' => 'variant-history-opening-stock',
        ]);

        try {
            $catalog->updateBaseProduct($workspace->id, $baseProductId, $owner, 1, [
                'idempotency_key' => 'variant-history-rename-base',
                'name' => 'نام پایه جدید',
                'sku' => 'VARIANT-HISTORY-BASE-NEW',
                'barcode' => null,
                'unit' => 'عدد',
                'category_id' => null,
                'attributes' => [],
            ]);
            $this->fail('A base product with a variant that has stock history cannot be renamed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        try {
            $catalog->updateVariant($workspace->id, $variantId, $owner, 1, [
                'idempotency_key' => 'variant-history-rename-variant',
                'name' => 'آبی',
                'sku' => 'VARIANT-HISTORY-BLUE',
                'barcode' => null,
                'attributes' => ['color' => 'blue'],
            ]);
            $this->fail('A variant with stock history cannot have its name or SKU rewritten.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sku', $exception->errors());
        }

        $this->assertDatabaseHas('operations_products', [
            'id' => $baseProductId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'name' => 'کالای پایه تاریخی',
            'sku' => 'SKU-01',
            'revision' => 1,
        ]);
        $this->assertDatabaseHas('operations_products', [
            'id' => $variantId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'name' => 'کالای پایه تاریخی — قرمز',
            'sku' => 'SKU-02',
            'revision' => 1,
        ]);
    }

    public function test_unauthorized_workspace_member_cannot_infer_sales_order_state_when_releasing_reservations(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدودیت افشای وضعیت رزرو');

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $product = $this->product($owner, $workspace, 'RELEASE-AUTH-SKU');
        $warehouse = $this->warehouse($owner, $workspace, 'RELEASE-AUTH-WH');
        $orderId = app(SharedOperationsService::class)->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouse,
            'currency' => 'EUR',
            'idempotency_key' => 'release-auth-sale-order',
            'items' => [[
                'product_id' => $product,
                'quantity' => '1.0000',
                'unit_price' => '1.0000',
            ]],
        ]);

        DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderId)
            ->update(['status' => 'posted']);

        $this->expectException(AuthorizationException::class);
        app(StoreCatalogExtensionService::class)->releaseSaleOrderReservations(
            $workspace->getKey(),
            $orderId,
            $member,
            'release-auth-check-0001',
        );
    }

    public function test_foreign_currency_bank_payment_can_be_reconciled_using_account_currency_amount(): void
    {
        config(['app.timezone' => 'UTC']);
        [$owner, , $workspace] = $this->business();
        DB::table('organizations')
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'timezone' => 'UTC']);
        $product = $this->product($owner, $workspace, 'FX-BANK-1');
        $warehouse = $this->warehouse($owner, $workspace);
        $party = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, [
            'name' => 'مشتری بانکی ارزی',
            'type' => 'customer',
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یورویی',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        app(SharedOperationsService::class)->adjustInventory($workspace->id, $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.2500',
            'currency' => 'USD',
            'idempotency_key' => 'fx-bank-stock',
        ]);
        $order = app(SharedOperationsService::class)->createSale($workspace->id, $owner, [
            'party_id' => $party,
            'warehouse_id' => $warehouse,
            'currency' => 'EUR',
            'idempotency_key' => 'fx-bank-order',
            'items' => [['product_id' => $product, 'quantity' => '1.0000', 'unit_price' => '4.0000']],
        ]);
        app(SharedOperationsService::class)->postSale($workspace->id, $order, $owner, [
            'payment_amount' => '4.0000',
            'financial_account_id' => $account->id,
            'exchange_rate' => '1.1000',
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('sale_order_id', $order)
            ->first();
        $date = now('UTC')->toDateString();
        $file = UploadedFile::fake()->createWithContent(
            'bank.csv',
            "date,amount,currency\n".$date.",4.0000,EUR\n",
        );
        $import = app(FinancialDocumentService::class)->importBankCsv(
            $workspace->id,
            $owner,
            $file,
            $account->id,
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('workspace_id', $workspace->id)
            ->value('id');

        app(FinancialDocumentService::class)->matchBankTransaction(
            $workspace->id,
            $bankTransactionId,
            (int) $receivable->journal_entry_id,
            $owner,
        );

        $this->assertSame(1, $import['imported']);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => $receivable->journal_entry_id,
        ]);
    }

    public function test_foreign_currency_sale_can_be_paid_into_a_base_currency_account(): void
    {
        [$owner, , $workspace] = $this->business();
        DB::table('organizations')
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2]);
        $product = $this->product($owner, $workspace);
        $warehouse = $this->warehouse($owner, $workspace);
        $party = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, [
            'name' => 'مشتری ارزی',
            'type' => 'customer',
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق دلاری',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        app(SharedOperationsService::class)->adjustInventory($workspace->id, $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.2500',
            'currency' => 'USD',
            'idempotency_key' => 'fx-sale-stock',
        ]);
        $order = app(SharedOperationsService::class)->createSale($workspace->id, $owner, [
            'party_id' => $party,
            'warehouse_id' => $warehouse,
            'currency' => 'EUR',
            'idempotency_key' => 'fx-sale-order',
            'items' => [['product_id' => $product, 'quantity' => '1.0000', 'unit_price' => '4.0000']],
        ]);

        app(SharedOperationsService::class)->postSale($workspace->id, $order, $owner, [
            'payment_amount' => '4.0000',
            'financial_account_id' => $account->id,
            'exchange_rate' => '1.1000',
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('sale_order_id', $order)
            ->first();
        $this->assertSame('EUR', $receivable->currency);
        $this->assertSame('4.4000', Decimal::add('0', (string) $receivable->base_total));
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $receivable->journal_entry_id,
            'currency' => 'USD',
            'amount' => '4.4000',
        ]);
        $this->assertDatabaseHas('financial_receivable_payments', [
            'receivable_id' => $receivable->id,
            'currency' => 'EUR',
            'account_currency' => 'USD',
            'exchange_rate' => '1.1000',
            'base_amount' => '4.4000',
        ]);
    }

    public function test_traceability_adjustments_require_exact_serials_and_list_scoped_read_models(): void
    {
        [$owner, $tenant, $workspace] = $this->business('رهگیری موجودی و تاریخچه');
        $service = app(SharedOperationsService::class);
        $lotProductId = $this->product($owner, $workspace, 'TRACE-READ-LOT', 'lot', true);
        $serialProductId = $this->product($owner, $workspace, 'TRACE-READ-SERIAL', 'serial');
        $warehouseId = $this->warehouse($owner, $workspace, 'TRACE-READ-WH');

        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $lotProductId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'lot_number' => 'LOT-READ-001',
            'expires_on' => '2027-12-31',
            'reason' => 'ورود بچ آزمایشی',
            'idempotency_key' => 'trace-read-lot-inbound-0001',
        ]);

        try {
            $service->adjustInventory($workspace->getKey(), $owner, [
                'product_id' => $lotProductId,
                'warehouse_id' => $warehouseId,
                'direction' => 'out',
                'quantity' => '2.0000',
                'lot_number' => 'LOT-NOT-FOUND',
                'reason' => 'خروج بچ ناشناخته',
                'idempotency_key' => 'trace-read-lot-wrong-out-0001',
            ]);
            $this->fail('An outbound lot adjustment must not consume a different lot.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertSame(1, (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $lotProductId)
            ->count());

        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $lotProductId,
            'warehouse_id' => $warehouseId,
            'direction' => 'out',
            'quantity' => '2.0000',
            'lot_number' => 'LOT-READ-001',
            'reason' => 'خروج از بچ مشخص',
            'idempotency_key' => 'trace-read-lot-out-0001',
        ]);

        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $serialProductId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'serial_numbers' => ['SERIAL-READ-001', 'SERIAL-READ-002'],
            'reason' => 'ورود سریال آزمایشی',
            'idempotency_key' => 'trace-read-serial-inbound-0001',
        ]);

        try {
            $service->adjustInventory($workspace->getKey(), $owner, [
                'product_id' => $serialProductId,
                'warehouse_id' => $warehouseId,
                'direction' => 'out',
                'quantity' => '1.0000',
                'serial_numbers' => ['SERIAL-READ-001', 'SERIAL-READ-002'],
                'reason' => 'خروج با دو شماره برای یک واحد',
                'idempotency_key' => 'trace-read-serial-invalid-out-0001',
            ]);
            $this->fail('A serial adjustment must receive exactly one unique serial for each unit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('serial_numbers', $exception->errors());
        }

        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $serialProductId,
            'warehouse_id' => $warehouseId,
            'direction' => 'out',
            'quantity' => '1.0000',
            'serial_numbers' => ['SERIAL-READ-002'],
            'reason' => 'خروج سریال مشخص',
            'idempotency_key' => 'trace-read-serial-out-0001',
        ]);

        $page = $service->pageData($workspace->getKey(), $owner, 'inventory');
        $units = $page['records']['traceabilityUnits'];
        $events = $page['records']['traceabilityEvents'];

        $this->assertSame(2, $units->total());
        $this->assertSame(5, $events->total());
        $lotUnit = collect($units->items())->firstWhere('lot_number', 'LOT-READ-001');
        $remainingSerial = collect($units->items())->firstWhere('serial_number', 'SERIAL-READ-001');

        $this->assertNotNull($lotUnit);
        $this->assertSame('3.0000', (string) $lotUnit->remaining_quantity);
        $this->assertSame('valid', $lotUnit->expiry_status);
        $this->assertNotNull($remainingSerial);
        $this->assertSame('1.0000', (string) $remainingSerial->remaining_quantity);

        $this->assertTrue(collect($events->items())->contains(
            fn (object $event): bool => $event->event_type === 'adjustment_out'
                && $event->serial_number === 'SERIAL-READ-002',
        ));
    }

    public function test_manual_inventory_reservations_are_idempotent_branch_scoped_and_consumed_through_stock_ledger(): void
    {
        [$owner, $tenant, $workspace] = $this->business('رزرو مستقل موجودی');
        $service = app(SharedOperationsService::class);
        $product = $this->product($owner, $workspace, 'MANUAL-RESERVE-SKU');
        $lotProduct = $this->product($owner, $workspace, 'MANUAL-RESERVE-LOT', 'lot');
        $warehouse = $this->warehouse($owner, $workspace, 'MANUAL-RESERVE-WH');

        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '10.0000',
            'idempotency_key' => 'manual-reserve-opening-0001',
        ]);

        $payload = [
            'warehouse_id' => $warehouse,
            'reference' => 'REQ-IND-001',
            'reason' => 'رزرو برای مصرف داخلی',
            'items' => [[
                'product_id' => $product,
                'quantity' => '6.0000',
            ]],
            'idempotency_key' => 'manual-reserve-create-0001',
        ];

        $created = $service->reserveManualInventory($workspace->getKey(), $owner, $payload);
        $replayed = $service->reserveManualInventory($workspace->getKey(), $owner, $payload);

        $this->assertCount(1, $created);
        $this->assertSame($created, $replayed);
        $this->assertDatabaseCount('operations_stock_reservations', 1);
        $this->assertDatabaseHas('operations_stock_reservations', [
            'id' => $created[0]['id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => null,
            'reference' => 'REQ-IND-001',
            'status' => 'reserved',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouse,
            'product_id' => $product,
            'quantity' => '10.0000',
            'reserved_quantity' => '6.0000',
        ]);

        $inventoryPage = $service->pageData($workspace->getKey(), $owner, 'inventory');
        $reservationRows = $inventoryPage['records']['manualReservations'];
        $this->assertSame(1, $reservationRows->total());
        $this->assertSame('REQ-IND-001', $reservationRows->items()[0]->reference);
        $this->assertSame('reserved', $reservationRows->items()[0]->status);

        try {
            $service->reserveManualInventory($workspace->getKey(), $owner, [
                'warehouse_id' => $warehouse,
                'reference' => 'REQ-IND-002',
                'reason' => 'رزرو بیشتر از موجودی آزاد',
                'items' => [[
                    'product_id' => $product,
                    'quantity' => '5.0000',
                ]],
                'idempotency_key' => 'manual-reserve-insufficient-0001',
            ]);
            $this->fail('A reservation exceeding available stock must be rejected atomically.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stock', $exception->errors());
        }

        $this->assertDatabaseCount('operations_stock_reservations', 1);
        $this->assertDatabaseHas('operations_stock_balances', [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'reserved_quantity' => '6.0000',
        ]);

        $service->consumeManualInventoryReservation(
            $workspace->getKey(),
            (int) $created[0]['id'],
            $owner,
            'manual-reserve-consume-0001',
        );
        $service->consumeManualInventoryReservation(
            $workspace->getKey(),
            (int) $created[0]['id'],
            $owner,
            'manual-reserve-consume-0001',
        );

        $this->assertDatabaseHas('operations_stock_reservations', [
            'id' => $created[0]['id'],
            'status' => 'consumed',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'quantity' => '4.0000',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertSame(1, (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'manual_stock_reservation')
            ->where('reference_id', $created[0]['id'])
            ->count());
        $this->assertSame(2, (int) DB::table('operations_stock_reservation_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reservation_id', $created[0]['id'])
            ->count());

        $release = $service->reserveManualInventory($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouse,
            'reference' => 'REQ-IND-003',
            'reason' => 'رزرو جهت آزمایش آزادسازی',
            'items' => [[
                'product_id' => $product,
                'quantity' => '2.0000',
            ]],
            'idempotency_key' => 'manual-reserve-release-create-0001',
        ]);
        $service->releaseManualInventoryReservation(
            $workspace->getKey(),
            (int) $release[0]['id'],
            $owner,
            'manual-reserve-release-0001',
        );
        $service->releaseManualInventoryReservation(
            $workspace->getKey(),
            (int) $release[0]['id'],
            $owner,
            'manual-reserve-release-0001',
        );

        $this->assertDatabaseHas('operations_stock_reservations', [
            'id' => $release[0]['id'],
            'status' => 'released',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'quantity' => '4.0000',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertSame(2, (int) DB::table('operations_stock_reservation_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reservation_id', $release[0]['id'])
            ->count());

        try {
            $service->reserveManualInventory($workspace->getKey(), $owner, [
                'warehouse_id' => $warehouse,
                'reference' => 'REQ-LOT-001',
                'reason' => 'رزرو کالای رهگیری‌شده بدون موجودی بچ',
                'items' => [[
                    'product_id' => $lotProduct,
                    'quantity' => '1.0000',
                ]],
                'idempotency_key' => 'manual-reserve-lot-reject-0001',
            ]);
            $this->fail('A tracked reservation without a traceability stock unit must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stock', $exception->errors());
        }

        $this->assertDatabaseMissing('operations_stock_reservations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $lotProduct,
            'sale_order_id' => null,
        ]);
    }

    public function test_manual_inventory_reservations_hold_and_consume_exact_lot_and_serial_units(): void
    {
        [$owner, $tenant, $workspace] = $this->business('رزرو مستقل با هویت رهگیری');
        $service = app(SharedOperationsService::class);
        $lotProduct = $this->product($owner, $workspace, 'MANUAL-RESERVE-TRACE-LOT', 'lot', true);
        $serialProduct = $this->product($owner, $workspace, 'MANUAL-RESERVE-TRACE-SERIAL', 'serial');
        $warehouse = $this->warehouse($owner, $workspace, 'MANUAL-RESERVE-TRACE-WH');

        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $lotProduct,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '5.0000',
            'lot_number' => 'MANUAL-TRACE-LOT-001',
            'expires_on' => '2028-12-31',
            'idempotency_key' => 'manual-trace-lot-opening-0001',
        ]);
        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $serialProduct,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '2.0000',
            'serial_numbers' => ['MANUAL-TRACE-SERIAL-001', 'MANUAL-TRACE-SERIAL-002'],
            'idempotency_key' => 'manual-trace-serial-opening-001',
        ]);

        $created = $service->reserveManualInventory($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouse,
            'reference' => 'REQ-TRACE-001',
            'reason' => 'رزرو با تخصیص دقیق بچ و سریال',
            'items' => [
                [
                    'product_id' => $lotProduct,
                    'quantity' => '3.0000',
                    'lot_number' => 'MANUAL-TRACE-LOT-001',
                ],
                [
                    'product_id' => $serialProduct,
                    'quantity' => '2.0000',
                    'serial_numbers' => ['MANUAL-TRACE-SERIAL-001', 'MANUAL-TRACE-SERIAL-002'],
                ],
            ],
            'idempotency_key' => 'manual-trace-reserve-create-0001',
        ]);

        $this->assertCount(2, $created);
        $lotReservation = collect($created)->firstWhere('productId', $lotProduct);
        $serialReservation = collect($created)->firstWhere('productId', $serialProduct);
        $this->assertNotNull($lotReservation);
        $this->assertNotNull($serialReservation);

        $lotUnitId = (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $lotProduct)
            ->where('warehouse_id', $warehouse)
            ->where('lot_number', 'MANUAL-TRACE-LOT-001')
            ->value('id');
        $this->assertDatabaseHas('operations_stock_reservation_traceability_allocations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reservation_id' => $lotReservation['id'],
            'traceability_unit_id' => $lotUnitId,
            'quantity' => '3.0000',
        ]);

        $serialUnitIds = DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $serialProduct)
            ->where('warehouse_id', $warehouse)
            ->whereIn('serial_number', ['MANUAL-TRACE-SERIAL-001', 'MANUAL-TRACE-SERIAL-002'])
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $this->assertCount(2, $serialUnitIds);
        $this->assertSame(2, DB::table('operations_stock_reservation_traceability_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reservation_id', $serialReservation['id'])
            ->whereIn('traceability_unit_id', $serialUnitIds)
            ->count());

        $page = $service->pageData($workspace->getKey(), $owner, 'inventory');
        $reservationRows = $page['records']['manualReservations']->items();
        $lotRow = collect($reservationRows)->firstWhere('id', $lotReservation['id']);
        $this->assertNotNull($lotRow);
        $this->assertStringContainsString('MANUAL-TRACE-LOT-001', (string) $lotRow->traceability_summary);

        $traceabilityRows = $page['records']['traceabilityUnits']->items();
        $lotTraceabilityRow = collect($traceabilityRows)->firstWhere('id', $lotUnitId);
        $this->assertNotNull($lotTraceabilityRow);
        $this->assertSame('5.0000', (string) $lotTraceabilityRow->remaining_quantity);
        $this->assertSame('3.0000', (string) $lotTraceabilityRow->reserved_quantity);
        $this->assertSame('2.0000', (string) $lotTraceabilityRow->available_quantity);

        foreach ($serialUnitIds as $serialUnitId) {
            $serialTraceabilityRow = collect($traceabilityRows)->firstWhere('id', $serialUnitId);
            $this->assertNotNull($serialTraceabilityRow);
            $this->assertSame('1.0000', (string) $serialTraceabilityRow->remaining_quantity);
            $this->assertSame('1.0000', (string) $serialTraceabilityRow->reserved_quantity);
            $this->assertSame('0.0000', (string) $serialTraceabilityRow->available_quantity);
        }

        try {
            $service->reserveManualInventory($workspace->getKey(), $owner, [
                'warehouse_id' => $warehouse,
                'reference' => 'REQ-TRACE-002',
                'reason' => 'تخصیص مجدد بچ رزروشده',
                'items' => [[
                    'product_id' => $lotProduct,
                    'quantity' => '3.0000',
                    'lot_number' => 'MANUAL-TRACE-LOT-001',
                ]],
                'idempotency_key' => 'manual-trace-lot-double-hold-0001',
            ]);
            $this->fail('A lot unit already held by an active reservation must not be allocated twice.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stock', $exception->errors());
        }

        try {
            $service->reserveManualInventory($workspace->getKey(), $owner, [
                'warehouse_id' => $warehouse,
                'reference' => 'REQ-TRACE-003',
                'reason' => 'تخصیص مجدد سریال رزروشده',
                'items' => [[
                    'product_id' => $serialProduct,
                    'quantity' => '2.0000',
                    'serial_numbers' => ['MANUAL-TRACE-SERIAL-001', 'MANUAL-TRACE-SERIAL-002'],
                ]],
                'idempotency_key' => 'manual-trace-serial-double-hold-001',
            ]);
            $this->fail('Serial units already held by an active reservation must not be allocated twice.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('serial_numbers', $exception->errors());
        }

        $service->releaseManualInventoryReservation(
            $workspace->getKey(),
            (int) $lotReservation['id'],
            $owner,
            'manual-trace-lot-release-0001',
        );
        $reallocated = $service->reserveManualInventory($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouse,
            'reference' => 'REQ-TRACE-004',
            'reason' => 'رزرو مجدد پس از آزادسازی بچ',
            'items' => [[
                'product_id' => $lotProduct,
                'quantity' => '3.0000',
                'lot_number' => 'MANUAL-TRACE-LOT-001',
            ]],
            'idempotency_key' => 'manual-trace-lot-reallocate-001',
        ]);
        $this->assertCount(1, $reallocated);

        $service->consumeManualInventoryReservation(
            $workspace->getKey(),
            (int) $serialReservation['id'],
            $owner,
            'manual-trace-serial-consume-0001',
        );
        $this->assertDatabaseHas('operations_stock_reservations', [
            'id' => $serialReservation['id'],
            'status' => 'consumed',
        ]);
        foreach (['MANUAL-TRACE-SERIAL-001', 'MANUAL-TRACE-SERIAL-002'] as $serialNumber) {
            $this->assertDatabaseHas('operations_inventory_traceability_units', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $serialProduct,
                'warehouse_id' => $warehouse,
                'serial_number' => $serialNumber,
                'remaining_quantity' => '0.0000',
            ]);
        }
    }

    public function test_quick_stocktake_applies_exact_lot_and_serial_identity_allocations(): void
    {
        [$owner, $tenant, $workspace] = $this->business('موجودی‌گیری با هویت رهگیری');
        $service = app(SharedOperationsService::class);
        $lotProduct = $this->product($owner, $workspace, 'QUICK-STOCKTAKE-LOT', 'lot', true);
        $serialProduct = $this->product($owner, $workspace, 'QUICK-STOCKTAKE-SERIAL', 'serial');
        $warehouse = $this->warehouse($owner, $workspace, 'QUICK-STOCKTAKE-WH');

        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $lotProduct,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '5.0000',
            'lot_number' => 'LOT-ORIGINAL-001',
            'expires_on' => '2027-12-31',
            'idempotency_key' => 'quick-stocktake-lot-opening-001',
        ]);
        $service->recordStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouse,
            'reason' => 'افزایش شمارش با بچ مشخص',
            'idempotency_key' => 'quick-stocktake-lot-increase-001',
            'items' => [[
                'product_id' => $lotProduct,
                'counted_quantity' => '7.0000',
                'lot_number' => 'LOT-ADDED-001',
                'expires_on' => '2028-12-31',
            ]],
        ]);
        $service->recordStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouse,
            'reason' => 'کاهش از بچ افزوده‌شده',
            'idempotency_key' => 'quick-stocktake-lot-decrease-001',
            'items' => [[
                'product_id' => $lotProduct,
                'counted_quantity' => '6.0000',
                'lot_number' => 'LOT-ADDED-001',
            ]],
        ]);

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $lotProduct,
            'warehouse_id' => $warehouse,
            'quantity' => '6.0000',
        ]);
        $this->assertDatabaseHas('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $lotProduct,
            'warehouse_id' => $warehouse,
            'lot_number' => 'LOT-ORIGINAL-001',
            'remaining_quantity' => '5.0000',
        ]);
        $this->assertDatabaseHas('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $lotProduct,
            'warehouse_id' => $warehouse,
            'lot_number' => 'LOT-ADDED-001',
            'received_quantity' => '2.0000',
            'remaining_quantity' => '1.0000',
            'expires_on' => '2028-12-31',
        ]);

        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $serialProduct,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '2.0000',
            'serial_numbers' => ['SERIAL-QUICK-001', 'SERIAL-QUICK-002'],
            'idempotency_key' => 'quick-stocktake-serial-opening-001',
        ]);
        $service->recordStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouse,
            'reason' => 'کسر سریال مشخص در شمارش',
            'idempotency_key' => 'quick-stocktake-serial-decrease-001',
            'items' => [[
                'product_id' => $serialProduct,
                'counted_quantity' => '1.0000',
                'serial_numbers' => ['SERIAL-QUICK-002'],
            ]],
        ]);
        $service->recordStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouse,
            'reason' => 'افزایش سریال جدید در شمارش',
            'idempotency_key' => 'quick-stocktake-serial-increase-001',
            'items' => [[
                'product_id' => $serialProduct,
                'counted_quantity' => '2.0000',
                'serial_numbers' => ['SERIAL-QUICK-003'],
            ]],
        ]);

        $serialUnits = DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $serialProduct)
            ->where('warehouse_id', $warehouse)
            ->pluck('remaining_quantity', 'serial_number')
            ->all();
        $this->assertSame('1.0000', (string) $serialUnits['SERIAL-QUICK-001']);
        $this->assertSame('0.0000', (string) $serialUnits['SERIAL-QUICK-002']);
        $this->assertSame('1.0000', (string) $serialUnits['SERIAL-QUICK-003']);
    }

    public function test_inventory_reorder_policies_are_branch_scoped_revisioned_and_idempotent(): void
    {
        [$owner, $tenant, $workspace] = $this->business('سیاست حداقل و هدف موجودی');

        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه سیاست موجودی مجاز',
            'code' => 'REORDER-POLICY-A',
            'is_main' => true,
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه سیاست موجودی خارج از دسترس',
            'code' => 'REORDER-POLICY-B',
            'is_main' => false,
            'status' => 'active',
        ]);

        $productId = $this->product($owner, $workspace, 'REORDER-POLICY-SKU');
        $warehouseA = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'REORDER-WH-A',
            'name' => 'انبار سیاست مجاز',
            'branch_id' => $branchA->getKey(),
        ]);
        $warehouseB = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'REORDER-WH-B',
            'name' => 'انبار سیاست خارج از دسترس',
            'branch_id' => $branchB->getKey(),
        ]);

        $service = app(SharedOperationsService::class);
        $movementCount = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $balanceCount = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $purchaseOrderCount = DB::table('operations_purchase_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $ledgerEntryCount = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $createA = [
            'warehouse_id' => $warehouseA,
            'product_id' => $productId,
            'minimum_quantity' => '2.0000',
            'target_quantity' => '8.0000',
            'status' => 'active',
            'idempotency_key' => 'inventory.reorder.policy.create.a.0001',
        ];
        $policyA = $service->saveInventoryReorderPolicy($workspace->getKey(), $owner, $createA);
        $policyB = $service->saveInventoryReorderPolicy($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseB,
            'product_id' => $productId,
            'minimum_quantity' => '3.0000',
            'target_quantity' => '9.0000',
            'status' => 'active',
            'idempotency_key' => 'inventory.reorder.policy.create.b.0001',
        ]);

        $this->assertGreaterThan(0, $policyA);
        $this->assertGreaterThan(0, $policyB);
        $this->assertNotSame($policyA, $policyB);
        $this->assertSame(
            $policyA,
            $service->saveInventoryReorderPolicy($workspace->getKey(), $owner, $createA),
            'An exact create retry returns the original policy.',
        );

        try {
            $service->saveInventoryReorderPolicy($workspace->getKey(), $owner, [
                ...$createA,
                'target_quantity' => '9.0000',
            ]);
            $this->fail('A create idempotency key cannot be reused for a different threshold.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        try {
            $service->saveInventoryReorderPolicy($workspace->getKey(), $owner, [
                ...$createA,
                'idempotency_key' => 'inventory.reorder.policy.duplicate.0001',
            ]);
            $this->fail('A second policy for the same product and warehouse must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('product_id', $exception->errors());
        }

        $ownerPage = $service->pageData($workspace->getKey(), $owner, 'inventory');
        $ownerPolicyA = collect($ownerPage['records']['inventoryReorderPolicies']->items())
            ->firstWhere('id', $policyA);
        $this->assertNotNull($ownerPolicyA);
        $this->assertTrue($ownerPolicyA['reorder_required']);
        $this->assertSame('8.0000', $ownerPolicyA['suggested_replenishment']);
        $this->assertSame('0.0000', $ownerPolicyA['available_quantity']);

        $updateA = [
            'minimum_quantity' => '3.0000',
            'target_quantity' => '10.0000',
            'status' => 'inactive',
            'expected_revision' => 1,
            'idempotency_key' => 'inventory.reorder.policy.update.a.0001',
        ];
        $this->assertSame(
            $policyA,
            $service->saveInventoryReorderPolicy($workspace->getKey(), $owner, $updateA, $policyA),
        );
        $this->assertDatabaseHas('operations_inventory_reorder_policies', [
            'id' => $policyA,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseA,
            'product_id' => $productId,
            'minimum_quantity' => '3.0000',
            'target_quantity' => '10.0000',
            'status' => 'inactive',
            'revision' => 2,
        ]);
        $this->assertSame(
            $policyA,
            $service->saveInventoryReorderPolicy($workspace->getKey(), $owner, $updateA, $policyA),
            'An exact update retry returns the same revision without creating another event.',
        );

        try {
            $service->saveInventoryReorderPolicy($workspace->getKey(), $owner, [
                ...$updateA,
                'target_quantity' => '11.0000',
            ], $policyA);
            $this->fail('An update idempotency key cannot be reused for a different threshold.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        try {
            $service->saveInventoryReorderPolicy($workspace->getKey(), $owner, [
                ...$updateA,
                'target_quantity' => '11.0000',
                'idempotency_key' => 'inventory.reorder.policy.stale.a.0001',
            ], $policyA);
            $this->fail('A stale inventory reorder revision must not overwrite a newer policy.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('expected_revision', $exception->errors());
        }

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branchA,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        try {
            $service->saveInventoryReorderPolicy($workspace->getKey(), $manager, [
                'warehouse_id' => $warehouseB,
                'product_id' => $productId,
                'minimum_quantity' => '1.0000',
                'target_quantity' => '5.0000',
                'status' => 'active',
                'idempotency_key' => 'inventory.reorder.policy.denied.b.0001',
            ]);
            $this->fail('A branch manager cannot create a reorder policy in an unassigned branch.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('operations_inventory_reorder_policies', 2);
        }

        $managerPage = $service->pageData($workspace->getKey(), $manager, 'inventory');
        $visiblePolicies = $managerPage['records']['inventoryReorderPolicies']->items();
        $this->assertCount(1, $visiblePolicies);
        $this->assertSame($warehouseA, (int) $visiblePolicies[0]['warehouse_id']);
        $this->assertFalse((bool) $visiblePolicies[0]['reorder_required']);
        $this->assertSame('0.0000', (string) $visiblePolicies[0]['suggested_replenishment']);

        $this->assertSame(
            3,
            DB::table('operations_inventory_reorder_policy_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Only create A, create B and the single successful update create events.',
        );
        $this->assertSame($movementCount, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame($balanceCount, DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame($purchaseOrderCount, DB::table('operations_purchase_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame($ledgerEntryCount, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_operations_dashboard_prerequisite_counts_use_active_workspace_records(): void
    {
        [$owner, $tenant, $workspace] = $this->business('شمارش پیش‌نیازهای داشبورد');
        app(CurrentTenant::class)->set($tenant);

        $this->product($owner, $workspace, 'GUIDE-STOCK-ITEM');
        app(SharedOperationsService::class)->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'guide-service-item',
            'name' => 'خدمت آزمایشی',
            'type' => 'service',
            'unit' => 'بار',
            'track_inventory' => false,
        ]);
        $this->warehouse($owner, $workspace, 'GUIDE-WAREHOUSE');
        app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'طرف تجاری راهنمای داشبورد',
            'type' => 'both',
        ]);

        $page = app(SharedOperationsService::class)->pageData(
            $workspace->getKey(),
            $owner,
            'inventory',
        );

        $this->assertSame([
            'activeCatalogItems' => 2,
            'activeInventoryProducts' => 1,
            'activeWarehouses' => 1,
            'activeParties' => 1,
        ], $page['guideCounts']);
    }
}
