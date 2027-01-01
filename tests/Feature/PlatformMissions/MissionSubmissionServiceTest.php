<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\PlatformMission;
use App\Models\User;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\PlatformMissions\MissionSubmissionService;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MissionSubmissionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_points_submission_awards_spendable_points_without_assistant_xp(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $mission = $this->mission(['xp_reward' => 0]);

        $service = app(MissionSubmissionService::class);
        $submission = $service->submit($user, $mission, 'شرح انجام مأموریت', null, true);

        $this->assertSame('submitted', $submission->status);
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
        $this->assertSame(0, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);

        $reviewed = $service->review($submission, $reviewer, 'approve');

        $this->assertSame('completed', $reviewed->status);
        $this->assertSame(250, app(PointsLedgerService::class)->balance($user));
        $this->assertSame(0, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertDatabaseHas('platform_mission_audit_events', [
            'actor_user_id' => $reviewer->getKey(),
            'subject_user_id' => $user->getKey(),
            'event_key' => 'mission.approved',
        ]);
    }

    public function test_a_manual_mission_can_award_both_tracks_only_when_both_rewards_are_configured(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $mission = $this->mission(['points_reward' => 250, 'xp_reward' => 75]);

        $service = app(MissionSubmissionService::class);
        $submission = $service->submit($user, $mission, 'شرح انجام مأموریت دوگانه', null, true);
        $service->review($submission, $reviewer, 'approve');

        $this->assertSame(250, app(PointsLedgerService::class)->balance($user));
        $this->assertSame(75, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
    }

    public function test_submission_requires_explicit_retention_consent_for_evidence_text(): void
    {
        $user = User::factory()->create();

        $this->expectException(ValidationException::class);

        app(MissionSubmissionService::class)->submit(
            $user,
            $this->mission(),
            'شرح انجام مأموریت',
            null,
            false,
        );
    }

    public function test_rejected_submission_does_not_award_points_and_requires_a_reason(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $submission = app(MissionSubmissionService::class)->submit(
            $user,
            $this->mission(),
            'شرح انجام مأموریت',
            null,
            true,
        );

        try {
            app(MissionSubmissionService::class)->review($submission, $reviewer, 'reject');
            $this->fail('A rejection without a reason must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
        }

        $reviewed = app(MissionSubmissionService::class)->review($submission, $reviewer, 'reject', 'مدرک کافی نیست');
        $this->assertSame('rejected', $reviewed->status);
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
    }

    public function test_global_completion_limit_is_enforced_at_review_time(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $reviewer = User::factory()->create();
        $mission = $this->mission(['max_completions' => 1]);
        $service = app(MissionSubmissionService::class);

        $first = $service->submit($firstUser, $mission, 'ارسال اول', null, true);
        $second = $service->submit($secondUser, $mission, 'ارسال دوم', null, true);
        $service->review($first, $reviewer, 'approve');

        $this->expectException(ValidationException::class);
        $service->review($second, $reviewer, 'approve');
    }

    public function test_resubmission_removes_rejected_private_evidence(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $mission = $this->mission();
        $path = 'platform-missions/evidence/rejected-proof.enc';
        Storage::disk('local')->put($path, 'encrypted-evidence');

        $service = app(MissionSubmissionService::class);
        $first = $service->submit($user, $mission, 'شرح اول', [
            'path' => $path,
            'original_name' => 'proof.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
        ], true);
        $service->review($first, $reviewer, 'reject', 'مدرک کافی نیست');
        $second = $service->submit($user, $mission, 'شرح اصلاح‌شده', null, true);

        Storage::disk('local')->assertMissing($path);
        $this->assertNull($second->evidence_path);
        $this->assertSame('شرح اصلاح‌شده', $second->evidence_text);
    }

    public function test_per_user_limit_is_rechecked_when_multiple_periods_are_pending(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $mission = $this->mission([
            'recurrence' => 'daily',
            'per_user_limit' => 1,
        ]);
        $service = app(MissionSubmissionService::class);

        $first = $service->submit($user, $mission, 'ارسال روز اول', null, true);
        $this->travel(1)->days();
        $second = $service->submit($user, $mission, 'ارسال روز دوم', null, true);

        $service->review($first, $reviewer, 'approve');

        $this->expectException(ValidationException::class);
        $service->review($second, $reviewer, 'approve');
    }

    public function test_cooldown_is_rechecked_when_multiple_periods_are_pending(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $mission = $this->mission([
            'recurrence' => 'daily',
            'per_user_limit' => 0,
            'cooldown_hours' => 24,
        ]);
        $service = app(MissionSubmissionService::class);

        $first = $service->submit($user, $mission, 'ارسال اول', null, true);
        $this->travel(25)->hours();
        $second = $service->submit($user, $mission, 'ارسال دوم', null, true);

        $service->review($first, $reviewer, 'approve');

        $this->expectException(ValidationException::class);
        $service->review($second, $reviewer, 'approve');
    }

    public function test_duplicate_submission_for_the_same_period_is_rejected(): void
    {
        $user = User::factory()->create();
        $mission = $this->mission();
        $service = app(MissionSubmissionService::class);

        $service->submit($user, $mission, 'ارسال اول', null, true);

        $this->expectException(ValidationException::class);
        $service->submit($user, $mission, 'ارسال دوم', null, true);
    }


    public function test_disabled_main_account_cannot_submit_a_platform_mission(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now()])->save();

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(MissionSubmissionService::class)->submit(
            $user,
            $this->mission(),
            'توضیح مأموریت',
            null,
            true,
        );
    }


    public function test_disabled_reviewer_cannot_review_a_pending_platform_mission(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $submission = app(MissionSubmissionService::class)->submit(
            $user,
            $this->mission(),
            'ارسال پیش از غیرفعال‌سازی بازبین',
            null,
            true,
        );

        $reviewer->forceFill(['disabled_at' => now()])->save();

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(MissionSubmissionService::class)->review($submission, $reviewer, 'approve');
    }


    public function test_disabled_mission_subject_cannot_receive_approval_rewards(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $service = app(MissionSubmissionService::class);
        $submission = $service->submit($user, $this->mission(), 'ارسال پیش از غیرفعال‌سازی', null, true);

        $user->forceFill(['disabled_at' => now()])->save();

        try {
            $service->review($submission, $reviewer, 'approve');
            $this->fail('A disabled account must not receive points for a newly approved mission.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('submission', $exception->errors());
        }

        $this->assertDatabaseHas('user_mission_progress', [
            'id' => $submission->getKey(),
            'status' => 'submitted',
        ]);
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
    }

    private function mission(array $overrides = []): PlatformMission
    {
        return PlatformMission::query()->create([
            'code' => 'manual-'.str()->random(12),
            'title' => 'مأموریت دستی آزمایشی',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 250,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => false,
            'evidence_retention_days' => 30,
            'status' => PlatformMission::STATUS_ACTIVE,
            ...$overrides,
        ]);
    }
}
