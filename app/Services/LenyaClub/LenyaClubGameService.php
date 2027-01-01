<?php

namespace App\Services\LenyaClub;

use App\Models\LenyaClubGameAttempt;
use App\Models\LenyaClubGameScenario;
use App\Models\User;
use App\Services\PlatformMissions\PlatformMissionActivityRecorder;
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

        return collect(self::GAMES)
            ->filter(fn (array $game): bool => $this->isEnabled($game['key']))
            ->map(function (array $game) use ($user, $period): array {
                $activeCount = LenyaClubGameScenario::query()
                    ->where('game_key', $game['key'])
                    ->where('is_active', true)
                    ->count();

                $attemptedCount = LenyaClubGameAttempt::query()
                    ->where('user_id', $user->getKey())
                    ->where('game_key', $game['key'])
                    ->where('period_key', $period)
                    ->where('status', 'completed')
                    ->count();

                return [
                    ...$game,
                    'activeScenarios' => $activeCount,
                    'completedThisWeek' => $attemptedCount,
                    'remainingThisWeek' => max(0, $activeCount - $attemptedCount),
                    'activeAttempt' => $this->activeAttempt($user, $game['key'])?->getKey(),
                ];
            })
            ->values()
            ->all();
    }

    public function game(string $gameKey): array
    {
        $game = self::GAMES[$gameKey] ?? null;

        if (! $game || ! $this->isEnabled($gameKey)) {
            throw new NotFoundHttpException;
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
                ->where('status', 'completed')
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

            $snapshot = $this->scenarioSnapshot($scenario);

            return LenyaClubGameAttempt::query()->create([
                'user_id' => $lockedUser->getKey(),
                'scenario_id' => $scenario->getKey(),
                'game_key' => $gameKey,
                'period_key' => $period,
                'attempt_key' => (string) Str::uuid(),
                'status' => 'in_progress',
                'scenario_version_snapshot' => (int) $snapshot['scenarioVersion'],
                'ruleset_version_snapshot' => (int) $snapshot['rulesetVersion'],
                'scenario_snapshot' => $snapshot,
                'current_step_index' => 0,
                'step_responses' => [],
                'step_feedback' => null,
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

    /**
     * Submit exactly one answer to the current step. A wrong answer is retained
     * as attempt history but does not advance or erase earlier correct steps.
     */
    public function submit(User $user, LenyaClubGameAttempt $attempt, string $answerCode, ?int $expectedStepIndex = null): LenyaClubGameAttempt
    {
        $completed = DB::transaction(function () use ($user, $attempt, $answerCode, $expectedStepIndex): LenyaClubGameAttempt {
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

            $snapshot = $this->attemptSnapshot($lockedAttempt);
            $steps = $snapshot['steps'];
            $stepIndex = (int) $lockedAttempt->current_step_index;
            $responses = is_array($lockedAttempt->step_responses) ? $lockedAttempt->step_responses : [];

            if ($expectedStepIndex !== null && $expectedStepIndex !== $stepIndex) {
                $wasAlreadyRecorded = collect($responses)->contains(
                    static fn (array $response): bool => (int) ($response['step_index'] ?? -1) === $expectedStepIndex
                        && ($response['answer_code'] ?? null) === $answerCode,
                );

                if ($wasAlreadyRecorded) {
                    return $lockedAttempt->fresh('scenario');
                }

                throw ValidationException::withMessages([
                    'answer' => 'این مرحله قبلاً تغییر کرده است؛ پاسخ مرحله جاری را تازه‌سازی کن.',
                ]);
            }

            if ($expectedStepIndex !== null) {
                $wasAlreadyRecorded = collect($responses)->contains(
                    static fn (array $response): bool => (int) ($response['step_index'] ?? -1) === $stepIndex
                        && ($response['answer_code'] ?? null) === $answerCode,
                );

                if ($wasAlreadyRecorded) {
                    return $lockedAttempt->fresh('scenario');
                }
            }

            if (! isset($steps[$stepIndex])) {
                throw ValidationException::withMessages([
                    'answer' => 'مرحله جاری این تلاش معتبر نیست؛ صفحه را تازه‌سازی کن.',
                ]);
            }

            $step = $steps[$stepIndex];
            $validOption = collect($step['options'])->contains(
                static fn (array $option): bool => ($option['key'] ?? null) === $answerCode,
            );

            if (! $validOption) {
                throw ValidationException::withMessages([
                    'answer' => 'یکی از گزینه‌های معتبر همین مرحله را انتخاب کن.',
                ]);
            }

            $isCorrect = hash_equals((string) $step['correctOption'], $answerCode);
            $stepAttemptNumber = count(array_filter(
                $responses,
                static fn (array $response): bool => (int) ($response['step_index'] ?? -1) === $stepIndex,
            )) + 1;

            $responses[] = [
                'step_index' => $stepIndex,
                'step_key' => $step['key'],
                'answer_code' => $answerCode,
                'is_correct' => $isCorrect,
                'attempt_number' => $stepAttemptNumber,
                'answered_at' => now()->toIso8601String(),
            ];

            $feedback = [
                'stepIndex' => $stepIndex,
                'stepKey' => $step['key'],
                'answerCode' => $answerCode,
                'correct' => $isCorrect,
                'attemptNumber' => $stepAttemptNumber,
                'explanation' => $step['explanation'],
            ];

            if (! $isCorrect) {
                $lockedAttempt->forceFill([
                    'step_responses' => $responses,
                    'step_feedback' => $feedback,
                ])->save();

                return $lockedAttempt->fresh('scenario');
            }

            $nextStepIndex = $stepIndex + 1;
            $isFinalStep = $nextStepIndex >= count($steps);
            $xpAwarded = 0;
            $score = (int) round(($nextStepIndex / max(1, count($steps))) * 100);

            if ($isFinalStep) {
                $xpReward = max(0, (int) ($snapshot['xpReward'] ?? 0));

                if ($xpReward > 0) {
                    $entry = app(LenyaClubExperienceService::class)->award(
                        user: $lockedUser,
                        xp: $xpReward,
                        operationKey: 'club:game:'.$lockedAttempt->game_key.':scenario:'.$lockedAttempt->scenario_id.':user:'.$lockedUser->getKey().':period:'.$lockedAttempt->period_key,
                        sourceType: 'club_game',
                        sourceId: (int) $lockedAttempt->getKey(),
                        description: 'تکمیل بازی: '.$snapshot['title'],
                        metadata: [
                            'game_key' => $lockedAttempt->game_key,
                            'scenario_key' => $snapshot['scenarioKey'],
                            'scenario_version' => (int) $snapshot['scenarioVersion'],
                            'ruleset_version' => (int) $snapshot['rulesetVersion'],
                            'attempt_id' => $lockedAttempt->getKey(),
                            'steps_count' => count($steps),
                        ],
                    );

                    $xpAwarded = (int) ($entry?->xp_delta ?? 0);
                }

                $lockedAttempt->forceFill([
                    'status' => 'completed',
                    'answer_code' => $answerCode,
                    'is_correct' => true,
                    'score' => $score,
                    'xp_awarded' => $xpAwarded,
                    'current_step_index' => $nextStepIndex,
                    'step_responses' => $responses,
                    'step_feedback' => $feedback,
                    'completed_at' => now(),
                ])->save();

                app(LenyaClubAchievementService::class)->sync($lockedUser);
            } else {
                $lockedAttempt->forceFill([
                    'current_step_index' => $nextStepIndex,
                    'step_responses' => $responses,
                    'step_feedback' => $feedback,
                ])->save();
            }

            return $lockedAttempt->fresh('scenario');
        }, 3);

        if ($completed->status === 'completed' && $completed->is_correct === true) {
            app(PlatformMissionActivityRecorder::class)
                ->record($user, 'game', (int) $completed->getKey());
        }

        return $completed;
    }

    public function presentAttempt(LenyaClubGameAttempt $attempt): array
    {
        $snapshot = $this->attemptSnapshot($attempt);
        $steps = $snapshot['steps'];
        $stepIndex = $attempt->status === 'completed'
            ? max(0, count($steps) - 1)
            : min((int) $attempt->current_step_index, max(0, count($steps) - 1));
        $step = $steps[$stepIndex] ?? $steps[0];

        $responses = is_array($attempt->step_responses) ? $attempt->step_responses : [];
        $correctStepCount = count(array_filter(
            $responses,
            static fn (array $response): bool => ($response['is_correct'] ?? false) === true,
        ));

        return [
            'id' => (int) $attempt->getKey(),
            'gameKey' => $attempt->game_key,
            'status' => $attempt->status,
            'startedAt' => $attempt->started_at?->toIso8601String(),
            'scenarioVersion' => (int) $snapshot['scenarioVersion'],
            'rulesetVersion' => (int) $snapshot['rulesetVersion'],
            'currentStepIndex' => $stepIndex,
            'stepsCount' => count($steps),
            'completedSteps' => $correctStepCount,
            'stepFeedback' => $attempt->step_feedback,
            'scenario' => [
                'title' => $snapshot['title'],
                'description' => $snapshot['description'],
                'question' => $step['question'],
                'stepTitle' => $step['title'],
                'difficulty' => $snapshot['difficulty'],
                'scenarioData' => $step['scenarioData'],
                'options' => $step['options'],
                'xpReward' => (int) ($snapshot['xpReward'] ?? 0),
            ],
            'result' => $attempt->status === 'completed' ? [
                'answerCode' => $attempt->answer_code,
                'correct' => (bool) $attempt->is_correct,
                'score' => (int) $attempt->score,
                'xpAwarded' => (int) $attempt->xp_awarded,
                'correctOption' => $step['correctOption'],
                'explanation' => $step['explanation'],
                'scenarioVersion' => (int) $snapshot['scenarioVersion'],
                'rulesetVersion' => (int) $snapshot['rulesetVersion'],
            ] : null,
        ];
    }

    /**
     * @return array{
     *   scenarioKey:string,gameKey:string,title:string,description:string,difficulty:string,
     *   scenarioVersion:int,rulesetVersion:int,xpReward:int,steps:list<array{
     *     key:string,title:string,question:string,scenarioData:array,options:list<array{key:string,label:string}>,
     *     correctOption:string,explanation:string
     *   }>
     * }
     */
    private function scenarioSnapshot(LenyaClubGameScenario $scenario): array
    {
        $configuredSteps = is_array($scenario->steps) ? $scenario->steps : [];
        if ($configuredSteps === []) {
            $configuredSteps = [[
                'key' => 'step-1',
                'title' => $scenario->title,
                'question' => $scenario->question,
                'scenario_data' => $scenario->scenario_data,
                'options' => $scenario->options,
                'correct_option' => $scenario->correct_option,
                'explanation' => $scenario->explanation,
            ]];
        }

        $steps = [];
        foreach (array_values($configuredSteps) as $index => $step) {
            $steps[] = [
                'key' => (string) ($step['key'] ?? 'step-'.($index + 1)),
                'title' => (string) ($step['title'] ?? $scenario->title),
                'question' => (string) ($step['question'] ?? $scenario->question),
                'scenarioData' => is_array($step['scenario_data'] ?? $step['scenarioData'] ?? null)
                    ? ($step['scenario_data'] ?? $step['scenarioData'])
                    : [],
                'options' => is_array($step['options'] ?? null) ? array_values($step['options']) : [],
                'correctOption' => (string) ($step['correct_option'] ?? $step['correctOption'] ?? ''),
                'explanation' => (string) ($step['explanation'] ?? $scenario->explanation),
            ];
        }

        return [
            'scenarioKey' => $scenario->scenario_key,
            'gameKey' => $scenario->game_key,
            'title' => $scenario->title,
            'description' => $scenario->description,
            'difficulty' => $scenario->difficulty,
            'scenarioVersion' => max(1, (int) ($scenario->scenario_version ?? 1)),
            'rulesetVersion' => max(1, (int) ($scenario->ruleset_version ?? 1)),
            'xpReward' => (int) $scenario->xp_reward,
            'steps' => $steps,
        ];
    }

    private function attemptSnapshot(LenyaClubGameAttempt $attempt): array
    {
        if (is_array($attempt->scenario_snapshot) && isset($attempt->scenario_snapshot['steps'])) {
            return $attempt->scenario_snapshot;
        }

        if (! $attempt->relationLoaded('scenario')) {
            $attempt->load('scenario');
        }

        return $this->scenarioSnapshot($attempt->scenario);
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
