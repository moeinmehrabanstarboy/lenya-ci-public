<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceSubscriptionReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_tenant_owner_can_read_current_subscription_without_internal_identifiers(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);
        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertContains('subscription.current.summary.read', $keys);

        $result = $registry->preview('subscription.current.summary.read', [], $context);
        $this->assertTrue($result['has_subscription']);
        $this->assertTrue($result['is_effective']);
        $this->assertSame('growth', $result['plan_code']);
        $this->assertSame('active', $result['status']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'tenant_id',
            'workspace_id',
            'subscription_id',
            'plan_id',
            'payment_provider',
            'provider_subscription_id',
            'provider_event_id',
            'writable_business_workspace_ids',
            'stripe_price_id',
            'payment_history',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_tenant_owner_can_compare_only_active_published_or_current_plans(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);
        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertContains('subscription.plans.catalog.read', $keys);

        $result = $registry->preview('subscription.plans.catalog.read', [], $context);

        $this->assertGreaterThan(0, $result['total']);
        $this->assertSame($result['returned'], count($result['plans']));
        $this->assertLessThanOrEqual(20, $result['returned']);
        $this->assertSame('growth', $result['current_plan_code']);
        $this->assertContains('growth', array_column($result['plans'], 'code'));
        $current = collect($result['plans'])->firstWhere('code', 'growth');
        $this->assertNotNull($current);
        $this->assertTrue($current['is_current']);
        $this->assertArrayHasKey('monthly_price_amount', $current);
        $this->assertArrayHasKey('yearly_price_amount', $current);
        $this->assertArrayHasKey('business_workspace_quota_mode', $current);
        $this->assertArrayHasKey('personal_finance_enabled', $current);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'tenant_id',
            'workspace_id',
            'subscription_id',
            'plan_id',
            'stripe_price_id',
            'stripe_yearly_price_id',
            'api_key',
            'checkout_url',
            'payment_provider',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_expired_subscription_is_not_reported_as_the_current_plan(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $tenant->subscription()->firstOrFail()->update([
            'status' => Subscription::STATUS_EXPIRED,
            'ends_at' => now()->subDay(),
        ]);

        $context = $this->trustedContext($owner, $tenant, $workspace);
        $registry = app(ToolRegistry::class);

        $current = $registry->preview('subscription.current.summary.read', [], $context);
        $this->assertTrue($current['has_subscription']);
        $this->assertFalse($current['is_effective']);
        $this->assertSame('', $current['plan_code']);
        $this->assertSame('', $current['plan_name']);
        $this->assertSame('expired', $current['status']);

        $catalog = $registry->preview('subscription.plans.catalog.read', [], $context);
        $this->assertSame('', $catalog['current_plan_code']);

        $growth = collect($catalog['plans'])->firstWhere('code', 'growth');
        if ($growth !== null) {
            $this->assertFalse($growth['is_current']);
        }
    }

    public function test_workspace_owner_without_tenant_ownership_cannot_read_subscription(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $workspaceOnlyOwner = User::factory()->create(['name' => 'مالک فضای کاری بدون مالکیت Tenant']);
        $tenant->users()->attach($workspaceOnlyOwner->getKey(), ['role' => 'member']);
        $workspace->users()->attach($workspaceOnlyOwner->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
        $context = $this->trustedContext($workspaceOnlyOwner, $tenant, $workspace);

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');

        $this->assertNotContains('subscription.current.summary.read', $keys);
        $this->assertNotContains('subscription.plans.catalog.read', $keys);
    }


    public function test_suspended_tenant_owner_no_longer_sees_subscription_tools(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');

        $this->assertNotContains('subscription.current.summary.read', $keys);
        $this->assertNotContains('subscription.plans.catalog.read', $keys);
    }

    public function test_disabled_allowlisted_tenant_owner_no_longer_sees_subscription_tools_with_stale_context(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $staleOwner = User::query()->findOrFail($owner->getKey());
        $context = $this->trustedContext($staleOwner, $tenant, $workspace);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');

        $this->assertNotContains('subscription.current.summary.read', $keys);
        $this->assertNotContains('subscription.plans.catalog.read', $keys);
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create(['name' => 'مالک اشتراک']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری اشتراک', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان اشتراک', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [$owner, $tenant, $workspace];
    }

    private function trustedContext(User $user, $tenant, $workspace): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Subscription read tools test',
        ]);

        return [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $user->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ];
    }
}
