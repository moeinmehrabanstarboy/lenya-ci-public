<?php

namespace App\Ai\Actions\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AiActionWorkflowStep extends Model
{
    protected $table = 'ai_action_workflow_steps';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'arguments' => 'encrypted:array',
            'bindings' => 'encrypted:array',
            'result' => 'encrypted:array',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(AiActionWorkflow::class, 'workflow_id');
    }

    public function actionRun(): BelongsTo
    {
        return $this->belongsTo(AiActionRun::class, 'action_run_id');
    }
}
