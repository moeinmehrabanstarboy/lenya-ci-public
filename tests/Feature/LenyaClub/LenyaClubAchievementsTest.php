<?php

namespace Tests\Feature\LenyaClub;

use App\Models\LenyaClubGameAttempt;
use App\Models\LenyaClubGameScenario;
use App\Models\PlatformMission;
use App\Models\User;
use App\Models\UserMissionProgress;
use App\Services\LenyaClub\LenyaClubAchievementService;
use App\Services\LenyaClub\LenyaClubExperienceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LenyaClubAchievementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_mission_and_xp_badges_are_awarded_once_and_remain_user_scoped(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $mission = PlatformMission::query()->create([
            'code' => 'badge-mission-'.Str::lower(Str::random(8)),
            'title' => 'مأموریت نشان اول',
            'category' => 'activation',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 10,
            'xp_reward' => 300,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => false,
            'status' => 'active',
        ]);

        UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 1,
            'target_value' => 1,
            'status' => 'completed',
            'completed_at' => now(),
            'reviewed_at' => now(),
        ]);

        app(LenyaClubExperienceService::class)->award(
            $user,
            300,
            'test:badge:xp:'.$user->getKey(),
            'test',
            null,
            'XP برای نشان',
        );

        $service = app(LenyaClubAchievementService::class);
        $this->assertSame(2, $service->sync($user));
        $this->assertSame(0, $service->sync($user));

        $this->assertDatabaseCount('lenya_club_user_badges', 2);
        $this->assertSame(2, collect($service->catalog($user))->where('earned', true)->count());
        $this->assertSame(0, collect($service->catalog($other))->where('earned', true)->count());

        $this->actingAs($user)
            ->get('/club')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('club/index')
                ->has('badges', 7)
                ->where('badges.0.earned', true));
    }

    public function test_correct_inventory_and_financial_attempts_unlock_their_own_badges(): void
    {
        $user = User::factory()->create();
        $inventory = LenyaClubGameScenario::query()->where('game_key', 'inventory')->firstOrFail();
        $financial = LenyaClubGameScenario::query()->where('game_key', 'financial')->firstOrFail();

        foreach ([$inventory, $financial] as $scenario) {
            LenyaClubGameAttempt::query()->create([
                'user_id' => $user->getKey(),
                'scenario_id' => $scenario->getKey(),
                'game_key' => $scenario->game_key,
                'period_key' => now()->format('o-W'),
                'attempt_key' => (string) Str::uuid(),
                'status' => 'completed',
                'answer_code' => $scenario->correct_option,
                'is_correct' => true,
                'score' => 100,
                'xp_awarded' => 0,
                'started_at' => now()->subMinute(),
                'completed_at' => now(),
            ]);
        }

        app(LenyaClubAchievementService::class)->sync($user);

        $this->assertDatabaseHas('lenya_club_user_badges', [
            'user_id' => $user->getKey(),
            'badge_id' => \App\Models\LenyaClubBadge::query()->where('badge_key', 'inventory-apprentice')->value('id'),
        ]);
        $this->assertDatabaseHas('lenya_club_user_badges', [
            'user_id' => $user->getKey(),
            'badge_id' => \App\Models\LenyaClubBadge::query()->where('badge_key', 'finance-minded')->value('id'),
        ]);
    }
    public function test_disabled_account_cannot_receive_club_achievements(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now()])->save();

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(LenyaClubAchievementService::class)->sync($user);
    }


}
