<?php

namespace Tests\Feature\Loyalty;

use App\Jobs\AwardLoyaltyCampaignJob;
use App\Jobs\SendSmsJob;
use App\Jobs\SendWebhookDeliveryJob;
use App\Models\Plan;
use App\Models\User;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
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
            'unit_cost' => '2.0000',
            'currency' => 'USD',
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
            'reason' => 'Partial customer return for loyalty integration test',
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
            'reason' => 'Partial customer return for loyalty integration test',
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

    public function test_partial_returns_restore_redeemed_points_and_reverse_newly_earned_points_proportionally(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Loyalty redemption return workflow');
        $workspaceId = (int) $workspace->getKey();
        $partyId = $this->customer($owner, $workspaceId);
        $loyalty = app(LoyaltyService::class);
        $this->configureProgram($workspaceId, $owner);

        $loyalty->enroll($workspaceId, $partyId, $owner);
        $this->postedSale($owner, $workspaceId, $partyId, 'loyalty-redemption-source');

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspaceId, $owner, [
            'idempotency_key' => 'loyalty-redemption-product',
            'sku' => 'LOYALTY-REDEMPTION-SKU',
            'name' => 'Loyalty redemption product',
            'type' => 'product',
            'unit' => 'piece',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspaceId, $owner, [
            'code' => 'LOYALTY-REDEMPTION-WH',
            'name' => 'Loyalty redemption warehouse',
        ]);
        $operations->adjustInventory($workspaceId, $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'loyalty-redemption-stock',
        ]);

        $saleId = $operations->createSale($workspaceId, $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'loyalty-redemption-sale',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '3.0000',
            ]],
        ]);
        $operations->postSale($workspaceId, $saleId, $owner, [
            'loyalty_points_redeemed' => 20,
        ]);

        $membershipId = (int) DB::table('loyalty_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('party_id', $partyId)
            ->value('id');

        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 80,
            'lifetime_points_earned' => 100,
            'lifetime_points_redeemed' => 20,
            'lifetime_spend' => '10.0000',
        ]);
        $this->assertDatabaseHas('loyalty_redemptions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'sale_order_id' => $saleId,
            'points_cost' => 20,
            'discount_amount' => '2.0000',
        ]);

        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('sale_order_id', $saleId)
            ->value('id');

        $operations->returnSale($workspaceId, $saleId, $owner, [
            'idempotency_key' => 'loyalty-redemption-return-1',
            'reason' => 'Partial customer return for loyalty integration test',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);

        $firstAdjustment = DB::table('loyalty_return_adjustments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('sale_order_id', $saleId)
            ->first();

        $this->assertNotNull($firstAdjustment);
        $this->assertSame(20, (int) $firstAdjustment->points_reversed);
        $this->assertSame(10, (int) $firstAdjustment->points_restored);
        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 70,
            'lifetime_points_redeemed' => 10,
            'lifetime_spend' => '8.0000',
        ]);

        $operations->returnSale($workspaceId, $saleId, $owner, [
            'idempotency_key' => 'loyalty-redemption-return-2',
            'reason' => 'Partial customer return for loyalty integration test',
            'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
        ]);

        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 60,
            'lifetime_points_earned' => 100,
            'lifetime_points_redeemed' => 0,
            'lifetime_spend' => '6.0000',
        ]);
        $this->assertSame(
            40,
            (int) DB::table('loyalty_return_adjustments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('sale_order_id', $saleId)
                ->sum('points_reversed'),
        );
        $this->assertSame(
            20,
            (int) DB::table('loyalty_return_adjustments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('sale_order_id', $saleId)
                ->sum('points_restored'),
        );
    }

    public function test_returning_an_earning_sale_after_points_are_spent_creates_debt_repaid_by_future_earnings(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Loyalty point debt workflow');
        $workspaceId = (int) $workspace->getKey();
        $partyId = $this->customer($owner, $workspaceId);
        $loyalty = app(LoyaltyService::class);
        $this->configureProgram($workspaceId, $owner);

        $membershipId = $loyalty->enroll($workspaceId, $partyId, $owner);
        $sourceSaleId = $this->postedSale($owner, $workspaceId, $partyId, 'loyalty-debt-source');
        $loyalty->awardForPostedSale($workspaceId, $sourceSaleId, $owner);

        $sourceOrder = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('id', $sourceSaleId)
            ->first();
        $sourceItem = DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('sale_order_id', $sourceSaleId)
            ->first();

        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 60,
        ]);

        $operations = app(SharedOperationsService::class);
        $operations->adjustInventory($workspaceId, $owner, [
            'product_id' => $sourceItem->product_id,
            'warehouse_id' => $sourceOrder->warehouse_id,
            'direction' => 'in',
            'quantity' => '4.0000',
            'unit_cost' => '2.0000',
            'currency' => 'USD',
            'idempotency_key' => 'loyalty-debt-restock-b',
        ]);

        DB::table('loyalty_programs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->update(['base_amount' => '100.0000', 'updated_at' => now()]);

        $spendingSaleId = $operations->createSale($workspaceId, $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $sourceOrder->warehouse_id,
            'currency' => 'USD',
            'idempotency_key' => 'loyalty-debt-spending-sale',
            'items' => [[
                'product_id' => $sourceItem->product_id,
                'quantity' => '4.0000',
                'unit_price' => '3.0000',
            ]],
        ]);

        $loyalty->redeemForSale(
            $workspaceId,
            $spendingSaleId,
            $owner,
            60,
            'loyalty-debt-redemption-0001',
        );
        $operations->postSale($workspaceId, $spendingSaleId, $owner, []);
        $loyalty->awardForPostedSale($workspaceId, $spendingSaleId, $owner);

        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 0,
            'lifetime_points_earned' => 60,
            'lifetime_points_redeemed' => 60,
        ]);

        $operations->returnSale($workspaceId, $sourceSaleId, $owner, [
            'idempotency_key' => 'loyalty-debt-source-return-0001',
            'reason' => 'Partial customer return for loyalty integration test',
            'items' => [[
                'order_item_id' => $sourceItem->id,
                'quantity' => '2.0000',
            ]],
        ]);

        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => -60,
            'lifetime_points_earned' => 60,
            'lifetime_points_redeemed' => 60,
        ]);
        $this->assertDatabaseHas('loyalty_points_ledger', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'membership_id' => $membershipId,
            'entry_type' => 'return_reversal',
            'points_delta' => -60,
            'balance_after' => -60,
            'reverses_entry_id' => DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('idempotency_key', 'sale:'.$sourceSaleId)
                ->value('id'),
        ]);

        DB::table('loyalty_programs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->update(['base_amount' => '1.0000', 'updated_at' => now()]);

        $recoverySaleId = $operations->createSale($workspaceId, $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $sourceOrder->warehouse_id,
            'currency' => 'USD',
            'idempotency_key' => 'loyalty-debt-recovery-sale',
            'items' => [[
                'product_id' => $sourceItem->product_id,
                'quantity' => '2.0000',
                'unit_price' => '3.0000',
            ]],
        ]);
        $operations->postSale($workspaceId, $recoverySaleId, $owner, []);
        $loyalty->awardForPostedSale($workspaceId, $recoverySaleId, $owner);

        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 0,
            'lifetime_points_earned' => 120,
            'lifetime_points_redeemed' => 60,
        ]);
        $this->assertDatabaseHas('loyalty_points_ledger', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'membership_id' => $membershipId,
            'entry_type' => 'earned',
            'source_type' => 'sale',
            'source_id' => $recoverySaleId,
            'points_delta' => 60,
            'balance_after' => 0,
        ]);
    }

    public function test_points_ledger_rejects_raw_updates_and_deletes_at_the_database_layer(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Loyalty append-only history');
        $workspaceId = (int) $workspace->getKey();
        $partyId = $this->customer($owner, $workspaceId);
        $loyalty = app(LoyaltyService::class);
        $this->configureProgram($workspaceId, $owner);

        $membershipId = $loyalty->enroll($workspaceId, $partyId, $owner);
        $saleId = $this->postedSale($owner, $workspaceId, $partyId, 'loyalty-append-only');
        $loyalty->awardForPostedSale($workspaceId, $saleId, $owner);

        $entry = DB::table('loyalty_points_ledger')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('membership_id', $membershipId)
            ->where('idempotency_key', 'sale:'.$saleId)
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame(60, (int) $entry->points_delta);
        $this->assertSame(60, (int) $entry->balance_after);

        $updateRejected = false;
        try {
            DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $entry->id)
                ->update(['points_delta' => 0, 'balance_after' => 0]);
        } catch (QueryException $exception) {
            $updateRejected = true;
            $this->assertStringContainsString('append-only', strtolower($exception->getMessage()));
        }

        $this->assertTrue($updateRejected, 'The database must reject updates to historical loyalty points entries.');

        $deleteRejected = false;
        try {
            DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $entry->id)
                ->delete();
        } catch (QueryException $exception) {
            $deleteRejected = true;
            $this->assertStringContainsString('append-only', strtolower($exception->getMessage()));
        }

        $this->assertTrue($deleteRejected, 'The database must reject deletes from the loyalty points ledger.');
        $this->assertDatabaseHas('loyalty_points_ledger', [
            'id' => $entry->id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'membership_id' => $membershipId,
            'points_delta' => 60,
            'balance_after' => 60,
        ]);
        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'points_balance' => 60,
        ]);
    }

    public function test_campaign_bonus_queues_consented_sms_and_webhook_without_creator_membership(): void
    {
        Queue::fake();
        config(['services.sms.enabled' => true]);

        [$owner, $tenant, $workspace] = $this->business('Campaign system notifications');
        $workspaceId = (int) $workspace->getKey();
        $partyId = $this->customer($owner, $workspaceId);
        DB::table('operations_parties')->where('id', $partyId)->update([
            'phone' => '09120000000',
        ]);

        $loyalty = app(LoyaltyService::class);
        $this->configureProgram($workspaceId, $owner);
        $membershipId = $loyalty->enroll($workspaceId, $partyId, $owner);

        DB::table('sms_workspace_settings')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'sender_id' => 'LENYA',
            'enabled' => true,
            'transactional_enabled' => true,
            'marketing_enabled' => false,
            'daily_message_limit' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $templateId = (int) DB::table('sms_templates')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'code' => 'loyalty-earned-campaign',
            'name' => 'Campaign points earned',
            'category' => 'transactional',
            'event_key' => 'loyalty.points.earned',
            'body' => '{{campaign_name}}: {{points_earned}} points. Balance: {{points_balance}}.',
            'is_active' => true,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('sms_consents')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'party_id' => $partyId,
            'category' => 'transactional',
            'status' => 'granted',
            'source' => 'recorded_consent',
            'recorded_by' => $owner->getKey(),
            'granted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $endpointId = (int) DB::table('api_webhook_endpoints')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'name' => 'Campaign points endpoint',
            'url' => 'https://trusted.example.test/events',
            'signing_secret_encrypted' => Crypt::encryptString('test-campaign-webhook-secret'),
            'events' => json_encode(['loyalty.points.earned'], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'max_attempts' => 6,
            'timeout_seconds' => 10,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $campaignId = $loyalty->storeCampaign($workspaceId, $owner, [
            'name' => 'Campaign notification award',
            'description' => 'A transactional notification follows a successful immutable ledger award.',
            'bonus_points' => 35,
            'starts_at' => null,
            'ends_at' => null,
            'audience' => [],
        ]);
        $loyalty->activateCampaign($workspaceId, $campaignId, $owner);

        // A delayed campaign worker must not require the creator to remain a
        // tenant/workspace member after the campaign was activated.
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'suspended']);

        $loyalty->awardCampaign($campaignId);

        $ledger = DB::table('loyalty_points_ledger')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('membership_id', $membershipId)
            ->where('idempotency_key', 'campaign:'.$campaignId.':membership:'.$membershipId)
            ->first();
        $this->assertNotNull($ledger);
        $this->assertSame(35, (int) $ledger->points_delta);

        $this->assertDatabaseHas('sms_messages', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'party_id' => $partyId,
            'template_id' => $templateId,
            'category' => 'transactional',
            'event_key' => 'loyalty.points.earned',
            'idempotency_key' => 'event:loyalty.points.earned:'.$ledger->id,
            'status' => 'queued',
            'created_by' => null,
        ]);

        $this->assertDatabaseHas('api_webhook_deliveries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'endpoint_id' => $endpointId,
            'event_key' => 'loyalty.points.earned',
            'idempotency_key' => 'webhook:'.$endpointId.':loyalty.points.earned:'.$ledger->id,
            'status' => 'queued',
        ]);

        Queue::assertPushed(SendSmsJob::class, 1);
        Queue::assertPushed(SendWebhookDeliveryJob::class, 1);

        // Simulate a retried campaign worker after the ledger commit. The same
        // ledger key prevents a second notification from being queued.
        DB::table('loyalty_campaigns')->where('id', $campaignId)->update([
            'status' => 'active',
            'updated_at' => now(),
        ]);
        $loyalty->awardCampaign($campaignId);

        $this->assertSame(1, DB::table('loyalty_points_ledger')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('membership_id', $membershipId)
            ->where('idempotency_key', 'campaign:'.$campaignId.':membership:'.$membershipId)
            ->count());
        $this->assertSame(1, DB::table('sms_messages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('idempotency_key', 'event:loyalty.points.earned:'.$ledger->id)
            ->count());
        $this->assertSame(1, DB::table('api_webhook_deliveries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('idempotency_key', 'webhook:'.$endpointId.':loyalty.points.earned:'.$ledger->id)
            ->count());
    }

    public function test_queued_campaign_stops_without_awarding_points_after_workspace_downgrade(): void
    {
        Queue::fake();

        [$owner, $tenant, $firstWorkspace] = $this->business('Loyalty campaign downgrade first workspace');
        $readOnlyWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Loyalty campaign downgrade over quota'],
            ['name' => 'Loyalty campaign downgrade over quota organization', 'business_type' => 'retail'],
        );
        $workspaceId = (int) $readOnlyWorkspace->getKey();
        $partyId = $this->customer($owner, $workspaceId);
        $loyalty = app(LoyaltyService::class);
        $this->configureProgram($workspaceId, $owner);
        $membershipId = $loyalty->enroll($workspaceId, $partyId, $owner);

        $campaignId = $loyalty->storeCampaign($workspaceId, $owner, [
            'name' => 'Queued before downgrade',
            'description' => 'The worker must re-check current workspace write entitlement.',
            'bonus_points' => 40,
            'starts_at' => null,
            'ends_at' => null,
            'audience' => [],
        ]);

        $loyalty->activateCampaign($workspaceId, $campaignId, $owner);
        Queue::assertPushed(AwardLoyaltyCampaignJob::class);

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        app(ChangeSubscriptionPlan::class)->execute($tenant, $businessPlan->getKey(), $owner, [$firstWorkspace->getKey()]);

        $loyalty->awardCampaign($campaignId);

        $this->assertDatabaseHas('loyalty_campaigns', [
            'id' => $campaignId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'status' => 'failed',
        ]);
        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $membershipId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'points_balance' => 0,
            'lifetime_points_earned' => 0,
        ]);
        $this->assertDatabaseMissing('loyalty_points_ledger', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'membership_id' => $membershipId,
            'entry_type' => 'campaign_bonus',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'event_key' => 'loyalty.campaign.failed',
            'subject_id' => $campaignId,
        ]);
    }

    public function test_campaign_audience_and_worker_replay_are_idempotent_after_partial_completion(): void
    {
        Queue::fake();

        [$owner, $tenant, $workspace] = $this->business('Loyalty campaign replay workflow');
        $workspaceId = (int) $workspace->getKey();
        $qualifiedPartyId = $this->customer($owner, $workspaceId);
        $unqualifiedPartyId = app(SharedOperationsService::class)->storeParty(
            $workspaceId,
            $owner,
            ['name' => 'Unqualified loyalty customer', 'type' => 'customer'],
        );

        $loyalty = app(LoyaltyService::class);
        $this->configureProgram($workspaceId, $owner);
        $qualifiedMembershipId = $loyalty->enroll($workspaceId, $qualifiedPartyId, $owner);
        $unqualifiedMembershipId = $loyalty->enroll($workspaceId, $unqualifiedPartyId, $owner);

        $saleId = $this->postedSale($owner, $workspaceId, $qualifiedPartyId, 'loyalty-campaign-audience');
        $loyalty->awardForPostedSale($workspaceId, $saleId, $owner);

        $campaignId = $loyalty->storeCampaign($workspaceId, $owner, [
            'name' => 'Minimum spend bonus',
            'description' => 'Only customers with recorded lifetime spend qualify.',
            'bonus_points' => 25,
            'starts_at' => null,
            'ends_at' => null,
            'audience' => [
                'minimum_lifetime_spend' => '1.0000',
            ],
        ]);

        $loyalty->activateCampaign($workspaceId, $campaignId, $owner);
        Queue::assertPushed(AwardLoyaltyCampaignJob::class);

        $loyalty->awardCampaign($campaignId);

        $this->assertDatabaseHas('loyalty_campaigns', [
            'id' => $campaignId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $qualifiedMembershipId,
            'points_balance' => 85,
            'lifetime_points_earned' => 85,
            'lifetime_spend' => '6.0000',
        ]);
        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $unqualifiedMembershipId,
            'points_balance' => 0,
            'lifetime_points_earned' => 0,
            'lifetime_spend' => '0.0000',
        ]);

        $campaignLedgerKey = 'campaign:'.$campaignId.':membership:'.$qualifiedMembershipId;
        $this->assertSame(
            1,
            DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('membership_id', $qualifiedMembershipId)
                ->where('entry_type', 'campaign_bonus')
                ->where('idempotency_key', $campaignLedgerKey)
                ->count(),
        );

        // Simulate recovery after ledger writes completed but before the worker
        // could durably mark the campaign as completed.
        DB::table('loyalty_campaigns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('id', $campaignId)
            ->update(['status' => 'failed', 'updated_at' => now()]);

        $loyalty->activateCampaign($workspaceId, $campaignId, $owner);
        $loyalty->awardCampaign($campaignId);

        $this->assertDatabaseHas('loyalty_campaigns', [
            'id' => $campaignId,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('loyalty_memberships', [
            'id' => $qualifiedMembershipId,
            'points_balance' => 85,
            'lifetime_points_earned' => 85,
        ]);
        $this->assertSame(
            1,
            DB::table('loyalty_points_ledger')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('membership_id', $qualifiedMembershipId)
                ->where('entry_type', 'campaign_bonus')
                ->where('idempotency_key', $campaignLedgerKey)
                ->count(),
        );
    }
    public function test_suspended_tenant_owner_cannot_configure_loyalty_program_directly(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Loyalty suspended owner authorization');

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'suspended']);

        try {
            app(LoyaltyService::class)->configureProgram(
                (int) $workspace->getKey(),
                $owner,
                [
                    'name' => 'Must not be configured',
                    'points_per_base_amount' => 10,
                    'base_amount' => '1.0000',
                    'point_value_amount' => '0.1000',
                    'currency' => 'USD',
                    'points_expire_days' => null,
                    'is_active' => true,
                ],
            );
            $this->fail('A suspended Tenant owner must not configure a Loyalty program.');
        } catch (AuthorizationException) {
            // Direct service invocation must revalidate persisted account membership.
        }

        $this->assertDatabaseMissing('loyalty_programs', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'Must not be configured',
        ]);
    }

    public function test_inactive_tenant_member_cannot_access_loyalty_with_stale_active_workspace_membership(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Loyalty inactive tenant membership');

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        app(LoyaltyService::class)->dashboard(
            (int) $workspace->getKey(),
            $owner,
        );
    }

}
