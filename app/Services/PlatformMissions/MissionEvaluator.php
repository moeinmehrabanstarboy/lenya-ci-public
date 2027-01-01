<?php

namespace App\Services\PlatformMissions;

use App\Models\PlatformMission;
use App\Models\PlatformMissionAuditEvent;
use App\Models\User;
use App\Models\UserMissionProgress;
use App\Services\LenyaClub\LenyaClubAchievementService;
use App\Services\LenyaClub\LenyaClubExperienceService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MissionEvaluator
{
    public const EVENT_KEYS = [
        'auth.user_registered',
        'auth.email_verified',
        'user.profile_completed',
        'user.personal_workspace_provisioned',
        'club.qr.saved',
        'club.poster.saved',
        'club.game.succeeded',
        'club.meaningful_activity',
        'club.learning_guide.completed',
        'club.business_profile.saved',
        'club.first_module_activity',
        'club.feedback.submitted',
        'club.game.financial_succeeded',
        'club.game.inventory_succeeded',
    ];

    public function __construct(
        private readonly PointsLedgerService $points,
        private readonly LenyaClubExperienceService $experience,
    ) {}

    public function evaluate(User $user, string $eventKey, ?int $sourceId = null): int
    {
        if (! in_array($eventKey, self::EVENT_KEYS, true) || ! Schema::hasTable('platform_missions')) {
            return 0;
        }

        if (! $this->eventSatisfied($user, $eventKey, $sourceId)) {
            return 0;
        }

        $missions = PlatformMission::query()
            ->where('mission_type', 'event')
            ->where('event_key', $eventKey)
            ->where('recurrence', 'once')
            ->where('status', PlatformMission::STATUS_ACTIVE)
            ->get();

        $awarded = 0;
        foreach ($missions as $mission) {
            if ($this->completeEventMission($user, $mission, $sourceId)) {
                $awarded++;
            }
        }

        return $awarded;
    }

    private function eventSatisfied(User $user, string $eventKey, ?int $sourceId): bool
    {
        return match ($eventKey) {
            'auth.user_registered' => $user->exists && $user->created_at !== null,
            'auth.email_verified' => $user->email_verified_at !== null,
            'user.profile_completed' => filled($user->name) && $user->email_verified_at !== null,
            'user.personal_workspace_provisioned' => $this->hasOwnedPersonalWorkspace($user),
            'club.qr.saved' => $this->ownsSource('lenya_club_qr_codes', $user, $sourceId),
            'club.poster.saved' => $this->ownsSource('lenya_club_posters', $user, $sourceId),
            'club.game.succeeded' => $this->ownsSuccessfulGame($user, $sourceId) && $this->hasThreeSuccessfulGameAttempts($user),
            'club.meaningful_activity' => $this->hasThreeMeaningfulDays($user),
            'club.learning_guide.completed' => $this->hasLearningGuideCompletion($user, $sourceId),
            'club.business_profile.saved' => $sourceId !== null && $this->ownsBusinessProfile($user, $sourceId),
            'club.first_module_activity' => $sourceId !== null && $this->ownsMeaningfulModuleActivity($user, $sourceId),
            'club.feedback.submitted' => $this->ownsSource('platform_product_feedback', $user, $sourceId),
            'club.game.financial_succeeded' => $this->ownsSuccessfulGame($user, $sourceId, 'financial'),
            'club.game.inventory_succeeded' => $this->ownsSuccessfulGame($user, $sourceId, 'inventory'),
            default => false,
        };
    }

    private function ownsSource(string $table, User $user, ?int $sourceId): bool
    {
        return $sourceId !== null
            && Schema::hasTable($table)
            && DB::table($table)
                ->where('id', $sourceId)
                ->where('user_id', $user->getKey())
                ->exists();
    }

    private function ownsSuccessfulGame(User $user, ?int $sourceId, ?string $gameKey = null): bool
    {
        return $sourceId !== null
            && Schema::hasTable('lenya_club_game_attempts')
            && DB::table('lenya_club_game_attempts')
                ->where('id', $sourceId)
                ->where('user_id', $user->getKey())
                ->where('status', 'completed')
                ->where('is_correct', true)
                ->when($gameKey !== null, fn ($query) => $query->where('game_key', $gameKey))
                ->exists();
    }

    private function hasLearningGuideCompletion(User $user, ?int $completionId): bool
    {
        return $completionId !== null
            && Schema::hasTable('lenya_club_learning_guide_completions')
            && DB::table('lenya_club_learning_guide_completions')
                ->where('id', $completionId)
                ->where('user_id', $user->getKey())
                ->where('guide_version', 'club-finance-inventory-v1')
                ->where('correct_answers', 3)
                ->exists();
    }

    private function hasThreeSuccessfulGameAttempts(User $user): bool
    {
        return Schema::hasTable('lenya_club_game_attempts')
            && DB::table('lenya_club_game_attempts')
                ->where('user_id', $user->getKey())
                ->where('status', 'completed')
                ->where('is_correct', true)
                ->distinct()
                ->count('id') >= 3;
    }

    private function ownsBusinessProfile(User $user, int $workspaceId): bool
    {
        return Schema::hasTable('workspaces') && Schema::hasTable('workspace_user')
            && DB::table('workspaces')
                ->join('workspace_user', function ($join): void {
                    $join->on('workspace_user.workspace_id', '=', 'workspaces.id')
                        ->on('workspace_user.tenant_id', '=', 'workspaces.tenant_id');
                })
                ->where('workspaces.id', $workspaceId)
                ->where('workspaces.type', 'business')
                ->whereNotNull('workspaces.workspace_profile')
                ->where('workspace_user.user_id', $user->getKey())
                ->where('workspace_user.role', 'owner')
                ->where('workspace_user.status', 'active')
                ->exists();
    }

    private function ownsMeaningfulModuleActivity(User $user, int $auditEventId): bool
    {
        if (! Schema::hasTable('user_activity_events')) {
            return false;
        }

        $activity = DB::table('user_activity_events')
            ->where('source_audit_event_id', $auditEventId)
            ->where('user_id', $user->getKey())
            ->value('event_key');

        if (! is_string($activity)) {
            return false;
        }

        foreach (['financial.', 'inventory.', 'store.', 'purchasing.', 'restaurant.', 'gaming.',
            'manufacturing.', 'payroll.', 'projects.', 'hospitality.', 'procurement.', 'rental.', 'fixed_asset.'] as $prefix) {
            if (str_starts_with($activity, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function hasThreeMeaningfulDays(User $user): bool
    {
        if (! Schema::hasTable('platform_mission_activity_days')) {
            return false;
        }

        return DB::table('platform_mission_activity_days')
            ->where('user_id', $user->getKey())
            ->distinct()
            ->count('activity_date') >= 3;
    }

    private function hasOwnedPersonalWorkspace(User $user): bool
    {
        $tenant = $user->personalTenant()->first();
        if (! $tenant || (int) $tenant->personal_owner_id !== (int) $user->getKey()) {
            return false;
        }

        $workspace = $tenant->personalWorkspace()->first();

        return $workspace !== null
            && (int) $workspace->personal_tenant_id === (int) $tenant->getKey()
            && $tenant->users()->whereKey($user->getKey())->wherePivot('role', 'owner')->exists()
            && $workspace->users()->whereKey($user->getKey())
                ->wherePivot('role', 'owner')->wherePivot('status', 'active')->exists();
    }

    private function completeEventMission(User $user, PlatformMission $mission, ?int $sourceId): bool
    {
        return DB::transaction(function () use ($user, $mission, $sourceId): bool {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                return false;
            }

            $lockedMission = PlatformMission::query()->whereKey($mission->getKey())->lockForUpdate()->firstOrFail();

            if (! $lockedMission->isAvailableAt()) {
                return false;
            }

            $targets = $lockedMission->target_user_ids;
            if (is_array($targets) && $targets !== [] && ! in_array((int) $lockedUser->getKey(), array_map('intval', $targets), true)) {
                return false;
            }

            $periodKey = $this->periodKey($lockedMission);
            $progress = UserMissionProgress::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('platform_mission_id', $lockedMission->getKey())
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            if ($progress?->status === 'completed') {
                return false;
            }

            if ($lockedMission->per_user_limit > 0) {
                $completedByUser = UserMissionProgress::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('platform_mission_id', $lockedMission->getKey())
                    ->where('status', 'completed')
                    ->count();
                if ($completedByUser >= $lockedMission->per_user_limit) {
                    return false;
                }
            }

            if ($lockedMission->cooldown_hours > 0) {
                $recentCompletion = UserMissionProgress::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('platform_mission_id', $lockedMission->getKey())
                    ->where('status', 'completed')
                    ->where('completed_at', '>', now()->subHours($lockedMission->cooldown_hours))
                    ->exists();
                if ($recentCompletion) {
                    return false;
                }
            }

            if ($lockedMission->max_completions !== null) {
                $completedCount = UserMissionProgress::query()
                    ->where('platform_mission_id', $lockedMission->getKey())
                    ->where('status', 'completed')
                    ->count();
                if ($completedCount >= $lockedMission->max_completions) {
                    return false;
                }
            }

            if ($progress === null) {
                $progress = UserMissionProgress::query()->create([
                    'user_id' => $lockedUser->getKey(),
                    'platform_mission_id' => $lockedMission->getKey(),
                    'period_key' => $periodKey,
                    'target_value' => 1,
                ]);
            }

            if ($progress->status === 'submitted') {
                return false;
            }

            $progress->forceFill([
                'progress_value' => 1,
                'status' => 'completed',
                'completed_at' => now(),
                'reviewed_at' => now(),
                'reviewer_id' => null,
            ])->save();

            $days = $lockedMission->points_expire_days
                ?? (int) config('platform_missions.points_expire_days', 365);
            $expiresAt = $days > 0 ? Carbon::now(config('platform_missions.timezone', 'Asia/Tehran'))->addDays($days)->utc() : null;

            if ((int) $lockedMission->points_reward > 0) {
                $this->points->credit(
                    $lockedUser,
                    (int) $lockedMission->points_reward,
                    'تکمیل خودکار مأموریت: '.$lockedMission->title,
                    'mission:'.$lockedMission->getKey().':user:'.$lockedUser->getKey().':period:'.$periodKey,
                    'platform_mission',
                    (int) $lockedMission->getKey(),
                    null,
                    $expiresAt,
                    'mission_award',
                    ['event_key' => $lockedMission->event_key, 'source_id' => $sourceId],
                );
            }

            $this->experience->awardMissionCompletion(
                $lockedUser,
                $lockedMission,
                $periodKey,
                metadata: ['event_key' => $lockedMission->event_key, 'source_id' => $sourceId],
            );

            app(LenyaClubAchievementService::class)->sync($lockedUser);

            PlatformMissionAuditEvent::query()->create([
                'subject_user_id' => $lockedUser->getKey(),
                'event_key' => 'mission.automatically_completed',
                'subject_type' => PlatformMission::class,
                'subject_id' => $lockedMission->getKey(),
                'metadata' => ['progress_id' => $progress->getKey(), 'event_key' => $lockedMission->event_key],
                'occurred_at' => now(),
            ]);

            return true;
        }, 3);
    }

    private function periodKey(PlatformMission $mission): string
    {
        $now = Carbon::now(config('platform_missions.timezone', 'Asia/Tehran'));

        return match ($mission->recurrence) {
            'daily' => $now->format('Y-m-d'),
            'weekly' => $now->format('o-W'),
            'monthly' => $now->format('Y-m'),
            default => 'once',
        };
    }
}
