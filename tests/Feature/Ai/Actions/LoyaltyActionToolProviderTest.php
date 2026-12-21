<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\LoyaltyActionToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LoyaltyActionToolProviderTest extends TestCase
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

    public function test_loyalty_configuration_tools_require_approval_and_only_create_campaign_drafts(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $provider = app(LoyaltyActionToolProvider::class);
        $definitions = $provider->definitions($context);
        $keys = array_column($definitions, 'key');

        $this->assertSame([
            'loyalty.tier.create',
            'loyalty.reward.create',
            'loyalty.reward.status.set',
            'loyalty.campaign.draft.create',
        ], $keys);
        $registryKeys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('loyalty.tier.create', $registryKeys);
        $this->assertContains('loyalty.campaign.draft.create', $registryKeys);

        foreach ($definitions as $definition) {
            $this->assertSame('medium', $definition['risk']);
            $this->assertTrue($definition['requires_approval']);
            $this->assertSame(['operations.manage'], $definition['permissions']);
        }

        $cases = [
            ['loyalty.tier.create', ['code' => 'GOLD', 'name' => 'طلایی', 'minimum_points' => 100]],
            ['loyalty.reward.create', ['code' => 'DISC10', 'name' => 'تخفیف آزمایشی', 'points_cost' => 500, 'discount_amount' => '100000', 'currency' => 'IRR']],
            ['loyalty.reward.status.set', ['reward_id' => 1, 'is_active' => false]],
            ['loyalty.campaign.draft.create', ['name' => 'کمپین آزمایشی', 'bonus_points' => 50]],
        ];

        foreach ($cases as [$key, $arguments]) {
            $preview = app(ToolRegistry::class)->preview($key, $arguments, $context);
            $this->assertSame($key, $preview['operation']);
            $this->assertSame($workspace->name, $preview['workspace_name']);
            $this->assertNotSame('', $preview['subject_name']);
        }

        $this->assertSame(0, DB::table('loyalty_tiers')->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('loyalty_rewards')->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('loyalty_campaigns')->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('ai_action_runs')->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_loyalty_write_tools_are_filtered_for_members_without_operations_manage(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $memberContext = [
            ...$context,
            'user' => $member,
        ];
        $keys = array_column(app(ToolRegistry::class)->availableTo($memberContext), 'key');

        $this->assertNotContains('loyalty.tier.create', $keys);
        $this->assertNotContains('loyalty.reward.create', $keys);
        $this->assertNotContains('loyalty.campaign.draft.create', $keys);
    }


    public function test_loyalty_write_tools_are_hidden_for_suspended_tenant_membership(): void
    {
        [, $tenant, , $context] = $this->createBusinessContext();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $context['user']->getKey())
            ->update(['status' => 'inactive']);

        $this->assertSame([], app(LoyaltyActionToolProvider::class)->definitions($context));
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertNotContains('loyalty.tier.create', $keys);
    }

    public function test_loyalty_write_tools_are_hidden_for_disabled_stale_user_context(): void
    {
        [$owner, , , $context] = $this->createBusinessContext();
        $staleOwner = User::query()->findOrFail($owner->getKey());
        $context['user'] = $staleOwner;

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertSame([], app(LoyaltyActionToolProvider::class)->definitions($context));
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertNotContains('loyalty.reward.create', $keys);
    }


    /** @return array{0: User, 1: object, 2: object, 3: array<string, mixed>} */
    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری وفاداری'],
            ['name' => 'سازمان وفاداری', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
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
