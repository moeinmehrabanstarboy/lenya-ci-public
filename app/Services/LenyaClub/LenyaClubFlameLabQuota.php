<?php

namespace App\Services\LenyaClub;

use App\Models\LenyaClubFlameUsage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class LenyaClubFlameLabQuota
{
    public function __construct(private readonly LenyaClubExperienceService $settings) {}

    public function snapshot(User $user): array
    {
        $now = now(config('platform_missions.timezone', 'UTC'));
        $date = $now->toDateString();
        $limit = max(0, $this->settings->settingInt('daily_flame_lab_limit', 20));
        $used = LenyaClubFlameUsage::query()
            ->where('user_id', $user->getKey())
            ->whereDate('usage_date', $date)
            ->count();

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'resetsAt' => $now->copy()->addDay()->startOfDay()->toIso8601String(),
        ];
    }

    public function reserve(User $user, string $requestKey): array
    {
        return DB::transaction(function () use ($user, $requestKey): array {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot reserve Lenya Club Flame usage.');
            }

            $existing = LenyaClubFlameUsage::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('request_key', $requestKey)
                ->first();

            if ($existing) {
                return [
                    'allowed' => true,
                    ...$this->snapshot($lockedUser),
                ];
            }

            $now = now(config('platform_missions.timezone', 'UTC'));
            $date = $now->toDateString();
            $limit = max(0, $this->settings->settingInt('daily_flame_lab_limit', 20));
            $used = LenyaClubFlameUsage::query()
                ->where('user_id', $lockedUser->getKey())
                ->whereDate('usage_date', $date)
                ->count();

            if ($limit < 1 || $used >= $limit) {
                return [
                    'allowed' => false,
                    'limit' => $limit,
                    'used' => $used,
                    'remaining' => 0,
                    'resetsAt' => $now->copy()->addDay()->startOfDay()->toIso8601String(),
                ];
            }

            LenyaClubFlameUsage::query()->create([
                'user_id' => $lockedUser->getKey(),
                'usage_date' => $date,
                'request_key' => $requestKey,
                'reserved_at' => $now->utc(),
            ]);

            return [
                'allowed' => true,
                'limit' => $limit,
                'used' => $used + 1,
                'remaining' => max(0, $limit - $used - 1),
                'resetsAt' => $now->copy()->addDay()->startOfDay()->toIso8601String(),
            ];
        }, 3);
    }
}
