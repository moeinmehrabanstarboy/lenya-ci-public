<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class LenyaClubGameAttempt extends Model
{
    protected $table = 'lenya_club_game_attempts';

    protected $fillable = [
        'user_id',
        'scenario_id',
        'game_key',
        'period_key',
        'attempt_key',
        'status',
        'answer_code',
        'is_correct',
        'score',
        'xp_awarded',
        'scenario_version_snapshot',
        'ruleset_version_snapshot',
        'scenario_snapshot',
        'current_step_index',
        'step_responses',
        'step_feedback',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'score' => 'integer',
            'xp_awarded' => 'integer',
            'scenario_version_snapshot' => 'integer',
            'ruleset_version_snapshot' => 'integer',
            'scenario_snapshot' => 'array',
            'current_step_index' => 'integer',
            'step_responses' => 'array',
            'step_feedback' => 'array',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (LenyaClubGameAttempt $attempt): void {
            if ($attempt->isDirty([
                'scenario_version_snapshot',
                'ruleset_version_snapshot',
                'scenario_snapshot',
            ])) {
                throw new LogicException('A game attempt scenario snapshot is immutable after creation.');
            }
        });
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(LenyaClubGameScenario::class, 'scenario_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
