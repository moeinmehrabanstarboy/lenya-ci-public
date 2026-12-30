<?php

namespace Tests\Feature\Operations;

use App\Models\AuditEvent;
use App\Models\LedgerEntry;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Manufacturing\ManufacturingLedgerAccountMappingService;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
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

    private function product(User $owner, Workspace $workspace, string $sku = 'SKU-1'): int
    {
        return app(SharedOperationsService::class)->storeProduct($workspace->id, $owner, [
            'idempotency_key' => 'test-product-'.$sku,
            'sku' => $sku, 'name' => 'کالای آزمایشی', 'type' => 'product', 'unit' => 'عدد', 'track_inventory' => true,
        ]);
    }

    private function warehouse(User $owner, Workspace $workspace, string $code = 'WH-1'): int
    {
        return app(SharedOperationsService::class)->storeWarehouse($workspace->id, $owner, [
            'code' => $code, 'name' => 'انبار آزمایشی',
        ]);
    }

    private function recordExchangeRateForToday(
        Workspace $workspace,
        User $owner,
        string $quoteCurrency,
        string $rate,
    ): void {
        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => $quoteCurrency,
            'rate' => $rate,
            'effective_on' => now('UTC')->toDateString(),
            'source' => 'manual',
        ]);
    }

    private function configureMinimumSalesMargin(Workspace $workspace, User $owner, string $minimum = '20.00'): void
    {
        app(SharedOperationsService::class)->updateSalesDiscountPolicy($workspace->getKey(), $owner, [
            'max_discount_percent' => '50.00',
            'approval_level_1_threshold_percent' => '10.00',
            'approval_level_2_threshold_percent' => '25.00',
            'minimum_margin_percent' => $minimum,
        ]);
    }

    private function receiveValuedStock(
        User $owner,
        Workspace $workspace,
        int $productId,
        int $warehouseId,
        string $quantity,
        string $unitCost,
        string $key,
    ): void {
        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'Supplier '.$key,
            'type' => 'supplier',
        ]);
        $purchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => $key.'-purchase',
            'items' => [[
                'product_id' => $productId,
                'quantity' => $quantity,
                'unit_price' => $unitCost,
            ]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => $key.'-receipt',
            'items' => [['order_item_id' => $itemId, 'quantity' => $quantity]],
        ]);
    }

    public function test_sales_discount_requires_two_distinct_approvals_before_posting(): void
    {
        [$owner, $tenant, $workspace] = $this->business('گردش تأیید چندمرحله‌ای تخفیف فروش');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $productId = $this->product($owner, $workspace, 'DISCOUNT-APPROVAL-SKU');
        $warehouseId = $this->warehouse($owner, $workspace, 'DISCOUNT-APPROVAL-WH');
        $operations = app(SharedOperationsService::class);
        $operations->updateSalesDiscountPolicy($workspace->getKey(), $owner, [
            'max_discount_percent' => '50.00',
            'approval_level_1_threshold_percent' => '10.00',
            'approval_level_2_threshold_percent' => '25.00',
            'minimum_margin_percent' => '0.00',
        ]);
        $this->receiveValuedStock(
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            '4.0000',
            '10.0000',
            'discount-approval-stock',
        );
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری سفارش تخفیف‌دار',
            'type' => 'customer',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'discount-approval-sale-order',
            'discount_reason' => 'تخفیف قراردادی نیازمند تأیید چندمرحله‌ای',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '100.0000',
                'discount_percent' => '30.00',
            ]],
        ]);

        $order = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $saleId)
            ->firstOrFail();
        $this->assertSame(2, (int) $order->discount_approval_required_level);
        $this->assertSame(0, (int) $order->discount_approval_completed_level);
        $this->assertSame('pending', $order->discount_approval_status);

        try {
            $operations->approveSaleOrderDiscount($workspace->getKey(), $saleId, $owner, [
                'reason' => 'تأیید توسط ثبت‌کننده سفارش',
            ]);
            $this->fail('The sale creator must not approve their own discount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('discount_approval', $exception->errors());
        }

        try {
            $operations->postSale($workspace->getKey(), $saleId, $owner, []);
            $this->fail('A sale with pending discount approvals must not be posted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('discount_approval', $exception->errors());
        }

        $levelOneApprover = User::factory()->create();
        $tenant->users()->attach($levelOneApprover->getKey(), ['role' => 'member']);
        $workspace->users()->attach($levelOneApprover->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $levelTwoApprover = User::factory()->create();
        $tenant->users()->attach($levelTwoApprover->getKey(), ['role' => 'member']);
        $workspace->users()->attach($levelTwoApprover->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $operations->approveSaleOrderDiscount($workspace->getKey(), $saleId, $levelOneApprover, [
            'reason' => 'تأیید مرحله اول توسط مدیر عملیات',
        ]);

        $orderAfterLevelOne = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $saleId)
            ->firstOrFail();
        $this->assertSame(1, (int) $orderAfterLevelOne->discount_approval_completed_level);
        $this->assertSame('pending', $orderAfterLevelOne->discount_approval_status);

        try {
            $operations->approveSaleOrderDiscount($workspace->getKey(), $saleId, $levelOneApprover, [
                'reason' => 'تلاش همان مدیر برای تأیید مرحله دوم',
            ]);
            $this->fail('The second discount approval must be made by a different finance manager.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('discount_approval', $exception->errors());
        }

        try {
            $operations->postSale($workspace->getKey(), $saleId, $owner, []);
            $this->fail('A sale must remain blocked until the finance approval is recorded.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('discount_approval', $exception->errors());
        }

        $operations->approveSaleOrderDiscount($workspace->getKey(), $saleId, $levelTwoApprover, [
            'reason' => 'تأیید نهایی توسط مدیر مالی مستقل',
        ]);

        $finalOrder = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $saleId)
            ->firstOrFail();
        $this->assertSame(2, (int) $finalOrder->discount_approval_completed_level);
        $this->assertSame('approved', $finalOrder->discount_approval_status);
        $this->assertSame('draft', $finalOrder->status);

        $approvals = DB::table('operations_sales_order_discount_approvals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->orderBy('approval_level')
            ->get();
        $this->assertCount(2, $approvals);
        $this->assertSame([1, 2], $approvals->pluck('approval_level')->map(fn ($level): int => (int) $level)->all());
        $this->assertNotSame((int) $approvals[0]->approved_by, (int) $approvals[1]->approved_by);
        $this->assertTrue(AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.sales.discount_approved')
            ->count() === 2);
    }

    public function test_minimum_sales_margin_rejects_below_margin_draft_without_changing_inventory(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کنترل حداقل حاشیه سود فروش');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $productId = $this->product($owner, $workspace, 'MIN-MARGIN-DRAFT-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'MIN-MARGIN-DRAFT-WH');
        $operations = app(SharedOperationsService::class);
        $this->configureMinimumSalesMargin($workspace, $owner);
        $this->receiveValuedStock(
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            '4.0000',
            '8.0000',
            'minimum-margin-draft',
        );

        try {
            $operations->createSale($workspace->getKey(), $owner, [
                'party_id' => null,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'minimum-margin-below-threshold-draft',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => '9.0000',
                ]],
            ]);
            $this->fail('A draft below the Workspace minimum gross margin must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $this->assertSame(0, DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '4.0000',
            'average_unit_cost' => '8.0000',
            'valuation_currency' => 'USD',
        ]);
    }

    public function test_posting_revalidates_minimum_sales_margin_against_latest_weighted_average_cost(): void
    {
        [$owner, $tenant, $workspace] = $this->business('بازبینی حاشیه سود در نهایی‌سازی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $productId = $this->product($owner, $workspace, 'MIN-MARGIN-POST-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'MIN-MARGIN-POST-WH');
        $operations = app(SharedOperationsService::class);
        $this->configureMinimumSalesMargin($workspace, $owner);
        $this->receiveValuedStock(
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            '4.0000',
            '8.0000',
            'minimum-margin-post-initial',
        );

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'minimum-margin-post-sale',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '12.0000',
            ]],
        ]);

        $this->assertDatabaseHas('operations_sales_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => $saleId,
            'product_id' => $productId,
            'unit_cost_snapshot' => '8.0000',
            'margin_currency' => 'USD',
        ]);

        // A later receipt raises the current weighted-average cost from 8 to 10.
        $this->receiveValuedStock(
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            '4.0000',
            '12.0000',
            'minimum-margin-post-later',
        );

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '8.0000',
            'average_unit_cost' => '10.0000',
            'valuation_currency' => 'USD',
        ]);

        try {
            $operations->postSale($workspace->getKey(), $saleId, $owner, []);
            $this->fail('A draft whose current weighted-average margin is below policy must not post.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('minimum_margin_percent', $exception->errors());
        }

        $this->assertDatabaseHas('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $saleId,
            'status' => 'draft',
            'ledger_entry_id' => null,
        ]);
        $this->assertDatabaseMissing('financial_receivables', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => $saleId,
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '8.0000',
            'reserved_quantity' => '0.0000',
            'average_unit_cost' => '10.0000',
            'valuation_currency' => 'USD',
        ]);
    }

    public function test_posted_sale_audit_records_policy_and_inventory_margin_snapshots(): void
    {
        [$owner, $tenant, $workspace] = $this->business('حسابرسی حاشیه سود فروش');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $productId = $this->product($owner, $workspace, 'MARGIN-AUDIT-PRODUCT-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'MARGIN-AUDIT-WH');
        $operations = app(SharedOperationsService::class);
        $this->configureMinimumSalesMargin($workspace, $owner, '20.00');
        $this->receiveValuedStock(
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            '4.0000',
            '8.0000',
            'margin-audit-opening-stock',
        );

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'margin-audit-sale-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '12.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);

        $item = DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();

        $this->assertSame('8.0000', Decimal::add('0.0000', (string) $item->unit_cost_snapshot));
        $this->assertSame('33.3333', Decimal::add('0.0000', (string) $item->gross_margin_percent_snapshot));
        $this->assertSame('USD', strtoupper((string) $item->margin_currency));

        $event = AuditEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.sale.posted')
            ->where('subject_id', $saleId)
            ->firstOrFail();
        $metadata = $event->metadata;

        $this->assertTrue($metadata['minimum_margin_enforced']);
        $this->assertSame(1, $metadata['discount_policy_revision']);
        $this->assertSame(0, $metadata['discount_approval_required_level']);
        $this->assertSame(0, $metadata['discount_approval_completed_level']);
        $this->assertSame('not_required', $metadata['discount_approval_status']);
        $this->assertSame(1, $metadata['tracked_inventory_line_count']);
        $this->assertSame(1, $metadata['valued_margin_snapshot_count']);
        $this->assertSame(0, $metadata['unvalued_margin_snapshot_count']);
        $this->assertCount(1, $metadata['margin_snapshots']);
        $this->assertEquals([
            'sale_order_item_id' => (int) $item->id,
            'product_id' => $productId,
            'gross_margin_percent' => '33.3333',
            'currency' => 'USD',
        ], $metadata['margin_snapshots'][0]);
        $this->assertSame('12.0000', Decimal::add('0.0000', (string) $metadata['gross_total_amount']));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $metadata['discount_total_amount']));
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

        $saleId = app(SharedOperationsService::class)->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseA,
            'currency' => (string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'),
            'idempotency_key' => 'branch-scope-financial-price-hidden',
            'items' => [[
                'product_id' => $product,
                'quantity' => '1.0000',
                'unit_price' => '12.0000',
            ]],
        ]);

        $page = app(SharedOperationsService::class)->pageData(
            $workspace->getKey(),
            $manager,
            'inventory',
        );

        $this->assertFalse($page['canManage']);
        $this->assertTrue($page['canManageInventory']);
        $this->assertSame([$branchA->getKey()], $page['inventoryManageBranchIds']);
        $this->assertSame(1, $page['guideCounts']['activeCatalogItems']);
        $this->assertSame(1, $page['guideCounts']['activeInventoryProducts']);
        $this->assertSame(1, $page['guideCounts']['activeWarehouses']);
        $this->assertSame(0, $page['guideCounts']['activeParties']);
        $this->assertSame(
            [$warehouseA, $warehouseB],
            $page['records']['warehouses']->pluck('id')->map(static fn ($id): int => (int) $id)->sort()->values()->all(),
        );
        $this->assertSame(
            [$branchA->getKey(), $branchB->getKey()],
            $page['records']['branches']->pluck('id')->map(static fn ($id): int => (int) $id)->sort()->values()->all(),
        );
        $this->assertSame(2, $page['records']['balances']->total());
        $this->assertSame(2, $page['records']['movements']->total());
        $saleItem = $page['records']['orderItems']->firstWhere('sale_order_id', $saleId);
        $this->assertNotNull($saleItem);
        $this->assertFalse(property_exists($saleItem, 'entered_unit_price'));
        $this->assertFalse(property_exists($saleItem, 'unit_price'));
        $this->assertFalse(property_exists($saleItem, 'unit_cost_snapshot'));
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

    public function test_partial_purchase_receipt_caps_use_exact_decimal_accumulation(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جمع دقیق رسیدهای جزئی خرید');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'PARTIAL-RECEIPT-DECIMAL-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'PARTIAL-RECEIPT-DECIMAL-WH');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده جمع اعشاری رسید',
            'type' => 'supplier',
        ]);
        $orderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'partial-receipt-decimal-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '0.3001',
                'unit_price' => '2.0000',
            ]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->value('id');

        foreach ([
            ['key' => 'partial-receipt-decimal-first-0001', 'quantity' => '0.1000'],
            ['key' => 'partial-receipt-decimal-second-001', 'quantity' => '0.2000'],
        ] as $receipt) {
            $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => $receipt['key'],
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => $receipt['quantity'],
                ]],
            ]);
        }

        // 0.1000 + 0.2000 must remain exactly 0.3000, leaving room
        // for the final 0.0001 ordered unit on both SQLite and MySQL.
        $operations->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'partial-receipt-decimal-final-0001',
            'items' => [[
                'order_item_id' => $itemId,
                'quantity' => '0.0001',
            ]],
        ]);

        $receiptQuantities = DB::table('operations_purchase_receipt_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_item_id', $itemId)
            ->orderBy('id')
            ->pluck('quantity');
        $receivedTotal = '0.0000';
        foreach ($receiptQuantities as $quantity) {
            $receivedTotal = Decimal::add($receivedTotal, (string) $quantity);
        }

        $this->assertSame('0.3001', $receivedTotal);
        $this->assertSame(3, $receiptQuantities->count());
        $this->assertDatabaseHas('operations_purchase_orders', [
            'id' => $orderId,
            'status' => 'received',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '0.3001',
        ]);

        foreach ([
            ['key' => 'partial-receipt-decimal-return-first-01', 'quantity' => '0.1000'],
            ['key' => 'partial-receipt-decimal-return-second-1', 'quantity' => '0.2000'],
            ['key' => 'partial-receipt-decimal-return-final-001', 'quantity' => '0.0001'],
        ] as $index => $return) {
            $operations->returnPurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => $return['key'],
                'reason' => 'تطبیق مرجوعی با رسیدهای جزئی',
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => $return['quantity'],
                ]],
            ]);
        }

        $this->assertDatabaseHas('operations_purchase_order_items', [
            'id' => $itemId,
            'returned_quantity' => '0.3001',
        ]);
        $this->assertSame(3, DB::table('operations_purchase_return_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_item_id', $itemId)
            ->count());
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '0.0000',
        ]);

        try {
            $operations->returnPurchase($workspace->getKey(), $orderId, $owner, [
                'idempotency_key' => 'partial-receipt-decimal-return-excess',
                'reason' => 'تلاش برای مرجوعی بیش از دریافت',
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => '0.0001',
                ]],
            ]);
            $this->fail('A purchase return must not exceed the sum of immutable partial receipt quantities.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertSame(3, DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->count());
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

    public function test_supplier_payable_payment_reversal_restores_balance_and_is_idempotent(): void
    {
        [$owner, $tenant, $workspace] = $this->business('برگشت پرداخت تأمین‌کننده');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $product = $this->product($owner, $workspace, 'PAYABLE-REVERSAL-PRODUCT');
        $warehouse = $this->warehouse($owner, $workspace, 'PAYABLE-REVERSAL-WH');
        $supplierId = app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده برگشت پرداخت',
            'type' => 'supplier',
        ]);
        $orderId = app(SharedOperationsService::class)->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouse,
            'currency' => 'USD',
            'idempotency_key' => 'payable-reversal-order-0001',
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

        app(SharedOperationsService::class)->receivePurchase($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'payable-reversal-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '2.0000',
            ]],
        ]);

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $orderId)
            ->firstOrFail();
        $documents = app(FinancialDocumentService::class);
        $documents->postPayable($workspace->getKey(), (int) $payable->id, $owner, []);

        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت تأمین‌کننده',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $paymentId = $documents->payPayable($workspace->getKey(), (int) $payable->id, $owner, [
            'amount' => '1.5000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'payable-payment-reversal-0001',
        ]);
        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $originalJournalId = (int) $payment->journal_entry_id;
        $reason = 'اصلاح پرداخت ثبت‌شده تأمین‌کننده';
        $reversalKey = 'payable-reversal-request-0001';

        $reversalId = $documents->reversePayablePayment(
            $workspace->getKey(),
            (int) $payable->id,
            $paymentId,
            $owner,
            $reason,
            $reversalKey,
        );
        $retriedReversalId = $documents->reversePayablePayment(
            $workspace->getKey(),
            (int) $payable->id,
            $paymentId,
            $owner,
            $reason,
            $reversalKey,
        );

        $this->assertSame($reversalId, $retriedReversalId);
        $this->assertDatabaseHas('financial_payable_payments', [
            'id' => $paymentId,
            'journal_entry_id' => $originalJournalId,
            'reversal_journal_entry_id' => $reversalId,
            'reversed_by' => $owner->getKey(),
            'reversal_reason' => $reason,
            'reversal_idempotency_key' => $reversalKey,
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $originalJournalId,
            'type' => 'journal',
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $reversalId,
            'type' => 'reversal',
            'reversal_of_id' => $originalJournalId,
        ]);
        $this->assertDatabaseHas('financial_payables', [
            'id' => $payable->id,
            'paid_amount' => '0.0000',
            'status' => 'open',
        ]);
        $this->assertSame(
            1,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('reversal_of_id', $originalJournalId)
                ->count(),
        );
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.payable.payment_reversed',
            'subject_type' => 'financial_payable_payments',
            'subject_id' => $paymentId,
        ]);

        try {
            $documents->reversePayablePayment(
                $workspace->getKey(),
                (int) $payable->id,
                $paymentId,
                $owner,
                $reason,
                'payable-reversal-request-0002',
            );
            $this->fail('A payment cannot be reversed a second time with another key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                LedgerEntry::query()->findOrFail($originalJournalId),
                $owner,
            );
            $this->fail('A document payment must use its specialized reversal workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }
    }

    public function test_customer_receivable_payment_reversal_restores_balance_and_is_idempotent(): void
    {
        [$owner, $tenant, $workspace] = $this->business('برگشت دریافت مشتری');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $product = $this->product($owner, $workspace, 'RECEIVABLE-REVERSAL-PRODUCT');
        $warehouse = $this->warehouse($owner, $workspace, 'RECEIVABLE-REVERSAL-WH');
        $customerId = app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری برگشت دریافت',
            'type' => 'customer',
        ]);
        app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'receivable-reversal-stock-0001',
        ]);
        $orderId = app(SharedOperationsService::class)->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouse,
            'currency' => 'USD',
            'idempotency_key' => 'receivable-reversal-order-001',
            'items' => [[
                'product_id' => $product,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        app(SharedOperationsService::class)->postSale($workspace->getKey(), $orderId, $owner, []);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $orderId)
            ->firstOrFail();
        $this->assertSame('open', $receivable->status);

        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دریافت مشتری',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $documents = app(FinancialDocumentService::class);
        $paymentId = $documents->receiveReceivable($workspace->getKey(), (int) $receivable->id, $owner, [
            'amount' => '1.5000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'receivable-payment-reversal-0001',
        ]);
        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $originalJournalId = (int) $payment->journal_entry_id;
        $reason = 'اصلاح دریافت ثبت‌شده مشتری';
        $reversalKey = 'receivable-reversal-request-0001';

        $reversalId = $documents->reverseReceivablePayment(
            $workspace->getKey(),
            (int) $receivable->id,
            $paymentId,
            $owner,
            $reason,
            $reversalKey,
        );
        $retriedReversalId = $documents->reverseReceivablePayment(
            $workspace->getKey(),
            (int) $receivable->id,
            $paymentId,
            $owner,
            $reason,
            $reversalKey,
        );

        $this->assertSame($reversalId, $retriedReversalId);
        $this->assertDatabaseHas('financial_receivable_payments', [
            'id' => $paymentId,
            'journal_entry_id' => $originalJournalId,
            'reversal_journal_entry_id' => $reversalId,
            'reversed_by' => $owner->getKey(),
            'reversal_reason' => $reason,
            'reversal_idempotency_key' => $reversalKey,
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $reversalId,
            'type' => 'reversal',
            'reversal_of_id' => $originalJournalId,
        ]);
        $this->assertDatabaseHas('financial_receivables', [
            'id' => $receivable->id,
            'received_amount' => '0.0000',
            'status' => 'open',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.receivable.payment_reversed',
            'subject_type' => 'financial_receivable_payments',
            'subject_id' => $paymentId,
        ]);
    }

    public function test_sales_return_database_guards_preserve_parent_and_immutable_lines(): void
    {
        [$owner, $tenant, $workspace] = $this->business('حفاظت شواهد مرجوعی فروش در پایگاه داده');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SALE-RETURN-DB-GUARD-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'SALE-RETURN-DB-GUARD-WH');
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری حفاظت مرجوعی فروش',
            'type' => 'customer',
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'sale-return-db-guard-opening-stock',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'sale-return-db-guard-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '3.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);

        $saleItemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        $operations->returnSale($workspace->getKey(), $saleId, $owner, [
            'idempotency_key' => 'sale-return-db-guard-return',
            'reason' => 'آزمون یکپارچگی مرجوعی فروش',
            'items' => [[
                'order_item_id' => $saleItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $saleReturn = DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'sale-return-db-guard-return')
            ->firstOrFail();
        $returnItem = DB::table('operations_sales_return_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_return_id', $saleReturn->id)
            ->firstOrFail();

        $this->assertNotNull($saleReturn->ledger_entry_id);
        $this->assertDatabaseHas('financial_receivable_credit_notes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_return_id' => $saleReturn->id,
            'journal_entry_id' => $saleReturn->ledger_entry_id,
        ]);

        $foreignSaleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'sale-return-db-guard-foreign-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '3.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $foreignSaleId, $owner, []);
        $foreignSaleItemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $foreignSaleId)
            ->value('id');

        try {
            DB::table('operations_sales_return_items')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'sale_return_id' => $saleReturn->id,
                'sale_order_item_id' => $foreignSaleItemId,
                'quantity' => '0.1000',
                'discount_amount' => '0.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A sale-return line from another sale order must be rejected by the database guard.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        try {
            DB::table('operations_sales_return_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $returnItem->id)
                ->update(['quantity' => '0.5000']);
            $this->fail('Sales-return line quantities are immutable after posting.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        try {
            DB::table('operations_sales_return_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $returnItem->id)
                ->delete();
            $this->fail('Sales-return line evidence cannot be deleted.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        try {
            DB::table('operations_sales_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleReturn->id)
                ->update(['sale_order_id' => $foreignSaleId]);
            $this->fail('A sales return must not be rebound to a different sale order.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        try {
            DB::table('operations_sales_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleReturn->id)
                ->delete();
            $this->fail('Sales-return history cannot be deleted.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        $this->assertDatabaseHas('operations_sales_return_items', [
            'id' => $returnItem->id,
            'sale_return_id' => $saleReturn->id,
            'sale_order_item_id' => $saleItemId,
            'quantity' => '1.0000',
        ]);
        $this->assertDatabaseHas('operations_sales_returns', [
            'id' => $saleReturn->id,
            'sale_order_id' => $saleId,
            'ledger_entry_id' => $saleReturn->ledger_entry_id,
            'reason' => 'آزمون یکپارچگی مرجوعی فروش',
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

        $saleOrder = DB::table('operations_sales_orders')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->where('id', $orderId)
            ->firstOrFail();
        $saleEntry = LedgerEntry::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->whereKey((int) $saleOrder->ledger_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $saleEntry,
                $owner,
                'تلاش برای برگشت عمومی سند فروش',
            );
            $this->fail('A posted sales journal must be reversed only through its sales-return workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->id,
            'reversal_of_id' => $saleEntry->getKey(),
        ]);

        $saleCostLink = DB::table('operations_inventory_cost_journal_links')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->where('source_type', 'sale_cogs')
            ->where('source_id', $orderId)
            ->firstOrFail();
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $saleCostLink->amount));

        $saleCostEntry = LedgerEntry::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->whereKey((int) $saleCostLink->ledger_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $saleCostEntry,
                $owner,
                'تلاش برای برگشت عمومی سند بهای فروش',
            );
            $this->fail('A sale cost journal must be reversed only through the inventory cost workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->id,
            'reversal_of_id' => $saleCostEntry->getKey(),
        ]);

        $this->assertDatabaseHas('ledger_entries', [
            'id' => $saleCostLink->ledger_entry_id,
            'type' => 'journal',
            'amount' => '4.0000',
            'idempotency_key' => hash('sha256', 'financial.sale.inventory-cost:'.$orderId),
        ]);
        $this->assertDatabaseHas('operations_stock_balances', ['product_id' => $product, 'warehouse_id' => $warehouse, 'quantity' => '3.0000']);

        // Increase the current WAC after the sale. A later historical return
        // must restore the sale's immutable unit-cost snapshot, not today's WAC.
        app(SharedOperationsService::class)->adjustInventory($workspace->id, $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '10.0000',
            'currency' => 'USD',
            'idempotency_key' => 'stock-after-sale-higher-cost',
        ]);
        $balanceAfterCostChange = DB::table('operations_stock_balances')
            ->where('product_id', $product)
            ->where('warehouse_id', $warehouse)
            ->firstOrFail();
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $balanceAfterCostChange->quantity));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $balanceAfterCostChange->average_unit_cost));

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
        $returnCostEntry = LedgerEntry::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->whereKey((int) $returnCostLink->ledger_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $returnCostEntry,
                $owner,
                'تلاش برای برگشت عمومی سند بهای مرجوعی فروش',
            );
            $this->fail('A sale-return inventory-cost journal must remain linked to its return cost subledger.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->id,
            'reversal_of_id' => $returnCostEntry->getKey(),
        ]);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $returnCostLink->amount));
        $this->assertSame($saleCostLink->inventory_chart_account_id, $returnCostLink->inventory_chart_account_id);
        $this->assertSame($saleCostLink->cost_chart_account_id, $returnCostLink->cost_chart_account_id);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $returnCostLink->ledger_entry_id,
            'type' => 'journal',
            'amount' => '2.0000',
            'idempotency_key' => hash('sha256', 'financial.sale.return.inventory-cost:'.$saleReturn->id),
        ]);
        $afterHistoricalReturn = DB::table('operations_stock_balances')
            ->where('product_id', $product)
            ->where('warehouse_id', $warehouse)
            ->firstOrFail();
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $afterHistoricalReturn->quantity));
        $this->assertSame('3.6000', Decimal::add('0.0000', (string) $afterHistoricalReturn->average_unit_cost));
        $this->assertSame(1, AuditEvent::query()->where('event_key', 'operations.sale.returned')->count());
    }

    public function test_partial_sale_return_cogs_accumulates_exact_decimal_cost_across_returns(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جمع دقیق بهای مرجوعی‌های جزئی فروش');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'PARTIAL-SALE-RETURN-COGS-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'PARTIAL-SALE-RETURN-COGS-WH');
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری جمع دقیق بهای مرجوعی',
            'type' => 'customer',
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '4.0000',
            'unit_cost' => '0.1000',
            'currency' => 'USD',
            'idempotency_key' => 'partial-sale-return-cogs-stock-0001',
        ]);
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'partial-sale-return-cogs-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '4.0000',
                'unit_price' => '1.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);

        $saleCost = DB::table('operations_inventory_cost_journal_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->where('source_type', 'sale_cogs')
            ->firstOrFail();
        $this->assertSame('0.4000', Decimal::add('0.0000', (string) $saleCost->amount));

        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        foreach ([
            ['key' => 'partial-sale-return-cogs-first-0001', 'quantity' => '1.0000'],
            ['key' => 'partial-sale-return-cogs-second-001', 'quantity' => '2.0000'],
            ['key' => 'partial-sale-return-cogs-third-0001', 'quantity' => '1.0000'],
        ] as $index => $return) {
            $operations->returnSale($workspace->getKey(), $saleId, $owner, [
                'idempotency_key' => $return['key'],
                'reason' => 'مرجوعی مرحله '.($index + 1).' برای تطبیق بهای تمام‌شده',
                'items' => [[
                    'order_item_id' => $itemId,
                    'quantity' => $return['quantity'],
                ]],
            ]);
        }

        $returnCosts = DB::table('operations_inventory_cost_journal_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->where('source_type', 'sale_return_cogs')
            ->orderBy('id')
            ->pluck('amount');
        $returnedCostTotal = '0.0000';
        foreach ($returnCosts as $returnCost) {
            $returnedCostTotal = Decimal::add($returnedCostTotal, (string) $returnCost);
        }

        $this->assertSame(
            ['0.1000', '0.2000', '0.1000'],
            $returnCosts->map(static fn ($value): string => Decimal::add('0.0000', (string) $value))->all(),
        );
        $this->assertSame('0.4000', $returnedCostTotal);
        $this->assertSame(3, $returnCosts->count());
        $this->assertDatabaseHas('operations_sales_order_items', [
            'id' => $itemId,
            'returned_quantity' => '4.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '4.0000',
        ]);
    }

    public function test_sale_return_idempotency_allows_exact_replay_and_rejects_changed_payload(): void
    {
        [$owner, $tenant, $workspace] = $this->business('شناسه یکتای مرجوعی فروش');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق تسویه دریافتنی مرجوعی',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $productId = $this->product($owner, $workspace, 'SALE-RETURN-IDEMPOTENCY-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'SALE-RETURN-IDEMPOTENCY-WH');
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'sale-return-idem-opening-stock',
        ]);
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'sale-return-idem-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '3.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, []);
        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        $payload = [
            'idempotency_key' => 'sale-return-idempotency-0001',
            'reason' => 'مرجوعی بخشی از سفارش',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ];

        $operations->returnSale($workspace->getKey(), $saleId, $owner, $payload);
        $operations->returnSale($workspace->getKey(), $saleId, $owner, $payload);

        $return = DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->where('idempotency_key', $payload['idempotency_key'])
            ->firstOrFail();

        $this->assertNotNull($return->request_payload_hash);
        $this->assertSame(1, DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->count());
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) DB::table('operations_sales_order_items')
            ->where('id', $itemId)
            ->value('returned_quantity')));
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'sale_return')
            ->where('reference_id', $return->id)
            ->count());
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity')));
        $saleReturnAudit = AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.sale.returned')
            ->firstOrFail();
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) $saleReturnAudit->metadata['return_amount']));
        $this->assertSame('USD', $saleReturnAudit->metadata['currency']);
        $this->assertSame(1, $saleReturnAudit->metadata['item_count']);
        $this->assertTrue($saleReturnAudit->metadata['has_financial_entry']);
        $this->assertNotNull($saleReturnAudit->metadata['financial_entry_id']);
        $this->assertSame(1, DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_return_id', $return->id)
            ->count());
        $this->assertDatabaseHas('financial_receivables', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => $saleId,
            'credited_amount' => '3.0000',
            'status' => 'partially_paid',
        ]);
        $this->assertSame(1, AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.sale.returned')
            ->count());

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();
        try {
            app(FinancialDocumentService::class)->recordReceivablePayment(
                (int) $workspace->getKey(),
                (int) $receivable->id,
                $owner,
                [
                    'amount' => '3.0001',
                    'financial_account_id' => $cashAccount->id,
                    'idempotency_key' => 'sale-return-over-credit-pay-01',
                ],
            );
            $this->fail('A receivable payment must not exceed the balance after customer credit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        app(FinancialDocumentService::class)->recordReceivablePayment(
            (int) $workspace->getKey(),
            (int) $receivable->id,
            $owner,
            [
                'amount' => '3.0000',
                'financial_account_id' => $cashAccount->id,
                'idempotency_key' => 'sale-return-credit-settle-0001',
            ],
        );
        $settledReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivable->id)
            ->firstOrFail();
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) $settledReceivable->received_amount));
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) $settledReceivable->credited_amount));
        $this->assertSame('paid', $settledReceivable->status);
        $this->assertSame(1, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivable->id)
            ->count());

        try {
            $operations->returnSale($workspace->getKey(), $saleId, $owner, [
                ...$payload,
                'items' => [['order_item_id' => $itemId, 'quantity' => '0.5000']],
            ]);
            $this->fail('Reusing a return idempotency key with a changed quantity must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame(1, DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->count());
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) DB::table('operations_sales_order_items')
            ->where('id', $itemId)
            ->value('returned_quantity')));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity')));
        $this->assertSame(1, AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.sale.returned')
            ->count());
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
        [$owner, $tenant, $workspace] = $this->business();
        DB::table('organizations')
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2]);
        $product = $this->product($owner, $workspace);
        $warehouse = $this->warehouse($owner, $workspace);
        $party = app(SharedOperationsService::class)->storeParty($workspace->id, $owner, ['name' => 'مشتری POS', 'type' => 'customer']);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق POS', 'type' => 'cash', 'currency' => 'USD',
        ]);
        $operations = app(SharedOperationsService::class);
        $cashShiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '0.0000',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'دریافت فروش');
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
            'idempotency_key' => 'pos-return-00000001',
            'reason' => 'درخواست بازپرداخت مشتری',
            'refund_amount' => '4.0000',
            'financial_account_id' => $account->id,
            'items' => [['order_item_id' => $item, 'quantity' => '1.0000']],
        ]);
        $return = DB::table('operations_sales_returns')->where('idempotency_key', 'pos-return-00000001')->first();
        $this->assertNotNull($return->ledger_entry_id);
        $creditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->where('sale_return_id', $return->id)
            ->firstOrFail();
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $creditNote->amount));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $creditNote->applied_amount));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $creditNote->refund_amount));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $creditNote->customer_credit_amount));
        $this->assertSame($account->id, (int) $creditNote->financial_account_id);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $return->ledger_entry_id,
            'type' => 'journal',
            'idempotency_key' => hash('sha256', 'financial.sale.return.credit-note:'.$return->id),
        ]);
        $this->assertDatabaseHas('financial_receivable_credit_notes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_return_id' => $return->id,
            'journal_entry_id' => $return->ledger_entry_id,
        ]);
        $this->assertDatabaseHas('financial_receivables', [
            'sale_order_id' => $order,
            'received_amount' => '4.0000',
            'credited_amount' => '0.0000',
            'status' => 'paid',
        ]);
        $this->assertTrue(AuditEvent::query()
            ->where('workspace_id', $workspace->id)
            ->where('event_key', 'financial.receivable.credit_note.issued')
            ->exists());
        $returnCostLink = DB::table('operations_inventory_cost_journal_links')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->id)
            ->where('source_type', 'sale_return_cogs')
            ->where('sale_return_id', $return->id)
            ->firstOrFail();
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) $returnCostLink->amount));
        $this->assertSame($saleCostLink->inventory_chart_account_id, $returnCostLink->inventory_chart_account_id);
        $this->assertSame($saleCostLink->cost_chart_account_id, $returnCostLink->cost_chart_account_id);

        // A POS receipt and its cash refund are both advanced financial journals.
        // The cash shift must include both ledger legs and reconcile to zero.
        $operations->closeShift($workspace->getKey(), $cashShiftId, $owner, [
            'closing_amount' => '0.0000',
        ]);
        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $cashShiftId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'closed',
            'expected_closing_amount' => '0.0000',
            'closing_amount' => '0.0000',
            'closing_difference_amount' => '0.0000',
            'discrepancy_reason' => null,
        ]);
        $this->assertSame(1, AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.cash_shift.closed')
            ->where('subject_id', $cashShiftId)
            ->count());
    }

    public function test_customer_credit_can_be_paid_out_once_and_only_remaining_value_can_be_applied(): void
    {
        [$owner, $tenant, $workspace] = $this->business('بازپرداخت و تهاتر مانده اعتبار مشتری');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'timezone' => 'UTC',
            ]);

        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.1000',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'CUSTOMER-CREDIT-PAYOUT-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'CUSTOMER-CREDIT-PAYOUT-WH');
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری بازپرداخت اعتبار',
            'type' => 'customer',
        ]);
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'بانک بازپرداخت اعتبار مشتری',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'دریافت فروش اعتبار مشتری',
        );

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'customer-credit-payout-stock',
        ]);

        $sourceSaleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'customer-credit-payout-source-sale',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $sourceSaleId, $owner, [
            'payment_amount' => '2.0000',
            'financial_account_id' => $cashAccount->id,
            'category_id' => $income->id,
            'exchange_rate' => '1.1000',
        ]);
        $sourceItemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $sourceSaleId)
            ->value('id');

        $operations->returnSale($workspace->getKey(), $sourceSaleId, $owner, [
            'idempotency_key' => 'customer-credit-payout-return-0001',
            'reason' => 'صدور اعتبار مازاد برای بازپرداخت یا تهاتر بعدی',
            'items' => [['order_item_id' => $sourceItemId, 'quantity' => '1.0000']],
        ]);

        $sourceReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $sourceSaleId)
            ->firstOrFail();
        $creditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $sourceReceivable->id)
            ->firstOrFail();
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $creditNote->customer_credit_amount));
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $creditNote->exchange_rate));
        $this->assertSame('2.2000', Decimal::add('0.0000', (string) $creditNote->customer_credit_base_amount));

        // The source sale and credit note keep their original 1.1000 rate;
        // later settlement uses a new dated revision at 1.2000.
        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.2000',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);

        $targetSaleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'customer-credit-payout-target-sale',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $targetSaleId, $owner, []);
        $targetReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $targetSaleId)
            ->firstOrFail();

        $documents = app(FinancialDocumentService::class);
        $refundPayload = [
            'amount' => '1.0000',
            'financial_account_id' => $cashAccount->id,
            'reason' => 'بازپرداخت بخشی از اعتبار باقیمانده',
            'idempotency_key' => 'customer-credit-refund-0001',
        ];
        $refundId = $documents->refundCustomerCreditNote(
            (int) $workspace->getKey(),
            (int) $sourceReceivable->id,
            (int) $creditNote->id,
            $owner,
            $refundPayload,
        );
        $replayedRefundId = $documents->refundCustomerCreditNote(
            (int) $workspace->getKey(),
            (int) $sourceReceivable->id,
            (int) $creditNote->id,
            $owner,
            $refundPayload,
        );
        $this->assertSame($refundId, $replayedRefundId);

        try {
            $documents->refundCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $sourceReceivable->id,
                (int) $creditNote->id,
                $owner,
                [...$refundPayload, 'amount' => '0.9000'],
            );
            $this->fail('A refund idempotency key must not replay a different amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $refund = DB::table('financial_receivable_credit_note_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $refundId)
            ->firstOrFail();
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $refund->amount));
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $refund->source_base_amount));
        $this->assertSame('1.2000', Decimal::add('0.0000', (string) $refund->refund_base_amount));
        $this->assertSame('0.1000', Decimal::add('0.0000', (string) $refund->fx_difference));
        $this->assertSame('1.2000', Decimal::add('0.0000', (string) $refund->refund_exchange_rate));
        $this->assertSame($cashAccount->id, (int) $refund->financial_account_id);
        $this->assertSame('USD', strtoupper((string) $refund->account_currency));

        try {
            $documents->reverseCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $sourceReceivable->id,
                (int) $creditNote->id,
                $owner,
                [
                    'reason' => 'تلاش برای برگشت اعتبار با بازپرداخت فعال',
                    'idempotency_key' => 'customer-credit-note-reversal-block-refund',
                ],
            );
            $this->fail('A customer credit note cannot be reversed while a cash refund remains active.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('credit_note_id', $exception->errors());
        }

        $accounts = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', '2200')
            ->pluck('id', 'code');
        $cashChartId = app(ChartOfAccounts::class)->idForFinancialAccount(
            $tenant->getKey(),
            $workspace->getKey(),
            $cashAccount->id,
        );
        $refundLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $refund->journal_entry_id)
            ->get()
            ->keyBy('chart_account_id');
        $liabilityLine = $refundLines->get((int) $accounts['2200']);
        $cashLine = $refundLines->get($cashChartId);
        $this->assertSame('debit', $liabilityLine->side);
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $liabilityLine->amount));
        $this->assertSame('credit', $cashLine->side);
        $this->assertSame('1.2000', Decimal::add('0.0000', (string) $cashLine->amount));
        $fxLossAccountId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', '7100')
            ->value('id');
        $fxLossLine = $refundLines->get($fxLossAccountId);
        $this->assertSame('debit', $fxLossLine->side);
        $this->assertSame('0.1000', Decimal::add('0.0000', (string) $fxLossLine->amount));

        $beforeRefundReversal = $documents->receivablePageData((int) $workspace->getKey(), $owner);
        $beforeRefundReversalSource = collect($beforeRefundReversal['receivables'])->firstWhere('id', (int) $sourceReceivable->id);
        $beforeRefundReversalTarget = collect($beforeRefundReversal['receivables'])->firstWhere('id', (int) $targetReceivable->id);
        $this->assertSame('1.0000', $beforeRefundReversalSource['creditNotes'][0]['availableCustomerCreditAmount']);
        $this->assertSame('1.0000', $beforeRefundReversalTarget['availableCredits'][0]['availableAmount']);

        $refundReversalPayload = [
            'reason' => 'برگشت بازپرداخت به دلیل ثبت اشتباه درخواست مشتری',
            'idempotency_key' => 'customer-credit-refund-reversal-0001',
        ];
        $refundReversalJournalId = $documents->reverseCustomerCreditNoteRefund(
            (int) $workspace->getKey(),
            (int) $sourceReceivable->id,
            (int) $creditNote->id,
            (int) $refundId,
            $owner,
            $refundReversalPayload,
        );
        $this->assertGreaterThan(0, $refundReversalJournalId);
        $this->assertSame(
            $refundReversalJournalId,
            $documents->reverseCustomerCreditNoteRefund(
                (int) $workspace->getKey(),
                (int) $sourceReceivable->id,
                (int) $creditNote->id,
                (int) $refundId,
                $owner,
                $refundReversalPayload,
            ),
        );
        try {
            $documents->reverseCustomerCreditNoteRefund(
                (int) $workspace->getKey(),
                (int) $sourceReceivable->id,
                (int) $creditNote->id,
                (int) $refundId,
                $owner,
                [...$refundReversalPayload, 'reason' => 'دلیل متفاوت برای همان کلید'],
            );
            $this->fail('A refund reversal idempotency key cannot be reused with a changed reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }
        try {
            $documents->reverseCustomerCreditNoteRefund(
                (int) $workspace->getKey(),
                (int) $sourceReceivable->id,
                (int) $creditNote->id,
                (int) $refundId,
                $owner,
                [
                    'reason' => $refundReversalPayload['reason'],
                    'idempotency_key' => 'customer-credit-refund-reversal-key-mismatch-0001',
                ],
            );
            $this->fail('A customer credit refund replay must use its original idempotency key for an identical payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }
        $this->assertDatabaseHas('financial_receivable_credit_note_refund_reversals', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'refund_id' => $refundId,
            'original_journal_entry_id' => $refund->journal_entry_id,
            'reversal_journal_entry_id' => $refundReversalJournalId,
        ]);
        $originalRefundLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $refund->journal_entry_id)
            ->orderBy('line_number')
            ->get();
        $reversedRefundLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $refundReversalJournalId)
            ->orderBy('line_number')
            ->get()
            ->keyBy('line_number');
        $this->assertCount($originalRefundLines->count(), $reversedRefundLines);
        foreach ($originalRefundLines as $originalLine) {
            $reversalLine = $reversedRefundLines->get($originalLine->line_number);
            $this->assertNotNull($reversalLine);
            $this->assertSame(
                $originalLine->side === 'debit' ? 'credit' : 'debit',
                $reversalLine->side,
            );
            $this->assertSame(
                Decimal::add('0.0000', (string) $originalLine->amount),
                Decimal::add('0.0000', (string) $reversalLine->amount),
            );
            $this->assertSame((int) $originalLine->chart_account_id, (int) $reversalLine->chart_account_id);
        }

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = Carbon::parse((string) $refund->created_at, 'UTC')
            ->setTimezone($timezone)
            ->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',-1.2100,USD,اعتبار مشتری مبلغ نامنطبق,REF-CREDIT-REFUND-INVALID',
            $bankDate.',-1.2000,USD,بازپرداخت اعتبار مشتری,REF-CREDIT-REFUND-VALID',
            $bankDate.',1.2000,USD,برگشت بازپرداخت اعتبار مشتری,REF-CREDIT-REFUND-REVERSAL',
        ]);
        $bankImport = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('customer-credit-refund.csv', $bankCsv),
            (int) $cashAccount->id,
        );
        $bankRows = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $bankImport['importId'])
            ->get()
            ->keyBy('description');
        $invalidBankTransaction = $bankRows->get('اعتبار مشتری مبلغ نامنطبق');
        $validBankTransaction = $bankRows->get('بازپرداخت اعتبار مشتری');
        $reversalBankTransaction = $bankRows->get('برگشت بازپرداخت اعتبار مشتری');
        $this->assertNotNull($invalidBankTransaction);
        $this->assertNotNull($validBankTransaction);
        $this->assertNotNull($reversalBankTransaction);

        try {
            $documents->matchBankTransaction(
                (int) $workspace->getKey(),
                (int) $invalidBankTransaction->id,
                (int) $refund->journal_entry_id,
                $owner,
            );
            $this->fail('A credit refund must not match a statement amount that differs by one minor unit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('journal_entry_id', $exception->errors());
        }

        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $validBankTransaction->id,
            (int) $refund->journal_entry_id,
            $owner,
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $validBankTransaction->id,
            'status' => 'matched',
            'matched_ledger_entry_id' => $refund->journal_entry_id,
        ]);
        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $reversalBankTransaction->id,
            $refundReversalJournalId,
            $owner,
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reversalBankTransaction->id,
            'status' => 'matched',
            'matched_ledger_entry_id' => $refundReversalJournalId,
        ]);

        $analytics = $documents->analytics((int) $workspace->getKey(), $owner);
        $bankBalance = collect($analytics['bankBalances'])->firstWhere('accountId', (int) $cashAccount->id);
        $this->assertNotNull($bankBalance);
        $this->assertSame('2.2000', Decimal::add('0.0000', (string) $bankBalance['balance']));

        $reconciliationRunId = $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $cashAccount->id,
                'period_start' => $bankDate,
                'period_end' => $bankDate,
                'opening_statement_balance' => '2.2000',
                'closing_statement_balance' => '0.9900',
                'discrepancy_reason' => 'ردیف نامنطبق آزمایشی برای بررسی تطبیق بازپرداخت اعتبار.',
                'idempotency_key' => 'customer-credit-refund-bank-close-0001',
            ],
        );
        $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reconciliationRunId,
            'ledger_balance' => '2.2000',
            'unmatched_count' => 1,
            'status' => 'closed_with_discrepancy',
        ]);

        $sourcePage = $documents->receivablePageData((int) $workspace->getKey(), $owner);
        $sourceCard = collect($sourcePage['receivables'])->firstWhere('id', (int) $sourceReceivable->id);
        $this->assertSame('2.0000', $sourceCard['creditNotes'][0]['availableCustomerCreditAmount']);
        $this->assertSame('0.0000', $sourceCard['creditNotes'][0]['refundedAmount']);
        $this->assertCount(1, $sourceCard['creditNotes'][0]['refunds']);
        $this->assertSame('بانک بازپرداخت اعتبار مشتری', $sourceCard['creditNotes'][0]['refunds'][0]['financialAccountName']);
        $this->assertSame($refundReversalJournalId, $sourceCard['creditNotes'][0]['refunds'][0]['reversalJournalEntryId']);
        $this->assertNotNull($sourceCard['creditNotes'][0]['refunds'][0]['reversedAt']);

        $targetPage = $documents->receivablePageData((int) $workspace->getKey(), $owner);
        $targetCard = collect($targetPage['receivables'])->firstWhere('id', (int) $targetReceivable->id);
        $this->assertSame('2.0000', $targetCard['availableCredits'][0]['availableAmount']);

        try {
            $documents->applyCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $creditNote->id,
                (int) $targetReceivable->id,
                $owner,
                [
                    'amount' => '2.0001',
                    'reason' => 'نباید مبلغ بیش از اعتبار بازیابی‌شده تهاتر شود',
                    'idempotency_key' => 'customer-credit-application-after-refund',
                ],
            );
            $this->fail('The restored customer credit balance must reject an amount above the available value.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $applicationId = $documents->applyCustomerCreditNote(
            (int) $workspace->getKey(),
            (int) $creditNote->id,
            (int) $targetReceivable->id,
            $owner,
            [
                'amount' => '2.0000',
                'reason' => 'تهاتر مانده پس از برگشت بازپرداخت نقدی',
                'idempotency_key' => 'customer-credit-application-after-refund-0001',
            ],
        );
        $this->assertGreaterThan(0, $applicationId);

        try {
            $documents->reverseCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $sourceReceivable->id,
                (int) $creditNote->id,
                $owner,
                [
                    'reason' => 'تلاش برای برگشت اعتبار دارای تهاتر',
                    'idempotency_key' => 'customer-credit-note-reversal-block-application',
                ],
            );
            $this->fail('A customer credit note cannot be reversed while an application remains active.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('credit_note_id', $exception->errors());
        }

        $application = DB::table('financial_receivable_credit_note_applications')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $applicationId)
            ->firstOrFail();

        foreach ([
            (int) $refund->journal_entry_id,
            (int) $application->journal_entry_id,
        ] as $specializedEntryId) {
            $specializedEntry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($specializedEntryId)
                ->firstOrFail();

            try {
                app(ReverseFinancialTransaction::class)->execute(
                    $workspace,
                    $specializedEntry,
                    $owner,
                    'تلاش برای برگشت عمومی سند تهاتر یا بازپرداخت اعتبار',
                );
                $this->fail('Customer credit applications and refunds must be reversed only by their specialized workflow.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('entry', $exception->errors());
            }

            if ($specializedEntryId === (int) $refund->journal_entry_id) {
                $this->assertDatabaseHas('ledger_entries', [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'id' => $refundReversalJournalId,
                    'reversal_of_id' => $specializedEntryId,
                    'type' => 'reversal',
                ]);
            } else {
                $this->assertDatabaseMissing('ledger_entries', [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'reversal_of_id' => $specializedEntryId,
                ]);
            }
        }

        $remainingPage = $documents->receivablePageData((int) $workspace->getKey(), $owner);
        $sourceAfterSettlement = collect($remainingPage['receivables'])->firstWhere('id', (int) $sourceReceivable->id);
        $targetAfterSettlement = collect($remainingPage['receivables'])->firstWhere('id', (int) $targetReceivable->id);
        $this->assertSame('0.0000', $sourceAfterSettlement['creditNotes'][0]['availableCustomerCreditAmount']);
        $this->assertCount(0, $targetAfterSettlement['availableCredits']);

        $this->assertTrue(AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.receivable.credit_note.refunded')
            ->where('subject_id', $refundId)
            ->exists());
        $this->assertTrue(AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.receivable.credit_note.refund_reversed')
            ->where('subject_type', 'financial_receivable_credit_note_refund_reversal')
            ->exists());

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            try {
                DB::table('financial_receivable_credit_note_refunds')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $refundId)
                    ->update(['reason' => 'تغییر غیرمجاز بازپرداخت']);
                $this->fail('Customer credit refund evidence must reject updates.');
            } catch (QueryException) {
                // Refund history is protected by database immutability triggers.
            }

            try {
                DB::table('financial_receivable_credit_note_refunds')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $refundId)
                    ->delete();
                $this->fail('Customer credit refund evidence must reject deletes.');
            } catch (QueryException) {
                // Refund history is protected by database immutability triggers.
            }
        }

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            try {
                DB::table('financial_receivable_credit_note_refund_reversals')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('refund_id', $refundId)
                    ->update(['reason' => 'تغییر غیرمجاز برگشت بازپرداخت']);
                $this->fail('Customer credit refund reversal evidence must reject updates.');
            } catch (QueryException) {
                // Reversal evidence is protected by database immutability triggers.
            }

            try {
                DB::table('financial_receivable_credit_note_refund_reversals')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('refund_id', $refundId)
                    ->delete();
                $this->fail('Customer credit refund reversal evidence must reject deletes.');
            } catch (QueryException) {
                // Reversal evidence is protected by database immutability triggers.
            }
        }

        try {
            (require database_path('migrations/2026_12_24_000100_create_financial_receivable_credit_note_refund_reversals.php'))->down();
            $this->fail('A migration rollback must retain customer credit refund reversal evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable accounting history', $exception->getMessage());
        }

        try {
            (require database_path('migrations/2026_12_23_000600_create_financial_receivable_credit_note_refunds.php'))->down();
            $this->fail('A migration rollback must not delete customer credit refund evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable accounting evidence', $exception->getMessage());
        }

        $this->assertDatabaseHas('financial_receivable_credit_note_refunds', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $refundId,
        ]);
    }

    public function test_receivable_payment_reversal_preserves_status_from_customer_credit_notes(): void
    {
        [$owner, $tenant, $workspace] = $this->business('برگشت دریافت با حفظ اعتبار مشتری');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'timezone' => 'UTC',
            ]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'RECEIVABLE-CREDIT-REVERSAL-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'RECEIVABLE-CREDIT-REVERSAL-WH');
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری برگشت دریافت',
            'type' => 'customer',
        ]);
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی برگشت دریافت',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'دریافت فروش برای برگشت',
        );

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'receivable-credit-reversal-stock',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'receivable-credit-reversal-sale',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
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
                'amount' => '2.0000',
                'financial_account_id' => $cashAccount->id,
                'idempotency_key' => 'receivable-credit-reversal-payment-create-01',
            ],
        );

        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivable->id)
            ->firstOrFail();

        $receivableEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $receivable->journal_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $receivableEntry,
                $owner,
                'تلاش برای برگشت عمومی سند اصلی دریافتنی',
            );
            $this->fail('A receivable invoice journal must not be reversed without its subledger workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $receivableEntry->getKey(),
        ]);

        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        $operations->returnSale($workspace->getKey(), $saleId, $owner, [
            'idempotency_key' => 'receivable-credit-reversal-return-0001',
            'reason' => 'اعتبار بستانکاری برای آزمون برگشت دریافت',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);

        $creditedReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivable->id)
            ->firstOrFail();
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $creditedReceivable->received_amount));
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $creditedReceivable->credited_amount));
        $this->assertSame('paid', $creditedReceivable->status);

        $documents = app(FinancialDocumentService::class);
        $reversalReason = 'برگشت دریافت بانکی بدون حذف اعتبار مشتری';
        $reversalKey = 'receivable-credit-reversal-payment-01';
        $receivablePaymentReversalId = $documents->reverseReceivablePayment(
            (int) $workspace->getKey(),
            (int) $receivable->id,
            (int) $payment->id,
            $owner,
            $reversalReason,
            $reversalKey,
        );
        $ledgerEntryCountAfterReversal = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $this->assertSame(
            $receivablePaymentReversalId,
            $documents->reverseReceivablePayment(
                (int) $workspace->getKey(),
                (int) $receivable->id,
                (int) $payment->id,
                $owner,
                $reversalReason,
                $reversalKey,
            ),
        );

        DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payment->id)
            ->update(['reversal_journal_entry_id' => $payment->journal_entry_id]);

        try {
            $documents->reverseReceivablePayment(
                (int) $workspace->getKey(),
                (int) $receivable->id,
                (int) $payment->id,
                $owner,
                $reversalReason,
                $reversalKey,
            );
            $this->fail('A receivable reversal replay must reject a journal entry unrelated to the original payment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $this->assertSame(
            $ledgerEntryCountAfterReversal,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );

        DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payment->id)
            ->update(['reversal_journal_entry_id' => $receivablePaymentReversalId]);

        $reversedReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivable->id)
            ->firstOrFail();

        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $reversedReceivable->received_amount));
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $reversedReceivable->credited_amount));
        $this->assertSame('2.0000', Decimal::subtract(
            Decimal::subtract((string) $reversedReceivable->total_amount, (string) $reversedReceivable->received_amount),
            (string) $reversedReceivable->credited_amount,
        ));
        $this->assertSame('partially_paid', $reversedReceivable->status);
        $this->assertNotNull(DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payment->id)
            ->value('reversed_at'));

        $reversedPayment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payment->id)
            ->firstOrFail();
        $this->assertSame(
            $receivablePaymentReversalId,
            (int) $reversedPayment->reversal_journal_entry_id,
        );

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = Carbon::parse((string) $reversedPayment->reversed_at, 'UTC')
            ->setTimezone($timezone)
            ->toDateString();
        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',-2.0000,USD,برگشت دریافت مشتری,REF-RECEIVABLE-PAYMENT-REVERSAL',
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('receivable-payment-reversal.csv', $csv),
            (int) $cashAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        app(FinancialDocumentService::class)->matchBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $receivablePaymentReversalId,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $bankTransactionId,
            'amount' => '-2.0000',
            'currency' => 'USD',
            'status' => 'matched',
            'matched_ledger_entry_id' => $receivablePaymentReversalId,
        ]);
    }

    public function test_anonymous_sale_return_cannot_create_an_unassigned_customer_credit(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جلوگیری از اعتبار مشتری ناشناس');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'ANONYMOUS-SALE-CREDIT-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'ANONYMOUS-SALE-CREDIT-WH');
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق فروش ناشناس',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'دریافت فروش ناشناس');
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'anonymous-sale-credit-stock',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'anonymous-sale-credit-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, [
            'payment_amount' => '2.0000',
            'financial_account_id' => $cashAccount->id,
            'category_id' => $income->id,
        ]);
        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        try {
            $operations->returnSale($workspace->getKey(), $saleId, $owner, [
                'idempotency_key' => 'anonymous-sale-credit-return-0001',
                'reason' => 'مرجوعی فروش بدون مشتری مشخص',
                'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
            ]);
            $this->fail('A residual customer credit must not be assigned to an anonymous sale.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('customer_id', $exception->errors());
        }

        $this->assertDatabaseMissing('operations_sales_returns', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => $saleId,
        ]);
        $this->assertDatabaseMissing('financial_receivable_credit_notes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $itemId)
            ->value('returned_quantity')));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity')));
    }

    public function test_sale_return_applies_receivable_before_customer_credit_and_cash_refund(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبار مشتری در مرجوعی فروش');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'timezone' => 'UTC',
            ]);

        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.1000',
            'effective_on' => now('UTC')->subDay()->toDateString(),
            'source' => 'manual',
            'source_reference' => '',
        ]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SALE-RETURN-CUSTOMER-CREDIT-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'SALE-RETURN-CUSTOMER-CREDIT-WH');
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری اعتبار فروش',
            'type' => 'customer',
        ]);
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی بازپرداخت مرجوعی',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'دریافت فروش اعتبار');

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'sale-return-customer-credit-stock',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'sale-return-customer-credit-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, [
            'payment_amount' => '2.0000',
            'financial_account_id' => $cashAccount->id,
            'category_id' => $income->id,
            'exchange_rate' => '1.1000',
        ]);

        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');

        $operations->returnSale($workspace->getKey(), $saleId, $owner, [
            'idempotency_key' => 'sale-return-customer-credit-0001',
            'reason' => 'بازپرداخت بخشی و اعتبار مازاد',
            'refund_amount' => '1.0000',
            'financial_account_id' => $cashAccount->id,
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);

        $return = DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();
        $creditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_return_id', $return->id)
            ->firstOrFail();
        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();

        $this->assertNotNull($return->ledger_entry_id);
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $creditNote->amount));
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $creditNote->applied_amount));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $creditNote->refund_amount));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $creditNote->customer_credit_amount));
        $this->assertSame($cashAccount->id, (int) $creditNote->financial_account_id);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $receivable->received_amount));
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $receivable->credited_amount));
        $this->assertSame('0.0000', Decimal::add('0.0000', Decimal::subtract(
            Decimal::subtract((string) $receivable->total_amount, (string) $receivable->received_amount),
            (string) $receivable->credited_amount,
        )));
        $this->assertSame('paid', $receivable->status);

        $accounts = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('code', ['1100', '2200', '4000'])
            ->pluck('id', 'code');
        $cashChartId = app(ChartOfAccounts::class)->idForFinancialAccount(
            $tenant->getKey(),
            $workspace->getKey(),
            $cashAccount->id,
        );
        $journalLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $return->ledger_entry_id)
            ->get()
            ->keyBy('chart_account_id');

        $revenueLine = $journalLines->get((int) $accounts['4000']);
        $receivableLine = $journalLines->get((int) $accounts['1100']);
        $customerCreditLine = $journalLines->get((int) $accounts['2200']);
        $cashLine = $journalLines->get($cashChartId);

        $this->assertSame('debit', $revenueLine->side);
        $this->assertSame('4.4000', Decimal::add('0.0000', (string) $revenueLine->amount));
        $this->assertSame('credit', $receivableLine->side);
        $this->assertSame('2.2000', Decimal::add('0.0000', (string) $receivableLine->amount));
        $this->assertSame('credit', $customerCreditLine->side);
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $customerCreditLine->amount));
        $this->assertSame('credit', $cashLine->side);
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $cashLine->amount));
        $this->assertSame('EUR', strtoupper((string) $creditNote->currency));
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $creditNote->exchange_rate));
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $creditNote->refund_exchange_rate));
        $this->assertSame('EUR', strtoupper((string) $creditNote->refund_account_currency));
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $creditNote->refund_base_amount));

        // This refund is part of the original sales-return credit-note journal,
        // not a later standalone customer-credit payout. It must still match a
        // bank withdrawal exactly and flow into the account balance.
        $bankDate = now('UTC')->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',-1.0100,EUR,بازپرداخت اولیه مبلغ نامنطبق,INITIAL-RETURN-REFUND-INVALID',
            $bankDate.',-1.0000,EUR,بازپرداخت اولیه مرجوعی فروش,INITIAL-RETURN-REFUND-VALID',
        ]);
        $bankImport = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('initial-sale-return-refund.csv', $bankCsv),
            (int) $cashAccount->id,
        );
        $bankRows = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $bankImport['importId'])
            ->get()
            ->keyBy('description');
        $invalidRefundRow = $bankRows->get('بازپرداخت اولیه مبلغ نامنطبق');
        $validRefundRow = $bankRows->get('بازپرداخت اولیه مرجوعی فروش');
        $this->assertNotNull($invalidRefundRow);
        $this->assertNotNull($validRefundRow);

        try {
            app(FinancialDocumentService::class)->matchBankTransaction(
                (int) $workspace->getKey(),
                (int) $invalidRefundRow->id,
                (int) $creditNote->journal_entry_id,
                $owner,
            );
            $this->fail('An immediate sale-return refund must reject a bank row with a different amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('journal_entry_id', $exception->errors());
        }

        app(FinancialDocumentService::class)->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $validRefundRow->id,
            (int) $creditNote->journal_entry_id,
            $owner,
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $validRefundRow->id,
            'status' => 'matched',
            'matched_ledger_entry_id' => $creditNote->journal_entry_id,
        ]);

        $bankAnalytics = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
        );
        $accountBalance = collect($bankAnalytics['bankBalances'])
            ->firstWhere('accountId', (int) $cashAccount->id);
        $this->assertNotNull($accountBalance);
        $this->assertSame('EUR', strtoupper((string) $accountBalance['currency']));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $accountBalance['balance']));

        $reconciliationRunId = app(FinancialDocumentService::class)->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $cashAccount->id,
                'period_start' => $bankDate,
                'period_end' => $bankDate,
                'opening_statement_balance' => '2.0000',
                'closing_statement_balance' => '-0.0100',
                'discrepancy_reason' => 'یک برداشت نامنطبق عمداً برای کنترل ماندهٔ دفترکل باقی گذاشته شده است.',
                'idempotency_key' => 'immediate-sale-return-bank-close-0001',
            ],
        );
        $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reconciliationRunId,
            'ledger_balance' => '1.0000',
            'unmatched_count' => 1,
            'status' => 'closed_with_discrepancy',
        ]);

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            try {
                DB::table('financial_receivable_credit_notes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $creditNote->id)
                    ->update(['reason' => 'تغییر غیرمجاز سند']);
                $this->fail('Customer credit-note evidence must reject updates.');
            } catch (QueryException) {
                // Immutable accounting evidence is protected by database triggers.
            }

            try {
                DB::table('financial_receivable_credit_notes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $creditNote->id)
                    ->delete();
                $this->fail('Customer credit-note evidence must reject deletes.');
            } catch (QueryException) {
                // Immutable accounting evidence is protected by database triggers.
            }
        }

        $this->assertDatabaseHas('financial_receivable_credit_notes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $creditNote->id,
            'reason' => 'بازپرداخت بخشی و اعتبار مازاد',
        ]);

        try {
            (require database_path('migrations/2026_12_23_000400_create_financial_receivable_credit_notes.php'))->down();
            $this->fail('A migration rollback must not delete customer credit-note evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            (require database_path('migrations/2026_12_23_000300_add_credited_amount_to_financial_receivables.php'))->down();
            $this->fail('A migration rollback must not remove applied receivable-credit balances.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('accounting state', $exception->getMessage());
        }

        $this->assertDatabaseHas('financial_receivable_credit_notes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $creditNote->id,
        ]);
        $this->assertDatabaseHas('financial_receivables', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $receivable->id,
            'credited_amount' => '2.0000',
        ]);

        $targetSaleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'customer-credit-application-target-sale',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $targetSaleId, $owner, []);
        $targetReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $targetSaleId)
            ->firstOrFail();

        $receivablePage = app(FinancialDocumentService::class)->receivablePageData(
            (int) $workspace->getKey(),
            $owner,
        );
        $targetCard = collect($receivablePage['receivables'])->firstWhere('id', (int) $targetReceivable->id);
        $this->assertNotNull($targetCard);
        $this->assertCount(1, $targetCard['availableCredits']);
        $this->assertSame((int) $creditNote->id, $targetCard['availableCredits'][0]['id']);
        $this->assertSame('1.0000', $targetCard['availableCredits'][0]['availableAmount']);
        $this->assertSame('1.0000', $targetCard['availableCredits'][0]['maxApplyAmount']);

        $otherCustomerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری دیگر برای کنترل تهاتر',
            'type' => 'customer',
        ]);
        DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $targetReceivable->id)
            ->update(['customer_party_id' => $otherCustomerId]);

        try {
            app(FinancialDocumentService::class)->applyCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $creditNote->id,
                (int) $targetReceivable->id,
                $owner,
                [
                    'amount' => '1.0000',
                    'reason' => 'نباید بین دو مشتری منتقل شود',
                    'idempotency_key' => 'customer-credit-application-cross-party',
                ],
            );
            $this->fail('Customer credit must never be applied to another customer.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('receivable_id', $exception->errors());
        }

        DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $targetReceivable->id)
            ->update(['customer_party_id' => $customerId]);

        $documents = app(FinancialDocumentService::class);
        $applicationPayload = [
            'amount' => '1.0000',
            'reason' => 'تهاتر اعتبار مرجوعی با فروش بعدی',
            'idempotency_key' => 'customer-credit-application-0001',
        ];
        $applicationId = $documents->applyCustomerCreditNote(
            (int) $workspace->getKey(),
            (int) $creditNote->id,
            (int) $targetReceivable->id,
            $owner,
            $applicationPayload,
        );
        $replayedApplicationId = $documents->applyCustomerCreditNote(
            (int) $workspace->getKey(),
            (int) $creditNote->id,
            (int) $targetReceivable->id,
            $owner,
            $applicationPayload,
        );
        $this->assertSame($applicationId, $replayedApplicationId);

        try {
            $documents->applyCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $creditNote->id,
                (int) $targetReceivable->id,
                $owner,
                [...$applicationPayload, 'amount' => '0.9000'],
            );
            $this->fail('A credit-application idempotency key cannot be replayed with another amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        try {
            $documents->applyCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $creditNote->id,
                (int) $targetReceivable->id,
                $owner,
                [
                    ...$applicationPayload,
                    'amount' => '0.0001',
                    'idempotency_key' => 'customer-credit-application-overdraw',
                ],
            );
            $this->fail('Applied customer credit cannot be used a second time.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $application = DB::table('financial_receivable_credit_note_applications')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $applicationId)
            ->firstOrFail();
        $targetAfterApplication = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $targetReceivable->id)
            ->firstOrFail();

        $this->assertSame((int) $creditNote->id, (int) $application->credit_note_id);
        $this->assertSame((int) $targetReceivable->id, (int) $application->receivable_id);
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $application->amount));
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $application->source_base_amount));
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $application->receivable_base_amount));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $application->fx_difference));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $targetAfterApplication->credited_amount));
        $this->assertSame('partially_paid', $targetAfterApplication->status);
        $this->assertSame('1.0000', Decimal::subtract(
            Decimal::subtract((string) $targetAfterApplication->total_amount, (string) $targetAfterApplication->received_amount),
            (string) $targetAfterApplication->credited_amount,
        ));

        $accounts = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('code', ['1100', '2200'])
            ->pluck('id', 'code');
        $applicationLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $application->journal_entry_id)
            ->get()
            ->keyBy('chart_account_id');
        $liabilityLine = $applicationLines->get((int) $accounts['2200']);
        $targetReceivableLine = $applicationLines->get((int) $accounts['1100']);
        $this->assertSame('debit', $liabilityLine->side);
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $liabilityLine->amount));
        $this->assertSame('credit', $targetReceivableLine->side);
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $targetReceivableLine->amount));
        $this->assertTrue(AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.receivable.credit_note.applied')
            ->where('subject_id', $applicationId)
            ->exists());

        $afterApplicationPage = $documents->receivablePageData((int) $workspace->getKey(), $owner);
        $targetAfterCard = collect($afterApplicationPage['receivables'])->firstWhere('id', (int) $targetReceivable->id);
        $this->assertCount(0, $targetAfterCard['availableCredits']);
        $sourceAfterCard = collect($afterApplicationPage['receivables'])->firstWhere('id', (int) $receivable->id);
        $this->assertCount(1, $sourceAfterCard['creditNotes']);
        $this->assertSame('0.0000', $sourceAfterCard['creditNotes'][0]['availableCustomerCreditAmount']);
        $this->assertSame('EUR', $sourceAfterCard['creditNotes'][0]['refundAccountCurrency']);
        $this->assertSame('1.0000', $sourceAfterCard['creditNotes'][0]['refundAccountAmount']);
        $this->assertCount(1, $sourceAfterCard['creditNotes'][0]['applications']);
        $this->assertSame(
            (string) $targetReceivable->document_number,
            $sourceAfterCard['creditNotes'][0]['applications'][0]['targetReceivableNumber'],
        );

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            try {
                DB::table('financial_receivable_credit_note_applications')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $applicationId)
                    ->update(['reason' => 'تغییر غیرمجاز تهاتر']);
                $this->fail('Customer credit application evidence must reject updates.');
            } catch (QueryException) {
                // Immutable accounting evidence is protected by database triggers.
            }

            try {
                DB::table('financial_receivable_credit_note_applications')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $applicationId)
                    ->delete();
                $this->fail('Customer credit application evidence must reject deletes.');
            } catch (QueryException) {
                // Immutable accounting evidence is protected by database triggers.
            }
        }

        try {
            (require database_path('migrations/2026_12_23_000500_create_financial_receivable_credit_note_applications.php'))->down();
            $this->fail('A migration rollback must not delete customer credit application evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable accounting evidence', $exception->getMessage());
        }

        $this->assertDatabaseHas('financial_receivable_credit_note_applications', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $applicationId,
        ]);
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

    public function test_purchase_return_rejects_mixed_cash_refund_and_supplier_credit_before_stock_changes(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تفکیک تسویه مرجوعی خرید');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'PURCHASE-RETURN-SETTLEMENT-CHOICE-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'PURCHASE-RETURN-SETTLEMENT-CHOICE-WH');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده انتخاب تسویه',
            'type' => 'supplier',
        ]);
        $purchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'purchase-return-settlement-choice-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '3.0000',
            ]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => 'purchase-return-settlement-choice-receipt',
            'items' => [['order_item_id' => $itemId, 'quantity' => '2.0000']],
        ]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق انتخاب تسویه مرجوعی',
            'type' => 'cash',
            'currency' => 'USD',
        ]);

        try {
            $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, [
                'idempotency_key' => 'purchase-return-account-without-amount-0001',
                'reason' => 'حساب بازپرداخت بدون مبلغ',
                'financial_account_id' => $account->getKey(),
                'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
            ]);
            $this->fail('A cash refund account must not be accepted without a refund amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('refund_amount', $exception->errors());
        }

        try {
            $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, [
                'idempotency_key' => 'purchase-return-amount-without-account-0001',
                'reason' => 'مبلغ بازپرداخت بدون حساب',
                'refund_amount' => '3.0000',
                'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
            ]);
            $this->fail('A cash refund amount must not be accepted without a receiving account.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('financial_account_id', $exception->errors());
        }

        $this->assertSame(0, DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->count());
        $this->assertDatabaseHas('operations_purchase_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'purchase_order_id' => $purchaseId,
            'id' => $itemId,
            'returned_quantity' => '0.0000',
        ]);

        try {
            $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, [
                'idempotency_key' => 'purchase-return-mixed-settlement-0001',
                'reason' => 'مرجوعی با انتخاب تسویه ناسازگار',
                'refund_amount' => '3.0000',
                'financial_account_id' => $account->getKey(),
                'supplier_credit_note_payable_id' => 999999,
                'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
            ]);
            $this->fail('A purchase return must not post both a cash refund and a supplier credit note.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('supplier_credit_note_payable_id', $exception->errors());
        }

        $this->assertDatabaseMissing('operations_purchase_returns', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'purchase_order_id' => $purchaseId,
            'idempotency_key' => 'purchase-return-mixed-settlement-0001',
        ]);
        $this->assertDatabaseHas('operations_purchase_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'purchase_order_id' => $purchaseId,
            'id' => $itemId,
            'returned_quantity' => '0.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
        ]);
        $this->assertDatabaseMissing('financial_payable_credit_notes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
    }

    public function test_purchase_return_idempotency_replays_once_and_rejects_changed_financial_payload(): void
    {
        [$owner, $tenant, $workspace] = $this->business('شناسه یکتای مرجوعی خرید');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'PURCHASE-RETURN-IDEMPOTENCY-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'PURCHASE-RETURN-IDEMPOTENCY-WH');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده مرجوعی یکتا',
            'type' => 'supplier',
        ]);
        $purchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'purchase-return-idempotency-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => 'purchase-return-idempotency-receipt',
            'items' => [['order_item_id' => $itemId, 'quantity' => '2.0000']],
        ]);

        // A second receipt changes the moving weighted-average cost from 2.00 to 3.00.
        $revaluationPurchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'purchase-return-wac-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $revaluationItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $revaluationPurchaseId)
            ->value('id');
        $operations->receivePurchase($workspace->getKey(), $revaluationPurchaseId, $owner, [
            'idempotency_key' => 'purchase-return-wac-receipt',
            'items' => [['order_item_id' => $revaluationItemId, 'quantity' => '2.0000']],
        ]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'بانک بازپرداخت تأمین‌کننده',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $payload = [
            'idempotency_key' => 'purchase-return-idempotency-0001',
            'reason' => 'بازگشت یک قلم به تأمین‌کننده',
            'refund_amount' => '2.0000',
            'financial_account_id' => $account->getKey(),
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ];

        // Keep the subscription active during the historical posting window;
        // its start timestamp must precede the frozen clock used below.
        $tenant->subscription()->firstOrFail()->update(['starts_at' => now()->subDays(2)]);

        // Post the original bank refund in the prior open period. The later
        // compensation is deliberately posted today, after that period is closed.
        Carbon::setTestNow(now()->subDay());
        try {
            $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, $payload);
            $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, $payload);
        } finally {
            Carbon::setTestNow();
        }

        $return = DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->where('idempotency_key', $payload['idempotency_key'])
            ->firstOrFail();

        $this->assertNotNull($return->request_payload_hash);
        $this->assertNotNull($return->ledger_entry_id);
        $this->assertSame(1, DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->count());
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $itemId)
            ->value('returned_quantity')));
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity')));
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'purchase_return')
            ->where('reference_id', $return->id)
            ->count());

        $purchaseReturnMovement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'purchase_return')
            ->where('reference_id', $return->id)
            ->firstOrFail();
        $this->assertSame(
            '3.0000',
            Decimal::add('0.0000', (string) $purchaseReturnMovement->total_cost),
        );

        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $return->ledger_entry_id)
            ->count());

        $refundEvidence = DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $return->id)
            ->firstOrFail();
        $this->assertSame((int) $account->getKey(), (int) $refundEvidence->financial_account_id);
        $this->assertSame((int) $return->ledger_entry_id, (int) $refundEvidence->journal_entry_id);
        $this->assertSame('USD', strtoupper((string) $refundEvidence->currency));
        $this->assertSame('USD', strtoupper((string) $refundEvidence->account_currency));
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $refundEvidence->amount));
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $refundEvidence->base_amount));
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) $refundEvidence->inventory_cost));
        $this->assertSame('-1.0000', Decimal::add('0.0000', (string) $refundEvidence->purchase_price_variance));
        $this->assertSame(1, DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $return->id)
            ->count());

        $journalEntry = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $return->ledger_entry_id)
            ->firstOrFail();
        $this->assertSame('journal', $journalEntry->type);

        $cashChartAccountId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->value('id');
        $inventoryChartAccountId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', '1200')
            ->value('id');
        $varianceChartAccountId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', '5200')
            ->value('id');

        $cashLine = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $return->ledger_entry_id)
            ->where('chart_account_id', $cashChartAccountId)
            ->first();
        $inventoryLine = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $return->ledger_entry_id)
            ->where('chart_account_id', $inventoryChartAccountId)
            ->first();
        $varianceLine = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $return->ledger_entry_id)
            ->where('chart_account_id', $varianceChartAccountId)
            ->first();

        $this->assertSame('debit', $cashLine->side);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $cashLine->amount));
        $this->assertSame('credit', $inventoryLine->side);
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) $inventoryLine->amount));
        $this->assertSame('debit', $varianceLine->side);
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $varianceLine->amount));

        $this->assertSame(0, DB::table('ledger_lines as lines')
            ->join('financial_chart_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'lines.chart_account_id')
                    ->on('accounts.tenant_id', '=', 'lines.tenant_id')
                    ->on('accounts.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->where('lines.ledger_entry_id', $return->ledger_entry_id)
            ->where('accounts.code', '4000')
            ->count());

        $purchaseReturnAudit = AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.purchase.returned')
            ->firstOrFail();
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $purchaseReturnAudit->metadata['return_amount']));
        $this->assertSame('USD', $purchaseReturnAudit->metadata['currency']);
        $this->assertSame(1, $purchaseReturnAudit->metadata['item_count']);
        $this->assertTrue($purchaseReturnAudit->metadata['has_financial_entry']);
        $this->assertSame((int) $return->ledger_entry_id, (int) $purchaseReturnAudit->metadata['financial_entry_id']);
        $this->assertSame(1, AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.purchase.returned')
            ->count());

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = Carbon::parse((string) $refundEvidence->created_at, 'UTC')
            ->setTimezone($timezone)
            ->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',2.0100,USD,بازپرداخت تأمین‌کننده مبلغ نامنطبق,PURCHASE-RETURN-REFUND-INVALID',
            $bankDate.',2.0000,USD,بازپرداخت تأمین‌کننده,PURCHASE-RETURN-REFUND-VALID',
        ]);
        $bankImport = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('purchase-return-refund.csv', $bankCsv),
            (int) $account->getKey(),
        );
        $bankRows = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $bankImport['importId'])
            ->get()
            ->keyBy('description');
        $invalidRefundRow = $bankRows->get('بازپرداخت تأمین‌کننده مبلغ نامنطبق');
        $validRefundRow = $bankRows->get('بازپرداخت تأمین‌کننده');
        $this->assertNotNull($invalidRefundRow);
        $this->assertNotNull($validRefundRow);

        try {
            app(FinancialDocumentService::class)->matchBankTransaction(
                (int) $workspace->getKey(),
                (int) $invalidRefundRow->id,
                (int) $refundEvidence->journal_entry_id,
                $owner,
            );
            $this->fail('A supplier refund must reject a statement deposit with a different amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('journal_entry_id', $exception->errors());
        }

        app(FinancialDocumentService::class)->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $validRefundRow->id,
            (int) $refundEvidence->journal_entry_id,
            $owner,
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $validRefundRow->id,
            'status' => 'matched',
            'matched_ledger_entry_id' => $refundEvidence->journal_entry_id,
        ]);

        $analytics = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
        );
        $bankBalance = collect($analytics['bankBalances'])
            ->firstWhere('accountId', (int) $account->getKey());
        $this->assertNotNull($bankBalance);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $bankBalance['balance']));

        $reconciliationRunId = app(FinancialDocumentService::class)->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->getKey(),
                'period_start' => $bankDate,
                'period_end' => $bankDate,
                'opening_statement_balance' => '0.0000',
                'closing_statement_balance' => '4.0100',
                'discrepancy_reason' => 'یک واریز نامنطبق عمداً برای بررسی تطبیق باقی مانده است.',
                'idempotency_key' => 'supplier-return-refund-reconciliation-0001',
            ],
        );
        $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reconciliationRunId,
            'ledger_balance' => '2.0000',
            'unmatched_count' => 1,
            'status' => 'closed_with_discrepancy',
        ]);

        try {
            $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, [
                ...$payload,
                'refund_amount' => '1.0000',
            ]);
            $this->fail('Reusing a purchase-return key with a changed refund amount must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame(1, DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->count());
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $itemId)
            ->value('returned_quantity')));
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('quantity')));
        $this->assertSame(1, AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.purchase.returned')
            ->count());

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            try {
                DB::table('financial_purchase_return_refunds')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $refundEvidence->id)
                    ->update(['amount' => '2.5000']);
                $this->fail('Purchase-return refund evidence must reject updates.');
            } catch (QueryException) {
                // Immutable accounting evidence is protected by database triggers.
            }

            try {
                DB::table('financial_purchase_return_refunds')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $refundEvidence->id)
                    ->delete();
                $this->fail('Purchase-return refund evidence must reject deletes.');
            } catch (QueryException) {
                // Immutable accounting evidence is protected by database triggers.
            }
        }

        try {
            (require database_path('migrations/2026_12_23_000900_create_financial_purchase_return_refunds.php'))->down();
            $this->fail('The purchase-return refund migration must retain immutable evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable accounting state', $exception->getMessage());
        }

        $refundEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $refundEvidence->journal_entry_id)
            ->firstOrFail();
        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $refundEntry,
                $owner,
                'تلاش برای برگشت عمومی بازپرداخت مرجوعی خرید',
            );
            $this->fail('A purchase-return refund must be reversed only through its specialized workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $refundEvidence->journal_entry_id,
        ]);

        $reversalPayload = [
            'reason' => 'اصلاح بازپرداخت نقدی ثبت‌شده',
            'idempotency_key' => 'purchase-refund-reversal-0001',
        ];
        $documents = app(FinancialDocumentService::class);
        $reversalId = $documents->reversePurchaseReturnCashRefund(
            (int) $workspace->getKey(),
            $purchaseId,
            (int) $return->id,
            $owner,
            $reversalPayload,
        );
        $this->assertSame($reversalId, $documents->reversePurchaseReturnCashRefund(
            (int) $workspace->getKey(),
            $purchaseId,
            (int) $return->id,
            $owner,
            $reversalPayload,
        ));

        $reversalEvidence = DB::table('financial_purchase_return_refund_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('refund_id', $refundEvidence->id)
            ->firstOrFail();
        $this->assertSame($reversalId, (int) $reversalEvidence->reversal_journal_entry_id);
        $this->assertSame((int) $refundEvidence->journal_entry_id, (int) $reversalEvidence->original_journal_entry_id);

        $originalLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $refundEvidence->journal_entry_id)
            ->orderBy('line_number')
            ->get();
        $reversalLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $reversalId)
            ->orderBy('line_number')
            ->get();
        $this->assertCount($originalLines->count(), $reversalLines);
        foreach ($originalLines as $index => $line) {
            $this->assertSame(
                $line->side === 'debit' ? 'credit' : 'debit',
                $reversalLines[$index]->side,
            );
            $this->assertSame(
                Decimal::add('0.0000', (string) $line->amount),
                Decimal::add('0.0000', (string) $reversalLines[$index]->amount),
            );
            $this->assertSame((int) $line->chart_account_id, (int) $reversalLines[$index]->chart_account_id);
        }

        try {
            $documents->reversePurchaseReturnCashRefund(
                (int) $workspace->getKey(),
                $purchaseId,
                (int) $return->id,
                $owner,
                ['reason' => 'درخواست متفاوت برای همان بازپرداخت', 'idempotency_key' => 'purchase-refund-reversal-0002'],
            );
            $this->fail('A purchase-return cash refund may only have one compensation event.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        try {
            $documents->reversePurchaseReturnCashRefund(
                (int) $workspace->getKey(),
                $purchaseId,
                (int) $return->id,
                $owner,
                [
                    'reason' => $reversalPayload['reason'],
                    'idempotency_key' => 'purchase-refund-reversal-key-mismatch-0001',
                ],
            );
            $this->fail('A purchase-return refund replay must use the original idempotency key even when the payload is identical.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        // A legacy/corrupt evidence row can still have a valid FK while
        // pointing at the original journal instead of a real reversal journal.
        $secondReturnPayload = [
            'idempotency_key' => 'purchase-refund-second-return-0001',
            'reason' => 'مرجوعی دوم برای آزمون شواهد برگشت',
            'refund_amount' => '1.0000',
            'financial_account_id' => $account->getKey(),
            'items' => [['order_item_id' => $itemId, 'quantity' => '0.5000']],
        ];
        $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, $secondReturnPayload);
        $secondReturn = DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->where('idempotency_key', $secondReturnPayload['idempotency_key'])
            ->firstOrFail();
        $secondRefund = DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $secondReturn->id)
            ->firstOrFail();
        $secondReason = 'آزمون رد سند اصلی به‌جای سند برگشت';
        $secondReversalKey = 'purchase-refund-corrupt-reversal-0001';
        $secondPayloadHash = hash('sha256', json_encode([
            'purchase_order_id' => $purchaseId,
            'purchase_return_id' => (int) $secondReturn->id,
            'refund_id' => (int) $secondRefund->id,
            'reason' => $secondReason,
            'actor_id' => (int) $owner->getKey(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        DB::table('financial_purchase_return_refund_reversals')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondRefund->branch_id,
            'refund_id' => $secondRefund->id,
            'original_journal_entry_id' => $secondRefund->journal_entry_id,
            'reversal_journal_entry_id' => $secondRefund->journal_entry_id,
            'idempotency_key' => $secondReversalKey,
            'payload_hash' => $secondPayloadHash,
            'reason' => $secondReason,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $ledgerCountBeforeCorruptReplay = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        try {
            $documents->reversePurchaseReturnCashRefund(
                (int) $workspace->getKey(),
                $purchaseId,
                (int) $secondReturn->id,
                $owner,
                ['reason' => $secondReason, 'idempotency_key' => $secondReversalKey],
            );
            $this->fail('A valid FK to the original journal must not pass as purchase-refund reversal proof.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('purchase_return_id', $exception->errors());
        }
        $this->assertSame($ledgerCountBeforeCorruptReplay, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        try {
            DB::table('financial_purchase_return_refund_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reversalEvidence->id)
                ->update(['reason' => 'tampered']);
            $this->fail('Purchase-return refund reversal evidence must be immutable.');
        } catch (QueryException $exception) {
            // Immutable evidence is enforced by the database, not only the service.
        }

        try {
            (require database_path('migrations/2026_12_24_000300_create_financial_purchase_return_refund_reversals.php'))->down();
            $this->fail('The purchase-return refund reversal migration must retain immutable evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable accounting state', $exception->getMessage());
        }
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

    public function test_cash_shift_rejects_negative_opening_and_closing_balances(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبارسنجی موجودی صندوق');

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق موجودی غیرمنفی',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $operations = app(SharedOperationsService::class);

        $foreignCurrencyCashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق با ارز غیرمبنا',
            'type' => 'cash',
            'currency' => 'EUR',
        ]);

        try {
            $operations->openShift($workspace->getKey(), $owner, [
                'financial_account_id' => $foreignCurrencyCashAccount->getKey(),
                'opening_amount' => '0.0000',
            ]);
            $this->fail('A cash shift must not mix a foreign-currency drawer into the base-currency ledger reconciliation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('financial_account_id', $exception->errors());
        }

        try {
            $operations->openShift($workspace->getKey(), $owner, [
                'financial_account_id' => $account->getKey(),
                'opening_amount' => '1.0010',
            ]);
            $this->fail('A cash shift opening count must not silently round beyond the organization currency precision.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('opening_amount', $exception->errors());
        }

        $this->assertDatabaseCount('operations_cash_shifts', 0);

        try {
            $operations->openShift($workspace->getKey(), $owner, [
                'financial_account_id' => $account->getKey(),
                'opening_amount' => '-1.0000',
            ]);
            $this->fail('A cash shift cannot start with a negative physical opening balance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('opening_amount', $exception->errors());
        }

        $this->assertDatabaseCount('operations_cash_shifts', 0);

        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '0.0000',
        ]);

        try {
            $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
                'closing_amount' => '-0.0100',
            ]);
            $this->fail('A physical cash count cannot be negative.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('closing_amount', $exception->errors());
        }

        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'status' => 'open',
            'closing_amount' => null,
        ]);

        $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
            'closing_amount' => '0.0000',
        ]);

        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'status' => 'closed',
            'opening_amount' => '0.0000',
            'expected_closing_amount' => '0.0000',
            'closing_amount' => '0.0000',
            'closing_difference_amount' => '0.0000',
            'closing_currency' => 'USD',
        ]);
    }

    public function test_open_cash_shift_rejects_mutation_of_its_opening_evidence(): void
    {
        [$owner, $tenant, $workspace] = $this->business('حفاظت snapshot آغاز شیفت صندوق');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق اصلی snapshot',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $otherAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق جایگزین غیرمجاز',
            'type' => 'cash',
            'currency' => 'USD',
        ]);

        $operations = app(SharedOperationsService::class);
        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '5.0000',
        ]);

        try {
            DB::table('operations_cash_shifts')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => null,
                'financial_account_id' => $otherAccount->getKey(),
                'opened_by' => $owner->getKey(),
                'closed_by' => $owner->getKey(),
                'opening_amount' => '1.0000',
                'closing_amount' => '1.0000',
                'closing_currency' => 'USD',
                'expected_closing_amount' => '1.0000',
                'closing_difference_amount' => '0.0000',
                'discrepancy_reason' => null,
                'status' => 'closed',
                'opened_at' => now()->subMinute(),
                'closed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A cash shift must be opened first; a direct insert cannot forge a closed reconciliation snapshot.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'cash shifts must start as an open non-negative snapshot without closing evidence',
                strtolower($exception->getMessage()),
            );
        }

        foreach ([
            ['opening_amount' => '99.0000'],
            ['financial_account_id' => $otherAccount->getKey()],
            ['opened_at' => now()->addMinute()],
            ['status' => 'closed'],
        ] as $mutation) {
            try {
                DB::table('operations_cash_shifts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $shiftId)
                    ->update($mutation);
                $this->fail('An open cash shift must not allow direct edits to opening evidence or an incomplete direct close.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'open cash shift can only be closed without changing its opening evidence',
                    strtolower($exception->getMessage()),
                );
            }
        }

        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '5.0000',
            'status' => 'open',
            'closing_amount' => null,
            'closed_at' => null,
        ]);

        $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
            'closing_amount' => '5.0000',
        ]);

        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '5.0000',
            'status' => 'closed',
            'expected_closing_amount' => '5.0000',
            'closing_amount' => '5.0000',
            'closing_difference_amount' => '0.0000',
        ]);
    }

    public function test_cash_movement_rejects_foreign_currency_and_excess_precision(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبارسنجی ارز گردش صندوق');

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق کنترل دقت گردش',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد کنترل دقت',
        );

        $operations = app(SharedOperationsService::class);
        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '0.0000',
        ]);

        foreach ([
            [
                'amount' => '1.0000',
                'currency' => 'EUR',
                'idempotency_key' => 'cash-foreign-currency-0001',
                'expected_field' => 'currency',
            ],
            [
                'amount' => '1.0010',
                'currency' => 'USD',
                'idempotency_key' => 'cash-excess-precision-0001',
                'expected_field' => 'amount',
            ],
        ] as $invalidMovement) {
            try {
                $operations->cashMovement($workspace->getKey(), $shiftId, $owner, [
                    'direction' => 'in',
                    'amount' => $invalidMovement['amount'],
                    'currency' => $invalidMovement['currency'],
                    'category_id' => $income->getKey(),
                    'reason' => 'آزمون عدم گردکردن خودکار صندوق',
                    'idempotency_key' => $invalidMovement['idempotency_key'],
                ]);
                $this->fail('Cash movement must reject a foreign currency or a value beyond the configured currency precision.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($invalidMovement['expected_field'], $exception->errors());
            }
        }

        $this->assertDatabaseCount('operations_cash_movements', 0);
        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'status' => 'open',
            'opening_amount' => '0.0000',
        ]);

        $operations->cashMovement($workspace->getKey(), $shiftId, $owner, [
            'direction' => 'in',
            'amount' => '1.0000',
            'currency' => 'USD',
            'category_id' => $income->getKey(),
            'reason' => 'دریافت معتبر صندوق',
            'idempotency_key' => 'cash-valid-precision-0001',
        ]);
        $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
            'closing_amount' => '1.0000',
        ]);

        $this->assertDatabaseCount('operations_cash_movements', 1);
        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'status' => 'closed',
            'expected_closing_amount' => '1.0000',
            'closing_amount' => '1.0000',
            'closing_difference_amount' => '0.0000',
            'closing_currency' => 'USD',
        ]);
    }

    public function test_open_cash_shift_prevents_rollback_of_history_guards(): void
    {
        [$owner, $tenant, $workspace] = $this->business('حفظ شیفت باز هنگام rollback');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق شیفت باز',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $shiftId = app(SharedOperationsService::class)->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '0.0000',
        ]);

        try {
            (require database_path('migrations/2026_12_26_000200_enforce_cash_shift_immutable_evidence.php'))->down();
            $this->fail('An open cash shift must retain the cash-shift history guard.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('retained operational history', $exception->getMessage());
        }

        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'status' => 'open',
        ]);
    }

    public function test_cash_movements_and_closed_shift_snapshots_are_immutable_evidence(): void
    {
        [$owner, $tenant, $workspace] = $this->business('شواهد تغییرناپذیر شیفت صندوق');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق شواهد تغییرناپذیر',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'دریافت شیفت تغییرناپذیر',
        );

        $operations = app(SharedOperationsService::class);
        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '10.0000',
        ]);
        $operations->cashMovement($workspace->getKey(), $shiftId, $owner, [
            'direction' => 'in',
            'amount' => '5.0000',
            'currency' => 'USD',
            'category_id' => $category->getKey(),
            'reason' => 'دریافت ثبت‌شده شیفت',
            'idempotency_key' => 'cash-shift-immutable-movement-0001',
        ]);
        $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
            'closing_amount' => '15.0000',
        ]);

        $movement = DB::table('operations_cash_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('shift_id', $shiftId)
            ->firstOrFail();

        try {
            DB::table('operations_cash_movements')
                ->where('id', $movement->id)
                ->update(['amount' => '99.0000']);
            $this->fail('Cash movement evidence must reject updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('operations_cash_movements', [
                'id' => $movement->id,
                'amount' => '5.0000',
            ]);
        }

        try {
            DB::table('operations_cash_movements')
                ->where('id', $movement->id)
                ->delete();
            $this->fail('Cash movement evidence must reject deletes.');
        } catch (QueryException) {
            $this->assertDatabaseHas('operations_cash_movements', ['id' => $movement->id]);
        }

        try {
            DB::table('operations_cash_shifts')
                ->where('id', $shiftId)
                ->update(['closing_amount' => '99.0000']);
            $this->fail('Closed cash shift reconciliation snapshots must reject updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('operations_cash_shifts', [
                'id' => $shiftId,
                'status' => 'closed',
                'opening_amount' => '10.0000',
                'closing_amount' => '15.0000',
                'expected_closing_amount' => '15.0000',
            ]);
        }

        try {
            DB::table('operations_cash_shifts')
                ->where('id', $shiftId)
                ->delete();
            $this->fail('Cash shift history must reject deletes.');
        } catch (QueryException) {
            $this->assertDatabaseHas('operations_cash_shifts', [
                'id' => $shiftId,
                'status' => 'closed',
            ]);
        }

        try {
            (require database_path('migrations/2026_12_26_000200_enforce_cash_shift_immutable_evidence.php'))->down();
            $this->fail('Cash shift evidence must prevent rollback of its immutability guard.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('retained operational history', $exception->getMessage());
        }
    }

    public function test_cash_shift_close_reconciles_direct_movements_and_advanced_journals(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق کامل شیفت صندوق');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق تطبیق دفترکل',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد شیفت',
        );
        $expense = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه شیفت',
        );

        $operations = app(SharedOperationsService::class);
        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '0.0000',
        ]);

        $cashIncomeMovement = [
            'direction' => 'in',
            'amount' => '10.0000',
            'currency' => 'USD',
            'category_id' => $income->getKey(),
            'reason' => 'دریافت نقدی شیفت',
            'idempotency_key' => 'cash-shift-reconcile-in-0001',
        ];
        $operations->cashMovement($workspace->getKey(), $shiftId, $owner, $cashIncomeMovement);
        $ledgerCountAfterCashIncome = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $operations->cashMovement($workspace->getKey(), $shiftId, $owner, $cashIncomeMovement);
        $this->assertSame($ledgerCountAfterCashIncome, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(1, DB::table('operations_cash_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'cash-shift-reconcile-in-0001')
            ->count());

        try {
            $operations->cashMovement($workspace->getKey(), $shiftId, $owner, [
                ...$cashIncomeMovement,
                'amount' => '11.0000',
            ]);
            $this->fail('A cash movement idempotency key cannot be reused with a different payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $operations->cashMovement($workspace->getKey(), $shiftId, $owner, [
            'direction' => 'out',
            'amount' => '3.0000',
            'currency' => 'USD',
            'category_id' => $expense->getKey(),
            'reason' => 'پرداخت نقدی شیفت',
            'idempotency_key' => 'cash-shift-reconcile-out-0001',
        ]);

        app(ChartOfAccounts::class)->ensure($workspace, $owner);
        $cashChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->firstOrFail();
        $incomeChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_category_id', $income->getKey())
            ->firstOrFail();
        $expenseChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_category_id', $expense->getKey())
            ->firstOrFail();

        $journal = app(PostFinancialJournalEntry::class);
        $journal->execute($workspace, $owner, [
            'currency' => 'USD',
            'description' => 'افزایش موجودی از ژورنال',
            'idempotency_key' => 'cash-shift-journal-in-0001',
            'lines' => [
                ['chart_account_id' => $cashChart->id, 'side' => 'debit', 'amount' => '8.0000'],
                ['chart_account_id' => $incomeChart->id, 'side' => 'credit', 'amount' => '8.0000'],
            ],
        ]);
        $journal->execute($workspace, $owner, [
            'currency' => 'USD',
            'description' => 'کاهش موجودی از ژورنال',
            'idempotency_key' => 'cash-shift-journal-out-0001',
            'lines' => [
                ['chart_account_id' => $expenseChart->id, 'side' => 'debit', 'amount' => '2.0000'],
                ['chart_account_id' => $cashChart->id, 'side' => 'credit', 'amount' => '2.0000'],
            ],
        ]);
        $journal->execute($workspace, $owner, [
            'currency' => 'USD',
            'description' => 'افزایش اعشاری اول',
            'idempotency_key' => 'cash-shift-journal-fractional-in-0001',
            'lines' => [
                ['chart_account_id' => $cashChart->id, 'side' => 'debit', 'amount' => '0.1000'],
                ['chart_account_id' => $incomeChart->id, 'side' => 'credit', 'amount' => '0.1000'],
            ],
        ]);
        $journal->execute($workspace, $owner, [
            'currency' => 'USD',
            'description' => 'افزایش اعشاری دوم',
            'idempotency_key' => 'cash-shift-journal-fractional-in-0002',
            'lines' => [
                ['chart_account_id' => $cashChart->id, 'side' => 'debit', 'amount' => '0.2000'],
                ['chart_account_id' => $incomeChart->id, 'side' => 'credit', 'amount' => '0.2000'],
            ],
        ]);

        // Expected ledger cash balance is 10 - 3 + 8 - 2 + 0.1 + 0.2 = 13.3.
        try {
            $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
                'closing_amount' => '12.0000',
            ]);
            $this->fail('A cash discrepancy must require an explanation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('discrepancy_reason', $exception->errors());
        }

        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'status' => 'open',
            'closing_amount' => null,
        ]);

        $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
            'closing_amount' => '12.0000',
            'discrepancy_reason' => 'مغایرت در شمارش صندوق',
        ]);

        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'status' => 'closed',
            'opening_amount' => '0.0000',
            'expected_closing_amount' => '13.3000',
            'closing_amount' => '12.0000',
            'closing_difference_amount' => '-1.3000',
            'closing_currency' => 'USD',
            'discrepancy_reason' => 'مغایرت در شمارش صندوق',
        ]);
        $this->assertSame(1, AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'operations.cash_shift.closed')
            ->where('subject_id', $shiftId)
            ->count());
    }

    public function test_cash_movement_idempotency_prevents_duplicate_ledger_entries(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);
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
        $service->cashMovement($workspace->id, $shiftId, $owner, $movement);

        $cashMovement = DB::table('operations_cash_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('shift_id', $shiftId)
            ->firstOrFail();
        $cashMovementEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $cashMovement->ledger_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $cashMovementEntry,
                $owner,
                'تلاش برای برگشت عمومی گردش صندوق',
            );
            $this->fail('A cash-shift movement journal must not be reversed without its cash subledger workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $cashMovementEntry->getKey(),
        ]);

        try {
            $service->cashMovement($workspace->id, $shiftId, $owner, [
                ...$movement,
                'amount' => '11.0000',
            ]);
            $this->fail('A cash movement idempotency key cannot be reused with a different payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $service->closeShift($workspace->id, $shiftId, $owner, [
            'closing_amount' => '10.0000',
        ]);
        DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $account->getKey())
            ->update(['is_active' => false]);

        // Exact retries are no-ops even after the shift is closed and the
        // account is later disabled; no new movement is permitted.
        $service->cashMovement($workspace->id, $shiftId, $owner, $movement);

        try {
            $service->cashMovement($workspace->id, $shiftId, $owner, [
                ...$movement,
                'idempotency_key' => 'cash-movement-new-after-close',
            ]);
            $this->fail('A new cash movement must not be accepted after shift close/account deactivation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shift', $exception->errors());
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
        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.1000',
            'effective_on' => now('UTC')->toDateString(),
            'source' => 'manual',
        ]);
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
        try {
            app(SharedOperationsService::class)->postSale($workspace->id, $order, $owner, [
                'payment_amount' => '4.0000',
                'financial_account_id' => $account->id,
                'exchange_rate' => '1.1200',
            ]);
            $this->fail('A caller must not override the Workspace effective-dated FX rate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('exchange_rate', $exception->errors());
        }

        $this->assertDatabaseHas('operations_sales_orders', [
            'id' => $order,
            'status' => 'draft',
            'ledger_entry_id' => null,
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
        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.1000',
            'effective_on' => now((string) DB::table('organizations')->where('workspace_id', $workspace->id)->value('timezone'))->toDateString(),
            'source' => 'manual',
        ]);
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

    public function test_receivable_payment_supports_a_third_account_currency_and_bank_reconciliation(): void
    {
        config(['app.timezone' => 'UTC']);
        [$owner, $tenant, $workspace] = $this->business('تسویه با ارز سوم');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'timezone' => 'UTC']);

        $this->recordExchangeRateForToday($workspace, $owner, 'EUR', '1.1000');
        $this->recordExchangeRateForToday($workspace, $owner, 'JPY', '0.0100');

        $product = $this->product($owner, $workspace, 'THIRD-CURRENCY-SKU');
        $warehouse = $this->warehouse($owner, $workspace, 'THIRD-CURRENCY-WH');
        $party = app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چندارزی',
            'type' => 'customer',
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب ین',
            'type' => 'bank',
            'currency' => 'JPY',
        ]);

        app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'third-currency-stock-0001',
        ]);
        $saleId = app(SharedOperationsService::class)->createSale($workspace->getKey(), $owner, [
            'party_id' => $party,
            'warehouse_id' => $warehouse,
            'currency' => 'EUR',
            'idempotency_key' => 'third-currency-sale-0001',
            'items' => [[
                'product_id' => $product,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        app(SharedOperationsService::class)->postSale($workspace->getKey(), $saleId, $owner, [
            'exchange_rate' => '1.1000',
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();

        try {
            app(FinancialDocumentService::class)->receiveReceivable($workspace->getKey(), (int) $receivable->id, $owner, [
                'amount' => '4.0000',
                'financial_account_id' => $account->getKey(),
                'exchange_rate' => '1.1000',
                'idempotency_key' => 'third-currency-missing-fx-0001',
            ]);
            $this->fail('A third-currency account requires an explicit account amount and account-to-base rate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('account_amount', $exception->errors());
        }

        $paymentId = app(FinancialDocumentService::class)->receiveReceivable($workspace->getKey(), (int) $receivable->id, $owner, [
            'amount' => '4.0000',
            'financial_account_id' => $account->getKey(),
            'exchange_rate' => '1.1000',
            'account_amount' => '440',
            'account_exchange_rate' => '0.0100',
            'idempotency_key' => 'third-currency-receive-0001',
        ]);

        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $this->assertSame('EUR', $payment->currency);
        $this->assertSame('JPY', $payment->account_currency);
        $this->assertSame('440.0000', Decimal::add('0', (string) $payment->account_amount));
        $this->assertSame('0.0100', Decimal::add('0', (string) $payment->account_exchange_rate));
        $this->assertSame('4.4000', Decimal::add('0', (string) $payment->base_amount));
        $this->assertDatabaseHas('financial_receivables', [
            'id' => $receivable->id,
            'received_amount' => '4.0000',
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $payment->journal_entry_id,
            'currency' => 'USD',
            'amount' => '4.4000',
        ]);

        $date = now('UTC')->toDateString();
        $file = UploadedFile::fake()->createWithContent(
            'third-currency-bank.csv',
            "date,amount,currency\n".$date.",440,JPY\n",
        );
        $import = app(FinancialDocumentService::class)->importBankCsv(
            $workspace->getKey(),
            $owner,
            $file,
            $account->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->value('id');

        app(FinancialDocumentService::class)->matchBankTransaction(
            $workspace->getKey(),
            $bankTransactionId,
            (int) $payment->journal_entry_id,
            $owner,
        );

        $this->assertSame(1, $import['imported']);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => $payment->journal_entry_id,
        ]);
    }

    public function test_payable_payment_supports_a_third_account_currency_and_bank_reconciliation(): void
    {
        config(['app.timezone' => 'UTC']);
        [$owner, $tenant, $workspace] = $this->business('پرداختنی با ارز سوم');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'timezone' => 'UTC']);

        $this->recordExchangeRateForToday($workspace, $owner, 'JPY', '0.0100');

        $product = $this->product($owner, $workspace, 'THIRD-CURRENCY-PAYABLE-SKU');
        $warehouse = $this->warehouse($owner, $workspace, 'THIRD-CURRENCY-PAYABLE-WH');
        $supplierId = app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده چندارزی',
            'type' => 'supplier',
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت ین',
            'type' => 'bank',
            'currency' => 'JPY',
        ]);

        $purchaseOrderId = app(SharedOperationsService::class)->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouse,
            'currency' => 'USD',
            'idempotency_key' => 'third-currency-payable-order-01',
            'items' => [[
                'product_id' => $product,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        app(SharedOperationsService::class)->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'third-currency-payable-receipt-01',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->firstOrFail();
        $this->assertSame('draft', $payable->status);

        $postingEntryId = app(FinancialDocumentService::class)->postPayable(
            $workspace->getKey(),
            (int) $payable->id,
            $owner,
            ['exchange_rate' => '1.0000'],
        );
        $this->assertGreaterThan(0, $postingEntryId);

        try {
            app(FinancialDocumentService::class)->payPayable($workspace->getKey(), (int) $payable->id, $owner, [
                'amount' => '4.0000',
                'financial_account_id' => $account->getKey(),
                'exchange_rate' => '1.0000',
                'idempotency_key' => 'third-currency-payable-missing-01',
            ]);
            $this->fail('A third-currency account requires an explicit account amount and account-to-base rate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('account_amount', $exception->errors());
        }

        $paymentId = app(FinancialDocumentService::class)->payPayable($workspace->getKey(), (int) $payable->id, $owner, [
            'amount' => '4.0000',
            'financial_account_id' => $account->getKey(),
            'exchange_rate' => '1.0000',
            'account_amount' => '400',
            'account_exchange_rate' => '0.0100',
            'idempotency_key' => 'third-currency-payable-paid-01',
        ]);
        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $this->assertSame('USD', $payment->currency);
        $this->assertSame('JPY', $payment->account_currency);
        $this->assertSame('400.0000', Decimal::add('0', (string) $payment->account_amount));
        $this->assertSame('0.0100', Decimal::add('0', (string) $payment->account_exchange_rate));
        $this->assertSame('4.0000', Decimal::add('0', (string) $payment->base_amount));
        $this->assertDatabaseHas('financial_payables', [
            'id' => $payable->id,
            'paid_amount' => '4.0000',
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $payment->journal_entry_id,
            'currency' => 'USD',
            'amount' => '4.0000',
        ]);

        $date = now('UTC')->toDateString();
        $file = UploadedFile::fake()->createWithContent(
            'third-currency-payable-bank.csv',
            "date,amount,currency\n".$date.",-400,JPY\n",
        );
        $import = app(FinancialDocumentService::class)->importBankCsv(
            $workspace->getKey(),
            $owner,
            $file,
            $account->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->value('id');

        app(FinancialDocumentService::class)->matchBankTransaction(
            $workspace->getKey(),
            $bankTransactionId,
            (int) $payment->journal_entry_id,
            $owner,
        );

        $this->assertSame(1, $import['imported']);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => $payment->journal_entry_id,
        ]);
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


    public function test_store_catalog_primary_and_variant_barcodes_reconcile_the_shared_registry(): void
    {
        [$owner, $tenant, $workspace] = $this->business('یکپارچگی رجیستری بارکد تنوع');
        $operations = app(SharedOperationsService::class);
        $catalog = app(StoreCatalogExtensionService::class);
        $baseProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'scanner-store-registry-base',
            'name' => 'کالای پایه',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => 'STORE-BASE-PRIMARY-001',
        ]);

        $variantId = $catalog->createVariant($workspace->getKey(), $baseProductId, $owner, [
            'name' => 'قرمز',
            'barcode' => 'STORE-VARIANT-PRIMARY-001',
            'attributes' => ['color' => 'red'],
            'idempotency_key' => 'scanner-store-registry-variant',
        ]);

        $variantPrimary = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $variantId)
            ->where('value', 'STORE-VARIANT-PRIMARY-001')
            ->first();
        self::assertNotNull($variantPrimary);
        self::assertTrue((bool) $variantPrimary->is_primary);

        $catalog->updateVariant($workspace->getKey(), $variantId, $owner, 1, [
            'idempotency_key' => 'scanner-store-registry-variant-update',
            'name' => 'قرمز',
            'barcode' => 'STORE-VARIANT-PRIMARY-002',
            'attributes' => ['color' => 'red'],
        ]);

        $variantRows = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $variantId)
            ->get()
            ->keyBy('value');
        self::assertFalse((bool) $variantRows['STORE-VARIANT-PRIMARY-001']->is_primary);
        self::assertSame('active', $variantRows['STORE-VARIANT-PRIMARY-001']->status);
        self::assertTrue((bool) $variantRows['STORE-VARIANT-PRIMARY-002']->is_primary);

        $catalog->updateBaseProduct($workspace->getKey(), $baseProductId, $owner, 1, [
            'idempotency_key' => 'scanner-store-registry-base-update',
            'name' => 'کالای پایه',
            'sku' => (string) DB::table('operations_products')->where('id', $baseProductId)->value('sku'),
            'barcode' => 'STORE-BASE-PRIMARY-002',
            'unit' => 'عدد',
            'category_id' => null,
            'attributes' => [],
        ]);

        $baseRows = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $baseProductId)
            ->get()
            ->keyBy('value');
        self::assertFalse((bool) $baseRows['STORE-BASE-PRIMARY-001']->is_primary);
        self::assertTrue((bool) $baseRows['STORE-BASE-PRIMARY-002']->is_primary);
        self::assertSame(
            $variantId,
            $operations->resolveProductBarcode($workspace->getKey(), $owner, 'STORE-VARIANT-PRIMARY-002')['product']['id'],
        );
        self::assertSame(
            $baseProductId,
            $operations->resolveProductBarcode($workspace->getKey(), $owner, 'STORE-BASE-PRIMARY-002')['product']['id'],
        );

        try {
            $catalog->createVariant($workspace->getKey(), $baseProductId, $owner, [
                'name' => 'تنوع با شناسه تکراری',
                'barcode' => 'STORE-BASE-PRIMARY-001',
                'attributes' => ['color' => 'blue'],
                'idempotency_key' => 'scanner-store-registry-conflict',
            ]);
            self::fail('A Store variant must not claim a base product secondary barcode alias.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('barcode', $exception->errors());
        }
    }

    public function test_store_catalog_base_and_variant_barcodes_reject_supplemental_gs1_metadata(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبارسنجی بارکد تنوع فروشگاهی');
        $operations = app(SharedOperationsService::class);
        $catalog = app(StoreCatalogExtensionService::class);
        $baseProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'scanner-store-gs1-base-0001',
            'sku' => 'SCANNER-STORE-GS1-BASE',
            'name' => 'کالای پایه بارکددار',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);

        $supplementalValues = [
            '(01)00036000291452(10)LOT-42',
            '(01)00036000291452(17)251231',
            '(01)00036000291452(21)SERIAL-001',
        ];

        foreach ($supplementalValues as $index => $value) {
            try {
                $catalog->createVariant($workspace->getKey(), $baseProductId, $owner, [
                    'name' => 'تنوع غیرمجاز '.$index,
                    'barcode' => $value,
                    'attributes' => ['index' => (string) $index],
                    'idempotency_key' => 'scanner-store-variant-create-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                ]);
                $this->fail('A lot-, expiry- or serial-specific GS1 value cannot be a variant product barcode.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('barcode', $exception->errors());
            }
        }

        $variantId = $catalog->createVariant($workspace->getKey(), $baseProductId, $owner, [
            'name' => 'قرمز',
            'barcode' => null,
            'attributes' => ['color' => 'red'],
            'idempotency_key' => 'scanner-store-variant-create-valid-001',
        ]);

        foreach ($supplementalValues as $index => $value) {
            try {
                $catalog->updateBaseProduct($workspace->getKey(), $baseProductId, $owner, 1, [
                    'idempotency_key' => 'scanner-store-base-update-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'name' => 'کالای پایه بارکددار',
                    'sku' => 'SCANNER-STORE-GS1-BASE',
                    'barcode' => $value,
                    'unit' => 'عدد',
                    'category_id' => null,
                    'attributes' => [],
                ]);
                $this->fail('A lot-, expiry- or serial-specific GS1 value cannot replace the base product barcode.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('barcode', $exception->errors());
            }

            try {
                $catalog->updateVariant($workspace->getKey(), $variantId, $owner, 1, [
                    'idempotency_key' => 'scanner-store-variant-update-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'name' => 'قرمز',
                    'barcode' => $value,
                    'attributes' => ['color' => 'red'],
                ]);
                $this->fail('A lot-, expiry- or serial-specific GS1 value cannot replace the variant product barcode.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('barcode', $exception->errors());
            }
        }

        $this->assertDatabaseHas('operations_products', [
            'id' => $baseProductId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'barcode' => null,
        ]);
        $this->assertDatabaseHas('operations_products', [
            'id' => $variantId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'barcode' => null,
        ]);
    }

    public function test_purchase_return_supplier_credit_note_reduces_the_matching_payable_and_posts_wac_journal_once(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبار تأمین‌کننده مرجوعی خرید');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SUPPLIER-CREDIT-NOTE-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'SUPPLIER-CREDIT-NOTE-WH');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده اعتبار مرجوعی',
            'type' => 'supplier',
        ]);

        // A prior receipt at 6.00 plus this receipt at 4.00 creates a 5.00 WAC.
        $this->receiveValuedStock(
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            '2.0000',
            '6.0000',
            'supplier-credit-note-wac-seed',
        );

        $purchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'supplier-credit-note-purchase-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => 'supplier-credit-note-receipt-0001',
            'items' => [['order_item_id' => $itemId, 'quantity' => '2.0000']],
        ]);

        $documents = app(FinancialDocumentService::class);
        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');
        $this->assertGreaterThan(0, $payableId);
        $payableJournalId = $documents->postPayable($workspace->getKey(), $payableId, $owner, []);
        $payableEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($payableJournalId)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $payableEntry,
                $owner,
                'تلاش برای برگشت عمومی سند اصلی پرداختنی',
            );
            $this->fail('A payable invoice journal must not be reversed without its subledger workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $payableJournalId,
        ]);

        $eligiblePayables = $operations->pageData($workspace->getKey(), $owner, 'purchasing')['records']['supplierPayables'];
        $this->assertCount(1, $eligiblePayables);
        $this->assertSame($payableId, (int) $eligiblePayables->first()['id']);

        $payload = [
            'idempotency_key' => 'supplier-credit-note-return-0001',
            'reason' => 'بازگشت یک قلم به تأمین‌کننده',
            'supplier_credit_note_payable_id' => $payableId,
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ];

        $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, $payload);
        $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, $payload);

        $return = DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->where('idempotency_key', $payload['idempotency_key'])
            ->firstOrFail();
        $creditNote = DB::table('financial_payable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $return->id)
            ->firstOrFail();
        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->firstOrFail();

        $payablesPage = $documents->payablePageData($workspace->getKey(), $owner);
        $payableCard = collect($payablesPage['payables'])->firstWhere('id', $payableId);
        $this->assertNotNull($payableCard);
        $this->assertCount(1, $payableCard['creditNotes']);
        $this->assertSame((int) $creditNote->id, $payableCard['creditNotes'][0]['id']);
        $this->assertSame((int) $return->id, $payableCard['creditNotes'][0]['purchaseReturnId']);
        $this->assertSame('4.0000', $payableCard['creditNotes'][0]['amount']);
        $this->assertSame('5.0000', $payableCard['creditNotes'][0]['inventoryCost']);
        $this->assertSame('-1.0000', $payableCard['creditNotes'][0]['purchasePriceVariance']);
        $this->assertSame('8.0000', $payableCard['creditNotes'][0]['payableBalanceBefore']);
        $this->assertSame('4.0000', $payableCard['creditNotes'][0]['payableBalanceAfter']);
        $this->assertSame($payload['reason'], $payableCard['creditNotes'][0]['reason']);
        $this->assertSame((int) $creditNote->journal_entry_id, $payableCard['creditNotes'][0]['journalEntryId']);

        $this->assertSame($payableJournalId, (int) $payable->journal_entry_id);
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $creditNote->amount));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $creditNote->base_amount));
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $creditNote->inventory_cost));
        $this->assertSame('-1.0000', Decimal::add('0.0000', (string) $creditNote->purchase_price_variance));
        $this->assertSame('8.0000', Decimal::add('0.0000', (string) $creditNote->payable_balance_before));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $creditNote->payable_balance_after));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $payable->total_amount));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $payable->base_total));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $payable->paid_amount));
        $this->assertSame('open', $payable->status);
        $this->assertSame((int) $creditNote->journal_entry_id, (int) $return->ledger_entry_id);

        $accountIds = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('code', ['1200', '2000', '5200'])
            ->pluck('id', 'code');
        $journalLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $creditNote->journal_entry_id)
            ->get()
            ->keyBy('chart_account_id');

        $payableLine = $journalLines->get((int) $accountIds['2000']);
        $inventoryLine = $journalLines->get((int) $accountIds['1200']);
        $varianceLine = $journalLines->get((int) $accountIds['5200']);
        $this->assertSame('debit', $payableLine->side);
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $payableLine->amount));
        $this->assertSame('credit', $inventoryLine->side);
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $inventoryLine->amount));
        $this->assertSame('debit', $varianceLine->side);
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $varianceLine->amount));

        $this->assertSame(1, DB::table('financial_payable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $return->id)
            ->count());
        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $creditNote->journal_entry_id)
            ->count());
        $this->assertSame(1, AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.payable.credit_note.issued')
            ->count());

        try {
            $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, [
                ...$payload,
                'supplier_credit_note_payable_id' => $payableId + 999,
            ]);
            $this->fail('A changed payable selection must not replay an existing return.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame('4.0000', Decimal::add('0.0000', (string) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->value('total_amount')));

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            try {
                DB::table('financial_payable_credit_notes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $creditNote->id)
                    ->update(['reason' => 'تغییر غیرمجاز سند اعتبار']);
                $this->fail('A supplier credit note must reject direct database updates.');
            } catch (QueryException) {
                // Database-level immutability is the expected result.
            }

            try {
                DB::table('financial_payable_credit_notes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $creditNote->id)
                    ->delete();
                $this->fail('A supplier credit note must reject direct database deletes.');
            } catch (QueryException) {
                // Database-level immutability is the expected result.
            }
        }

        $this->assertDatabaseHas('financial_payable_credit_notes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $creditNote->id,
            'reason' => $payload['reason'],
        ]);

        $creditNoteEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $creditNote->journal_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $creditNoteEntry,
                $owner,
                'تلاش برای برگشت عمومی سند اعتبار تأمین‌کننده',
            );
            $this->fail('A supplier credit-note journal must not be reversed outside its specialized payable workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $creditNote->journal_entry_id,
        ]);
        $this->assertDatabaseHas('financial_payables', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $payableId,
            'total_amount' => '4.0000',
            'status' => 'open',
        ]);

        $supplierCreditReversalPayload = [
            'reason' => 'برگشت اعتبار به دلیل اصلاح اشتباه مرجوعی',
            'idempotency_key' => 'supplier-credit-note-reversal-0001',
        ];
        $supplierCreditReversalId = $documents->reverseSupplierCreditNote(
            (int) $workspace->getKey(),
            $payableId,
            (int) $creditNote->id,
            $owner,
            $supplierCreditReversalPayload,
        );
        $this->assertGreaterThan(0, $supplierCreditReversalId);
        $this->assertSame(
            $supplierCreditReversalId,
            $documents->reverseSupplierCreditNote(
                (int) $workspace->getKey(),
                $payableId,
                (int) $creditNote->id,
                $owner,
                $supplierCreditReversalPayload,
            ),
        );
        try {
            $documents->reverseSupplierCreditNote(
                (int) $workspace->getKey(),
                $payableId,
                (int) $creditNote->id,
                $owner,
                [...$supplierCreditReversalPayload, 'reason' => 'دلیل متفاوت برای همان کلید'],
            );
            $this->fail('A supplier credit note reversal idempotency key cannot be reused with changed content.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertDatabaseHas('financial_payable_credit_note_reversals', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'credit_note_id' => $creditNote->id,
            'original_journal_entry_id' => $creditNote->journal_entry_id,
            'reversal_journal_entry_id' => $supplierCreditReversalId,
        ]);

        $originalCreditLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $creditNote->journal_entry_id)
            ->orderBy('line_number')
            ->get();
        $reversedCreditLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $supplierCreditReversalId)
            ->orderBy('line_number')
            ->get()
            ->keyBy('line_number');
        $this->assertCount($originalCreditLines->count(), $reversedCreditLines);
        foreach ($originalCreditLines as $originalLine) {
            $reversalLine = $reversedCreditLines->get($originalLine->line_number);
            $this->assertNotNull($reversalLine);
            $this->assertSame(
                $originalLine->side === 'debit' ? 'credit' : 'debit',
                $reversalLine->side,
            );
            $this->assertSame(
                Decimal::add('0.0000', (string) $originalLine->amount),
                Decimal::add('0.0000', (string) $reversalLine->amount),
            );
            $this->assertSame((int) $originalLine->chart_account_id, (int) $reversalLine->chart_account_id);
        }

        $payableAfterReversal = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->firstOrFail();
        $this->assertSame('8.0000', Decimal::add('0.0000', (string) $payableAfterReversal->total_amount));
        $this->assertSame('8.0000', Decimal::add('0.0000', (string) $payableAfterReversal->base_total));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $payableAfterReversal->paid_amount));
        $this->assertSame('open', $payableAfterReversal->status);

        $payablesPageAfterReversal = $documents->payablePageData($workspace->getKey(), $owner);
        $payableCardAfterReversal = collect($payablesPageAfterReversal['payables'])->firstWhere('id', $payableId);
        $this->assertNotNull($payableCardAfterReversal);
        $this->assertSame(0, Decimal::compare('8.0000', (string) $payableCardAfterReversal['total']));
        $this->assertSame($supplierCreditReversalId, $payableCardAfterReversal['creditNotes'][0]['reversalJournalEntryId']);
        $this->assertNotNull($payableCardAfterReversal['creditNotes'][0]['reversedAt']);
        $this->assertSame($supplierCreditReversalPayload['reason'], $payableCardAfterReversal['creditNotes'][0]['reversalReason']);

        $this->assertTrue(AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.payable.credit_note.reversed')
            ->where('subject_type', 'financial_payable_credit_note_reversal')
            ->exists());

        try {
            $documents->reverseSupplierCreditNote(
                (int) $workspace->getKey(),
                $payableId,
                (int) $creditNote->id,
                $owner,
                [
                    'reason' => $supplierCreditReversalPayload['reason'],
                    'idempotency_key' => 'supplier-credit-note-reversal-key-mismatch-0001',
                ],
            );
            $this->fail('A supplier credit-note replay must use the original idempotency key even when the payload is identical.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        // The evidence row may be structurally valid but must never claim
        // that the original journal is the compensating reversal journal.
        $secondReturnPayload = [
            'idempotency_key' => 'supplier-credit-note-second-return-0001',
            'reason' => 'مرجوعی دوم برای آزمون شواهد اعتبار تأمین‌کننده',
            'supplier_credit_note_payable_id' => $payableId,
            'items' => [['order_item_id' => $itemId, 'quantity' => '0.5000']],
        ];
        $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, $secondReturnPayload);
        $secondReturn = DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->where('idempotency_key', $secondReturnPayload['idempotency_key'])
            ->firstOrFail();
        $secondCreditNote = DB::table('financial_payable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $secondReturn->id)
            ->firstOrFail();
        $secondReason = 'آزمون رد سند اصلی به‌جای سند برگشت اعتبار';
        $secondReversalKey = 'supplier-credit-corrupt-reversal-0001';
        $secondPayloadHash = hash('sha256', json_encode([
            'payable_id' => $payableId,
            'credit_note_id' => (int) $secondCreditNote->id,
            'purchase_return_id' => (int) $secondCreditNote->purchase_return_id,
            'reason' => $secondReason,
            'actor_id' => (int) $owner->getKey(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $secondBranchId = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $warehouseId)
            ->value('branch_id');
        DB::table('financial_payable_credit_note_reversals')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondBranchId,
            'credit_note_id' => $secondCreditNote->id,
            'original_journal_entry_id' => $secondCreditNote->journal_entry_id,
            'reversal_journal_entry_id' => $secondCreditNote->journal_entry_id,
            'idempotency_key' => $secondReversalKey,
            'payload_hash' => $secondPayloadHash,
            'reason' => $secondReason,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payableTotalBeforeCorruptReplay = (string) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->value('total_amount');
        $ledgerCountBeforeCorruptReplay = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        try {
            $documents->reverseSupplierCreditNote(
                (int) $workspace->getKey(),
                $payableId,
                (int) $secondCreditNote->id,
                $owner,
                ['reason' => $secondReason, 'idempotency_key' => $secondReversalKey],
            );
            $this->fail('A valid FK to the original journal must not pass as supplier credit-note reversal proof.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('credit_note_id', $exception->errors());
        }
        $this->assertSame($ledgerCountBeforeCorruptReplay, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame($payableTotalBeforeCorruptReplay, (string) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->value('total_amount'));

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $creditNoteEntry,
                $owner,
                'تلاش دوباره برای برگشت عمومی اعتبار تأمین‌کننده',
            );
            $this->fail('Generic reversal must remain blocked after the specialized supplier credit note reversal.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }
        $this->assertDatabaseHas('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $supplierCreditReversalId,
            'reversal_of_id' => $creditNote->journal_entry_id,
            'type' => 'reversal',
        ]);

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            try {
                DB::table('financial_payable_credit_note_reversals')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('credit_note_id', $creditNote->id)
                    ->update(['reason' => 'تغییر غیرمجاز برگشت اعتبار']);
                $this->fail('Supplier credit note reversal evidence must reject updates.');
            } catch (QueryException) {
                // Reversal evidence is protected by database immutability triggers.
            }

            try {
                DB::table('financial_payable_credit_note_reversals')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('credit_note_id', $creditNote->id)
                    ->delete();
                $this->fail('Supplier credit note reversal evidence must reject deletes.');
            } catch (QueryException) {
                // Reversal evidence is protected by database immutability triggers.
            }
        }

        try {
            (require database_path('migrations/2026_12_24_000200_create_financial_payable_credit_note_reversals.php'))->down();
            $this->fail('A migration rollback must retain supplier credit note reversal evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable accounting history', $exception->getMessage());
        }
    }

    public function test_purchase_return_supplier_credit_note_allocates_to_the_selected_receipt(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تخصیص اعتبار تأمین‌کننده به رسید منتخب');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SUPPLIER-CREDIT-RECEIPT-ALLOC-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'SUPPLIER-CREDIT-RECEIPT-ALLOC-WH');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده تخصیص رسید',
            'type' => 'supplier',
        ]);
        $purchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'supplier-credit-receipt-allocation-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => 'supplier-credit-receipt-allocation-first',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);
        $firstPayableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');
        $this->assertGreaterThan(0, $firstPayableId);
        app(FinancialDocumentService::class)->postPayable($workspace->getKey(), $firstPayableId, $owner, []);
        $firstReceiptId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstPayableId)
            ->value('purchase_receipt_id');
        $firstReceiptItemId = (int) DB::table('operations_purchase_receipt_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receipt_id', $firstReceiptId)
            ->where('purchase_order_item_id', $itemId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => 'supplier-credit-receipt-allocation-second',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);
        $secondPayable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->where('id', '<>', $firstPayableId)
            ->whereNotNull('purchase_receipt_id')
            ->first(['id', 'purchase_receipt_id']);
        $this->assertNotNull($secondPayable);
        app(FinancialDocumentService::class)->postPayable($workspace->getKey(), (int) $secondPayable->id, $owner, []);
        $secondReceiptItemId = (int) DB::table('operations_purchase_receipt_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receipt_id', (int) $secondPayable->purchase_receipt_id)
            ->where('purchase_order_item_id', $itemId)
            ->value('id');

        $foreignPurchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'supplier-credit-receipt-allocation-foreign-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $foreignItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $foreignPurchaseId)
            ->value('id');
        $operations->receivePurchase($workspace->getKey(), $foreignPurchaseId, $owner, [
            'idempotency_key' => 'supplier-credit-receipt-allocation-foreign-receipt',
            'items' => [['order_item_id' => $foreignItemId, 'quantity' => '1.0000']],
        ]);
        $foreignReceiptItemId = (int) DB::table('operations_purchase_receipt_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_item_id', $foreignItemId)
            ->value('id');

        $pageData = $operations->pageData($workspace->getKey(), $owner, 'purchasing');
        $eligiblePayables = collect($pageData['records']['supplierPayables']);
        $this->assertCount(2, $eligiblePayables);
        $firstPayableData = $eligiblePayables->firstWhere('id', $firstPayableId);
        $this->assertNotNull($firstPayableData);
        $this->assertSame($firstReceiptId, (int) $firstPayableData['purchaseReceiptId']);
        $this->assertSame(
            $firstReceiptItemId,
            (int) $firstPayableData['receiptItems'][0]['purchaseReceiptItemId'],
        );

        $crossReceiptKey = 'supplier-credit-receipt-cross-allocation';
        try {
            $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, [
                'idempotency_key' => $crossReceiptKey,
                'reason' => 'آزمون جلوگیری از تخصیص رسید نامرتبط',
                'supplier_credit_note_payable_id' => $firstPayableId,
                'items' => [[
                    'order_item_id' => $itemId,
                    'purchase_receipt_item_id' => $secondReceiptItemId,
                    'quantity' => '0.5000',
                ]],
            ]);
            $this->fail('A return line from another receipt must not be credited against the selected payable.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
        $this->assertDatabaseMissing('operations_purchase_returns', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'idempotency_key' => $crossReceiptKey,
        ]);

        $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => 'supplier-credit-receipt-allocation-valid',
            'reason' => 'ثبت اعتبار فقط برای ریزقلم رسید نخست',
            'supplier_credit_note_payable_id' => $firstPayableId,
            'items' => [[
                'order_item_id' => $itemId,
                'purchase_receipt_item_id' => $firstReceiptItemId,
                'quantity' => '0.5000',
            ]],
        ]);

        $return = DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'supplier-credit-receipt-allocation-valid')
            ->firstOrFail();
        $returnItem = DB::table('operations_purchase_return_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $return->id)
            ->firstOrFail();
        $creditNote = DB::table('financial_payable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $return->id)
            ->firstOrFail();
        $updatedPayable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstPayableId)
            ->firstOrFail();

        $this->assertSame($firstReceiptItemId, (int) $returnItem->purchase_receipt_item_id);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $creditNote->amount));
        $this->assertSame($firstPayableId, (int) $creditNote->payable_id);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $updatedPayable->total_amount));
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $updatedPayable->base_total));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', (int) $secondPayable->id)
            ->value('total_amount')));

        try {
            DB::table('operations_purchase_return_items')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'purchase_return_id' => $return->id,
                'purchase_order_item_id' => $itemId,
                'purchase_receipt_item_id' => $foreignReceiptItemId,
                'quantity' => '0.1000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A receipt item from another purchase order must be rejected by the database guard.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        try {
            DB::table('operations_purchase_return_items')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'purchase_return_id' => $return->id,
                'purchase_order_item_id' => $foreignItemId,
                'purchase_receipt_item_id' => null,
                'quantity' => '0.1000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A return line from another purchase order must be rejected even when it has no receipt allocation.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        try {
            DB::table('operations_purchase_return_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $returnItem->id)
                ->update(['purchase_receipt_item_id' => null]);
            $this->fail('Receipt allocation evidence must not be cleared or rewritten.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        $this->assertDatabaseHas('operations_purchase_return_items', [
            'id' => $returnItem->id,
            'purchase_receipt_item_id' => $firstReceiptItemId,
            'quantity' => '0.5000',
        ]);

        try {
            DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $return->id)
                ->update(['purchase_order_id' => $foreignPurchaseId]);
            $this->fail('A posted purchase return must not be rebound to a different purchase order.');
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        $this->assertDatabaseHas('operations_purchase_returns', [
            'id' => $return->id,
            'purchase_order_id' => $purchaseId,
            'ledger_entry_id' => $creditNote->journal_entry_id,
        ]);
    }

    public function test_purchase_return_credit_note_rejects_a_payable_from_another_supplier(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبار پرداختنی تأمین‌کننده ناسازگار');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SUPPLIER-CREDIT-VENDOR-GUARD-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'SUPPLIER-CREDIT-VENDOR-GUARD-WH');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده سفارش اصلی',
            'type' => 'supplier',
        ]);
        $otherSupplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده نامرتبط',
            'type' => 'supplier',
        ]);
        $purchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'supplier-credit-vendor-guard-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $itemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');
        $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => 'supplier-credit-vendor-guard-receipt',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);

        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');
        app(FinancialDocumentService::class)->postPayable(
            $workspace->getKey(),
            $payableId,
            $owner,
            [],
        );

        // Simulate inconsistent legacy data: the payable points to a different supplier.
        DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->update(['supplier_party_id' => $otherSupplierId]);

        $eligiblePayables = $operations->pageData($workspace->getKey(), $owner, 'purchasing')['records']['supplierPayables'];
        $this->assertCount(0, $eligiblePayables);

        try {
            $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, [
                'idempotency_key' => 'supplier-credit-vendor-guard-return',
                'reason' => 'برگشت یک قلم ناسازگار',
                'supplier_credit_note_payable_id' => $payableId,
                'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
            ]);
            $this->fail('A payable issued to another supplier must not be used for this purchase return.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payable_id', $exception->errors());
        }

        $this->assertDatabaseMissing('operations_purchase_returns', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'purchase_order_id' => $purchaseId,
        ]);
        $this->assertDatabaseMissing('financial_payable_credit_notes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '1.0000',
        ]);
    }

    public function test_supplier_credit_note_reconciles_against_remaining_payable_after_partial_settlement(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق اعتبار تأمین‌کننده پس از تسویه جزئی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SUPPLIER-CREDIT-PARTIAL-SETTLEMENT');
        $warehouseId = $this->warehouse($owner, $workspace, 'SUPPLIER-CREDIT-PARTIAL-WH');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده تسویه جزئی',
            'type' => 'supplier',
        ]);

        $this->receiveValuedStock(
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            '2.0000',
            '6.0000',
            'supplier-credit-partial-wac-seed',
        );

        $purchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'supplier-credit-partial-order',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => 'supplier-credit-partial-receipt',
            'items' => [['order_item_id' => $orderItemId, 'quantity' => '2.0000']],
        ]);

        $documents = app(FinancialDocumentService::class);
        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('id');
        $payableJournalId = $documents->postPayable($workspace->getKey(), $payableId, $owner, []);
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'بانک تسویه جزئی تأمین‌کننده',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $paymentId = $documents->payPayable($workspace->getKey(), $payableId, $owner, [
            'amount' => '1.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'supplier-partial-payment-0001',
        ]);
        $paymentJournalId = (int) DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->value('journal_entry_id');
        $this->assertGreaterThan(0, $paymentJournalId);

        $operations->returnPurchase($workspace->getKey(), $purchaseId, $owner, [
            'idempotency_key' => 'supplier-partial-credit-return-0001',
            'reason' => 'مرجوعی پس از تسویه جزئی',
            'supplier_credit_note_payable_id' => $payableId,
            'items' => [['order_item_id' => $orderItemId, 'quantity' => '1.0000']],
        ]);

        $return = DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->where('idempotency_key', 'supplier-partial-credit-return-0001')
            ->firstOrFail();
        $creditNote = DB::table('financial_payable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $return->id)
            ->firstOrFail();
        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->firstOrFail();

        $this->assertSame((int) $creditNote->journal_entry_id, (int) $return->ledger_entry_id);
        $this->assertSame('7.0000', Decimal::add('0.0000', (string) $creditNote->payable_balance_before));
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) $creditNote->payable_balance_after));
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $payable->total_amount));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $payable->paid_amount));
        $this->assertSame('3.0000', Decimal::subtract(
            (string) $payable->total_amount,
            (string) $payable->paid_amount,
        ));
        $this->assertSame('partially_paid', $payable->status);

        $controlAccountId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', '2000')
            ->value('id');
        $controlLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('chart_account_id', $controlAccountId)
            ->whereIn('ledger_entry_id', [$payableJournalId, $paymentJournalId, $creditNote->journal_entry_id])
            ->get();

        $debits = '0.0000';
        $credits = '0.0000';
        foreach ($controlLines as $line) {
            if ($line->side === 'debit') {
                $debits = Decimal::add($debits, (string) $line->amount);
            } else {
                $credits = Decimal::add($credits, (string) $line->amount);
            }
        }

        $this->assertSame('5.0000', $debits);
        $this->assertSame('8.0000', $credits);
        $this->assertSame('3.0000', Decimal::subtract($credits, $debits));
        $this->assertSame(1, DB::table('financial_payable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $return->id)
            ->count());

        // Reversing the supplier credit restores the gross payable without
        // changing the supplier payment already posted against it.
        $reversalPayload = [
            'reason' => 'اصلاح اعتبار مرجوعی پس از تسویه جزئی',
            'idempotency_key' => 'supplier-partial-credit-reversal-0001',
        ];
        $reversalJournalId = $documents->reverseSupplierCreditNote(
            (int) $workspace->getKey(),
            $payableId,
            (int) $creditNote->id,
            $owner,
            $reversalPayload,
        );
        $this->assertGreaterThan(0, $reversalJournalId);
        $this->assertSame(
            $reversalJournalId,
            $documents->reverseSupplierCreditNote(
                (int) $workspace->getKey(),
                $payableId,
                (int) $creditNote->id,
                $owner,
                $reversalPayload,
            ),
        );

        $payableAfterReversal = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->firstOrFail();
        $this->assertSame('8.0000', Decimal::add('0.0000', (string) $payableAfterReversal->total_amount));
        $this->assertSame('8.0000', Decimal::add('0.0000', (string) $payableAfterReversal->base_total));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $payableAfterReversal->paid_amount));
        $this->assertSame('partially_paid', $payableAfterReversal->status);
        $this->assertSame('7.0000', Decimal::subtract(
            (string) $payableAfterReversal->total_amount,
            (string) $payableAfterReversal->paid_amount,
        ));

        $paymentAfterReversal = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $this->assertSame($paymentJournalId, (int) $paymentAfterReversal->journal_entry_id);
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $paymentAfterReversal->amount));

        $controlLinesAfterReversal = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('chart_account_id', $controlAccountId)
            ->whereIn('ledger_entry_id', [
                $payableJournalId,
                $paymentJournalId,
                $creditNote->journal_entry_id,
                $reversalJournalId,
            ])
            ->get();
        $debitsAfterReversal = '0.0000';
        $creditsAfterReversal = '0.0000';
        foreach ($controlLinesAfterReversal as $line) {
            if ($line->side === 'debit') {
                $debitsAfterReversal = Decimal::add($debitsAfterReversal, (string) $line->amount);
            } else {
                $creditsAfterReversal = Decimal::add($creditsAfterReversal, (string) $line->amount);
            }
        }
        $this->assertSame('5.0000', $debitsAfterReversal);
        $this->assertSame('12.0000', $creditsAfterReversal);
        $this->assertSame('7.0000', Decimal::subtract($creditsAfterReversal, $debitsAfterReversal));

        $reversedPayablesPage = $documents->payablePageData($workspace->getKey(), $owner);
        $reversedPayableCard = collect($reversedPayablesPage['payables'])->firstWhere('id', $payableId);
        $this->assertNotNull($reversedPayableCard);
        $this->assertSame($reversalJournalId, $reversedPayableCard['creditNotes'][0]['reversalJournalEntryId']);
        $this->assertNotNull($reversedPayableCard['creditNotes'][0]['reversedAt']);
        $this->assertDatabaseHas('financial_payable_credit_note_reversals', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'credit_note_id' => $creditNote->id,
            'original_journal_entry_id' => $creditNote->journal_entry_id,
            'reversal_journal_entry_id' => $reversalJournalId,
        ]);
    }

    public function test_customer_credit_note_reversal_restores_receivable_and_is_idempotent(): void
    {
        [$owner, $tenant, $workspace] = $this->business('برگشت اعتبار مشتری و بازیابی دریافتنی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'timezone' => 'UTC']);

        app(ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.1000',
            'effective_on' => now('UTC')->subDay()->toDateString(),
            'source' => 'manual',
            'source_reference' => '',
        ]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'CUSTOMER-CREDIT-NOTE-REVERSAL-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'CUSTOMER-CREDIT-NOTE-REVERSAL-WH');
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری آزمون برگشت اعتبار',
            'type' => 'customer',
        ]);
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب ارزی برگشت اعتبار مشتری',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'دریافت فروش ارزی برگشت اعتبار',
        );

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'customer-credit-note-reversal-stock-01',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'customer-credit-note-reversal-sale-01',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, [
            'payment_amount' => '7.0000',
            'financial_account_id' => $cashAccount->id,
            'category_id' => $incomeCategory->id,
            'exchange_rate' => '1.1000',
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();

        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        $operations->returnSale($workspace->getKey(), $saleId, $owner, [
            'idempotency_key' => 'customer-credit-note-reversal-return-01',
            'reason' => 'آزمون برگشت سند بستانکاری مشتری',
            'refund_amount' => '0.5000',
            'financial_account_id' => $cashAccount->id,
            'items' => [['order_item_id' => $itemId, 'quantity' => '0.5000']],
        ]);
        $saleReturnId = (int) DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->where('idempotency_key', 'customer-credit-note-reversal-return-01')
            ->value('id');

        $creditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_return_id', $saleReturnId)
            ->firstOrFail();

        $before = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivable->id)
            ->firstOrFail();
        $this->assertSame('7.0000', Decimal::add('0.0000', (string) $before->received_amount));
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $before->credited_amount));
        $this->assertSame('paid', $before->status);
        $this->assertSame('0.5000', Decimal::add('0.0000', (string) $creditNote->refund_amount));
        $this->assertSame('0.5500', Decimal::add('0.0000', (string) $creditNote->refund_base_amount));
        $this->assertSame('EUR', strtoupper((string) $creditNote->refund_account_currency));

        $bankAnalyticsBeforeReversal = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
        );
        $bankAccountBeforeReversal = collect($bankAnalyticsBeforeReversal['bankBalances'])
            ->firstWhere('accountId', (int) $cashAccount->id);
        $this->assertNotNull($bankAccountBeforeReversal);
        $this->assertSame('6.5000', Decimal::add('0.0000', (string) $bankAccountBeforeReversal['balance']));

        $data = [
            'reason' => 'اصلاح سند بستانکاری اشتباه',
            'idempotency_key' => 'customer-credit-note-reversal-0001',
        ];
        $documents = app(FinancialDocumentService::class);
        $reversalId = $documents->reverseCustomerCreditNote(
            (int) $workspace->getKey(),
            (int) $receivable->id,
            (int) $creditNote->id,
            $owner,
            $data,
        );
        $retryReversalId = $documents->reverseCustomerCreditNote(
            (int) $workspace->getKey(),
            (int) $receivable->id,
            (int) $creditNote->id,
            $owner,
            $data,
        );

        try {
            $documents->reverseCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $receivable->id,
                (int) $creditNote->id,
                $owner,
                [
                    'reason' => $data['reason'],
                    'idempotency_key' => 'customer-credit-note-reversal-key-mismatch-0001',
                ],
            );
            $this->fail('A customer credit-note replay must use its original idempotency key for an identical payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $after = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivable->id)
            ->firstOrFail();

        $this->assertSame($reversalId, $retryReversalId);
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $after->credited_amount));
        $this->assertSame('7.0000', Decimal::add('0.0000', (string) $after->received_amount));
        $this->assertSame('partially_paid', $after->status);

        $bankAnalyticsAfterReversal = $documents->analytics(
            (int) $workspace->getKey(),
            $owner,
        );
        $bankAccountAfterReversal = collect($bankAnalyticsAfterReversal['bankBalances'])
            ->firstWhere('accountId', (int) $cashAccount->id);
        $this->assertNotNull($bankAccountAfterReversal);
        $this->assertSame('7.0000', Decimal::add('0.0000', (string) $bankAccountAfterReversal['balance']));

        $reversedPage = $documents->receivablePageData((int) $workspace->getKey(), $owner);
        $reversedCard = collect($reversedPage['receivables'])->firstWhere('id', (int) $receivable->id);
        $reversedNoteCard = collect($reversedCard['creditNotes'])->firstWhere('id', (int) $creditNote->id);
        $this->assertSame('0.0000', $reversedNoteCard['availableCustomerCreditAmount']);
        $this->assertSame($reversalId, $reversedNoteCard['reversalJournalEntryId']);
        $this->assertNotNull($reversedNoteCard['reversedAt']);

        try {
            $documents->refundCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $receivable->id,
                (int) $creditNote->id,
                $owner,
                [
                    'amount' => '0.1000',
                    'financial_account_id' => 999999,
                    'reason' => 'تلاش برای بازپرداخت اعتبار برگشت‌خورده',
                    'idempotency_key' => 'customer-credit-note-reversal-refund-block',
                ],
            );
            $this->fail('A reversed customer credit note must not allow a new cash refund.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('credit_note_id', $exception->errors());
        }

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '1.0000',
            'currency' => 'USD',
            'idempotency_key' => 'customer-credit-note-reversal-stock-02',
        ]);
        $secondSaleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'customer-credit-note-reversal-sale-02',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '0.2500',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $secondSaleId, $owner, []);
        $targetReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $secondSaleId)
            ->firstOrFail();

        try {
            $documents->applyCustomerCreditNote(
                (int) $workspace->getKey(),
                (int) $creditNote->id,
                (int) $targetReceivable->id,
                $owner,
                [
                    'amount' => '0.1000',
                    'reason' => 'تلاش برای تهاتر اعتبار برگشت‌خورده',
                    'idempotency_key' => 'customer-credit-note-reversal-application-block',
                ],
            );
            $this->fail('A reversed customer credit note must not be applied to another receivable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('credit_note_id', $exception->errors());
        }

        $operations->returnSale($workspace->getKey(), $saleId, $owner, [
            'idempotency_key' => 'customer-credit-note-reversal-return-02',
            'reason' => 'ثبت مرجوعی دوم پس از برگشت اعتبار قبلی',
            'items' => [['order_item_id' => $itemId, 'quantity' => '0.5000']],
        ]);
        $secondCreditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivable->id)
            ->where('id', '!=', $creditNote->id)
            ->first();
        $this->assertNotNull($secondCreditNote);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $secondCreditNote->amount));
        $this->assertDatabaseHas('financial_receivable_credit_note_reversals', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'credit_note_id' => $creditNote->id,
            'original_journal_entry_id' => $creditNote->journal_entry_id,
            'reversal_journal_entry_id' => $reversalId,
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $creditNote->journal_entry_id,
            'type' => 'reversal',
        ]);
    }

    public function test_supplier_payable_partial_cash_payment_reconciles_to_open_cash_shift(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق پرداخت جزئی تأمین‌کننده با شیفت صندوق');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'CASH-SHIFT-SUPPLIER-PAYABLE');
        $warehouseId = $this->warehouse($owner, $workspace, 'CASH-SHIFT-SUPPLIER-WAREHOUSE');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده شیفت صندوق',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'cash-shift-supplier-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $purchaseOrderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'cash-shift-supplier-receipt-0001',
            'items' => [[
                'order_item_id' => $purchaseOrderItemId,
                'quantity' => '2.0000',
            ]],
        ]);

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->firstOrFail();
        $documents = app(FinancialDocumentService::class);
        $documents->postPayable($workspace->getKey(), (int) $payable->id, $owner, []);

        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق پرداخت تأمین‌کننده',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $cashAccount->getKey(),
            'opening_amount' => '10.0000',
        ]);

        $paymentId = $documents->payPayable($workspace->getKey(), (int) $payable->id, $owner, [
            'amount' => '1.5000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'cash-shift-supplier-payment-0001',
        ]);
        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $this->assertSame(0, Decimal::compare((string) $payment->amount, '1.5000'));
        $retryPaymentId = $documents->payPayable($workspace->getKey(), (int) $payable->id, $owner, [
            'amount' => '1.5000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'cash-shift-supplier-payment-0001',
        ]);
        $this->assertSame($paymentId, $retryPaymentId);
        $this->assertSame(1, DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'cash-shift-supplier-payment-0001')
            ->count());

        $ledgerEntryCountBeforeOverpayment = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        try {
            $documents->payPayable($workspace->getKey(), (int) $payable->id, $owner, [
                'amount' => '3.0000',
                'financial_account_id' => $cashAccount->getKey(),
                'idempotency_key' => 'cash-shift-supplier-overpay-0001',
            ]);
            $this->fail('A supplier payable must reject a payment above its remaining balance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
        $this->assertSame($ledgerEntryCountBeforeOverpayment, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseHas('financial_payables', [
            'id' => $payable->id,
            'status' => 'partially_paid',
            'paid_amount' => '1.5000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $payment->journal_entry_id,
            'financial_account_id' => $cashAccount->getKey(),
            'side' => 'credit',
            'amount' => '1.5000',
        ]);

        $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
            'closing_amount' => '8.5000',
        ]);
        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'closed',
            'opening_amount' => '10.0000',
            'expected_closing_amount' => '8.5000',
            'closing_amount' => '8.5000',
            'closing_difference_amount' => '0.0000',
            'discrepancy_reason' => null,
        ]);

        // Keep the second shift's timestamp strictly after the original payment
        // so its ledger snapshot contains only the subsequent reversal.
        Carbon::setTestNow(now()->addSeconds(2));
        try {
            $reversalShiftId = $operations->openShift($workspace->getKey(), $owner, [
                'financial_account_id' => $cashAccount->getKey(),
                'opening_amount' => '8.5000',
            ]);
            $reversalKey = 'cash-shift-supplier-reversal-0001';
            $reversalReason = 'اصلاح پرداخت ثبت‌شده تأمین‌کننده';
            $reversalJournalId = $documents->reversePayablePayment(
                $workspace->getKey(),
                (int) $payable->id,
                $paymentId,
                $owner,
                $reversalReason,
                $reversalKey,
            );
            $this->assertSame($reversalJournalId, $documents->reversePayablePayment(
                $workspace->getKey(),
                (int) $payable->id,
                $paymentId,
                $owner,
                $reversalReason,
                $reversalKey,
            ));
            $this->assertSame(1, DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('reversal_of_id', $payment->journal_entry_id)
                ->count());
            $this->assertDatabaseHas('financial_payable_payments', [
                'id' => $paymentId,
                'reversal_journal_entry_id' => $reversalJournalId,
            ]);
            $this->assertDatabaseHas('financial_payables', [
                'id' => $payable->id,
                'status' => 'open',
                'paid_amount' => '0.0000',
            ]);

            $operations->closeShift($workspace->getKey(), $reversalShiftId, $owner, [
                'closing_amount' => '10.0000',
            ]);
            $this->assertDatabaseHas('operations_cash_shifts', [
                'id' => $reversalShiftId,
                'status' => 'closed',
                'opening_amount' => '8.5000',
                'expected_closing_amount' => '10.0000',
                'closing_amount' => '10.0000',
                'closing_difference_amount' => '0.0000',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_supplier_purchase_cash_refund_reconciles_to_open_cash_shift_and_retries_once(): void
    {
        [$owner, $tenant, $workspace] = $this->business('بازپرداخت نقدی مرجوعی خرید در شیفت صندوق');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SUPPLIER-CASH-REFUND-SHIFT-01');
        $warehouseId = $this->warehouse($owner, $workspace, 'SUPPLIER-CASH-REFUND-SHIFT-WH');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده بازپرداخت صندوق',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'supplier-cash-refund-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '2.0000',
            ]],
        ]);
        $purchaseOrderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'supplier-cash-refund-receipt-0001',
            'items' => [[
                'order_item_id' => $purchaseOrderItemId,
                'quantity' => '2.0000',
            ]],
        ]);

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->firstOrFail();
        $documents = app(FinancialDocumentService::class);
        $documents->postPayable($workspace->getKey(), (int) $payable->id, $owner, []);

        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق بازپرداخت خرید',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $cashAccount->getKey(),
            'opening_amount' => '5.0000',
        ]);

        $paymentId = $documents->payPayable($workspace->getKey(), (int) $payable->id, $owner, [
            'amount' => '4.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'supplier-cash-refund-payment-0001',
        ]);
        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $returnPayload = [
            'idempotency_key' => 'supplier-cash-refund-return-0001',
            'reason' => 'مرجوعی یک قلم از سفارش پرداخت‌شده',
            'refund_amount' => '2.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'items' => [[
                'order_item_id' => $purchaseOrderItemId,
                'quantity' => '1.0000',
            ]],
        ];
        $operations->returnPurchase($workspace->getKey(), $purchaseOrderId, $owner, $returnPayload);
        $operations->returnPurchase($workspace->getKey(), $purchaseOrderId, $owner, $returnPayload);

        $purchaseReturn = DB::table('operations_purchase_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->where('idempotency_key', $returnPayload['idempotency_key'])
            ->firstOrFail();
        $refund = DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $purchaseReturn->id)
            ->firstOrFail();

        $this->assertSame((int) $purchaseReturn->ledger_entry_id, (int) $refund->journal_entry_id);
        $this->assertGreaterThan(0, (int) $payment->journal_entry_id);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $refund->amount));
        $this->assertSame('USD', strtoupper((string) $refund->currency));
        $this->assertSame(1, DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_return_id', $purchaseReturn->id)
            ->count());
        $this->assertSame(2, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->count());
        $this->assertDatabaseHas('financial_payables', [
            'id' => $payable->id,
            'status' => 'paid',
            'paid_amount' => '4.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $payment->journal_entry_id,
            'financial_account_id' => $cashAccount->getKey(),
            'side' => 'credit',
            'amount' => '4.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $refund->journal_entry_id,
            'financial_account_id' => $cashAccount->getKey(),
            'side' => 'debit',
            'amount' => '2.0000',
        ]);

        try {
            $operations->returnPurchase($workspace->getKey(), $purchaseOrderId, $owner, [
                ...$returnPayload,
                'refund_amount' => '2.1000',
            ]);
            $this->fail('A purchase return retry must reject changed financial payload under the same idempotency key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
            'closing_amount' => '3.0000',
        ]);
        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'status' => 'closed',
            'opening_amount' => '5.0000',
            'expected_closing_amount' => '3.0000',
            'closing_amount' => '3.0000',
            'closing_difference_amount' => '0.0000',
        ]);
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.purchase_return.cash_refunded')
            ->where('subject_id', $purchaseReturn->id)
            ->count());
    }

    public function test_branch_finance_manager_cannot_pay_supplier_payables_or_accounts_outside_assigned_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدودیت پرداختنی تأمین‌کننده بر اساس شعبه');

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مالی مجاز',
            'code' => 'SUPPLIER-FINANCE-A',
            'is_main' => true,
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مالی محدود',
            'code' => 'SUPPLIER-FINANCE-B',
            'is_main' => false,
            'status' => 'active',
        ]);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branchA,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SUPPLIER-FINANCE-BRANCH-SKU');
        $warehouseA = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'SUPPLIER-FINANCE-WH-A',
            'name' => 'انبار مالی شعبه مجاز',
            'branch_id' => $branchA->getKey(),
        ]);
        $warehouseB = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'SUPPLIER-FINANCE-WH-B',
            'name' => 'انبار مالی شعبه محدود',
            'branch_id' => $branchB->getKey(),
        ]);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده مشترک دو شعبه',
            'type' => 'supplier',
        ]);
        $documents = app(FinancialDocumentService::class);

        $createPostedPayable = function (int $warehouseId, string $key) use (
            $operations,
            $workspace,
            $owner,
            $tenant,
            $supplierId,
            $productId,
            $documents,
        ): int {
            $purchaseId = $operations->createPurchase($workspace->getKey(), $owner, [
                'party_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => $key.'-order',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => '5.0000',
                ]],
            ]);
            $orderItemId = (int) DB::table('operations_purchase_order_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $purchaseId)
                ->value('id');

            $operations->receivePurchase($workspace->getKey(), $purchaseId, $owner, [
                'idempotency_key' => $key.'-receipt',
                'items' => [[
                    'order_item_id' => $orderItemId,
                    'quantity' => '1.0000',
                ]],
            ]);

            $payableId = (int) DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $purchaseId)
                ->value('id');
            $documents->postPayable($workspace->getKey(), $payableId, $owner, []);

            return $payableId;
        };

        $payableA = $createPostedPayable($warehouseA, 'supplier-finance-a');
        $payableB = $createPostedPayable($warehouseB, 'supplier-finance-b');
        $accountA = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت تأمین‌کننده شعبه مجاز',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branchA->getKey(),
        ]);
        $accountB = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت تأمین‌کننده شعبه دیگر',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branchB->getKey(),
        ]);

        $allowedPaymentId = $documents->payPayable($workspace->getKey(), $payableA, $manager, [
            'amount' => '1.0000',
            'financial_account_id' => $accountA->getKey(),
            'idempotency_key' => 'supplier-branch-a-payment-0001',
        ]);
        $this->assertGreaterThan(0, $allowedPaymentId);

        try {
            $documents->payPayable($workspace->getKey(), $payableB, $manager, [
                'amount' => '1.0000',
                'financial_account_id' => $accountB->getKey(),
                'idempotency_key' => 'supplier-branch-b-denied-0001',
            ]);
            $this->fail('A finance manager assigned to branch A must not pay a branch B supplier payable.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        try {
            $documents->payPayable($workspace->getKey(), $payableA, $manager, [
                'amount' => '1.0000',
                'financial_account_id' => $accountB->getKey(),
                'idempotency_key' => 'supplier-branch-a-wrong-account-0001',
            ]);
            $this->fail('A branch A payable must not be paid from a branch B financial account.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertSame(1, DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseHas('financial_payables', [
            'id' => $payableA,
            'status' => 'partially_paid',
            'paid_amount' => '1.0000',
        ]);
        $this->assertDatabaseHas('financial_payables', [
            'id' => $payableB,
            'status' => 'open',
            'paid_amount' => '0.0000',
        ]);
    }

    public function test_supplier_payable_partial_payment_preserves_document_fx_and_uses_payment_fx(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق نرخ تاریخی سند خرید و نرخ پرداخت تأمین‌کننده');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'timezone' => 'UTC',
            ]);

        $rates = app(ManageWorkspaceExchangeRates::class);
        $rates->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.1000',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);

        $operations = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SUPPLIER-FX-SNAPSHOT-PRODUCT');
        $warehouseId = $this->warehouse($owner, $workspace, 'SUPPLIER-FX-SNAPSHOT-WAREHOUSE');
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده خرید ارزی',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'supplier-fx-snapshot-order-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '5.0000',
            ]],
        ]);
        $orderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'supplier-fx-snapshot-receipt-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity' => '2.0000',
            ]],
        ]);

        $this->assertDatabaseHas('operations_purchase_receipt_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'purchase_order_item_id' => $orderItemId,
            'unit_cost_snapshot' => '5.0000',
            'currency' => 'EUR',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '2.0000',
            'average_unit_cost' => '5.5000',
            'valuation_currency' => 'USD',
        ]);
        $inventoryMovement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('type', 'purchase_receipt')
            ->firstOrFail();
        $this->assertSame('5.5000', Decimal::add('0.0000', (string) $inventoryMovement->unit_cost));
        $this->assertSame('11.0000', Decimal::add('0.0000', (string) $inventoryMovement->total_cost));
        $this->assertSame('USD', $inventoryMovement->valuation_currency);

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->firstOrFail();
        $documents = app(FinancialDocumentService::class);
        $documents->postPayable($workspace->getKey(), (int) $payable->id, $owner, []);

        $postedPayable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payable->id)
            ->firstOrFail();
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $postedPayable->exchange_rate));
        $this->assertSame('11.0000', Decimal::add('0.0000', (string) $postedPayable->base_total));

        // A later rate revision must not rewrite the posted supplier document.
        $rates->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.2000',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'بانک پرداخت ارزی تأمین‌کننده',
            'type' => 'bank',
            'currency' => 'USD',
        ]);

        $paymentId = $documents->payPayable($workspace->getKey(), (int) $payable->id, $owner, [
            'amount' => '4.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'supplier-fx-payment-0001',
        ]);

        // A later FX revision must not alter the hash or replay result of the
        // original payment whose applied rate is already immutable evidence.
        $rates->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.3000',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);

        $replayedPaymentId = $documents->payPayable($workspace->getKey(), (int) $payable->id, $owner, [
            'amount' => '4.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'supplier-fx-payment-0001',
        ]);
        $this->assertSame($paymentId, $replayedPaymentId);

        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $payment->amount));
        $this->assertSame('4.8000', Decimal::add('0.0000', (string) $payment->base_amount));
        $this->assertSame('1.2000', Decimal::add('0.0000', (string) $payment->exchange_rate));
        $this->assertSame('EUR', strtoupper((string) $payment->currency));
        $this->assertSame('USD', strtoupper((string) $payment->account_currency));

        $updatedPayable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payable->id)
            ->firstOrFail();
        $this->assertSame('partially_paid', $updatedPayable->status);
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $updatedPayable->paid_amount));
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $updatedPayable->exchange_rate));
        $this->assertSame('11.0000', Decimal::add('0.0000', (string) $updatedPayable->base_total));

        $cashChartId = app(ChartOfAccounts::class)->idForFinancialAccount(
            $tenant->getKey(),
            $workspace->getKey(),
            $cashAccount->getKey(),
        );
        $accounts = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('code', ['2000', '7100'])
            ->pluck('id', 'code');
        $paymentLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $payment->journal_entry_id)
            ->get()
            ->keyBy('chart_account_id');

        $payableLine = $paymentLines->get((int) $accounts['2000']);
        $fxLossLine = $paymentLines->get((int) $accounts['7100']);
        $cashLine = $paymentLines->get($cashChartId);
        $this->assertSame('debit', $payableLine->side);
        $this->assertSame('4.4000', Decimal::add('0.0000', (string) $payableLine->amount));
        $this->assertSame('debit', $fxLossLine->side);
        $this->assertSame('0.4000', Decimal::add('0.0000', (string) $fxLossLine->amount));
        $this->assertSame('credit', $cashLine->side);
        $this->assertSame('4.8000', Decimal::add('0.0000', (string) $cashLine->amount));

        $this->assertSame(1, DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'supplier-fx-payment-0001')
            ->count());
    }

    public function test_receivable_payment_replay_keeps_original_fx_rate_after_new_revision(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تثبیت نرخ پرداخت دریافتی در retry چندارزی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'timezone' => 'UTC',
            ]);

        $rates = app(ManageWorkspaceExchangeRates::class);
        $rates->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.1000',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'receivable-fx-replay-product-0001',
            'sku' => 'RECEIVABLE-FX-REPLAY-SERVICE',
            'name' => 'خدمت فروش ارزی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $this->warehouse($owner, $workspace, 'RECEIVABLE-FX-REPLAY-WAREHOUSE');
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری دریافت ارزی',
            'type' => 'customer',
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'بانک دریافت ارزی تکرارپذیر',
            'type' => 'bank',
            'currency' => 'USD',
        ]);

        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'receivable-fx-replay-sale-0001',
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
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $receivable->exchange_rate));

        $rates->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.2000',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);

        $documents = app(FinancialDocumentService::class);
        $paymentPayload = [
            'amount' => '4.0000',
            'financial_account_id' => $account->getKey(),
            'idempotency_key' => 'receivable-fx-replay-payment-0001',
        ];
        $paymentId = $documents->recordReceivablePayment(
            $workspace->getKey(),
            (int) $receivable->id,
            $owner,
            $paymentPayload,
        );

        $rates->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.3000',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);

        $replayedPaymentId = $documents->recordReceivablePayment(
            $workspace->getKey(),
            (int) $receivable->id,
            $owner,
            $paymentPayload,
        );
        $this->assertSame($paymentId, $replayedPaymentId);

        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $payment->amount));
        $this->assertSame('4.8000', Decimal::add('0.0000', (string) $payment->base_amount));
        $this->assertSame('1.2000', Decimal::add('0.0000', (string) $payment->exchange_rate));
        $this->assertSame('EUR', strtoupper((string) $payment->currency));
        $this->assertSame('USD', strtoupper((string) $payment->account_currency));

        $updatedReceivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $receivable->id)
            ->firstOrFail();
        $this->assertSame('partially_paid', $updatedReceivable->status);
        $this->assertSame('4.0000', Decimal::add('0.0000', (string) $updatedReceivable->received_amount));
        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $updatedReceivable->exchange_rate));
        $this->assertSame('11.0000', Decimal::add('0.0000', (string) $updatedReceivable->base_total));

        $this->assertSame(1, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'receivable-fx-replay-payment-0001')
            ->count());
    }

    public function test_cash_shift_reconciliation_includes_external_ledger_movements_without_double_counting_shift_entries(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق گردش مستقل با شیفت صندوق');

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق تطبیق گردش دفترکل',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد مستقل از شیفت',
        );
        $expense = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه مستقل از شیفت',
        );

        $operations = app(SharedOperationsService::class);
        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $account->getKey(),
            'opening_amount' => '10.0000',
        ]);

        $operations->cashMovement($workspace->getKey(), $shiftId, $owner, [
            'direction' => 'in',
            'amount' => '5.0000',
            'currency' => 'USD',
            'category_id' => $income->getKey(),
            'reason' => 'دریافت ثبت‌شده در شیفت',
            'idempotency_key' => 'cash-shift-ledger-mix-movement-0001',
        ]);

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '3.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'category_id' => $income->getKey(),
            'description' => 'دریافت دفترکل خارج از گردش مستقیم شیفت',
            'idempotency_key' => 'cash-shift-independent-inflow-0001',
            'occurred_at' => now()->toDateTimeString(),
        ]);

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '2.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'category_id' => $expense->getKey(),
            'description' => 'پرداخت دفترکل خارج از گردش مستقیم شیفت',
            'idempotency_key' => 'cash-shift-independent-outflow-0001',
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
            'closing_amount' => '16.0000',
        ]);

        $shift = DB::table('operations_cash_shifts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $shiftId)
            ->firstOrFail();

        $this->assertSame('16.0000', Decimal::add('0.0000', (string) $shift->expected_closing_amount));
        $this->assertSame('16.0000', Decimal::add('0.0000', (string) $shift->closing_amount));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) $shift->closing_difference_amount));
        $this->assertSame(1, DB::table('operations_cash_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('shift_id', $shiftId)
            ->count());

        $cashLedgerLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->get(['side', 'amount']);

        $this->assertCount(3, $cashLedgerLines);
        $debitTotal = '0.0000';
        $creditTotal = '0.0000';
        foreach ($cashLedgerLines as $line) {
            if ($line->side === 'debit') {
                $debitTotal = Decimal::add($debitTotal, (string) $line->amount);
            } else {
                $creditTotal = Decimal::add($creditTotal, (string) $line->amount);
            }
        }

        $this->assertSame('8.0000', $debitTotal);
        $this->assertSame('2.0000', $creditTotal);
    }

    public function test_customer_receivable_cash_payment_reconciles_to_open_cash_shift(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق دریافت مشتری با شیفت صندوق');

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $productId = $this->product($owner, $workspace, 'CASH-SHIFT-CUSTOMER-RECEIVABLE');
        $warehouseId = $this->warehouse($owner, $workspace, 'CASH-SHIFT-CUSTOMER-WAREHOUSE');
        $this->receiveValuedStock(
            $owner,
            $workspace,
            $productId,
            $warehouseId,
            '2.0000',
            '1.0000',
            'cash-shift-customer-opening-stock',
        );

        $operations = app(SharedOperationsService::class);
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری شیفت صندوق',
            'type' => 'customer',
        ]);
        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'cash-shift-customer-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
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

        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق دریافت مشتری',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        $shiftId = $operations->openShift($workspace->getKey(), $owner, [
            'financial_account_id' => $cashAccount->getKey(),
            'opening_amount' => '10.0000',
        ]);

        $documents = app(FinancialDocumentService::class);
        $paymentPayload = [
            'amount' => '1.5000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'cash-shift-customer-receipt-0001',
        ];
        $paymentId = $documents->receiveReceivable(
            $workspace->getKey(),
            $receivableId,
            $owner,
            $paymentPayload,
        );
        $this->assertSame($paymentId, $documents->receiveReceivable(
            $workspace->getKey(),
            $receivableId,
            $owner,
            $paymentPayload,
        ));
        $this->assertSame(1, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'cash-shift-customer-receipt-0001')
            ->count());

        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $payment->journal_entry_id,
            'financial_account_id' => $cashAccount->getKey(),
            'side' => 'debit',
            'amount' => '1.5000',
        ]);

        $ledgerEntryCountBeforeOverReceipt = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        try {
            $documents->receiveReceivable($workspace->getKey(), $receivableId, $owner, [
                'amount' => '3.0000',
                'financial_account_id' => $cashAccount->getKey(),
                'idempotency_key' => 'cash-shift-customer-overreceipt-0001',
            ]);
            $this->fail('A customer receivable must reject a receipt above its remaining balance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
        $this->assertSame($ledgerEntryCountBeforeOverReceipt, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $operations->closeShift($workspace->getKey(), $shiftId, $owner, [
            'closing_amount' => '11.5000',
        ]);
        $this->assertDatabaseHas('operations_cash_shifts', [
            'id' => $shiftId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'closed',
            'opening_amount' => '10.0000',
            'expected_closing_amount' => '11.5000',
            'closing_amount' => '11.5000',
            'closing_difference_amount' => '0.0000',
            'discrepancy_reason' => null,
        ]);
    }
}
