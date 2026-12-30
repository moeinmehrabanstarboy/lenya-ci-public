<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\Plan;
use App\Models\PlatformReward;
use App\Models\RewardRedemption;
use App\Models\Subscription;
use App\Models\SubscriptionRewardGrant;
use App\Models\Tenant;
use App\Models\Workspace;
use App\Models\User;
use App\Services\PlatformMissions\PointsLedgerService;
use App\Services\PlatformMissions\RewardRedemptionService;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RewardRedemptionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_redemption_debits_points_once_and_creates_a_real_temporary_entitlement_grant(): void
    {
        [$user, $tenant, $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 1500, 'اعتبار آزمایشی', 'test:reward:credit', 'test', expiresAt: now()->addYear());

        $service = app(RewardRedemptionService::class);
        $first = $service->redeem($user, $reward, 'test:redemption:once:0001');
        $retry = $service->redeem($user, $reward, 'test:redemption:once:0001');

        $this->assertSame($first->getKey(), $retry->getKey());
        $this->assertSame('active', $first->status);
        $this->assertSame(500, $points->balance($user));
        $this->assertDatabaseCount('reward_redemptions', 1);
        $this->assertDatabaseCount('subscription_reward_grants', 1);

        app(CurrentTenant::class)->set($tenant);
        $snapshot = app(EntitlementService::class)->snapshotForTenant($tenant);
        $this->assertSame(1, $snapshot['features']['business_workspaces']['limit']);

        $grant = SubscriptionRewardGrant::query()
            ->where('source_redemption_id', $first->getKey())
            ->firstOrFail();
        $this->assertSame(10, $grant->quota_snapshot['workspace_members']);
        $this->assertSame(3, $grant->quota_snapshot['workspace_branches']);

        $workspace = new Workspace([
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
        ]);
        $workspace->setAttribute('id', 987654);

        // A temporary plan grant must not inherit future edits to the live
        // catalogue after issuance; numeric quotas are resolved from its snapshot.
        DB::table('plan_quotas')
            ->where('plan_id', $grant->plan_id)
            ->where('quota_key', 'workspace_members')
            ->update(['quota_limit' => 99]);
        DB::table('plan_quotas')
            ->where('plan_id', $grant->plan_id)
            ->where('quota_key', 'workspace_branches')
            ->update(['quota_limit' => 77]);

        $entitlements = app(EntitlementService::class);
        $this->assertSame(10, $entitlements->workspaceMemberQuota($tenant, $workspace)['limit']);
        $this->assertSame(3, $entitlements->workspaceBranchQuota($tenant, $workspace)['limit']);

        $grant->quota_snapshot = [
            ...$grant->quota_snapshot,
            'workspace_members' => 100,
        ];
        try {
            $grant->save();
            $this->fail('Reward grant quota snapshots must be immutable after issuance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('grant', $exception->errors());
        }

        try {
            DB::table('subscription_reward_grants')
                ->where('id', $grant->getKey())
                ->update(['quota_snapshot' => json_encode(['workspace_members' => 100], JSON_THROW_ON_ERROR)]);
            $this->fail('Direct SQL must not mutate reward grant entitlement snapshots.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }

        $grant->refresh();
        $this->assertSame(10, $grant->quota_snapshot['workspace_members']);
        $this->assertSame(3, $grant->quota_snapshot['workspace_branches']);
    }

    public function test_insufficient_points_roll_back_redemption_and_grant_creation(): void
    {
        [$user, , $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 400, 'اعتبار آزمایشی', 'test:reward:small-credit', 'test');

        try {
            app(RewardRedemptionService::class)->redeem($user, $reward, 'test:redemption:insufficient');
            $this->fail('A reward must not be redeemed without enough points.');
        } catch (ValidationException) {
            $this->assertSame(400, $points->balance($user));
            $this->assertDatabaseCount('reward_redemptions', 0);
            $this->assertDatabaseCount('subscription_reward_grants', 0);
        }
    }

    public function test_a_user_cannot_stack_overlapping_temporary_reward_grants(): void
    {
        [$user, , $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 3000, 'اعتبار آزمایشی', 'test:reward:stack-credit', 'test');

        $service = app(RewardRedemptionService::class);
        $service->redeem($user, $reward, 'test:redemption:first-grant');
        $secondReward = PlatformReward::query()->create([
            'code' => 'second-reward-'.str()->random(8),
            'title' => 'پاداش دوم',
            'reward_type' => 'temporary_plan',
            'target_plan_id' => $reward->target_plan_id,
            'points_cost' => 1000,
            'duration_days' => 30,
            'max_per_user' => 1,
            'status' => 'active',
        ]);

        $this->expectException(ValidationException::class);
        $service->redeem($user, $secondReward, 'test:redemption:second-grant');
    }

    public function test_zero_per_user_limit_means_unlimited_redemptions(): void
    {
        [$user, , $reward] = $this->fixture();
        $reward->forceFill(['max_per_user' => 0])->save();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 1000, 'اعتبار آزمایشی', 'test:reward:unlimited-credit', 'test');

        $redemption = app(RewardRedemptionService::class)->redeem(
            $user,
            $reward,
            'test:redemption:unlimited-limit',
        );

        $this->assertSame('active', $redemption->status);
        $this->assertSame(0, $points->balance($user));
        $this->assertDatabaseHas('reward_redemptions', [
            'id' => $redemption->getKey(),
            'status' => 'active',
        ]);
    }

    public function test_paid_business_plan_prevents_a_no_value_reward_redemption(): void
    {
        [$user, $tenant, $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 1500, 'اعتبار آزمایشی', 'test:reward:paid-plan-credit', 'test');

        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->firstOrFail();
        $subscription->forceFill(['plan_id' => $reward->target_plan_id])->save();

        try {
            app(RewardRedemptionService::class)->redeem($user, $reward, 'test:redemption:paid-plan');
            $this->fail('A user with an equal paid plan must not spend points on a redundant reward.');
        } catch (ValidationException) {
            $this->assertSame(1500, $points->balance($user));
            $this->assertDatabaseCount('reward_redemptions', 0);
            $this->assertDatabaseCount('subscription_reward_grants', 0);
        }
    }

    public function test_expired_reward_grant_is_removed_from_effective_entitlements(): void
    {
        [$user, $tenant, $reward] = $this->fixture();
        app(PointsLedgerService::class)->credit($user, 1500, 'اعتبار آزمایشی', 'test:reward:expire-credit', 'test');

        $redemption = app(RewardRedemptionService::class)->redeem($user, $reward, 'test:redemption:expire-grant');
        $grant = SubscriptionRewardGrant::query()->where('source_redemption_id', $redemption->getKey())->firstOrFail();

        app(CurrentTenant::class)->set($tenant);
        $this->assertSame(1, app(EntitlementService::class)->snapshotForTenant($tenant)['features']['business_workspaces']['limit']);

        $this->travel(31)->days();
        $this->artisan('platform-missions:expire-reward-grants --limit=50')->assertExitCode(0);

        $this->assertSame('expired', $grant->fresh()->status);
        $this->assertSame('expired', RewardRedemption::query()->findOrFail($redemption->getKey())->status);
        $this->assertSame(0, app(EntitlementService::class)->snapshotForTenant($tenant)['features']['business_workspaces']['limit']);
    }

    public function test_reward_can_grant_any_active_plan_with_valid_entitlements(): void
    {
        [$user] = $this->fixture();

        $targetPlan = Plan::query()->create([
            'code' => 'professional-'.str()->lower(str()->random(6)),
            'name' => 'Professional',
            'tagline' => 'Professional plan',
            'level' => 30,
            'is_active' => true,
            'is_published' => true,
            'sort_order' => 30,
            'price_amount' => 0,
            'yearly_price_amount' => 0,
            'price_currency' => 'IRR',
            'billing_interval' => 'monthly',
            'tax_inclusive' => false,
        ]);
        $targetPlan->entitlements()->create([
            'feature_key' => 'advanced_reports',
            'value' => ['enabled' => true, 'limit' => 5],
        ]);

        $reward = PlatformReward::query()->create([
            'code' => 'professional-reward-'.str()->lower(str()->random(8)),
            'title' => 'دسترسی حرفه‌ای',
            'reward_type' => 'temporary_plan',
            'target_plan_id' => $targetPlan->getKey(),
            'points_cost' => 1000,
            'duration_days' => 14,
            'max_per_user' => 1,
            'status' => 'active',
        ]);

        $points = app(PointsLedgerService::class);
        $points->credit($user, 1500, 'اعتبار آزمایشی', 'test:reward:professional-plan', 'test');

        $redemption = app(RewardRedemptionService::class)->redeem(
            $user,
            $reward,
            'test:redemption:professional-plan',
        );

        $grant = SubscriptionRewardGrant::query()
            ->where('source_redemption_id', $redemption->getKey())
            ->firstOrFail();

        $this->assertSame('active', $redemption->status);
        $this->assertSame((int) $targetPlan->getKey(), (int) $grant->plan_id);
        $this->assertSame(500, $points->balance($user));
        $this->assertSame(['advanced_reports'], array_keys($grant->entitlement_snapshot));
        $this->assertTrue((bool) $grant->entitlement_snapshot['advanced_reports']['enabled']);
        $this->assertSame(5, (int) $grant->entitlement_snapshot['advanced_reports']['limit']);
    }

    /**
     * @return array{User, Tenant, PlatformReward}
     */

    public function test_disabled_account_cannot_redeem_platform_rewards_or_spend_points(): void
    {
        [$user, , $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 1500, 'اعتبار آزمایشی', 'test:disabled-reward:credit', 'test');
        $user->forceFill(['disabled_at' => now()])->save();

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(RewardRedemptionService::class)->redeem($user, $reward, 'test:disabled-reward:redeem');
    }

    private function fixture(): array
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'فضای شخصی آزمایشی',
            'created_by' => $user->getKey(),
            'personal_owner_id' => $user->getKey(),
        ]);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->firstOrCreate(
            ['code' => 'business'],
            [
                'name' => 'Business',
                'level' => 20,
                'is_active' => true,
                'is_published' => true,
                'sort_order' => 20,
                'price_amount' => 0,
                'yearly_price_amount' => 0,
                'price_currency' => 'IRR',
                'billing_interval' => 'monthly',
                'tax_inclusive' => false,
            ],
        );
        $plan->entitlements()->updateOrCreate(
            ['feature_key' => 'business_workspaces'],
            ['value' => ['enabled' => true, 'limit' => 1]],
        );

        $personalPlan = Plan::query()->firstOrCreate(
            ['code' => 'personal'],
            [
                'name' => 'Personal',
                'level' => 10,
                'is_active' => true,
                'is_published' => true,
                'sort_order' => 10,
                'price_amount' => 0,
                'yearly_price_amount' => 0,
                'price_currency' => 'IRR',
                'billing_interval' => 'monthly',
                'tax_inclusive' => false,
            ],
        );
        Subscription::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $personalPlan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => now()->subMinute(),
            'ends_at' => null,
            'cancel_at_period_end' => false,
        ]);

        $reward = PlatformReward::query()->create([
            'code' => 'business-month-'.str()->random(8),
            'title' => 'یک ماه پلن کسب‌وکار',
            'reward_type' => 'temporary_plan',
            'target_plan_id' => $plan->getKey(),
            'points_cost' => 1000,
            'duration_days' => 30,
            'max_per_user' => 1,
            'status' => 'active',
        ]);

        return [$user, $tenant, $reward];
    }
}
