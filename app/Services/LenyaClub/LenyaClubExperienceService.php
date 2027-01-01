<?php

namespace App\Services\LenyaClub;

use App\Models\LenyaClubLevel;
use App\Models\LenyaClubXpLedger;
use App\Models\PlatformMission;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class LenyaClubExperienceService
{
    public function awardMissionCompletion(User $user, PlatformMission $mission, string $periodKey, ?User $actor = null, array $metadata = []): ?LenyaClubXpLedger
    {
        // Mission Points and Club XP are earned from the same verified activity.
        // A mission with no explicit XP override mirrors its spendable points
        // reward into the permanent progression track.
        $xp = (int) $mission->xp_reward;
        if ($xp < 1) {
            $xp = (int) $mission->points_reward;
        }
        if ($xp < 1) {
            return null;
        }

        return $this->award(
            user: $user,
            xp: $xp,
            operationKey: 'club:mission:'.$mission->getKey().':user:'.$user->getKey().':period:'.$periodKey,
            sourceType: 'platform_mission',
            sourceId: (int) $mission->getKey(),
            description: 'تکمیل مأموریت: '.$mission->title,
            actor: $actor,
            metadata: ['period_key' => $periodKey, ...$metadata],
        );
    }

    public function award(User $user, int $xp, string $operationKey, string $sourceType, ?int $sourceId, string $description, ?User $actor = null, array $metadata = []): ?LenyaClubXpLedger
    {
        if (! $this->isEnabled()) {
            return null;
        }

        if ($xp < 1 || $xp > 1000000 || trim($operationKey) === '' || strlen($operationKey) > 190
            || trim($sourceType) === '' || strlen($sourceType) > 80 || trim($description) === '') {
            throw ValidationException::withMessages(['xp' => 'اطلاعات پاداش تجربه معتبر نیست.']);
        }

        return DB::transaction(function () use ($user, $xp, $operationKey, $sourceType, $sourceId, $description, $actor, $metadata): ?LenyaClubXpLedger {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot receive Lenya Club XP.');
            }

            $existing = LenyaClubXpLedger::query()->where('user_id', $lockedUser->getKey())->where('operation_key', $operationKey)->first();
            if ($existing) {
                $sameRequest = (int) data_get($existing->metadata, 'requested_xp') === $xp
                    && $existing->source_type === $sourceType
                    && (($existing->source_id === null && $sourceId === null) || (int) $existing->source_id === $sourceId)
                    && $existing->description === $description;
                if (! $sameRequest) {
                    throw new HttpException(409, 'کلید عملیات XP قبلاً با اطلاعات دیگری استفاده شده است.');
                }

                return $existing;
            }

            $dailyCap = max(0, $this->settingInt('daily_xp_cap', 500));
            $weeklyCap = max(0, $this->settingInt('weekly_xp_cap', 2000));
            $periodNow = now(config('platform_missions.timezone', 'UTC'));
            $dailyStartUtc = $periodNow->copy()->startOfDay()->utc();
            $weeklyStartUtc = $periodNow->copy()->startOfWeek(Carbon::MONDAY)->utc();
            $dailyEarned = (int) LenyaClubXpLedger::query()->where('user_id', $lockedUser->getKey())
                ->where('xp_delta', '>', 0)->where('created_at', '>=', $dailyStartUtc)->sum('xp_delta');
            $weeklyEarned = (int) LenyaClubXpLedger::query()->where('user_id', $lockedUser->getKey())
                ->where('xp_delta', '>', 0)->where('created_at', '>=', $weeklyStartUtc)->sum('xp_delta');
            $remaining = min($dailyCap - $dailyEarned, $weeklyCap - $weeklyEarned);
            if ($remaining < 1) {
                return null;
            }

            return LenyaClubXpLedger::query()->create([
                'user_id' => $lockedUser->getKey(),
                'xp_delta' => min($xp, $remaining),
                'operation_key' => $operationKey,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'actor_user_id' => $actor?->getKey(),
                'description' => $description,
                'metadata' => ['requested_xp' => $xp, ...$metadata],
            ]);
        }, 3);
    }

    public function profile(User $user): array
    {
        $totalXp = max(0, (int) LenyaClubXpLedger::query()->where('user_id', $user->getKey())->sum('xp_delta'));
        $levels = LenyaClubLevel::query()->where('is_active', true)->orderBy('min_xp')->orderBy('sort_order')->get();
        $current = $levels->where('min_xp', '<=', $totalXp)->last() ?? $levels->first();
        $next = $current ? $levels->first(fn (LenyaClubLevel $level): bool => $level->min_xp > $current->min_xp) : null;
        $currentThreshold = (int) ($current?->min_xp ?? 0);
        $nextThreshold = (int) ($next?->min_xp ?? $currentThreshold);
        $progressXp = max(0, $totalXp - $currentThreshold);
        $progressPercent = $next ? min(100, (int) floor(($progressXp / max(1, $nextThreshold - $currentThreshold)) * 100)) : 100;
        $periodNow = now(config('platform_missions.timezone', 'UTC'));
        $dailyStartUtc = $periodNow->copy()->startOfDay()->utc();
        $weeklyStartUtc = $periodNow->copy()->startOfWeek(Carbon::MONDAY)->utc();

        return [
            'totalXp' => $totalXp,
            'dailyXp' => (int) LenyaClubXpLedger::query()->where('user_id', $user->getKey())->where('xp_delta', '>', 0)->where('created_at', '>=', $dailyStartUtc)->sum('xp_delta'),
            'weeklyXp' => (int) LenyaClubXpLedger::query()->where('user_id', $user->getKey())->where('xp_delta', '>', 0)->where('created_at', '>=', $weeklyStartUtc)->sum('xp_delta'),
            'activityStreakDays' => $this->activityStreakDays($user),
            'dailyCap' => $this->settingInt('daily_xp_cap', 500),
            'weeklyCap' => $this->settingInt('weekly_xp_cap', 2000),
            'currentLevel' => $current ? ['key' => $current->level_key, 'title' => $current->title, 'minXp' => (int) $current->min_xp, 'sortOrder' => (int) $current->sort_order] : null,
            'nextLevel' => $next ? ['key' => $next->level_key, 'title' => $next->title, 'minXp' => (int) $next->min_xp] : null,
            'remainingXp' => $next ? max(0, $nextThreshold - $totalXp) : 0,
            'progressPercent' => $progressPercent,
            'levels' => $levels->map(fn (LenyaClubLevel $level): array => [
                'key' => $level->level_key, 'title' => $level->title, 'minXp' => (int) $level->min_xp,
                'isCurrent' => $current?->is($level) ?? false, 'isUnlocked' => $totalXp >= (int) $level->min_xp,
            ])->values()->all(),
        ];
    }

    private function activityStreakDays(User $user): int
    {
        $timezone = (string) config('platform_missions.timezone', 'UTC');
        $now = now($timezone);
        $startUtc = $now->copy()->subDays(365)->startOfDay()->utc();

        $dates = LenyaClubXpLedger::query()
            ->where('user_id', $user->getKey())
            ->where('xp_delta', '>', 0)
            ->where('created_at', '>=', $startUtc)
            ->orderByDesc('created_at')
            ->get(['created_at'])
            ->map(fn (LenyaClubXpLedger $entry): ?string => $entry->created_at?->copy()->setTimezone($timezone)->toDateString())
            ->filter()
            ->unique()
            ->values();

        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();

        if (! $dates->contains($today) && ! $dates->contains($yesterday)) {
            return 0;
        }

        $expected = $now->copy()->startOfDay();

        if (! $dates->contains($today)) {
            $expected = $expected->subDay();
        }

        $streak = 0;

        foreach ($dates as $date) {
            $expectedDate = $expected->toDateString();

            if ($date === $expectedDate) {
                $streak++;
                $expected = $expected->subDay();

                continue;
            }

            if ($date < $expectedDate) {
                break;
            }
        }

        return $streak;
    }

    public function recentHistory(User $user, int $limit = 12): array
    {
        return LenyaClubXpLedger::query()->where('user_id', $user->getKey())->latest('id')->limit(max(1, min(50, $limit)))->get()
            ->map(fn (LenyaClubXpLedger $entry): array => [
                'id' => (int) $entry->getKey(), 'xp' => (int) $entry->xp_delta,
                'description' => $entry->description, 'source' => $entry->source_type,
                'createdAt' => $entry->created_at?->toIso8601String(),
            ])->all();
    }

    public function isEnabled(): bool
    {
        return $this->settingBool('enabled', true);
    }

    public function settingInt(string $key, int $default): int
    {
        $value = DB::table('lenya_club_settings')->where('setting_key', $key)->value('setting_value');
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_int($decoded) || (is_string($decoded) && ctype_digit($decoded)) ? (int) $decoded : $default;
    }

    public function settingBool(string $key, bool $default): bool
    {
        $value = DB::table('lenya_club_settings')->where('setting_key', $key)->value('setting_value');
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_bool($decoded) ? $decoded : $default;
    }
}
