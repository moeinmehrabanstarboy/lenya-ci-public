<?php

namespace App\Services\PlatformMissions;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PlatformMissionActivityRecorder
{
    /**
     * Only persisted, user-owned resources can be counted as meaningful activity.
     * The caller cannot provide an event key or a points amount.
     */
    public function record(User $user, string $sourceType, int $sourceId): bool
    {
        $source = match ($sourceType) {
            'qr' => ['table' => 'lenya_club_qr_codes', 'event' => 'club.qr.saved'],
            'poster' => ['table' => 'lenya_club_posters', 'event' => 'club.poster.saved'],
            'game' => ['table' => 'lenya_club_game_attempts', 'event' => 'club.game.succeeded'],
            default => null,
        };

        if ($source === null || $sourceId < 1 || ! Schema::hasTable($source['table'])
            || ! Schema::hasTable('platform_mission_activity_days')) {
            return false;
        }

        $lockedUser = DB::transaction(function () use ($user, $sourceType, $sourceId, $source): ?User {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            if (! $lockedUser || $lockedUser->disabled_at !== null) {
                return null;
            }

            $resource = DB::table($source['table'])
                ->where('id', $sourceId)
                ->where('user_id', $lockedUser->getKey());

            if ($sourceType === 'game') {
                $resource->where('status', 'completed')->where('is_correct', true);
            }

            if (! $resource->exists()) {
                return null;
            }

            $timezone = config('platform_missions.timezone', 'Asia/Tehran');
            $now = Carbon::now($timezone);

            DB::table('platform_mission_activity_days')->insertOrIgnore([
                'user_id' => $lockedUser->getKey(),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'activity_date' => $now->toDateString(),
                'occurred_at' => $now->copy()->utc(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $lockedUser;
        }, 3);

        if (! $lockedUser) {
            return false;
        }

        $evaluator = app(MissionEvaluator::class);
        $evaluator->evaluate($lockedUser, $source['event'], $sourceId);
        $evaluator->evaluate($lockedUser, 'club.meaningful_activity');

        return true;
    }
}
