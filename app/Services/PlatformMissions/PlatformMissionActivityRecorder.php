<?php

namespace App\Services\PlatformMissions;

use App\Models\User;
use App\Services\LenyaClub\CompleteLenyaClubLearningGuide;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PlatformMissionActivityRecorder
{
    /**
     * Record only a durable resource already owned by the authenticated user.
     * Event keys and award amounts are server-owned, never accepted from HTTP.
     */
    public function record(User $user, string $sourceType, int $sourceId): bool
    {
        $recorded = DB::transaction(function () use ($user, $sourceType, $sourceId): ?array {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            if (! $lockedUser || $lockedUser->disabled_at !== null || $sourceId < 1) {
                return null;
            }

            $eventKeys = match ($sourceType) {
                'qr' => $this->ownedSource('lenya_club_qr_codes', $lockedUser, $sourceId)
                    ? ['club.qr.saved']
                    : [],
                'poster' => $this->ownedSource('lenya_club_posters', $lockedUser, $sourceId)
                    ? ['club.poster.saved']
                    : [],
                'feedback' => $this->ownedSource('platform_product_feedback', $lockedUser, $sourceId)
                    ? ['club.feedback.submitted']
                    : [],
                'guide' => $this->ownsLearningGuide($lockedUser, $sourceId)
                    ? ['club.learning_guide.completed']
                    : [],
                'business_profile' => $this->ownedBusinessProfile($lockedUser, $sourceId)
                    ? ['club.business_profile.saved']
                    : [],
                'game' => $this->successfulGameEvents($lockedUser, $sourceId),
                default => [],
            };

            if ($eventKeys === []) {
                return null;
            }

            $occurredAt = $this->sourceOccurredAt($lockedUser, $sourceType, $sourceId);
            if ($occurredAt === null) {
                return null;
            }

            $this->storeActivityDay($lockedUser, $sourceType, $sourceId, $occurredAt);

            return ['user' => $lockedUser, 'events' => $eventKeys];
        }, 3);

        if ($recorded === null) {
            return false;
        }

        $evaluator = app(MissionEvaluator::class);
        foreach ($recorded['events'] as $eventKey) {
            $evaluator->evaluate($recorded['user'], $eventKey, $sourceId);
        }
        $evaluator->evaluate($recorded['user'], 'club.meaningful_activity');

        return true;
    }

    /**
     * Only activity already persisted by the audit/user-activity pipeline can
     * satisfy the first real module-use event.
     */
    public function recordModuleActivity(User $user, int $sourceAuditEventId): bool
    {
        $recorded = DB::transaction(function () use ($user, $sourceAuditEventId): ?User {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            if (! $lockedUser || $lockedUser->disabled_at !== null || $sourceAuditEventId < 1
                || ! Schema::hasTable('user_activity_events')) {
                return null;
            }

            $activity = DB::table('user_activity_events')
                ->where('source_audit_event_id', $sourceAuditEventId)
                ->where('user_id', $lockedUser->getKey())
                ->first(['event_key', 'activity_date', 'occurred_at']);

            if (! $activity || ! $this->isAllowedModuleActivity((string) $activity->event_key)) {
                return null;
            }

            $occurredAt = $this->parseOccurredAt($activity->occurred_at);
            if ($occurredAt === null || blank($activity->activity_date)) {
                return null;
            }

            $this->storeActivityDay(
                $lockedUser,
                'module',
                $sourceAuditEventId,
                $occurredAt,
                (string) $activity->activity_date,
            );

            return $lockedUser;
        }, 3);

        if (! $recorded) {
            return false;
        }

        $evaluator = app(MissionEvaluator::class);
        $evaluator->evaluate($recorded, 'club.first_module_activity', $sourceAuditEventId);
        $evaluator->evaluate($recorded, 'club.meaningful_activity');

        return true;
    }

    private function ownedSource(string $table, User $user, int $sourceId): bool
    {
        return Schema::hasTable($table)
            && DB::table($table)->where('id', $sourceId)->where('user_id', $user->getKey())->exists();
    }

    private function ownsLearningGuide(User $user, int $completionId): bool
    {
        return $completionId > 0
            && Schema::hasTable('lenya_club_learning_guide_completions')
            && DB::table('lenya_club_learning_guide_completions')
                ->where('id', $completionId)
                ->where('user_id', $user->getKey())
                ->where('guide_version', CompleteLenyaClubLearningGuide::VERSION)
                ->where('correct_answers', 3)
                ->exists();
    }

    private function ownedBusinessProfile(User $user, int $workspaceId): bool
    {
        if (! Schema::hasTable('workspaces') || ! Schema::hasTable('workspace_user')) {
            return false;
        }

        return DB::table('workspaces')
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

    /**
     * @return list<string>
     */
    private function successfulGameEvents(User $user, int $attemptId): array
    {
        if (! Schema::hasTable('lenya_club_game_attempts')) {
            return [];
        }

        $attempt = DB::table('lenya_club_game_attempts')
            ->where('id', $attemptId)
            ->where('user_id', $user->getKey())
            ->where('status', 'completed')
            ->where('is_correct', true)
            ->first(['game_key']);

        if (! $attempt) {
            return [];
        }

        return match ($attempt->game_key) {
            'financial' => ['club.game.succeeded', 'club.game.financial_succeeded'],
            'inventory' => ['club.game.succeeded', 'club.game.inventory_succeeded'],
            default => [],
        };
    }

    private function sourceOccurredAt(User $user, string $sourceType, int $sourceId): ?Carbon
    {
        if ($sourceId < 1) {
            return null;
        }

        $occurredAt = match ($sourceType) {
            'qr' => Schema::hasTable('lenya_club_qr_codes')
                ? DB::table('lenya_club_qr_codes')->where('id', $sourceId)->where('user_id', $user->getKey())->value('created_at')
                : null,
            'poster' => Schema::hasTable('lenya_club_posters')
                ? DB::table('lenya_club_posters')->where('id', $sourceId)->where('user_id', $user->getKey())->value('created_at')
                : null,
            'feedback' => Schema::hasTable('platform_product_feedback')
                ? DB::table('platform_product_feedback')->where('id', $sourceId)->where('user_id', $user->getKey())->value('submitted_at')
                : null,
            'guide' => Schema::hasTable('lenya_club_learning_guide_completions')
                ? DB::table('lenya_club_learning_guide_completions')->where('id', $sourceId)->where('user_id', $user->getKey())->value('completed_at')
                : null,
            'business_profile' => Schema::hasTable('workspaces')
                ? DB::table('workspaces')->where('id', $sourceId)->value('created_at')
                : null,
            'game' => $this->successfulGameOccurredAt($user, $sourceId),
            default => null,
        };

        return $this->parseOccurredAt($occurredAt);
    }

    private function successfulGameOccurredAt(User $user, int $attemptId): ?string
    {
        if (! Schema::hasTable('lenya_club_game_attempts')) {
            return null;
        }

        $attempt = DB::table('lenya_club_game_attempts')
            ->where('id', $attemptId)
            ->where('user_id', $user->getKey())
            ->where('status', 'completed')
            ->where('is_correct', true)
            ->first(['completed_at', 'started_at']);

        return $attempt?->completed_at ?: $attempt?->started_at;
    }

    private function parseOccurredAt(mixed $value): ?Carbon
    {
        if (! is_string($value) && ! $value instanceof \DateTimeInterface) {
            return null;
        }

        try {
            return Carbon::parse($value, 'UTC')->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    private function storeActivityDay(
        User $user,
        string $sourceType,
        int $sourceId,
        Carbon $occurredAt,
        ?string $activityDate = null,
    ): void {
        if (! Schema::hasTable('platform_mission_activity_days')) {
            return;
        }

        $timezone = (string) ($user->activity_timezone ?: config('platform_missions.timezone', 'Asia/Tehran'));
        try {
            $date = $activityDate ?: $occurredAt->copy()->setTimezone($timezone)->toDateString();
            $instant = $occurredAt->copy()->utc();
        } catch (\Throwable) {
            try {
                $date = $activityDate ?: $occurredAt->copy()->setTimezone('Asia/Tehran')->toDateString();
                $instant = $occurredAt->copy()->utc();
            } catch (\Throwable) {
                return;
            }
        }

        DB::table('platform_mission_activity_days')->insertOrIgnore([
            'user_id' => $user->getKey(),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'activity_date' => $date,
            'occurred_at' => $instant,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function isAllowedModuleActivity(string $eventKey): bool
    {
        foreach ([
            'financial.',
            'inventory.',
            'store.',
            'purchasing.',
            'restaurant.',
            'gaming.',
            'manufacturing.',
            'payroll.',
            'projects.',
            'hospitality.',
            'procurement.',
            'rental.',
            'fixed_asset.',
        ] as $prefix) {
            if (str_starts_with($eventKey, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
