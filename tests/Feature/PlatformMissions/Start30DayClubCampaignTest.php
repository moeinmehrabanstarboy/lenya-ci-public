<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\PlatformMission;
use App\Models\PlatformReward;
use App\Models\Plan;
use App\Models\UserPointsLedger;
use App\Services\PlatformMissions\MissionEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class Start30DayClubCampaignTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_30_day_campaign_is_seeded_with_one_thousand_goal_and_thirteen_hundred_budget(): void
    {
        $missions = PlatformMission::query()
            ->where('code', 'like', 'start-30d-%')
            ->orderBy('code')
            ->get();

        $this->assertCount(12, $missions);
        $this->assertSame(1300, (int) $missions->sum('points_reward'));
        $this->assertTrue($missions->every(fn (PlatformMission $mission): bool =>
            $mission->mission_type === 'event'
            && $mission->verification_method === 'automatic'
            && $mission->recurrence === 'once'
            && in_array($mission->event_key, MissionEvaluator::EVENT_KEYS, true)
            && data_get($mission->requirements, 'campaign') === 'start-30d-route-v1'
        ));

        $optional = $missions->filter(fn (PlatformMission $mission): bool =>
            (bool) data_get($mission->requirements, 'optional')
        );
        $this->assertGreaterThanOrEqual(4, $optional->count());

        $reward = PlatformReward::query()->where('code', 'start-30d-route-v1')->firstOrFail();
        $targetPlan = Plan::query()->findOrFail($reward->target_plan_id);

        $this->assertSame('start', $targetPlan->code);
        $this->assertSame(1000, (int) $reward->points_cost);
        $this->assertSame(30, (int) $reward->duration_days);
        $this->assertSame(1, (int) $reward->max_per_user);
        $this->assertSame('active', $reward->status);
        $this->assertDatabaseCount('user_points_ledger', 0);
    }

    public function test_campaign_does_not_award_registration_points_to_new_accounts(): void
    {
        $user = \App\Models\User::factory()->create();

        $this->assertDatabaseMissing('platform_missions', [
            'code' => 'start-30d-registration',
            'event_key' => 'auth.user_registered',
        ]);
        $this->assertSame(0, UserPointsLedger::query()->where('user_id', $user->getKey())->count());
    }
}
