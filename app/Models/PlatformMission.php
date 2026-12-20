<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformMission extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'code', 'title', 'description', 'category', 'mission_type', 'verification_method',
        'event_key', 'points_reward', 'xp_reward', 'recurrence', 'cooldown_hours', 'max_completions',
        'per_user_limit', 'target_user_ids', 'requirements', 'points_expire_days',
        'evidence_required', 'evidence_retention_days', 'starts_at', 'ends_at',
        'status', 'published_at', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'points_reward' => 'integer',
            'xp_reward' => 'integer',
            'cooldown_hours' => 'integer',
            'max_completions' => 'integer',
            'per_user_limit' => 'integer',
            'target_user_ids' => 'array',
            'requirements' => 'array',
            'points_expire_days' => 'integer',
            'evidence_required' => 'boolean',
            'evidence_retention_days' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function progress(): HasMany
    {
        return $this->hasMany(UserMissionProgress::class, 'platform_mission_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isAvailableAt(?\DateTimeInterface $at = null): bool
    {
        $at = $at ?? now();

        return $this->status === self::STATUS_ACTIVE
            && ($this->starts_at === null || $this->starts_at <= $at)
            && ($this->ends_at === null || $this->ends_at > $at);
    }
}
