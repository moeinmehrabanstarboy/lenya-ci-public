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

    /**
     * Enforce read-only behavior for business workspaces outside the current
     * plan quota. The oldest workspaces retain write access deterministically.
     *
     * Call inside the caller's transaction after locking the target workspace.
     */
    public function assertCanWriteBusinessWorkspace(Tenant $tenant, \App\Models\Workspace $workspace): void
    {
        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new \Illuminate\Auth\Access\AuthorizationException(
                'Workspace does not belong to the active tenant.'
            );
        }

        if (! $workspace->isBusiness()) {
            return;
        }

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

        $entitlement = $subscription?->plan?->entitlements
            ->firstWhere('feature_key', 'business_workspaces')?->value;

        if (! is_array($entitlement)) {
            throw new \Illuminate\Auth\Access\AuthorizationException(
                'Business workspace writes are disabled because no active workspace entitlement is available.'
            );
        }

        if (($entitlement['mode'] ?? null) === 'multi') {
            return;
        }

        $limit = $entitlement['limit'] ?? null;

        if (! is_int($limit) || $limit < 0) {
            throw new \Illuminate\Auth\Access\AuthorizationException(
                'Business workspace writes are disabled because the plan quota is invalid.'
            );
        }

        $writableWorkspaceIds = $tenant->workspaces()
            ->where('type', 'business')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id);

        if (! $writableWorkspaceIds->contains((int) $workspace->getKey())) {
            throw new \Illuminate\Auth\Access\AuthorizationException(
                'This business workspace is read-only because the active plan quota has been exceeded.'
            );
        }
    }

}
