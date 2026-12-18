<?php

namespace App\Ai\Actions\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AiActionWorkflow extends Model
{
    protected $table = 'ai_action_workflows';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(AiActionWorkflowStep::class, 'workflow_id')
            ->orderBy('sequence');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AiActionWorkflowEvent::class, 'workflow_id');
    }
}
