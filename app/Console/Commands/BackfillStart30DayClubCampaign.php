<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\LenyaClub\CompleteLenyaClubLearningGuide;
use App\Services\PlatformMissions\MissionEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BackfillStart30DayClubCampaign extends Command
{
    protected $signature = 'platform-missions:backfill-start-30d {--limit=500} {--after=0}';

    protected $description = 'Backfill verifiable legacy account, Club tool and product activity without synthetic events';

    private const MEANINGFUL_MODULE_PREFIXES = [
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
    ];

    public function handle(MissionEvaluator $missions): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $after = max(0, (int) $this->option('after'));

        $users = User::query()
            ->where('id', '>', $after)
            ->whereNull('disabled_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'name', 'email_verified_at', 'activity_timezone']);

        $processed = 0;
        $awards = 0;

        foreach ($users as $user) {
            // Account facts are credited only when their persisted state proves them.
            if ($user->email_verified_at !== null) {
                $awards += $missions->evaluate($user, 'auth.email_verified', (int) $user->getKey());

                if (filled($user->name)) {
                    $awards += $missions->evaluate($user, 'user.profile_completed', (int) $user->getKey());
                }
            }

            // The evaluator verifies Personal Tenant ownership, its linked
            // workspace and active owner memberships before any mission can pass.
            $awards += $missions->evaluate($user, 'user.personal_workspace_provisioned');

            // Recover durable personal-tool evidence using original timestamps.
            $awards += $this->backfillOwnedSource(
                $user,
                $missions,
                'lenya_club_qr_codes',
                'qr',
                'club.qr.saved',
                'created_at',
            );
            $awards += $this->backfillOwnedSource(
                $user,
                $missions,
                'lenya_club_posters',
                'poster',
                'club.poster.saved',
                'created_at',
            );
            $awards += $this->backfillOwnedSource(
                $user,
                $missions,
                'platform_product_feedback',
                'feedback',
                'club.feedback.submitted',
                'submitted_at',
            );

            $awards += $this->backfillBusinessProfiles($user, $missions);
            $awards += $this->backfillSuccessfulGames($user, $missions);
            $awards += $this->backfillLearningGuide($user, $missions);
            $awards += $this->backfillModuleActivities($user, $missions);

            // Evaluate the three-day milestone only after all historical dates
            // have been restored. Its source rows remain independently deduped.
            $awards += $missions->evaluate($user, 'club.meaningful_activity');
            $processed++;
        }

        $this->info("Checked {$processed} existing account(s); completed {$awards} verifiable mission(s).");

        return self::SUCCESS;
    }

    private function backfillOwnedSource(
        User $user,
        MissionEvaluator $missions,
        string $table,
        string $sourceType,
        string $eventKey,
        string $occurredAtColumn,
    ): int {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        $firstSourceId = null;
        $sources = DB::table($table)
            ->where('user_id', $user->getKey())
            ->select(['id', $occurredAtColumn])
            ->orderBy('id')
            ->lazyById(100, 'id');

        foreach ($sources as $source) {
            $firstSourceId ??= (int) $source->id;
            $this->recordHistoricalActivityDay(
                $user,
                $sourceType,
                (int) $source->id,
                $source->{$occurredAtColumn},
            );
        }

        return $firstSourceId === null
            ? 0
            : $missions->evaluate($user, $eventKey, $firstSourceId);
    }

    private function backfillBusinessProfiles(User $user, MissionEvaluator $missions): int
    {
        if (! Schema::hasTable('workspaces') || ! Schema::hasTable('workspace_user')
            || ! Schema::hasColumn('workspaces', 'workspace_profile')) {
            return 0;
        }

        $firstWorkspaceId = null;
        $workspaces = DB::table('workspaces')
            ->join('workspace_user', function ($join): void {
                $join->on('workspace_user.workspace_id', '=', 'workspaces.id')
                    ->on('workspace_user.tenant_id', '=', 'workspaces.tenant_id');
            })
            ->where('workspaces.type', 'business')
            ->whereNotNull('workspaces.workspace_profile')
            ->where('workspace_user.user_id', $user->getKey())
            ->where('workspace_user.role', 'owner')
            ->where('workspace_user.status', 'active')
            ->select(['workspaces.id as id', 'workspaces.created_at'])
            ->distinct()
            ->orderBy('workspaces.id')
            ->lazyById(100, 'workspaces.id', 'id');

        foreach ($workspaces as $workspace) {
            $firstWorkspaceId ??= (int) $workspace->id;
            $this->recordHistoricalActivityDay(
                $user,
                'business_profile',
                (int) $workspace->id,
                $workspace->created_at,
            );
        }

        return $firstWorkspaceId === null
            ? 0
            : $missions->evaluate($user, 'club.business_profile.saved', $firstWorkspaceId);
    }

    private function backfillSuccessfulGames(User $user, MissionEvaluator $missions): int
    {
        if (! Schema::hasTable('lenya_club_game_attempts')) {
            return 0;
        }

        $firstAttemptByGame = [];
        $lastSuccessfulAttemptId = null;
        $attempts = DB::table('lenya_club_game_attempts')
            ->where('user_id', $user->getKey())
            ->where('status', 'completed')
            ->where('is_correct', true)
            ->select(['id', 'game_key', 'completed_at', 'started_at'])
            ->orderBy('id')
            ->lazyById(100, 'id');

        foreach ($attempts as $attempt) {
            $attemptId = (int) $attempt->id;
            $lastSuccessfulAttemptId = $attemptId;
            $firstAttemptByGame[(string) $attempt->game_key] ??= $attemptId;

            $this->recordHistoricalActivityDay(
                $user,
                'game',
                $attemptId,
                $attempt->completed_at ?: $attempt->started_at,
            );
        }

        foreach ([
            'financial' => 'club.game.financial_succeeded',
            'inventory' => 'club.game.inventory_succeeded',
        ] as $gameKey => $eventKey) {
            if (isset($firstAttemptByGame[$gameKey])) {
                $missions->evaluate($user, $eventKey, $firstAttemptByGame[$gameKey]);
            }
        }

        // One verified source is enough: the evaluator checks the full historical
        // attempt count and completes this once-only mission only at three successes.
        return $lastSuccessfulAttemptId === null
            ? 0
            : $missions->evaluate($user, 'club.game.succeeded', $lastSuccessfulAttemptId);
    }

    private function backfillLearningGuide(User $user, MissionEvaluator $missions): int
    {
        $table = 'lenya_club_learning_guide_completions';
        if (! Schema::hasTable($table)) {
            return 0;
        }

        $awards = 0;
        $completions = DB::table($table)
            ->where('user_id', $user->getKey())
            ->where('guide_version', CompleteLenyaClubLearningGuide::VERSION)
            ->where('correct_answers', 3)
            ->select(['id', 'completed_at'])
            ->orderBy('id')
            ->lazyById(100, 'id');

        foreach ($completions as $completion) {
            $this->recordHistoricalActivityDay(
                $user,
                'guide',
                (int) $completion->id,
                $completion->completed_at,
            );
            $awards += $missions->evaluate($user, 'club.learning_guide.completed', (int) $completion->id);
        }

        return $awards;
    }

    private function backfillModuleActivities(User $user, MissionEvaluator $missions): int
    {
        if (! Schema::hasTable('user_activity_events')) {
            return 0;
        }

        $firstSourceAuditEventId = null;
        $activities = DB::table('user_activity_events')
            ->where('user_id', $user->getKey())
            ->where(function ($query): void {
                foreach (self::MEANINGFUL_MODULE_PREFIXES as $prefix) {
                    $query->orWhere('event_key', 'like', $prefix.'%');
                }
            })
            ->select(['id', 'source_audit_event_id', 'activity_date', 'occurred_at'])
            ->orderBy('id')
            ->lazyById(100, 'id');

        foreach ($activities as $activity) {
            $sourceAuditEventId = (int) $activity->source_audit_event_id;
            if ($sourceAuditEventId < 1) {
                continue;
            }

            $firstSourceAuditEventId ??= $sourceAuditEventId;
            $this->recordHistoricalActivityDay(
                $user,
                'module',
                $sourceAuditEventId,
                $activity->occurred_at,
                (string) $activity->activity_date,
            );
        }

        return $firstSourceAuditEventId === null
            ? 0
            : $missions->evaluate($user, 'club.first_module_activity', $firstSourceAuditEventId);
    }

    private function recordHistoricalActivityDay(
        User $user,
        string $sourceType,
        int $sourceId,
        ?string $occurredAt,
        ?string $activityDate = null,
    ): void {
        if ($sourceId < 1 || blank($occurredAt) || ! Schema::hasTable('platform_mission_activity_days')) {
            return;
        }

        try {
            $timezone = $this->resolveTimezone($user->activity_timezone);
            $instant = CarbonImmutable::parse($occurredAt, 'UTC')->utc();
            $date = $activityDate ?: $instant->setTimezone($timezone)->toDateString();
        } catch (\Throwable) {
            // Corrupt legacy timestamps must not be replaced with today's date.
            return;
        }

        DB::table('platform_mission_activity_days')->insertOrIgnore([
            'user_id' => $user->getKey(),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'activity_date' => $date,
            'occurred_at' => $instant,
            'created_at' => $instant,
            'updated_at' => $instant,
        ]);
    }

    private function resolveTimezone(?string $timezone): string
    {
        $candidate = $timezone ?: (string) config('platform_missions.timezone', 'Asia/Tehran');

        try {
            return (new \DateTimeZone($candidate))->getName();
        } catch (\Throwable) {
            return 'Asia/Tehran';
        }
    }
}
