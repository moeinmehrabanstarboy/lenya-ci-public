<?php

namespace App\Ai\Actions\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AiActionRun extends Model
{
    protected $table = 'ai_action_runs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'arguments' => 'encrypted:array',
            'preview' => 'encrypted:array',
            'result' => 'encrypted:array',
            'approved_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'approval_expires_at' => 'immutable_datetime',
            'execution_started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(AiActionEvent::class, 'action_id');
    }
}
