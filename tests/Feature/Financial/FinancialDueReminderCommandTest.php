<?php

namespace Tests\Feature\Financial;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FinancialDueReminderCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_reminder_command_queues_consent_checked_sms_and_webhook_once_per_receivable(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 04:45:00', 'UTC'));

        try {
            [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
            DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['timezone' => 'Asia/Tehran']);

            config(['services.sms.enabled' => true]);
            DB::table('sms_workspace_settings')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'sender_id' => 'LENYA',
                'enabled' => true,
                'transactional_enabled' => true,
                'marketing_enabled' => false,
                'daily_message_limit' => 100,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $operations = app(SharedOperationsService::class);
            $partyId = $operations->storeParty($workspace->getKey(), $owner, [
                'name' => 'مشتری سررسید',
                'type' => 'customer',
                'phone' => '+989120000001',
            ]);
            $productId = $operations->storeProduct($workspace->getKey(), $owner, [
                'idempotency_key' => 'due-reminder-product-0001',
                'sku' => 'DUE-REMINDER-001',
                'name' => 'خدمت سررسید',
                'type' => 'service',
                'unit' => 'عدد',
                'track_inventory' => false,
            ]);
            $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
                'code' => 'DUE-REMINDER-WH',
                'name' => 'انبار سررسید',
            ]);
            $saleId = $operations->createSale($workspace->getKey(), $owner, [
                'party_id' => $partyId,
                'warehouse_id' => $warehouseId,
                'currency' => 'IRR',
                'idempotency_key' => 'due-reminder-sale-0001',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => '100000',
                ]],
            ]);
            $operations->postSale($workspace->getKey(), $saleId, $owner, []);

            $receivableId = (int) DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleId)
                ->value('id');

            $this->assertGreaterThan(0, $receivableId);
            DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $receivableId)
                ->update([
                    'due_date' => '2026-12-06',
                    'status' => 'open',
                ]);

            DB::table('sms_consents')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'party_id' => $partyId,
                'category' => 'transactional',
                'status' => 'granted',
                'source' => 'workspace_admin',
                'recorded_by' => $owner->getKey(),
                'granted_at' => now(),
                'revoked_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('sms_templates')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'RECEIVABLE-DUE',
                'name' => 'یادآوری سررسید دریافتنی',
                'category' => 'transactional',
                'event_key' => 'financial.receivable.due_reminder',
                'body' => 'سند {{document_number}} سررسید شده است. مانده {{remaining_amount}} {{currency}}',
                'is_active' => true,
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $endpointId = (int) DB::table('api_webhook_endpoints')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'Due reminder endpoint',
                'url' => 'https://trusted.example.test/events',
                'signing_secret_encrypted' => Crypt::encryptString('test-due-reminder-webhook-secret'),
                'events' => json_encode(['financial.receivable.due_reminder'], JSON_THROW_ON_ERROR),
                'is_active' => true,
                'max_attempts' => 6,
                'timeout_seconds' => 10,
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $activeAdmin = User::factory()->create();
            DB::table('tenant_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $activeAdmin->getKey(),
                'role' => 'member',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('workspace_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $activeAdmin->getKey(),
                'role' => 'admin',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            app(CurrentTenant::class)->set($tenant);
            Bus::fake();

            // The previous workspace owner is no longer an eligible event actor.
            DB::table('users')
                ->where('id', $owner->getKey())
                ->update(['disabled_at' => now()]);

            $this->assertSame(0, Artisan::call('financial:send-due-reminders'));
            $this->assertSame(0, Artisan::call('financial:send-due-reminders'));

            $this->assertDatabaseCount('sms_messages', 1);
            $this->assertDatabaseHas('sms_messages', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'party_id' => $partyId,
                'event_key' => 'financial.receivable.due_reminder',
                'idempotency_key' => 'event:financial.receivable.due_reminder:'.$receivableId,
                'status' => 'queued',
            ]);

            $this->assertDatabaseCount('api_webhook_deliveries', 1);
            $this->assertDatabaseHas('api_webhook_deliveries', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'financial.receivable.due_reminder',
                'idempotency_key' => 'webhook:'.$endpointId.':financial.receivable.due_reminder:'.$receivableId,
                'status' => 'queued',
            ]);
        } finally {
            app(CurrentTenant::class)->set(null);
            Carbon::setTestNow();
        }
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'یادآوری مالی'],
            ['name' => 'سازمان یادآوری مالی', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}
