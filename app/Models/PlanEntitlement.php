<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class PlanEntitlement extends Model
{
    protected $fillable = [
        'plan_id',
        'feature_key',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PlanEntitlement $entitlement): void {
            $planIds = array_unique(array_filter([
                $entitlement->plan_id,
                $entitlement->exists ? $entitlement->getOriginal('plan_id') : null,
            ]));

            $hasActiveSubscribers = Subscription::withoutGlobalScopes()
                ->whereIn('plan_id', $planIds)
                ->where('status', Subscription::STATUS_ACTIVE)
                ->where('starts_at', '<=', now())
                ->where(function ($query): void {
                    $query->whereNull('ends_at')
                        ->orWhere('ends_at', '>', now());
                })
                ->exists();

            if ($hasActiveSubscribers) {
                throw ValidationException::withMessages([
                    'entitlement' => 'قابلیت‌ها و سهمیه‌های پلنی که اشتراک فعال دارد قابل تغییر نیستند.',
                ]);
            }
        });

        static::deleting(function (PlanEntitlement $entitlement): void {
            $hasActiveSubscribers = Subscription::withoutGlobalScopes()
                ->where('plan_id', $entitlement->plan_id)
                ->where('status', Subscription::STATUS_ACTIVE)
                ->where('starts_at', '<=', now())
                ->where(function ($query): void {
                    $query->whereNull('ends_at')
                        ->orWhere('ends_at', '>', now());
                })
                ->exists();

            if ($hasActiveSubscribers) {
                throw ValidationException::withMessages([
                    'entitlement' => 'قابلیت‌های پلنی که اشتراک فعال دارد قابل حذف نیستند.',
                ]);
            }
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
