<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PlatformMissionAuditEvent extends Model
{
    protected $fillable = [
        'actor_user_id', 'subject_user_id', 'event_key', 'subject_type',
        'subject_id', 'metadata', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Platform mission audit events are append-only.');
        });

        static::deleting(static function (): void {
            throw new LogicException('Platform mission audit events are append-only.');
        });
    }
}
