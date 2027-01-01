<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformReward extends Model
{
    protected $fillable = [
        'code', 'title', 'description', 'reward_type', 'target_plan_id', 'points_cost',
        'duration_days', 'max_total_redemptions', 'max_per_user', 'starts_at', 'ends_at',
        'entitlement_restrictions', 'status', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'points_cost' => 'integer',
            'duration_days' => 'integer',
            'max_total_redemptions' => 'integer',
            'max_per_user' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'entitlement_restrictions' => 'array',
        ];
    }

    public function targetPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'target_plan_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
