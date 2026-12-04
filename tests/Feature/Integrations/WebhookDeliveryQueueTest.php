<?php

namespace Tests\Feature\Integrations;

use App\Jobs\SendWebhookDeliveryJob;
use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\WebhookService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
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

    public function test_duplicate_domain_event_creates_one_delivery_and_one_job(): void
    {
        Queue::fake();
        [$owner, $tenant, $workspace] = $this->business('Webhook deduplication');
        $this->endpoint($owner, $tenant->getKey(), $workspace->getKey(), ['sale.posted']);

        $payload = [
            'sale_id' => 9001,
            'total_amount' => '125.0000',
            'currency' => 'IRR',
        ];

        $first = app(WebhookService::class)->queueEvent(
            $workspace->getKey(),
            $owner,
            'sale.posted',
            9001,
            $payload,
            true,
        );
        $second = app(WebhookService::class)->queueEvent(
            $workspace->getKey(),
            $owner,
            'sale.posted',
            9001,
            $payload,
            true,
        );

        $this->assertCount(1, $first);
        $this->assertSame($first, $second);
        $this->assertSame(
            1,
            DB::table('api_webhook_deliveries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
        Queue::assertPushed(SendWebhookDeliveryJob::class, 1);
    }

    public function test_unsubscribed_event_does_not_create_delivery(): void
    {
        Queue::fake();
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
        Queue::assertNothingPushed();
    }

    public function test_event_cannot_be_queued_through_another_tenant_workspace(): void
    {
        Queue::fake();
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
}
