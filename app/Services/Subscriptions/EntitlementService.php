<?php

namespace App\Services\Subscriptions;

use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Validation\ValidationException;

class EntitlementService
{
    /**
     * Enforce a business-workspace quota inside the caller's transaction.
     * The tenant's subscription row is locked to serialize quota checks.
     */
    public function assertCanCreateBusinessWorkspace(Tenant $tenant): void
    {
        $subscription = Subscription::query()
            ->with(['plan.entitlements'])
            ->where('tenant_id', $tenant->getKey())
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            })
            ->lockForUpdate()
            ->first();

        if (! $subscription || ! $subscription->plan) {
            throw ValidationException::withMessages([
                'plan' => 'برای این فضای حساب اشتراک فعال پیدا نشد.',
            ]);
        }

        $entitlement = $subscription->plan->entitlements
            ->firstWhere('feature_key', 'business_workspaces');

        $value = $entitlement?->value;

        if (! is_array($value)) {
            throw ValidationException::withMessages([
                'plan' => 'سهمیه فضای کسب‌وکار برای پلن فعلی تعریف نشده است.',
            ]);
        }

        if (($value['mode'] ?? null) === 'multi') {
            return;
        }

        $limit = $value['limit'] ?? null;

        if (! is_int($limit) || $limit < 0) {
            throw ValidationException::withMessages([
                'plan' => 'تنظیم سهمیه پلن معتبر نیست؛ با پشتیبانی تماس بگیرید.',
            ]);
        }

        $currentCount = $tenant->workspaces()
            ->where('type', 'business')
            ->count();

        if ($currentCount >= $limit) {
            throw ValidationException::withMessages([
                'plan' => 'سهمیه ایجاد فضای کسب‌وکار در پلن فعلی تکمیل شده است.',
            ]);
        }
    }
}
