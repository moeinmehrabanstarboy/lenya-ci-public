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
use Illuminate\Support\Facades\Crypt;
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

    public function test_successful_sale_snapshot_decrypts_seller_profile_identifiers_before_outbox_encryption(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'tax-snapshot-pii-product-0001',
            'sku' => 'TAX-PII-001',
            'name' => 'محصول آزمایشی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TAX-PII-WH',
            'name' => 'انبار آزمایش صورتحساب',
        ]);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری آزمایشی',
            'type' => 'customer',
        ]);
        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'tax-snapshot-pii-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '12.5000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);

        $ciphertextTin = Crypt::encryptString('123456789012');
        $ciphertextTerminal = Crypt::encryptString('TERMINAL-PII-01');
        $ciphertextEconomicCode = Crypt::encryptString('ECONOMIC-PII-01');

        DB::table('tax_invoice_profiles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'scope_key' => 'workspace',
            'seller_legal_name' => 'Lenya Test Seller',
            'taxpayer_identifier' => $ciphertextTin,
            'terminal_id' => $ciphertextTerminal,
            'economic_code' => $ciphertextEconomicCode,
            'credential_reference' => null,
            'environment' => 'sandbox',
            'provider_key' => 'unconfigured',
            'status' => 'ready_for_sandbox',
            'reviewed_at' => now(),
            'reviewed_by' => $owner->getKey(),
            'created_by' => $owner->getKey(),
            'updated_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $submissionId = app(CreateSalesTaxInvoiceSnapshot::class)->execute(
            $workspace,
            $owner,
            $saleOrderId,
        );

        $outbox = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first(['payload_ciphertext']);

        $payload = json_decode(
            Crypt::decryptString((string) $outbox->payload_ciphertext),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('123456789012', $payload['seller']['taxpayer_identifier']);
        $this->assertSame('TERMINAL-PII-01', $payload['seller']['terminal_id']);
        $this->assertSame('ECONOMIC-PII-01', $payload['seller']['economic_code']);
        $this->assertNotSame($ciphertextTin, $payload['seller']['taxpayer_identifier']);
        $this->assertNotSame($ciphertextTerminal, $payload['seller']['terminal_id']);
        $this->assertSame('awaiting_provider', DB::table('tax_invoice_outbox')->where('id', $submissionId)->value('status'));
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
            // This test verifies that a tax snapshot cannot bind to another
            // sale journal entry. Inventory COGS snapshots are covered by the
            // dedicated operations costing tests.
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TAX-SNAPSHOT-WH',
            'name' => 'انبار آزمایش صورتحساب',
        ]);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری آزمایشی',
            'type' => 'customer',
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
