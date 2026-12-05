<?php

namespace Tests\Feature\Integrations;

use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\WebhookService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WebhookDeliveryQueueTest extends TestCase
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
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function endpoint(User $owner, int $tenantId, int $workspaceId, array $events): int
    {
        return (int) DB::table('api_webhook_endpoints')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'name' => 'Endpoint آزمایشی',
            'url' => 'https://trusted.example.test/events',
            'signing_secret_encrypted' => encrypt('test-webhook-signing-secret'),
            'events' => json_encode($events, JSON_THROW_ON_ERROR),
            'is_active' => true,
            'max_attempts' => 6,
            'timeout_seconds' => 10,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_duplicate_webhook_delivery_key_is_persisted_only_once(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook deduplication');
        $endpointId = $this->endpoint($owner, $tenant->getKey(), $workspace->getKey(), ['sale.posted']);
        $idempotencyKey = 'webhook:'.$endpointId.':sale.posted:9001';
        $row = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => $idempotencyKey,
            'payload' => json_encode([
                'id' => 'test-event-9001',
                'event' => 'sale.posted',
                'data' => ['sale_id' => 9001],
            ], JSON_THROW_ON_ERROR),
            'status' => 'queued',
            'attempts' => 0,
            'manual_retry_count' => 0,
            'next_attempt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $first = DB::table('api_webhook_deliveries')->insertOrIgnore($row);
        $second = DB::table('api_webhook_deliveries')->insertOrIgnore($row);

        $this->assertSame(1, $first);
        $this->assertSame(0, $second);
        $this->assertSame(
            1,
            DB::table('api_webhook_deliveries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->count(),
        );
    }

    public function test_unsubscribed_event_does_not_create_delivery(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook event allowlist');
        $this->endpoint($owner, $tenant->getKey(), $workspace->getKey(), ['sale.returned']);

        $queued = app(WebhookService::class)->queueEvent(
            $workspace->getKey(),
            $owner,
            'sale.posted',
            9002,
            ['sale_id' => 9002],
            true,
        );

        $this->assertSame([], $queued);
        $this->assertSame(0, DB::table('api_webhook_deliveries')->count());
    }

    public function test_event_cannot_be_queued_through_another_tenant_workspace(): void
    {
        [$owner, $tenantA, $workspaceA] = $this->business('Webhook tenant A');
        [, , $workspaceB] = $this->business('Webhook tenant B');
        app(CurrentTenant::class)->set($tenantA);

        $this->expectException(ModelNotFoundException::class);

        app(WebhookService::class)->queueEvent(
            $workspaceB->getKey(),
            $owner,
            'sale.posted',
            9003,
            ['sale_id' => 9003],
            true,
        );
    }

    public function test_manual_retry_is_limited_to_three_requests_per_failed_delivery(): void
    {
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Webhook manual retry limit');
        $workspaceId = (int) $workspace->getKey();
        $endpointId = $this->endpoint(
            $owner,
            (int) $tenant->getKey(),
            $workspaceId,
            ['sale.posted'],
        );

        $deliveryId = (int) DB::table('api_webhook_deliveries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => 'webhook:manual-retry:'.$endpointId.':9004',
            'payload' => json_encode([
                'id' => 'test-event-9004',
                'event' => 'sale.posted',
                'data' => ['sale_id' => 9004],
            ], JSON_THROW_ON_ERROR),
            'status' => 'failed',
            'attempts' => 6,
            'manual_retry_count' => 0,
            'last_error' => 'Remote endpoint unavailable',
            'next_attempt_at' => null,
            'sending_at' => null,
            'delivered_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $webhooks = app(WebhookService::class);

        for ($retry = 1; $retry <= 3; $retry++) {
            if ($retry > 1) {
                DB::table('api_webhook_deliveries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $deliveryId)
                    ->update(['status' => 'failed', 'updated_at' => now()]);
            }

            $webhooks->retry($workspaceId, $deliveryId, $owner);

            $this->assertDatabaseHas('api_webhook_deliveries', [
                'id' => $deliveryId,
                'status' => 'queued',
                'attempts' => 0,
                'manual_retry_count' => $retry,
                'last_error' => null,
            ]);
        }

        DB::table('api_webhook_deliveries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('id', $deliveryId)
            ->update(['status' => 'failed', 'updated_at' => now()]);

        try {
            $webhooks->retry($workspaceId, $deliveryId, $owner);
            $this->fail('A fourth manual retry must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('delivery', $exception->errors());
        }

        $this->assertDatabaseHas('api_webhook_deliveries', [
            'id' => $deliveryId,
            'status' => 'failed',
            'manual_retry_count' => 3,
        ]);
        $this->assertSame(
            3,
            DB::table('audit_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('event_key', 'webhook.delivery.retry_requested')
                ->where('subject_id', $deliveryId)
                ->count(),
        );
    }

}
