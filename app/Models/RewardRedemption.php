<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RewardRedemption extends Model
{
    protected $fillable = [
        'user_id', 'platform_reward_id', 'points_cost_snapshot', 'idempotency_key',
        'status', 'starts_at', 'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'points_cost_snapshot' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(PlatformReward::class, 'platform_reward_id');
    }

    public function grant(): HasOne
    {
        return $this->hasOne(SubscriptionRewardGrant::class, 'source_redemption_id');
    }
}
