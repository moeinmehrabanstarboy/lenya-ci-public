<?php

namespace Tests\Feature\Loyalty;

use App\Models\Plan;
use App\Models\User;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LoyaltyLedgerWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' organization', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        DB::table('organizations')
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        return [$owner, $tenant, $workspace];
    }

    private function customer(User $owner, int $workspaceId): int
    {
        return app(SharedOperationsService::class)->storeParty(
            $workspaceId,
            $owner,
            ['name' => 'Loyalty customer', 'type' => 'customer'],
        );
    }

    private function postedSale(User $owner, int $workspaceId, int $partyId, string $key): int
    {
        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspaceId, $owner, [
            'idempotency_key' => $key.'-product',
            'sku' => strtoupper($key).'-SKU',
            'name' => 'Loyalty product',
            'type' => 'product',
            'unit' => 'piece',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspaceId, $owner, [
            'code' => strtoupper($key).'-WH',
            'name' => 'Loyalty warehouse',
        ]);

        $operations->adjustInventory($workspaceId, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'idempotency_key' => $key.'-stock',
        ]);

        $saleId = $operations->createSale($workspaceId, $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => $key.'-sale',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '3.0000',
            ]],
        ]);
        $operations->postSale($workspaceId, $saleId, $owner, []);

        return $saleId;
    }

    private function configureProgram(int $workspaceId, User $owner, ?int $expiryDays = null): void
    {
        app(LoyaltyService::class)->configureProgram($workspaceId, $owner, [
            'name' => 'Loyalty program',
            'points_per_base_amount' => 10,
            'base_amount' => '1.0000',
            'point_value_amount' => '0.1000',
            'currency' => 'USD',
            'points_expire_days' => $expiryDays,
            'is_active' => true,
        ]);
    }

    public function test_sale_points_are_idempotent_and_partial_returns_reverse_them_proportionally(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Loyalty return workflow');
        $workspaceId = (int) $workspace->getKey();
        $partyId = $this->customer($owner, $workspaceId);
        $loyalty = app(LoyaltyService::class);
        $this->configureProgram($workspaceId, $owner);

        $membershipId = $loyalty->enroll($workspaceId, $partyId, $owner);
        $saleId = $this->postedSale($owner, $workspaceId, $partyId, 'loyalty-return');

        $loyalty->awardForPostedSale($workspaceId, $saleId, $owner);

        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'points_balance' => 60,
            'lifetime_points_earned' => 60,
            'lifetime_spend' => '6.0000',
        ]);
        $this->assertSame(
            1,
            DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('idempotency_key', 'sale:'.$saleId)
                ->count(),
        );

        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('sale_order_id', $saleId)
            ->value('id');

        $operations = app(SharedOperationsService::class);
        $operations->returnSale($workspaceId, $saleId, $owner, [
            'idempotency_key' => 'loyalty-return-part-1',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);

        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 30,
            'lifetime_spend' => '3.0000',
        ]);
        $this->assertDatabaseHas('loyalty_points_ledger', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'membership_id' => $membershipId,
            'entry_type' => 'return_reversal',
            'points_delta' => -30,
            'reverses_entry_id' => DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('idempotency_key', 'sale:'.$saleId)
                ->value('id'),
        ]);

        $operations->returnSale($workspaceId, $saleId, $owner, [
            'idempotency_key' => 'loyalty-return-part-2',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);

        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 0,
            'lifetime_spend' => '0.0000',
        ]);
        $this->assertSame(
            2,
            DB::table('loyalty_return_adjustments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('sale_order_id', $saleId)
                ->count(),
        );
    }

    public function test_expired_points_are_appended_once_and_do_not_reexpire(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Loyalty expiry workflow');
        $workspaceId = (int) $workspace->getKey();
        $partyId = $this->customer($owner, $workspaceId);
        $loyalty = app(LoyaltyService::class);
        $this->configureProgram($workspaceId, $owner, 1);
        $membershipId = $loyalty->enroll($workspaceId, $partyId, $owner);
        $saleId = $this->postedSale($owner, $workspaceId, $partyId, 'loyalty-expiry');

        $this->travel(2)->days();

        $this->assertSame(1, $loyalty->expireDuePoints());
        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 0,
            'lifetime_points_earned' => 60,
        ]);
        $this->assertDatabaseHas('loyalty_points_ledger', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'membership_id' => $membershipId,
            'entry_type' => 'expiry',
            'points_delta' => -60,
            'idempotency_key' => 'expiry:'.DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('idempotency_key', 'sale:'.$saleId)
                ->value('id'),
        ]);

        $this->assertSame(0, $loyalty->expireDuePoints());
        $this->assertSame(
            1,
            DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('entry_type', 'expiry')
                ->count(),
        );
    }
}
