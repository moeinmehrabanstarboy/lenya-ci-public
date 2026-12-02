<?php

namespace App\Services\Subscriptions;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeSubscriptionPlan
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    /**
     * Apply an already-authorized plan change.
     *
     * Payment or administrative approval must be completed by the caller.
     * This service does not initiate or confirm payment.
     */
    public function execute(
        Tenant $tenant,
        int $targetPlanId,
        User $actor,
    ): Subscription {
        if ($this->currentTenant->id() !== (int) $tenant->getKey()) {
            throw new AuthorizationException(
                'The active tenant does not match the subscription owner.'
            );
        }

        return DB::transaction(function () use (
            $tenant,
            $targetPlanId,
            $actor,
        ): Subscription {
            $membership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->lockForUpdate()
                ->first();

            if (! $membership || $membership->role !== 'owner') {
                throw new AuthorizationException(
                    'Only a tenant owner can change the subscription plan.'
                );
            }

            $subscription = Subscription::query()
                ->where('tenant_id', $tenant->getKey())
                ->lockForUpdate()
                ->first();

            if (! $subscription || ! $subscription->isActive()) {
                throw ValidationException::withMessages([
                    'subscription' => 'برای تغییر پلن، اشتراک فعال لازم است.',
                ]);
            }

            $targetPlan = Plan::query()
                ->whereKey($targetPlanId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $targetPlan) {
                throw ValidationException::withMessages([
                    'plan' => 'پلن انتخاب‌شده در دسترس نیست.',
                ]);
            }

            if ((int) $subscription->plan_id === (int) $targetPlan->id) {
                return $subscription->load('plan');
            }

            $currentPlan = $subscription->plan()->firstOrFail();
            $personalFinanceEntitlement = $targetPlan->entitlements()
                ->where('feature_key', EntitlementService::FEATURE_PERSONAL_FINANCE)
                ->first()?->value;

            if (
                ! is_array($personalFinanceEntitlement)
                || ! is_bool($personalFinanceEntitlement['enabled'] ?? null)
            ) {
                throw ValidationException::withMessages([
                    'plan' => 'تنظیم قابلیت امور مالی شخصی در پلن مقصد تعریف نشده یا معتبر نیست.',
                ]);
            }

            $businessWorkspaceCount = $tenant->workspaces()
                ->where('type', 'business')
                ->count();
            $businessEntitlement = $targetPlan->entitlements()
                ->where('feature_key', EntitlementService::QUOTA_BUSINESS_WORKSPACES)
                ->first()?->value;

            if (! is_array($businessEntitlement)) {
                throw ValidationException::withMessages([
                    'plan' => 'سهمیه فضای کسب‌وکار برای پلن مقصد تعریف نشده یا معتبر نیست.',
                ]);
            }

            if (($businessEntitlement['mode'] ?? null) === 'multi') {
                $targetLimit = null;
            } else {
                $configuredLimit = $businessEntitlement['limit'] ?? null;

                if (! is_int($configuredLimit) || $configuredLimit < 0) {
                    throw ValidationException::withMessages([
                        'plan' => 'تنظیم سهمیه فضای کسب‌وکار در پلن مقصد معتبر نیست.',
                    ]);
                }

                $targetLimit = $configuredLimit;
            }

            $overQuotaCount = $targetLimit === null
                ? 0
                : max(0, $businessWorkspaceCount - $targetLimit);

            $subscription->plan()->associate($targetPlan);
            $subscription->save();

            $subscription->events()->create([
                'event_type' => 'plan_changed',
                'from_plan_id' => $currentPlan->id,
                'to_plan_id' => $targetPlan->id,
                'actor_user_id' => $actor->id,
                'metadata' => [
                    'change_type' => $targetPlan->level > $currentPlan->level
                        ? 'upgrade'
                        : 'downgrade',
                    'existing_business_workspaces' => $businessWorkspaceCount,
                    'over_quota_business_workspaces' => $overQuotaCount,
                ],
                'occurred_at' => now(),
            ]);

            $personalWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('type', 'personal')
                ->firstOrFail();

            $this->auditEvents->execute(
                $tenant,
                $personalWorkspace,
                $actor,
                'subscription.plan_changed',
                (int) $subscription->getKey(),
                [
                    'from_plan' => $currentPlan->code,
                    'to_plan' => $targetPlan->code,
                    'change_type' => $targetPlan->level > $currentPlan->level
                        ? 'upgrade'
                        : 'downgrade',
                    'existing_business_workspaces' => $businessWorkspaceCount,
                    'over_quota_business_workspaces' => $overQuotaCount,
                ],
            );

            return $subscription->load('plan');
        });
    }
}
