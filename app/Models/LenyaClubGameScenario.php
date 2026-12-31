<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class LenyaClubGameScenario extends Model
{
    protected $table = 'lenya_club_game_scenarios';

    protected $fillable = [
        'game_key',
        'scenario_key',
        'difficulty',
        'title',
        'description',
        'question',
        'scenario_data',
        'options',
        'correct_option',
        'explanation',
        'steps',
        'scenario_version',
        'ruleset_version',
        'xp_reward',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'scenario_data' => 'array',
            'options' => 'array',
            'steps' => 'array',
            'scenario_version' => 'integer',
            'ruleset_version' => 'integer',
            'xp_reward' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(LenyaClubGameAttempt::class, 'scenario_id');
    }
}
