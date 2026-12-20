<?php
namespace Tests\Feature\LenyaClub;

use App\Models\PlatformMission;
use App\Models\User;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\PlatformMissions\MissionEvaluator;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LenyaClubExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_xp_award_is_idempotent_and_is_separate_from_redeemable_points(): void
    {
        $user = User::factory()->create();
        $service = app(LenyaClubExperienceService::class);
        $first = $service->award($user, 80, 'test:xp:one', 'test', null, 'پیشرفت آزمایشی');
        $second = $service->award($user, 80, 'test:xp:one', 'test', null, 'پیشرفت آزمایشی');
        $this->assertNotNull($first);
        $this->assertSame($first->getKey(), $second?->getKey());
        $this->assertSame(80, $service->profile($user)['totalXp']);
        $this->assertSame(0, $user->pointsLedger()->count());
        $this->assertDatabaseCount('lenya_club_xp_ledger', 1);
    }

    public function test_reusing_an_xp_operation_key_with_different_data_is_rejected(): void
    {
        $user = User::factory()->create();
        $service = app(LenyaClubExperienceService::class);
        $service->award($user, 80, 'test:xp:collision', 'test', null, 'پاداش اول');
        $this->expectException(HttpException::class);
        $service->award($user, 90, 'test:xp:collision', 'test', null, 'پاداش اول');
    }

    public function test_daily_xp_cap_is_applied_on_the_server(): void
    {
        $user = User::factory()->create();
        $service = app(LenyaClubExperienceService::class);
        $service->award($user, 490, 'test:xp:cap-a', 'test', null, 'پاداش اول');
        $limited = $service->award($user, 50, 'test:xp:cap-b', 'test', null, 'پاداش دوم');
        $this->assertNotNull($limited);
        $this->assertSame(500, $service->profile($user)['dailyXp']);
        $this->assertSame(500, $service->profile($user)['totalXp']);
        $this->assertSame(10, (int) $limited->xp_delta);
    }

    public function test_mission_completion_awards_separate_xp_only_once(): void
    {
        $user = User::factory()->create();
        PlatformMission::query()->create([
            'code' => 'club-xp-registration', 'title' => 'اولین قدم',
            'mission_type' => 'event', 'verification_method' => 'automatic',
            'event_key' => 'auth.user_registered', 'points_reward' => 45, 'xp_reward' => 60,
            'recurrence' => 'once', 'per_user_limit' => 1, 'status' => PlatformMission::STATUS_ACTIVE,
        ]);
        $evaluator = app(MissionEvaluator::class);
        $this->assertSame(1, $evaluator->evaluate($user, 'auth.user_registered'));
        $this->assertSame(0, $evaluator->evaluate($user, 'auth.user_registered'));
        $this->assertSame(45, app(PointsLedgerService::class)->balance($user));
        $this->assertSame(60, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertDatabaseCount('lenya_club_xp_ledger', 1);
    }

    public function test_xp_ledger_is_append_only(): void
    {
        $user = User::factory()->create();
        $entry = app(LenyaClubExperienceService::class)->award($user, 20, 'test:xp:immutable', 'test', null, 'ثبت');
        $this->expectException(\LogicException::class);
        $entry?->update(['description' => 'دست‌کاری']);
    }
}
