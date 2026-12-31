<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class SubscriptionRewardGrant extends Model
{
    protected $fillable = [
        'tenant_id', 'user_id', 'plan_id', 'source_redemption_id', 'entitlement_snapshot', 'quota_snapshot',
        'starts_at', 'ends_at', 'effective_starts_at', 'effective_ends_at', 'activated_at',
        'duration_days_snapshot', 'status', 'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'entitlement_snapshot' => 'array',
            'quota_snapshot' => 'array',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'effective_starts_at' => 'immutable_datetime',
            'effective_ends_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
            'duration_days_snapshot' => 'integer',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (SubscriptionRewardGrant $grant): void {
            if ($grant->isDirty(['entitlement_snapshot', 'quota_snapshot'])) {
                throw ValidationException::withMessages([
                    'grant' => 'Snapshot مجوزهای پاداش پس از صدور قابل تغییر نیست.',
                ]);
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function redemption(): BelongsTo
    {
        return $this->belongsTo(RewardRedemption::class, 'source_redemption_id');
    }
}
