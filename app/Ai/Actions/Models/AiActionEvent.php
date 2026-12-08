<?php

namespace App\Ai\Actions\Models;

use Illuminate\Database\Eloquent\Model;

final class AiActionEvent extends Model
{
    protected $table = 'ai_action_events';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new \LogicException('AI action events are append-only.');
        });

        static::deleting(static function (): void {
            throw new \LogicException('AI action events are append-only.');
        });
    }
}
