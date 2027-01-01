<?php

namespace Tests\Feature\LenyaClub;

use App\Models\PlatformMission;
use App\Models\User;
use App\Models\UserMissionProgress;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\PlatformMissions\MissionEvaluator;
use App\Services\PlatformMissions\MissionSubmissionService;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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




    public function test_club_dashboard_shows_only_the_current_users_recurring_mission_progress(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $period = now(config('platform_missions.timezone', 'Asia/Tehran'))->format('Y-m-d');

        $mission = PlatformMission::query()->create([
            'code' => 'club-daily-progress',
            'title' => 'پیشرفت روزانه آزمایشی',
            'description' => 'پیشرفت فقط متعلق به حساب فعلی است.',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'points_reward' => 10,
            'xp_reward' => 25,
            'recurrence' => 'daily',
            'status' => 'active',
        ]);

        UserMissionProgress::query()->create([
            'user_id' => $owner->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => $period,
            'progress_value' => 2,
            'target_value' => 5,
            'status' => 'available',
        ]);

        UserMissionProgress::query()->create([
            'user_id' => $other->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => $period,
            'progress_value' => 5,
            'target_value' => 5,
            'status' => 'completed',
        ]);

        $this->actingAs($owner)
            ->get('/club')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('club/index')
                ->where('missions.0.id', (int) $mission->getKey())
                ->where('missions.0.recurrence', 'daily')
                ->where('missions.0.progressValue', 2)
                ->where('missions.0.targetValue', 5)
                ->where('missions.0.progressPercent', 40)
                ->where('missions.0.status', 'available'));
    }

    public function test_activity_streak_uses_local_calendar_days(): void
    {
        $user = User::factory()->create();
        config(['platform_missions.timezone' => 'Europe/Berlin']);
        Carbon::setTestNow(Carbon::parse('2026-12-21 12:30:00', 'UTC'));

        try {
            DB::table('lenya_club_xp_ledger')->insert([
                [
                    'user_id' => $user->getKey(),
                    'xp_delta' => 10,
                    'operation_key' => 'test:streak:yesterday',
                    'source_type' => 'test',
                    'source_id' => null,
                    'actor_user_id' => null,
                    'description' => 'فعالیت دیروز',
                    'metadata' => json_encode(['requested_xp' => 10], JSON_THROW_ON_ERROR),
                    'created_at' => '2026-12-20 11:10:00',
                    'updated_at' => '2026-12-20 11:10:00',
                ],
                [
                    'user_id' => $user->getKey(),
                    'xp_delta' => 10,
                    'operation_key' => 'test:streak:today',
                    'source_type' => 'test',
                    'source_id' => null,
                    'actor_user_id' => null,
                    'description' => 'فعالیت امروز',
                    'metadata' => json_encode(['requested_xp' => 10], JSON_THROW_ON_ERROR),
                    'created_at' => '2026-12-21 11:10:00',
                    'updated_at' => '2026-12-21 11:10:00',
                ],
            ]);

            $this->assertSame(
                2,
                app(LenyaClubExperienceService::class)->profile($user)['activityStreakDays'],
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_daily_and_weekly_xp_caps_follow_the_configured_platform_timezone(): void
    {
        $user = User::factory()->create();
        config(['platform_missions.timezone' => 'Europe/Berlin']);
        Carbon::setTestNow(Carbon::parse('2026-12-21 00:30:00', 'Europe/Berlin'));

        try {
            DB::table('lenya_club_xp_ledger')->insert([
                'user_id' => $user->getKey(),
                'xp_delta' => 490,
                'operation_key' => 'test:timezone:previous-period',
                'source_type' => 'test',
                'source_id' => null,
                'actor_user_id' => null,
                'description' => 'پاداش بازه قبلی',
                'metadata' => json_encode(['requested_xp' => 490], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-20 22:50:00',
                'updated_at' => '2026-12-20 22:50:00',
            ]);

            $award = app(LenyaClubExperienceService::class)->award(
                $user,
                50,
                'test:timezone:new-period',
                'test',
                null,
                'پاداش بازه جدید',
            );

            $this->assertNotNull($award);
            $this->assertSame(50, (int) $award->xp_delta);
            $this->assertSame(50, app(LenyaClubExperienceService::class)->profile($user)['dailyXp']);
            $this->assertSame(50, app(LenyaClubExperienceService::class)->profile($user)['weeklyXp']);
        } finally {
            Carbon::setTestNow();
        }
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

    public function test_manual_mission_approval_awards_xp_once_separately_from_points(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'club-manual-xp-'.str()->random(8),
            'title' => 'مأموریت با بررسی مدیر',
            'category' => 'activation',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 35,
            'xp_reward' => 70,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => false,
            'status' => 'active',
        ]);
        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 1,
            'target_value' => 1,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        app(MissionSubmissionService::class)->review($progress, $reviewer, 'approve');

        $this->assertSame(35, app(PointsLedgerService::class)->balance($user));
        $this->assertSame(70, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertDatabaseCount('lenya_club_xp_ledger', 1);
    }

    public function test_club_dashboard_history_is_scoped_to_the_authenticated_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $service = app(LenyaClubExperienceService::class);
        $service->award($owner, 35, 'test:owner:club:history', 'test', null, 'پیشرفت شخصی');
        $service->award($otherUser, 85, 'test:other:club:history', 'test', null, 'اطلاعات خصوصی دیگران');

        $this->actingAs($owner)
            ->get('/club')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('club/index')
                ->where('profile.totalXp', 35)
                ->has('history', 1)
                ->where('history.0.xp', 35)
                ->where('history.0.description', 'پیشرفت شخصی'));
    }

    public function test_club_management_requires_the_existing_platform_admin_permission(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->get('/admin/growth/club')->assertForbidden();

        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get('/admin/growth/club')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/growth/club/index')
                ->has('levels', 5)
                ->where('stats.badgesAwarded', 0)
                ->where('stats.gameAttempts', 0)
                ->where('stats.qrCodesCreated', 0)
                ->where('stats.postersCreated', 0)
                ->has('recentEvents', 0));
    }

    public function test_database_rejects_direct_xp_ledger_updates(): void
    {
        $user = User::factory()->create();
        $entry = app(LenyaClubExperienceService::class)->award(
            $user,
            20,
            'test:xp:sql-immutable',
            'test',
            null,
            'ثبت تغییرناپذیر',
        );

        $this->assertNotNull($entry);
        $this->expectException(QueryException::class);

        DB::table('lenya_club_xp_ledger')
            ->where('id', $entry->getKey())
            ->update(['description' => 'ویرایش مستقیم']);
    }

    public function test_disabled_account_cannot_receive_club_xp(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now()])->save();

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(LenyaClubExperienceService::class)->award(
            $user,
            50,
            'test:xp:disabled-user',
            'test',
            null,
            'پاداش برای حساب غیرفعال',
        );
    }


}
