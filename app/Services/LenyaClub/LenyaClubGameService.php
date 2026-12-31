<?php

namespace App\Services\LenyaClub;

use App\Models\LenyaClubGameAttempt;
use App\Models\LenyaClubGameScenario;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class LenyaClubGameService
{
    private const GAMES = [
        'inventory' => [
            'key' => 'inventory',
            'title' => 'چالش انبار',
            'subtitle' => 'مدیریت موجودی، سفارش مجدد و تقاضا',
            'description' => 'در یک محیط کاملاً تمرینی، موجودی کالا را تحلیل کن و از کمبود یا انباشت بی‌مورد جلوگیری کن.',
        ],
        'financial' => [
            'key' => 'financial',
            'title' => 'هوش مالی',
            'subtitle' => 'سود، هزینه، نقدینگی و نقطه سربه‌سر',
            'description' => 'با سناریوهای فرضی، مفاهیم مالی را تمرین کن و پیامد هر تصمیم را یاد بگیر.',
        ],
    ];

    public function catalog(User $user): array
    {
        $period = $this->periodKey();

        return collect(self::GAMES)->filter(fn (array $game): bool => $this->isEnabled($game['key']))->map(function (array $game) use ($user, $period): array {
            $activeCount = LenyaClubGameScenario::query()
                ->where('game_key', $game['key'])
                ->where('is_active', true)
                ->count();

            $attemptedCount = LenyaClubGameAttempt::query()
                ->where('user_id', $user->getKey())
                ->where('game_key', $game['key'])
                ->where('period_key', $period)
                ->count();

            return [
                ...$game,
                'activeScenarios' => $activeCount,
                'completedThisWeek' => $attemptedCount,
                'remainingThisWeek' => max(0, $activeCount - $attemptedCount),
                'activeAttempt' => $this->activeAttempt($user, $game['key'])?->getKey(),
            ];
        })->values()->all();
    }

    public function game(string $gameKey): array
    {
        $game = self::GAMES[$gameKey] ?? null;

        if (! $game || ! $this->isEnabled($gameKey)) {
            throw new NotFoundHttpException();
        }

        return $game;
    }

    public function activeAttempt(User $user, string $gameKey): ?LenyaClubGameAttempt
    {
        return LenyaClubGameAttempt::query()
            ->with('scenario')
            ->where('user_id', $user->getKey())
            ->where('game_key', $gameKey)
            ->where('status', 'in_progress')
            ->latest('id')
            ->first();
    }

    public function recentAttempt(User $user, string $gameKey): ?LenyaClubGameAttempt
    {
        return LenyaClubGameAttempt::query()
            ->with('scenario')
            ->where('user_id', $user->getKey())
            ->where('game_key', $gameKey)
            ->latest('id')
            ->first();
    }

    public function start(User $user, string $gameKey): LenyaClubGameAttempt
    {
        $this->game($gameKey);

        return DB::transaction(function () use ($user, $gameKey): LenyaClubGameAttempt {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot start Lenya Club games.');
            }

            $active = $this->activeAttempt($lockedUser, $gameKey);

            if ($active) {
                return $active;
            }

            $period = $this->periodKey();
            $usedScenarioIds = LenyaClubGameAttempt::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('game_key', $gameKey)
                ->where('period_key', $period)
                ->pluck('scenario_id')
                ->all();

            $scenarioQuery = LenyaClubGameScenario::query()
                ->where('game_key', $gameKey)
                ->where('is_active', true);

            if ($usedScenarioIds !== []) {
                $scenarioQuery->whereNotIn('id', $usedScenarioIds);
            }

            $scenario = $scenarioQuery->inRandomOrder()->first();

            if (! $scenario) {
                throw ValidationException::withMessages([
                    'game' => 'تمام سناریوهای فعال این بازی را در دوره جاری انجام داده‌ای؛ با انتشار سناریوهای تازه یا شروع دوره بعد دوباره برگرد.',
                ]);
            }

            return LenyaClubGameAttempt::query()->create([
                'user_id' => $lockedUser->getKey(),
                'scenario_id' => $scenario->getKey(),
                'game_key' => $gameKey,
                'period_key' => $period,
                'attempt_key' => (string) Str::uuid(),
                'status' => 'in_progress',
                'started_at' => now(),
            ])->load('scenario');
        }, 3);
    }

    public function findAttempt(User $user, string $gameKey, int $attemptId): LenyaClubGameAttempt
    {
        return LenyaClubGameAttempt::query()
            ->with('scenario')
            ->where('user_id', $user->getKey())
            ->where('game_key', $gameKey)
            ->whereKey($attemptId)
            ->firstOrFail();
    }

    public function submit(User $user, LenyaClubGameAttempt $attempt, string $answerCode): LenyaClubGameAttempt
    {
        $completed = DB::transaction(function () use ($user, $attempt, $answerCode): LenyaClubGameAttempt {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot submit Lenya Club game attempts.');
            }

            $lockedAttempt = LenyaClubGameAttempt::query()
                ->with('scenario')
                ->whereKey($attempt->getKey())
                ->where('user_id', $lockedUser->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAttempt->status === 'completed') {
                return $lockedAttempt;
            }

            $scenario = $lockedAttempt->scenario;
            $validOption = collect($scenario->options)->contains(
                static fn (array $option): bool => ($option['key'] ?? null) === $answerCode,
            );

            if (! $validOption) {
                throw ValidationException::withMessages([
                    'answer' => 'یکی از گزینه‌های معتبر این سناریو را انتخاب کن.',
                ]);
            }

            $isCorrect = hash_equals((string) $scenario->correct_option, $answerCode);
            $xpAwarded = 0;

            if ($isCorrect && (int) $scenario->xp_reward > 0) {
                $period = $lockedAttempt->period_key;
                $entry = app(LenyaClubExperienceService::class)->award(
                    user: $lockedUser,
                    xp: (int) $scenario->xp_reward,
                    operationKey: 'club:game:'.$lockedAttempt->game_key.':scenario:'.$scenario->getKey().':user:'.$lockedUser->getKey().':period:'.$period,
                    sourceType: 'club_game',
                    sourceId: (int) $lockedAttempt->getKey(),
                    description: 'تکمیل بازی: '.$scenario->title,
                    metadata: [
                        'game_key' => $lockedAttempt->game_key,
                        'scenario_key' => $scenario->scenario_key,
                        'attempt_id' => $lockedAttempt->getKey(),
                    ],
                );
                $xpAwarded = (int) ($entry?->xp_delta ?? 0);
            }

            $lockedAttempt->forceFill([
                'status' => 'completed',
                'answer_code' => $answerCode,
                'is_correct' => $isCorrect,
                'score' => $isCorrect ? 100 : 0,
                'xp_awarded' => $xpAwarded,
                'completed_at' => now(),
            ])->save();

            if ($isCorrect) {
                app(LenyaClubAchievementService::class)->sync($lockedUser);
            }

            return $lockedAttempt->fresh('scenario');
        }, 3);

        if ($completed->status === 'completed' && $completed->is_correct === true) {
            app(PlatformMissionActivityRecorder::class)->record($user, 'game', (int) $completed->getKey());
        }

        return $completed;
    }

    public function presentAttempt(LenyaClubGameAttempt $attempt): array
    {
        $scenario = $attempt->scenario;

        return [
            'id' => (int) $attempt->getKey(),
            'gameKey' => $attempt->game_key,
            'status' => $attempt->status,
            'startedAt' => $attempt->started_at?->toIso8601String(),
            'scenario' => [
                'title' => $scenario->title,
                'description' => $scenario->description,
                'question' => $scenario->question,
                'difficulty' => $scenario->difficulty,
                'scenarioData' => $scenario->scenario_data,
                'options' => $scenario->options,
                'xpReward' => (int) $scenario->xp_reward,
            ],
            'result' => $attempt->status === 'completed' ? [
                'answerCode' => $attempt->answer_code,
                'correct' => (bool) $attempt->is_correct,
                'score' => (int) $attempt->score,
                'xpAwarded' => (int) $attempt->xp_awarded,
                'correctOption' => $scenario->correct_option,
                'explanation' => $scenario->explanation,
            ] : null,
        ];
    }

    private function isEnabled(string $gameKey): bool
    {
        $settingKey = match ($gameKey) {
            'inventory' => 'inventory_game_enabled',
            'financial' => 'financial_game_enabled',
            default => null,
        };

        if ($settingKey === null) {
            return false;
        }

        $value = DB::table('lenya_club_settings')
            ->where('setting_key', $settingKey)
            ->value('setting_value');

        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_bool($decoded) ? $decoded : true;
    }

    private function periodKey(): string
    {
        return now(config('platform_missions.timezone', 'Asia/Tehran'))->format('o-W');
    }
}
