<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\Plan;
use App\Models\PlatformReward;
use App\Models\RewardRedemption;
use App\Models\Subscription;
use App\Models\SubscriptionRewardGrant;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PlatformMissions\PointsLedgerService;
use App\Services\PlatformMissions\RewardRedemptionService;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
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
        $this->assertSame(3, $grant->quota_snapshot['workspace_members']);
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
        $this->assertSame(3, $entitlements->workspaceMemberQuota($tenant, $workspace)['limit']);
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
        $this->assertSame(3, $grant->quota_snapshot['workspace_members']);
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

        $second = $service->redeem($user, $secondReward, 'test:redemption:second-grant');
        $this->assertSame('scheduled', $second->status);
        $this->assertSame(1000, $points->balance($user));
        $this->assertSame(2, SubscriptionRewardGrant::query()->count());
        $this->assertTrue($second->starts_at->isFuture());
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

    public function test_current_start_plan_schedules_a_full_thirty_day_extension(): void
    {
        [$user, $tenant, $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 1500, 'اعتبار آزمایشی', 'test:reward:start-extension-credit', 'test');

        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->firstOrFail();
        $periodEnd = now()->addDays(12);
        $subscription->forceFill([
            'plan_id' => $reward->target_plan_id,
            'ends_at' => $periodEnd,
        ])->save();

        $redemption = app(RewardRedemptionService::class)->redeem(
            $user,
            $reward,
            'test:redemption:start-extension',
        );
        $grant = SubscriptionRewardGrant::query()
            ->where('source_redemption_id', $redemption->getKey())
            ->firstOrFail();

        $this->assertSame('scheduled', $redemption->status);
        $this->assertSame('scheduled', $grant->status);
        $this->assertSame($periodEnd->timestamp, $grant->effective_starts_at->timestamp);
        $this->assertSame($periodEnd->copy()->addDays(30)->timestamp, $grant->effective_ends_at->timestamp);
        $this->assertSame(500, $points->balance($user));

        $this->travel(13)->days();
        $this->artisan('platform-missions:activate-scheduled-reward-grants --limit=50')->assertExitCode(0);

        $grant->refresh();
        $redemption->refresh();
        $this->assertSame('active', $grant->status);
        $this->assertSame('active', $redemption->status);
        $this->assertSame(now()->timestamp, $grant->activated_at->timestamp);
        $this->assertSame(now()->addDays(30)->timestamp, $grant->effective_ends_at->timestamp);
        $this->assertSame(500, $points->balance($user));
    }

    public function test_scheduled_start_grant_moves_forward_when_personal_start_period_is_extended(): void
    {
        [$user, $tenant, $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 1500, 'اعتبار آزمایشی', 'test:reward:reschedule-credit', 'test');

        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->firstOrFail();
        $originalPeriodEnd = now()->addDays(12);
        $subscription->forceFill([
            'plan_id' => $reward->target_plan_id,
            'ends_at' => $originalPeriodEnd,
        ])->save();

        $redemption = app(RewardRedemptionService::class)->redeem(
            $user,
            $reward,
            'test:redemption:start-reschedule',
        );
        $grant = SubscriptionRewardGrant::query()
            ->where('source_redemption_id', $redemption->getKey())
            ->firstOrFail();

        $this->assertSame('scheduled', $grant->status);
        $this->assertSame($originalPeriodEnd->timestamp, $grant->effective_starts_at->timestamp);

        $extendedPeriodEnd = $originalPeriodEnd->copy()->addDays(13);
        $subscription->forceFill(['ends_at' => $extendedPeriodEnd])->save();

        $this->travel(13)->days();
        $this->artisan('platform-missions:activate-scheduled-reward-grants --limit=50')->assertExitCode(0);

        $grant->refresh();
        $redemption->refresh();
        $this->assertSame('scheduled', $grant->status);
        $this->assertSame('scheduled', $redemption->status);
        $this->assertSame($extendedPeriodEnd->timestamp, $grant->effective_starts_at->timestamp);
        $this->assertSame($extendedPeriodEnd->copy()->addDays(30)->timestamp, $grant->effective_ends_at->timestamp);
        $this->assertSame(500, $points->balance($user));

        $this->travel(13)->days();
        $this->artisan('platform-missions:activate-scheduled-reward-grants --limit=50')->assertExitCode(0);

        $grant->refresh();
        $redemption->refresh();
        $this->assertSame('active', $grant->status);
        $this->assertSame('active', $redemption->status);
        $this->assertSame(now()->timestamp, $grant->activated_at->timestamp);
        $this->assertSame(now()->addDays(30)->timestamp, $grant->effective_ends_at->timestamp);
        $this->assertSame(500, $points->balance($user));

        $this->assertFalse(
            app(RewardRedemptionService::class)->activateDueScheduledGrant((int) $grant->getKey()),
        );
        $this->assertSame('active', $grant->fresh()->status);
        $this->assertSame(1, DB::table('platform_mission_audit_events')
            ->where('event_key', 'reward_grant.activated')
            ->where('subject_id', $grant->getKey())
            ->count());
        $this->assertSame(500, $points->balance($user));
    }

    public function test_due_scheduled_grant_waits_while_the_user_is_disabled_and_resumes_without_a_second_debit(): void
    {
        [$user, $tenant, $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 1500, 'اعتبار آزمایشی', 'test:reward:disabled-schedule-credit', 'test');

        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $reward->target_plan_id,
            'ends_at' => now()->addDay(),
        ])->save();

        $redemption = app(RewardRedemptionService::class)->redeem(
            $user,
            $reward,
            'test:redemption:disabled-at-due',
        );
        $grant = SubscriptionRewardGrant::query()
            ->where('source_redemption_id', $redemption->getKey())
            ->firstOrFail();

        $this->assertSame('scheduled', $grant->status);
        $this->assertSame(500, $points->balance($user));

        $user->forceFill(['disabled_at' => now()])->save();
        $this->travel(2)->days();

        $this->artisan('platform-missions:activate-scheduled-reward-grants --limit=50')
            ->assertExitCode(0);

        $this->assertSame('scheduled', $grant->fresh()->status);
        $this->assertSame('scheduled', $redemption->fresh()->status);
        $this->assertDatabaseMissing('platform_mission_audit_events', [
            'event_key' => 'reward_grant.activated',
            'subject_id' => $grant->getKey(),
        ]);
        $this->assertSame(500, $points->balance($user));

        $user->forceFill(['disabled_at' => null])->save();
        $this->artisan('platform-missions:activate-scheduled-reward-grants --limit=50')
            ->assertExitCode(0);

        $grant->refresh();
        $redemption->refresh();
        $this->assertSame('active', $grant->status);
        $this->assertSame('active', $redemption->status);
        $this->assertSame(now()->timestamp, $grant->activated_at->timestamp);
        $this->assertSame(now()->addDays(30)->timestamp, $grant->effective_ends_at->timestamp);
        $this->assertSame(500, $points->balance($user));
        $this->assertSame(1, DB::table('platform_mission_audit_events')
            ->where('event_key', 'reward_grant.activated')
            ->where('subject_id', $grant->getKey())
            ->count());
    }

    public function test_disabled_due_grants_do_not_starve_active_users_in_a_bounded_scheduler_batch(): void
    {
        [$disabledUser, $disabledTenant, $disabledReward] = $this->fixture();
        $disabledPoints = app(PointsLedgerService::class);
        $disabledPoints->credit($disabledUser, 1500, 'اعتبار آزمایشی', 'test:reward:disabled-queue-credit', 'test');

        $disabledSubscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $disabledTenant->getKey())
            ->firstOrFail();
        $disabledSubscription->forceFill([
            'plan_id' => $disabledReward->target_plan_id,
            'ends_at' => now()->addDay(),
        ])->save();
        $disabledRedemption = app(RewardRedemptionService::class)->redeem(
            $disabledUser,
            $disabledReward,
            'test:redemption:disabled-queue',
        );
        $disabledGrant = SubscriptionRewardGrant::query()
            ->where('source_redemption_id', $disabledRedemption->getKey())
            ->firstOrFail();

        $this->assertSame('scheduled', $disabledGrant->status);
        $disabledUser->forceFill(['disabled_at' => now()])->save();

        [$activeUser, $activeTenant, $activeReward] = $this->fixture();
        $activePoints = app(PointsLedgerService::class);
        $activePoints->credit($activeUser, 1500, 'اعتبار آزمایشی', 'test:reward:active-queue-credit', 'test');
        $activeSubscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $activeTenant->getKey())
            ->firstOrFail();
        $activeSubscription->forceFill([
            'plan_id' => $activeReward->target_plan_id,
            'ends_at' => now()->addDay(),
        ])->save();
        $activeRedemption = app(RewardRedemptionService::class)->redeem(
            $activeUser,
            $activeReward,
            'test:redemption:active-queue',
        );
        $activeGrant = SubscriptionRewardGrant::query()
            ->where('source_redemption_id', $activeRedemption->getKey())
            ->firstOrFail();

        $this->travel(2)->days();
        $this->artisan('platform-missions:activate-scheduled-reward-grants --limit=1')
            ->assertExitCode(0);

        $this->assertSame('scheduled', $disabledGrant->fresh()->status);
        $this->assertSame('scheduled', $disabledRedemption->fresh()->status);
        $this->assertSame('active', $activeGrant->fresh()->status);
        $this->assertSame('active', $activeRedemption->fresh()->status);
        $this->assertSame(500, $disabledPoints->balance($disabledUser));
        $this->assertSame(500, $activePoints->balance($activeUser));

        $disabledUser->forceFill(['disabled_at' => null])->save();
        $this->artisan('platform-missions:activate-scheduled-reward-grants --limit=1')
            ->assertExitCode(0);

        $this->assertSame('active', $disabledGrant->fresh()->status);
        $this->assertSame('active', $disabledRedemption->fresh()->status);
        $this->assertSame(500, $disabledPoints->balance($disabledUser));
        $this->assertSame(500, $activePoints->balance($activeUser));
        $this->assertSame(1, DB::table('platform_mission_audit_events')
            ->where('event_key', 'reward_grant.activated')
            ->where('subject_id', $disabledGrant->getKey())
            ->count());
    }

    public function test_scheduled_start_grant_becomes_voucher_when_personal_plan_is_upgraded_before_activation(): void
    {
        [$user, $tenant, $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 1500, 'اعتبار آزمایشی', 'test:reward:scheduled-upgrade-credit', 'test');

        $higherPlan = Plan::query()->create([
            'code' => 'higher-before-start-'.str()->lower(str()->random(6)),
            'name' => 'Higher Personal',
            'tagline' => 'Higher Personal',
            'level' => 40,
            'is_active' => true,
            'is_published' => true,
            'sort_order' => 40,
            'price_amount' => 0,
            'yearly_price_amount' => 0,
            'price_currency' => 'IRR',
            'billing_interval' => 'monthly',
            'tax_inclusive' => false,
        ]);
        $higherPlan->entitlements()->create([
            'feature_key' => 'advanced_reports',
            'value' => ['enabled' => true],
        ]);

        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $reward->target_plan_id,
            'ends_at' => now()->addDays(12),
        ])->save();

        $redemption = app(RewardRedemptionService::class)->redeem(
            $user,
            $reward,
            'test:redemption:start-upgrade-before-due',
        );
        $grant = SubscriptionRewardGrant::query()
            ->where('source_redemption_id', $redemption->getKey())
            ->firstOrFail();

        $this->assertSame('scheduled', $grant->status);
        $subscription->forceFill([
            'plan_id' => $higherPlan->getKey(),
            'ends_at' => now()->addDays(90),
        ])->save();

        $this->travel(13)->days();
        $this->artisan('platform-missions:activate-scheduled-reward-grants --limit=50')->assertExitCode(0);

        $grant->refresh();
        $redemption->refresh();
        $this->assertSame('voucher', $grant->status);
        $this->assertSame('voucher', $redemption->status);
        $this->assertNull($grant->effective_starts_at);
        $this->assertNull($grant->effective_ends_at);
        $this->assertNull($redemption->starts_at);
        $this->assertNull($redemption->ends_at);
        $this->assertSame((int) $higherPlan->getKey(), (int) $subscription->fresh()->plan_id);
        $this->assertSame(500, $points->balance($user));

        // The voucher is applied only after the user later becomes eligible
        // and explicitly activates it; it never downgrades the higher plan.
        $personalPlan = Plan::query()->where('code', 'personal')->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $personalPlan->getKey(),
            'ends_at' => null,
        ])->save();

        $activated = app(RewardRedemptionService::class)->activate($user, $redemption);
        $grant->refresh();

        $this->assertSame('active', $activated->status);
        $this->assertSame('active', $grant->status);
        $this->assertEqualsWithDelta(now()->timestamp, $grant->effective_starts_at->timestamp, 2);
        $this->assertSame(now()->addDays(30)->timestamp, $grant->effective_ends_at->timestamp);
        $this->assertSame((int) $personalPlan->getKey(), (int) $subscription->fresh()->plan_id);
        $this->assertSame(500, $points->balance($user));
    }

    public function test_higher_personal_plan_keeps_reward_as_voucher_until_user_activates_it(): void
    {
        [$user, $tenant, $reward] = $this->fixture();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 1500, 'اعتبار آزمایشی', 'test:reward:voucher-credit', 'test');

        $higherPlan = Plan::query()->create([
            'code' => 'higher-personal-'.str()->lower(str()->random(6)),
            'name' => 'Higher Personal',
            'tagline' => 'Higher Personal',
            'level' => 40,
            'is_active' => true,
            'is_published' => true,
            'sort_order' => 40,
            'price_amount' => 0,
            'yearly_price_amount' => 0,
            'price_currency' => 'IRR',
            'billing_interval' => 'monthly',
            'tax_inclusive' => false,
        ]);
        $higherPlan->entitlements()->create([
            'feature_key' => 'advanced_reports',
            'value' => ['enabled' => true],
        ]);

        $subscription = Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->firstOrFail();
        $subscription->forceFill(['plan_id' => $higherPlan->getKey()])->save();
        $redemption = app(RewardRedemptionService::class)->redeem($user, $reward, 'test:redemption:voucher');
        $grant = SubscriptionRewardGrant::query()->where('source_redemption_id', $redemption->getKey())->firstOrFail();

        $this->assertSame('voucher', $redemption->status);
        $this->assertSame('voucher', $grant->status);
        $this->assertNull($grant->effective_starts_at);
        $this->assertNull($grant->effective_ends_at);
        $this->assertSame((int) $higherPlan->getKey(), (int) $subscription->fresh()->plan_id);
        $this->assertSame(500, $points->balance($user));

        $personalPlan = Plan::query()->where('code', 'personal')->firstOrFail();
        $subscription->forceFill(['plan_id' => $personalPlan->getKey()])->save();

        $activated = app(RewardRedemptionService::class)->activate($user, $redemption);
        $grant->refresh();

        $this->assertSame('active', $activated->status);
        $this->assertSame('active', $grant->status);
        $this->assertEqualsWithDelta(now()->timestamp, $grant->effective_starts_at->timestamp, 2);
        $this->assertSame(500, $points->balance($user));
        $this->assertSame((int) $personalPlan->getKey(), (int) $subscription->fresh()->plan_id);
    }

    public function test_higher_commercial_tenant_subscription_does_not_change_personal_reward_eligibility(): void
    {
        [$user, $personalTenant, $reward] = $this->fixture();
        $higherPlan = Plan::query()->create([
            'code' => 'commercial-higher-'.str()->lower(str()->random(6)),
            'name' => 'Commercial Higher',
            'tagline' => 'Commercial Higher',
            'level' => 50,
            'is_active' => true,
            'is_published' => true,
            'sort_order' => 50,
            'price_amount' => 0,
            'yearly_price_amount' => 0,
            'price_currency' => 'IRR',
            'billing_interval' => 'monthly',
            'tax_inclusive' => false,
        ]);
        $higherPlan->entitlements()->create([
            'feature_key' => 'commercial_reporting',
            'value' => ['enabled' => true],
        ]);
        $commercialTenant = Tenant::query()->create([
            'name' => 'فضای تجاری مستقل',
            'created_by' => $user->getKey(),
            'personal_owner_id' => null,
        ]);
        app(CurrentTenant::class)->set($commercialTenant);
        $commercialSubscription = Subscription::withoutGlobalScopes()->create([
            'tenant_id' => $commercialTenant->getKey(),
            'plan_id' => $higherPlan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addYear(),
            'cancel_at_period_end' => false,
        ]);
        app(CurrentTenant::class)->set($personalTenant);
        app(PointsLedgerService::class)->credit($user, 1000, 'اعتبار آزمایشی', 'test:reward:commercial-tenant', 'test');

        $redemption = app(RewardRedemptionService::class)->redeem($user, $reward, 'test:redemption:commercial-tenant');

        $this->assertSame('active', $redemption->status);
        $commercialSubscription = Subscription::withoutGlobalScopes()->findOrFail($commercialSubscription->getKey());
        $this->assertSame((int) $higherPlan->getKey(), (int) $commercialSubscription->plan_id);
        $this->assertSame((int) $personalTenant->getKey(), (int) SubscriptionRewardGrant::query()
            ->where('source_redemption_id', $redemption->getKey())
            ->value('tenant_id'));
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
        $this->assertSame(
            (int) Plan::query()->where('code', 'personal')->value('id'),
            (int) Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->value('plan_id'),
        );
        $this->assertSame(500, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseHas('platform_mission_audit_events', [
            'subject_user_id' => $user->getKey(),
            'event_key' => 'reward_grant.expired',
            'subject_type' => SubscriptionRewardGrant::class,
            'subject_id' => $grant->getKey(),
        ]);

        $this->artisan('platform-missions:expire-reward-grants --limit=50')
            ->assertExitCode(0);

        $this->assertSame('expired', $grant->fresh()->status);
        $this->assertSame('expired', RewardRedemption::query()->findOrFail($redemption->getKey())->status);
        $this->assertSame(1, DB::table('platform_mission_audit_events')
            ->where('event_key', 'reward_grant.expired')
            ->where('subject_id', $grant->getKey())
            ->count());
        $this->assertSame(500, app(PointsLedgerService::class)->balance($user));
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

        $this->expectException(AuthorizationException::class);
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
            ['code' => 'start'],
            [
                'name' => 'Start',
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
        $plan->entitlements()->firstOrCreate(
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
            'code' => 'start-month-'.str()->random(8),
            'title' => '۳۰ روز پلن Start',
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
