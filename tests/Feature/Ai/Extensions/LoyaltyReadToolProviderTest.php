<?php

namespace Tests\Feature\Ai\Extensions;

use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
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
        }
    }
}
