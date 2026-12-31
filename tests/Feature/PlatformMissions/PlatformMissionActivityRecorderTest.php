<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\PlatformMission;
use App\Models\User;
use App\Services\LenyaClub\CompleteLenyaClubLearningGuide;
use App\Services\PlatformMissions\PlatformMissionActivityRecorder;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PlatformMissionActivityRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_qr_mission_requires_a_persisted_resource_owned_by_the_user(): void
    {
        PlatformMission::query()
            ->where('event_key', 'club.qr.saved')
            ->update(['status' => PlatformMission::STATUS_DRAFT]);

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        PlatformMission::query()->create([
            'code' => 'qr-saved-once',
            'title' => 'ذخیره QR',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'club.qr.saved',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $qrId = DB::table('lenya_club_qr_codes')->insertGetId([
            'user_id' => $owner->getKey(),
            'title' => 'کد معرفی',
            'payload' => 'https://example.test/club',
            'foreground_color' => '#172554',
            'background_color' => '#FFFFFF',
            'image_size' => 512,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $recorder = app(PlatformMissionActivityRecorder::class);

        $this->assertFalse($recorder->record($otherUser, 'qr', $qrId));
        $this->assertSame(0, app(PointsLedgerService::class)->balance($otherUser));

        $this->assertTrue($recorder->record($owner, 'qr', $qrId));
        $this->assertTrue($recorder->record($owner, 'qr', $qrId));
        $this->assertSame(100, app(PointsLedgerService::class)->balance($owner));
        $this->assertDatabaseCount('user_mission_progress', 1);
        $this->assertDatabaseCount('user_points_ledger', 1);
        $this->assertDatabaseCount('platform_mission_activity_days', 1);
    }

    public function test_replaying_a_legacy_guide_completion_preserves_its_original_activity_date(): void
    {
        $user = User::factory()->create(['activity_timezone' => 'Asia/Tehran']);
        $completedAt = Carbon::parse('2026-12-01 06:30:00', 'UTC');

        $completionId = DB::table('lenya_club_learning_guide_completions')->insertGetId([
            'user_id' => $user->getKey(),
            'guide_version' => CompleteLenyaClubLearningGuide::VERSION,
            'correct_answers' => 3,
            'completed_at' => $completedAt,
            'created_at' => $completedAt,
            'updated_at' => $completedAt,
        ]);

        $this->travelTo(Carbon::parse('2026-12-09 12:00:00', 'Asia/Tehran'));
        $recorder = app(PlatformMissionActivityRecorder::class);

        $this->assertTrue($recorder->record($user, 'guide', $completionId));
        $this->assertTrue($recorder->record($user, 'guide', $completionId));

        $activity = DB::table('platform_mission_activity_days')
            ->where('user_id', $user->getKey())
            ->where('source_type', 'guide')
            ->where('source_id', $completionId)
            ->first();

        $this->assertNotNull($activity);
        $this->assertSame('2026-12-01', $activity->activity_date);
        $this->assertSame($completedAt->timestamp, Carbon::parse($activity->occurred_at, 'UTC')->timestamp);
        $this->assertDatabaseMissing('platform_mission_activity_days', [
            'user_id' => $user->getKey(),
            'source_type' => 'guide',
            'source_id' => $completionId,
            'activity_date' => '2026-12-09',
        ]);
        $this->assertDatabaseCount('platform_mission_activity_days', 1);
    }

    public function test_three_meaningful_calendar_days_complete_the_once_only_mission_without_a_streak(): void
    {
        PlatformMission::query()
            ->whereIn('event_key', ['club.meaningful_activity', 'club.qr.saved'])
            ->update(['status' => PlatformMission::STATUS_DRAFT]);

        $user = User::factory()->create();
        PlatformMission::query()->create([
            'code' => 'three-meaningful-days',
            'title' => 'سه روز فعالیت معنادار',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'club.meaningful_activity',
            'points_reward' => 150,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $recorder = app(PlatformMissionActivityRecorder::class);

        foreach ([
            '2026-12-01 10:00:00',
            '2026-12-04 10:00:00',
            '2026-12-09 10:00:00',
        ] as $index => $date) {
            $this->travelTo(Carbon::parse($date, 'Asia/Tehran'));
            $qrId = DB::table('lenya_club_qr_codes')->insertGetId([
                'user_id' => $user->getKey(),
                'title' => 'کد فعالیت '.($index + 1),
                'payload' => 'https://example.test/club/'.$index,
                'foreground_color' => '#172554',
                'background_color' => '#FFFFFF',
                'image_size' => 512,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->assertTrue($recorder->record($user, 'qr', $qrId));
        }

        $this->assertDatabaseCount('platform_mission_activity_days', 3);
        $this->assertSame(3, DB::table('platform_mission_activity_days')
            ->where('user_id', $user->getKey())
            ->distinct()
            ->count('activity_date'));
        $this->assertSame(150, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 1);
    }
}
