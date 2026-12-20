<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'score' => 'integer',
            'xp_awarded' => 'integer',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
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
