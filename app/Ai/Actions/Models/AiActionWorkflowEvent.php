<?php

namespace App\Ai\Actions\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AiActionWorkflowEvent extends Model
{
    protected $table = 'ai_action_workflow_events';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(AiActionWorkflow::class, 'workflow_id');
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(AiActionWorkflowStep::class, 'workflow_step_id');
    }

    protected static function booted(): void
    {
        self::updating(static function (): void {
            throw new \LogicException('AI workflow events are append-only.');
        });

        self::deleting(static function (): void {
            throw new \LogicException('AI workflow events are append-only.');
        });
    }
}
