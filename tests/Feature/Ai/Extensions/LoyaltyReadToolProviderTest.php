<?php

namespace Tests\Feature\Ai\Extensions;

use App\Ai\Actions\Providers\LoyaltyReadToolProvider;
use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceRole;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LoyaltyReadToolProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_loyalty_overview_reads_program_and_aggregates_without_member_identity(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری هوش وفاداری'],
            [
                'name' => 'سازمان هوش وفاداری',
                'business_type' => 'retail',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $partyId = app(SharedOperationsService::class)->storeParty(
            $workspace->getKey(),
            $owner,
            [
                'name' => 'مشتری خصوصی وفاداری',
                'type' => 'customer',
                'phone' => '09121112233',
                'email' => 'loyalty-private@example.test',
            ],
        );

        $loyalty = app(LoyaltyService::class);
        $loyalty->configureProgram($workspace->getKey(), $owner, [
            'name' => 'برنامه وفاداری هوشمند',
            'points_per_base_amount' => 10,
            'base_amount' => '1000.0000',
            'point_value_amount' => '0.0000',
            'currency' => 'IRR',
            'points_expire_days' => 365,
            'is_active' => true,
        ]);
        $tierId = $loyalty->storeTier($workspace->getKey(), $owner, [
            'code' => 'GOLD',
            'name' => 'طلایی',
            'minimum_points' => 100,
            'minimum_lifetime_spend' => '0.0000',
            'sort_order' => 1,
            'benefits' => ['پشتیبانی ویژه'],
            'is_active' => true,
        ]);
        $loyalty->storeReward($workspace->getKey(), $owner, [
            'code' => 'POINTS-REWARD',
            'name' => 'پاداش امتیازی',
            'points_cost' => 50,
            'discount_amount' => '10000.0000',
            'currency' => 'IRR',
            'usage_limit' => 20,
            'is_active' => true,
        ]);
        $membershipId = $loyalty->enroll($workspace->getKey(), $partyId, $owner);
        DB::table('loyalty_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $membershipId)
            ->update(['tier_id' => $tierId]);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Loyalty overview integration',
        ]);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => 'وضعیت برنامه وفاداری را خلاصه کن.',
        ];

        $extensions = app(AiExtensionRegistry::class);
        $keys = array_column($extensions->toolDefinitions($context), 'key');
        $this->assertContains('loyalty.overview.read', $keys);

        // Exercise the domain read directly first so any service/schema failure is reported
        // at its source instead of being hidden by the registry's stable runtime wrapper.
        $serviceOverview = $loyalty->assistantOverview((int) $workspace->getKey(), $owner);
        $this->assertSame([
            ['tier_name' => 'طلایی', 'members_count' => 1],
        ], $serviceOverview['analytics']['tier_distribution']);

        $preview = $extensions->preview('loyalty.overview.read', [], $context);
        $result = $preview['result'];

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertTrue($result['program_configured']);
        $this->assertSame('برنامه وفاداری هوشمند', $result['program']['name']);
        $this->assertSame(365, $result['program']['points_expire_days']);
        $this->assertSame(1, $result['summary']['active_members']);
        $this->assertCount(1, $result['tiers']);
        $this->assertSame('GOLD', $result['tiers'][0]['code']);
        $this->assertCount(1, $result['rewards']);
        $this->assertSame('POINTS-REWARD', $result['rewards'][0]['code']);

        $this->assertArrayNotHasKey('members', $result);
        $this->assertArrayNotHasKey('topMembers', $result);
        $this->assertArrayNotHasKey('workspace', $result);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'مشتری خصوصی وفاداری',
            '09121112233',
            'loyalty-private@example.test',
            'party_id',
            'membership_id',
            'member_number',
            'phone',
            'email',
            'topMembers',
            'discount_amount',
            'tenant_id',
            'workspace_id',
        ] as $sensitiveValue) {
            $this->assertStringNotContainsString(mb_strtolower($sensitiveValue), mb_strtolower($encoded));
        
    public function test_loyalty_read_tools_are_hidden_for_disabled_accounts_and_suspended_tenant_memberships(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Loyalty identity scope workspace'],
            ['name' => 'Loyalty identity scope organization', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $context = [
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
        ];
        $provider = app(LoyaltyReadToolProvider::class);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->assertSame([], $provider->definitions($context));

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'active']);

        $staleOwner = User::query()->findOrFail($owner->getKey());
        $context['user'] = $staleOwner;
        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertSame([], $provider->definitions($context));
    }


}
    }

    public function test_manager_can_read_one_loyalty_balance_without_customer_identity_or_ledger_data(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری موجودی وفاداری'],
            ['name' => 'سازمان موجودی وفاداری', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $partyId = app(SharedOperationsService::class)->storeParty(
            $workspace->getKey(),
            $owner,
            [
                'name' => 'هویت محرمانه عضو وفاداری',
                'type' => 'customer',
                'phone' => '09129998877',
                'email' => 'private-loyalty-member@example.test',
            ],
        );

        $loyalty = app(LoyaltyService::class);
        $loyalty->configureProgram($workspace->getKey(), $owner, [
            'name' => 'برنامه وفاداری مدیران',
            'points_per_base_amount' => 1,
            'base_amount' => '1000.0000',
            'point_value_amount' => '0.0000',
            'currency' => 'IRR',
            'points_expire_days' => null,
            'is_active' => true,
        ]);
        $tierId = $loyalty->storeTier($workspace->getKey(), $owner, [
            'code' => 'SILVER',
            'name' => 'نقره‌ای',
            'minimum_points' => 100,
            'minimum_lifetime_spend' => '0.0000',
            'sort_order' => 1,
            'benefits' => ['مزایای پایه'],
            'is_active' => true,
        ]);
        $membershipId = $loyalty->enroll($workspace->getKey(), $partyId, $owner);
        DB::table('loyalty_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $membershipId)
            ->update([
                'tier_id' => $tierId,
                'points_balance' => 245,
            ]);
        $memberNumber = (string) DB::table('loyalty_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $membershipId)
            ->value('member_number');

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Loyalty member balance integration',
        ]);
        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => 'موجودی امتیاز عضو مشخص‌شده را بررسی کن.',
        ];

        $extensions = app(AiExtensionRegistry::class);
        $ownerKeys = array_column($extensions->toolDefinitions($context), 'key');
        $this->assertContains('loyalty.overview.read', $ownerKeys);
        $this->assertContains('loyalty.member.balance.read', $ownerKeys);

        $preview = $extensions->preview('loyalty.member.balance.read', [
            'member_number' => strtolower($memberNumber),
        ], $context);
        $result = $preview['result'];

        $this->assertSame($memberNumber, $result['member_number']);
        $this->assertSame('active', $result['status']);
        $this->assertSame(245, $result['points_balance']);
        $this->assertSame('نقره‌ای', $result['tier_name']);
        $this->assertNotSame('', $result['joined_at']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'هویت محرمانه عضو وفاداری',
            '09129998877',
            'private-loyalty-member@example.test',
            'party_id',
            'membership_id',
            'phone',
            'email',
            'ledger',
            'redemptions',
        ] as $privateField) {
            $this->assertStringNotContainsString(mb_strtolower($privateField), mb_strtolower($encoded));
        }

        $regularMember = User::factory()->create();
        $tenant->users()->attach($regularMember->getKey(), ['role' => 'member']);
        $workspace->users()->attach($regularMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $regularConversation = AiConversation::query()->create([
            'user_id' => $regularMember->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Regular loyalty member access test',
        ]);
        $regularContext = [
            ...$context,
            'request_id' => (string) Str::uuid(),
            'user' => $regularMember,
            'user_id' => (int) $regularMember->getKey(),
            'conversation_id' => (int) $regularConversation->getKey(),
        ];
        $regularKeys = array_column(app(LoyaltyReadToolProvider::class)->definitions($regularContext), 'key');
        $this->assertContains('loyalty.overview.read', $regularKeys);
        $this->assertNotContains('loyalty.member.balance.read', $regularKeys);

        $branchManager = User::factory()->create();
        $tenant->users()->attach($branchManager->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'loyalty-branch-manager-test',
            'name' => 'مدیر محدود به شعبه باشگاه',
            'permissions' => ['operations.view', 'operations.manage'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($branchManager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'loyalty-branch-manager-test',
            'status' => 'active',
        ]);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه محدود وفاداری',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $branchManager->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchManagerConversation = AiConversation::query()->create([
            'user_id' => $branchManager->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Branch manager loyalty access test',
        ]);
        $branchManagerContext = [
            ...$context,
            'request_id' => (string) Str::uuid(),
            'user' => $branchManager,
            'user_id' => (int) $branchManager->getKey(),
            'conversation_id' => (int) $branchManagerConversation->getKey(),
        ];
        $branchManagerKeys = array_column(app(LoyaltyReadToolProvider::class)->definitions($branchManagerContext), 'key');
        $this->assertNotContains('loyalty.member.balance.read', $branchManagerKeys);
    }
}
