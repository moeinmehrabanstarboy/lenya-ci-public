<?php

namespace App\Services\LenyaClub;

use App\Models\LenyaClubBadge;
use App\Models\LenyaClubUserBadge;
use App\Models\LenyaClubXpLedger;
use App\Models\User;
use App\Models\UserMissionProgress;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class LenyaClubAchievementService
{
    private const CRITERIA_KEYS = [
        'min_xp',
        'completed_missions',
        'correct_games',
        'inventory_correct',
        'financial_correct',
    ];

    public function sync(User $user): int
    {
        return DB::transaction(function () use ($user): int {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot receive Lenya Club achievements.');
            }

            $metrics = $this->metrics($lockedUser);
            $awarded = 0;

            $badges = LenyaClubBadge::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            foreach ($badges as $badge) {
                if (! $this->matches($badge->criteria ?? [], $metrics)) {
                    continue;
                }

                $award = LenyaClubUserBadge::query()->firstOrCreate(
                    [
                        'user_id' => $lockedUser->getKey(),
                        'badge_id' => $badge->getKey(),
                    ],
                    [
                        'earned_at' => now(),
                        'metadata' => [
                            'metrics' => $metrics,
                            'criteria' => $badge->criteria,
                        ],
                    ],
                );

                if ($award->wasRecentlyCreated) {
                    $awarded++;
                }
            }

            return $awarded;
        }, 3);
    }

    public function catalog(User $user): array
    {
        $definitions = LenyaClubBadge::query()
            ->where(function ($query) use ($user): void {
                $query->where('is_active', true)
                    ->orWhereHas('awards', fn ($awards) => $awards->where('user_id', $user->getKey()));
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $awards = LenyaClubUserBadge::query()
            ->where('user_id', $user->getKey())
            ->whereIn('badge_id', $definitions->modelKeys())
            ->get()
            ->keyBy('badge_id');

        return $definitions->map(function (LenyaClubBadge $badge) use ($awards): array {
            $award = $awards->get($badge->getKey());

            return [
                'id' => (int) $badge->getKey(),
                'key' => $badge->badge_key,
                'title' => $badge->title,
                'description' => $badge->description,
                'icon' => $badge->icon,
                'earned' => $award !== null,
                'isActive' => (bool) $badge->is_active,
                'earnedAt' => $award?->earned_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    private function metrics(User $user): array
    {
        $correctByGame = DB::table('lenya_club_game_attempts')
            ->select('game_key')
            ->selectRaw('COUNT(*) AS total')
            ->where('user_id', $user->getKey())
            ->where('status', 'completed')
            ->where('is_correct', true)
            ->groupBy('game_key')
            ->pluck('total', 'game_key');

        return [
            'min_xp' => max(0, (int) LenyaClubXpLedger::query()
                ->where('user_id', $user->getKey())
                ->sum('xp_delta')),
            'completed_missions' => (int) UserMissionProgress::query()
                ->where('user_id', $user->getKey())
                ->where('status', 'completed')
                ->count(),
            'correct_games' => (int) $correctByGame->sum(),
            'inventory_correct' => (int) ($correctByGame['inventory'] ?? 0),
            'financial_correct' => (int) ($correctByGame['financial'] ?? 0),
        ];
    }

    private function matches(array $criteria, array $metrics): bool
    {
        if ($criteria === []) {
            return false;
        }

        foreach ($criteria as $key => $threshold) {
            if (! in_array($key, self::CRITERIA_KEYS, true)
                || ! is_int($threshold)
                || $threshold < 1
                || ($metrics[$key] ?? 0) < $threshold) {
                return false;
            }
        }

        return true;
    }
}
