<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\PlatformMission;
use App\Models\User;
use App\Services\PlatformMissions\MissionEvaluator;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MissionEvaluatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_valid_backend_event_awards_an_active_mission_only_once(): void
    {
        $user = User::factory()->create();
        PlatformMission::query()->create([
            'code' => 'registered-once',
            'title' => 'ثبت‌نام در لنیا',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'auth.user_registered',
            'points_reward' => 125,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $evaluator = app(MissionEvaluator::class);

        $this->assertSame(1, $evaluator->evaluate($user, 'auth.user_registered'));
        $this->assertSame(0, $evaluator->evaluate($user, 'auth.user_registered'));
        $this->assertSame(125, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 1);
        $this->assertDatabaseCount('user_points_ledger', 1);
    }

    public function test_unapproved_or_unknown_event_keys_never_award_points(): void
    {
        $user = User::factory()->unverified()->create();
        PlatformMission::query()->create([
            'code' => 'email-verified',
            'title' => 'تأیید ایمیل',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'auth.email_verified',
            'points_reward' => 80,
            'recurrence' => 'once',
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $evaluator = app(MissionEvaluator::class);

        $this->assertSame(0, $evaluator->evaluate($user, 'admin.supplied.event'));
        $this->assertSame(0, $evaluator->evaluate($user, 'auth.email_verified'));
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
    }

    public function test_login_never_replays_registration_or_verification_missions(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        foreach ([
            ['registered-once-login', 'auth.user_registered'],
            ['email-verified-login', 'auth.email_verified'],
            ['profile-completed-login', 'user.profile_completed'],
        ] as [$code, $eventKey]) {
            PlatformMission::query()->create([
                'code' => $code,
                'title' => 'مأموریت رویداد '.$eventKey,
                'mission_type' => 'event',
                'verification_method' => 'automatic',
                'event_key' => $eventKey,
                'points_reward' => 100,
                'recurrence' => 'once',
                'per_user_limit' => 1,
                'status' => PlatformMission::STATUS_ACTIVE,
            ]);
        }

        event(new Login('web', $user, false));

        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 0);
        $this->assertDatabaseCount('user_points_ledger', 0);
    }

    public function test_profile_completion_is_awarded_only_after_the_profile_update_event(): void
    {
        PlatformMission::query()
            ->where('event_key', 'user.profile_completed')
            ->update(['status' => PlatformMission::STATUS_DRAFT]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        PlatformMission::query()->create([
            'code' => 'profile-completed-once',
            'title' => 'تکمیل پروفایل',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'user.profile_completed',
            'points_reward' => 60,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $evaluator = app(MissionEvaluator::class);
        event(new Login('web', $user, false));

        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 0);

        $this->assertSame(1, $evaluator->evaluate($user, 'user.profile_completed'));
        $this->assertSame(60, app(PointsLedgerService::class)->balance($user));
    }

    public function test_static_lifecycle_events_cannot_award_recurring_points(): void
    {
        $user = User::factory()->create();
        PlatformMission::query()->create([
            'code' => 'registered-daily',
            'title' => 'رویداد ثبت‌نام تکرارشونده',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'auth.user_registered',
            'points_reward' => 100,
            'recurrence' => 'daily',
            'per_user_limit' => 100,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $this->assertSame(0, app(MissionEvaluator::class)->evaluate($user, 'auth.user_registered'));
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 0);
    }

    public function test_expired_or_paused_missions_cannot_be_completed(): void
    {
        $user = User::factory()->create();
        PlatformMission::query()->create([
            'code' => 'paused-registration',
            'title' => 'مأموریت متوقف',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'auth.user_registered',
            'points_reward' => 90,
            'recurrence' => 'once',
            'status' => PlatformMission::STATUS_PAUSED,
        ]);

        $this->assertSame(0, app(MissionEvaluator::class)->evaluate($user, 'auth.user_registered'));
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
    }
    public function test_disabled_account_does_not_receive_automatic_event_mission_rewards(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now()])->save();

        PlatformMission::query()->create([
            'code' => 'disabled-account-event',
            'title' => 'مأموریت حساب غیرفعال',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'auth.user_registered',
            'points_reward' => 125,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $this->assertSame(0, app(MissionEvaluator::class)->evaluate($user, 'auth.user_registered'));
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 0);
        $this->assertDatabaseCount('user_points_ledger', 0);
    }


}
