<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class Plan extends Model
{
    private const DEFAULT_STORAGE_QUOTAS = [
        'personal' => 200 * 1024 * 1024,
        'start' => 300 * 1024 * 1024,
        'growth_3' => 500 * 1024 * 1024,
        'professional' => 1024 * 1024 * 1024,
        'enterprise' => null,
        'business' => 300 * 1024 * 1024,
        'growth' => 500 * 1024 * 1024,
    ];

    protected $fillable = [
        'code',
        'name',
        'tagline',
        'description',
        'level',
        'is_active',
        'is_published',
        'sort_order',
        'price_amount',
        'yearly_price_amount',
        'price_currency',
        'billing_interval',
        'stripe_price_id',
        'stripe_yearly_price_id',
        'tax_inclusive',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'is_active' => 'boolean',
            'is_published' => 'boolean',
            'sort_order' => 'integer',
            'price_amount' => 'integer',
            'yearly_price_amount' => 'integer',
            'tax_inclusive' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Plan $plan): void {
            if (! Schema::hasTable('plan_storage_quotas')
                || ! array_key_exists($plan->code, self::DEFAULT_STORAGE_QUOTAS)) {
                return;
            }

            DB::table('plan_storage_quotas')->insertOrIgnore([
                'plan_id' => (int) $plan->getKey(),
                'quota_bytes' => self::DEFAULT_STORAGE_QUOTAS[$plan->code],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        static::updating(function (Plan $plan): void {
            $planId = (int) $plan->getKey();
            $semanticFields = [
                'code',
                'name',
                'tagline',
                'description',
                'level',
                'sort_order',
            ];
            $billingFields = [
                'price_amount',
                'yearly_price_amount',
                'price_currency',
                'billing_interval',
                'stripe_price_id',
                'stripe_yearly_price_id',
                'tax_inclusive',
            ];

            if ($plan->isDirty($semanticFields)
                && static::hasCurrentSubscribers($planId)) {
                throw ValidationException::withMessages([
                    'plan' => 'مشخصات پلنی که اشتراک فعال دارد قابل تغییر نیست؛ ابتدا اشتراک‌های آن را تعیین تکلیف کنید.',
                ]);
            }

            if ($plan->isDirty($billingFields)
                && (static::hasCurrentSubscribers($planId) || static::hasUnresolvedPayments($planId))) {
                throw ValidationException::withMessages([
                    'plan' => 'قیمت و تنظیمات صورتحساب تا پایان اشتراک‌های فعال و تعیین تکلیف پرداخت‌های در جریان قفل است.',
                ]);
            }
        });

        static::deleting(function (Plan $plan): void {
            $hasSubscriptionHistory = Subscription::withoutGlobalScopes()
                ->where('plan_id', $plan->getKey())
                ->exists();

            $hasEventHistory = SubscriptionEvent::withoutGlobalScopes()
                ->where(function ($query) use ($plan): void {
                    $query->where('from_plan_id', $plan->getKey())
                        ->orWhere('to_plan_id', $plan->getKey());
                })
                ->exists();

            if ($hasSubscriptionHistory || $hasEventHistory) {
                throw ValidationException::withMessages([
                    'plan' => 'پلنی که در سوابق اشتراک استفاده شده است قابل حذف نیست.',
                ]);
            }
        });
    }

    private static function hasCurrentSubscribers(int $planId): bool
    {
        return Subscription::withoutGlobalScopes()
            ->where('plan_id', $planId)
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            })
            ->exists();
    }

    private static function hasUnresolvedPayments(int $planId): bool
    {
        return Payment::query()
            ->where('plan_id', $planId)
            ->whereIn('status', ['pending', 'gateway_unknown', 'refund_pending'])
            ->exists();
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(PlanEntitlement::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
