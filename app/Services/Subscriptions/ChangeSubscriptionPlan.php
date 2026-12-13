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
     *
     * When a downgrade would leave more business workspaces than the target
     * quota, the owner must explicitly select which existing workspaces retain
     * write access. Archived workspaces are included in this selection and in
     * the capacity count.
     *
     * @param  list<int>|null  $retainedWorkspaceIds
     */
    public function execute(
        Tenant $tenant,
        int $targetPlanId,
        User $actor,
        ?array $retainedWorkspaceIds = null,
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
            $retainedWorkspaceIds,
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
            $currentBusinessEntitlement = $currentPlan->entitlements()
                ->where('feature_key', EntitlementService::QUOTA_BUSINESS_WORKSPACES)
                ->first()?->value;
            $currentLimit = is_array($currentBusinessEntitlement)
                ? (($currentBusinessEntitlement['mode'] ?? null) === 'multi'
                    ? null
                    : (isset($currentBusinessEntitlement['limit'])
                        ? max(0, (int) $currentBusinessEntitlement['limit'])
                        : 0))
                : 0;

            $businessWorkspaceIds = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('type', 'business')
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values();

            $businessWorkspaceCount = $businessWorkspaceIds->count();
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
            $isCapacityDowngrade = $currentLimit === null
                ? $targetLimit !== null
                : ($targetLimit !== null && $targetLimit < $currentLimit);
            $isDowngrade = (int) $targetPlan->level < (int) $currentPlan->level
                || $isCapacityDowngrade;

            $retainedIds = $businessWorkspaceIds->all();

            if ($overQuotaCount > 0) {
                if ($retainedWorkspaceIds === null) {
                    // A downgrade cannot silently choose which of the owner's
                    // workspaces becomes read-only.
                    if ($isDowngrade) {
                        throw ValidationException::withMessages([
                            'retained_workspace_ids' => 'ظرفیت پلن مقصد کمتر از فضاهای کسب‌وکاری موجود است؛ ابتدا فضاهایی را که باید فعال بمانند انتخاب کنید.',
                        ]);
                    }

                    // For a capacity increase that is still below the current
                    // usage, preserve the current writable set, then fill the
                    // additional seats in stable creation order.
                    $currentWritableIds = app(EntitlementService::class)
                        ->writableBusinessWorkspaceIds($tenant, false)
                        ->all();
                    $retainedIds = $businessWorkspaceIds
                        ->filter(fn (int $id): bool => in_array($id, $currentWritableIds, true))
                        ->merge($businessWorkspaceIds->reject(
                            fn (int $id): bool => in_array($id, $currentWritableIds, true),
                        ))
                        ->take($targetLimit ?? 0)
                        ->values()
                        ->all();
                } else {
                    $normalizedIds = array_map(
                        static fn (mixed $id): int => filter_var($id, FILTER_VALIDATE_INT) !== false
                            ? (int) $id
                            : 0,
                        $retainedWorkspaceIds,
                    );

                    if (count($normalizedIds) !== count(array_unique($normalizedIds))
                        || in_array(0, $normalizedIds, true)
                        || count($normalizedIds) > ($targetLimit ?? 0)
                        || array_diff($normalizedIds, $businessWorkspaceIds->all()) !== []) {
                        throw ValidationException::withMessages([
                            'retained_workspace_ids' => 'فهرست فضاهای انتخاب‌شده معتبر نیست؛ فقط فضاهای کسب‌وکاری همین حساب را تا سقف پلن مقصد انتخاب کنید.',
                        ]);
                    }

                    $retainedIds = array_values($normalizedIds);
                }
            }

            $readOnlyIds = array_values(array_diff($businessWorkspaceIds->all(), $retainedIds));

            // A persisted selection exists only when the target capacity is
            // exceeded. If all workspaces fit, removing the override returns
            // to the normal quota-derived write set.
            DB::table('subscription_workspace_selections')
                ->where('tenant_id', $tenant->getKey())
                ->where('subscription_id', $subscription->getKey())
                ->delete();

            if ($readOnlyIds !== []) {
                $selectedAt = now();
                $selectionRows = $businessWorkspaceIds
                    ->map(fn (int $workspaceId): array => [
                        'tenant_id' => $tenant->getKey(),
                        'subscription_id' => $subscription->getKey(),
                        'workspace_id' => $workspaceId,
                        'is_writable' => in_array($workspaceId, $retainedIds, true),
                        'selected_by_user_id' => $actor->getKey(),
                        'selected_at' => $selectedAt,
                        'created_at' => $selectedAt,
                        'updated_at' => $selectedAt,
                    ])
                    ->all();

                if ($selectionRows !== []) {
                    DB::table('subscription_workspace_selections')->insert($selectionRows);
                }
            }

            $subscription->plan()->associate($targetPlan);
            $subscription->save();

            $eventMetadata = [
                'change_type' => $targetPlan->level > $currentPlan->level
                    ? 'upgrade'
                    : 'downgrade',
                'existing_business_workspaces' => $businessWorkspaceCount,
                'target_business_workspace_limit' => $targetLimit,
                'over_quota_business_workspaces' => $overQuotaCount,
                'retained_business_workspace_ids' => $retainedIds,
                'read_only_business_workspace_ids' => $readOnlyIds,
            ];

            $subscription->events()->create([
                'event_type' => 'plan_changed',
                'from_plan_id' => $currentPlan->id,
                'to_plan_id' => $targetPlan->id,
                'actor_user_id' => $actor->id,
                'metadata' => $eventMetadata,
                'occurred_at' => now(),
            ]);

            $personalWorkspace = Workspace::withoutGlobalScopes()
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
                    ...$eventMetadata,
                ],
            );

            return $subscription->load('plan');
        });
    }
}
