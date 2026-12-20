<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\WebhookService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WebhookDeliveryStatusReadToolTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_webhook_status_read_returns_only_aggregate_delivery_counts(): void
    {
        Bus::fake();
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $endpointId = $this->createEndpoint($owner, $tenant->getKey(), $workspace->getKey());

        $first = app(WebhookService::class)->queueEvent(
            (int) $workspace->getKey(),
            $owner,
            'sale.posted',
            1001,
            ['party_name' => 'نام محرمانه طرف حساب', 'amount' => '900.0000'],
        );
        $second = app(WebhookService::class)->queueEvent(
            (int) $workspace->getKey(),
            $owner,
            'sale.posted',
            1002,
            ['party_name' => 'طرف حساب دوم', 'amount' => '1200.0000'],
        );
        $this->assertCount(1, $first);
        $this->assertCount(1, $second);

        DB::table('api_webhook_deliveries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $first[0])
            ->update(['status' => 'failed', 'updated_at' => now()]);

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('integrations.webhook.delivery.summary.read', $keys);

        $result = app(ToolRegistry::class)->preview(
            'integrations.webhook.delivery.summary.read',
            [],
            $context,
        );

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(30, $result['period_days']);
        $this->assertSame(2, $result['total_deliveries']);
        $counts = collect($result['by_status'])->keyBy('status');
        $this->assertSame(1, $counts->get('queued')['count']);
        $this->assertSame(1, $counts->get('failed')['count']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'trusted.example.test',
            'test-webhook-signing-secret',
            'نام محرمانه طرف حساب',
            'طرف حساب دوم',
            'payload',
            'payload_ciphertext',
            'last_error',
            'response_status',
            'endpoint_id',
            'delivery_id',
            'tenant_id',
            'workspace_id',
            'idempotency_key',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
        $this->assertGreaterThan(0, $endpointId);
    }

    public function test_webhook_status_read_denies_users_without_tenant_membership(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview(
            'integrations.webhook.delivery.summary.read',
            [],
            [...$context, 'user' => $outsider],
        );
    }

    public function test_workspace_members_without_workspace_wide_role_do_not_receive_webhook_status_tool(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $keys = array_column(app(ToolRegistry::class)->availableTo([
            ...$context,
            'user' => $member,
        ]), 'key');

        $this->assertNotContains('integrations.webhook.delivery.summary.read', $keys);
    }

    private function createEndpoint(User $owner, int $tenantId, int $workspaceId): int
    {
        return (int) DB::table('api_webhook_endpoints')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'name' => 'Webhook status fixture',
            'url' => 'https://trusted.example.test/events',
            'signing_secret_encrypted' => Crypt::encryptString('test-webhook-signing-secret'),
            'events' => json_encode(['sale.posted'], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'max_attempts' => 6,
            'timeout_seconds' => 10,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گزارش Webhook'],
            ['name' => 'سازمان گزارش Webhook', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'request_id' => (string) Str::uuid(),
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}
