<?php

namespace App\Services\LenyaClub;

use App\Models\User;
use App\Services\PlatformMissions\PlatformMissionActivityRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CompleteLenyaClubLearningGuide
{
    public const VERSION = 'club-finance-inventory-v1';

    private const EXPECTED_ANSWERS = [
        'profit' => 'net-profit',
        'reorder' => '46',
        'points' => 'separate',
    ];

    public function completionFor(User $user): ?array
    {
        if (! Schema::hasTable('lenya_club_learning_guide_completions')) {
            return null;
        }

        $completion = DB::table('lenya_club_learning_guide_completions')
            ->where('user_id', $user->getKey())
            ->where('guide_version', self::VERSION)
            ->first(['id', 'correct_answers', 'completed_at']);

        return $completion ? [
            'id' => (int) $completion->id,
            'correctAnswers' => (int) $completion->correct_answers,
            'completedAt' => (string) $completion->completed_at,
        ] : null;
    }

    /**
     * The answer key stays server-side. All required answers must be correct;
     * repeated submissions return the original record and never award twice.
     *
     * @param  array{profit: string, reorder: string, points: string}  $answers
     * @return array{completion: array{id: int, correctAnswers: int, completedAt: string}, alreadyCompleted: bool}
     */
    public function complete(User $user, array $answers): array
    {
        foreach (self::EXPECTED_ANSWERS as $question => $expected) {
            if (($answers[$question] ?? null) !== $expected) {
                throw ValidationException::withMessages([
                    'answers' => 'برای تکمیل راهنما، هر سه پرسش را درست پاسخ بده. می‌توانی دوباره تلاش کنی.',
                ]);
            }
        }

        $result = DB::transaction(function () use ($user): array {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot complete the Club learning guide.');
            }

            $existing = DB::table('lenya_club_learning_guide_completions')
                ->where('user_id', $lockedUser->getKey())
                ->where('guide_version', self::VERSION)
                ->first(['id', 'correct_answers', 'completed_at']);

            if ($existing) {
                return [
                    'id' => (int) $existing->id,
                    'correctAnswers' => (int) $existing->correct_answers,
                    'completedAt' => (string) $existing->completed_at,
                    'alreadyCompleted' => true,
                    'user' => $lockedUser,
                ];
            }

            $completedAt = now();
            $id = DB::table('lenya_club_learning_guide_completions')->insertGetId([
                'user_id' => $lockedUser->getKey(),
                'guide_version' => self::VERSION,
                'correct_answers' => count(self::EXPECTED_ANSWERS),
                'completed_at' => $completedAt,
                'created_at' => $completedAt,
                'updated_at' => $completedAt,
            ]);

            return [
                'id' => (int) $id,
                'correctAnswers' => count(self::EXPECTED_ANSWERS),
                'completedAt' => $completedAt->toIso8601String(),
                'alreadyCompleted' => false,
                'user' => $lockedUser,
            ];
        }, 3);

        app(PlatformMissionActivityRecorder::class)->record(
            $result['user'],
            'guide',
            $result['id'],
        );

        return [
            'completion' => [
                'id' => $result['id'],
                'correctAnswers' => $result['correctAnswers'],
                'completedAt' => $result['completedAt'],
            ],
            'alreadyCompleted' => $result['alreadyCompleted'],
        ];
    }
}
