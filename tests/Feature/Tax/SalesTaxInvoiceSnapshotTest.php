<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tax\CreateSalesTaxInvoiceSnapshot;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesTaxInvoiceSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Tax snapshot integrity'],
            ['name' => 'Tax snapshot integrity organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    public function test_snapshot_rejects_a_sales_order_linked_to_another_sale_ledger_entry(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'tax-snapshot-product-0001',
            'sku' => 'TAX-SNAPSHOT-001',
            'name' => 'محصول آزمایشی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TAX-SNAPSHOT-WH',
            'name' => 'انبار آزمایش صورتحساب',
        ]);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری آزمایشی',
            'type' => 'customer',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'tax-snapshot-stock-0001',
        ]);

        $firstOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'tax-snapshot-sale-0001',
            'items' => [['product_id' => $productId, 'quantity' => '1.0000', 'unit_price' => '4.0000']],
        ]);
        $secondOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'tax-snapshot-sale-0002',
            'items' => [['product_id' => $productId, 'quantity' => '1.0000', 'unit_price' => '6.0000']],
        ]);

        $operations->postSale($workspace->getKey(), $firstOrderId, $owner, []);
        $operations->postSale($workspace->getKey(), $secondOrderId, $owner, []);

        $firstOrder = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstOrderId)
            ->first(['ledger_entry_id']);
        $secondOrder = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $secondOrderId)
            ->first(['ledger_entry_id']);

        $this->assertNotSame((int) $firstOrder->ledger_entry_id, (int) $secondOrder->ledger_entry_id);

        DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstOrderId)
            ->update(['ledger_entry_id' => $secondOrder->ledger_entry_id]);

        try {
            app(CreateSalesTaxInvoiceSnapshot::class)->execute($workspace, $owner, $firstOrderId);
            $this->fail('A sale must not create a tax snapshot from another sale ledger entry.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale_order', $exception->errors());
        }

        $this->assertDatabaseCount('tax_invoice_outbox', 0);
    }
}
