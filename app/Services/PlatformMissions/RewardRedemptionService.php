<?php

namespace App\Services\PlatformMissions;

use App\Models\Plan;
use App\Models\PlatformMissionAuditEvent;
use App\Models\PlatformReward;
use App\Models\RewardRedemption;
use App\Models\Subscription;
use App\Models\SubscriptionRewardGrant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RewardRedemptionService
{
    public function __construct(private readonly PointsLedgerService $points) {}

    public function redeem(User $user, PlatformReward $reward, string $idempotencyKey): RewardRedemption
    {
        if (! preg_match('/^[A-Za-z0-9._:-]{12,120}$/', $idempotencyKey)) {
            throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای دریافت پاداش معتبر نیست.']);
        }

        return DB::transaction(function () use ($user, $reward, $idempotencyKey): RewardRedemption {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot redeem platform rewards.');
            }

            $lockedReward = PlatformReward::query()->whereKey($reward->getKey())->lockForUpdate()->firstOrFail();
            $existing = RewardRedemption::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                abort_unless((int) $existing->platform_reward_id === (int) $lockedReward->getKey(), 409);

                return $existing;
            }

            if ($lockedReward->status !== 'active'
                || ($lockedReward->starts_at !== null && $lockedReward->starts_at->isFuture())
                || ($lockedReward->ends_at !== null && ! $lockedReward->ends_at->isFuture())) {
                throw ValidationException::withMessages(['reward' => 'این پاداش در حال حاضر قابل دریافت نیست.']);
            }

            if ($lockedReward->reward_type !== 'temporary_plan') {
                throw ValidationException::withMessages(['reward' => 'نوع این پاداش هنوز در نسخه فعلی پشتیبانی نمی‌شود.']);
            }

            $plan = Plan::query()
                ->with('entitlements')
                ->whereKey($lockedReward->target_plan_id)
                ->lockForUpdate()
                ->first();
            if (! $plan || ! $plan->is_active || $plan->entitlements->isEmpty()) {
                throw ValidationException::withMessages(['reward' => 'پلن هدف این پاداش دیگر فعال نیست یا قابلیت معتبری ندارد.']);
            }

            // Never inspect or mutate another commercial Tenant owned by this user.
            $tenant = $lockedUser->personalTenant()->lockForUpdate()->first();
            if (! $tenant || (int) $tenant->personal_owner_id !== (int) $lockedUser->getKey()) {
                throw ValidationException::withMessages(['reward' => 'برای دریافت این پاداش، فضای شخصی معتبر حساب لازم است.']);
            }

            $baseSubscription = $this->activeSubscription((int) $tenant->getKey(), true);
            if (! $baseSubscription?->plan) {
                throw ValidationException::withMessages(['reward' => 'برای دریافت پاداش، اشتراک پایه فعال فضای شخصی لازم است.']);
            }

            $activeGrant = $this->activeGrant((int) $tenant->getKey(), true);
            $scheduledGrant = $this->latestScheduledGrant((int) $tenant->getKey(), null, true);
            $window = $this->resolveActivationWindow($plan, $baseSubscription, $activeGrant, $scheduledGrant);

            $userRedemptions = RewardRedemption::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('platform_reward_id', $lockedReward->getKey())
                ->count();
            if ((int) $lockedReward->max_per_user > 0 && $userRedemptions >= (int) $lockedReward->max_per_user) {
                throw ValidationException::withMessages(['reward' => 'سقف دریافت این پاداش برای حساب شما تکمیل شده است.']);
            }

            if ($lockedReward->max_total_redemptions !== null) {
                $total = RewardRedemption::query()
                    ->where('platform_reward_id', $lockedReward->getKey())
                    ->count();
                if ($total >= $lockedReward->max_total_redemptions) {
                    throw ValidationException::withMessages(['reward' => 'ظرفیت این پاداش تکمیل شده است.']);
                }
            }

            $durationDays = max(1, min(3650, (int) $lockedReward->duration_days));
            $effectiveStartsAt = $window['starts_at'];
            $effectiveEndsAt = $effectiveStartsAt?->copy()->addDays($durationDays);
            // Legacy columns are non-null in older installations. The nullable
            // effective_* columns are authoritative for voucher/scheduled access.
            $legacyStartsAt = $effectiveStartsAt ?? now();
            $legacyEndsAt = $effectiveEndsAt ?? $legacyStartsAt->copy()->addDays($durationDays);

            $redemption = RewardRedemption::query()->create([
                'user_id' => $lockedUser->getKey(),
                'platform_reward_id' => $lockedReward->getKey(),
                'points_cost_snapshot' => $lockedReward->points_cost,
                'idempotency_key' => $idempotencyKey,
                'status' => $window['status'],
                'starts_at' => $effectiveStartsAt,
                'ends_at' => $effectiveEndsAt,
            ]);

            // Debit, redemption, immutable grant snapshot and audit are atomic.
            $this->points->debit(
                $lockedUser,
                (int) $lockedReward->points_cost,
                'دریافت پاداش: '.$lockedReward->title,
                'reward-redemption:'.$redemption->getKey(),
                'reward_redemption',
                (int) $redemption->getKey(),
                null,
                'reward_redemption',
                ['reward_id' => $lockedReward->getKey()],
            );

            $entitlementSnapshot = $plan->entitlements
                ->mapWithKeys(static fn ($entitlement): array => [
                    $entitlement->feature_key => is_array($entitlement->value) ? $entitlement->value : [],
                ])->all();

            $grant = SubscriptionRewardGrant::query()->create([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $lockedUser->getKey(),
                'plan_id' => $plan->getKey(),
                'source_redemption_id' => $redemption->getKey(),
                'entitlement_snapshot' => $entitlementSnapshot,
                'quota_snapshot' => $this->quotaSnapshot((int) $plan->getKey()),
                'duration_days_snapshot' => $durationDays,
                'starts_at' => $legacyStartsAt,
                'ends_at' => $legacyEndsAt,
                'effective_starts_at' => $effectiveStartsAt,
                'effective_ends_at' => $effectiveEndsAt,
                'activated_at' => $window['status'] === 'active' ? $effectiveStartsAt : null,
                'status' => $window['status'],
            ]);

            $this->audit(
                $lockedUser,
                $lockedReward,
                $grant,
                $redemption,
                match ($window['status']) {
                    'scheduled' => 'reward.scheduled',
                    'voucher' => 'reward.voucher_reserved',
                    default => 'reward.redeemed',
                },
                [
                    'points_cost' => (int) $lockedReward->points_cost,
                    'duration_days' => $durationDays,
                    'starts_at' => $effectiveStartsAt?->toIso8601String(),
                    'ends_at' => $effectiveEndsAt?->toIso8601String(),
                ],
            );

            return $redemption->fresh();
        }, 3);
    }

    /**
     * A voucher is activated only after an explicit user action.
     * Activation rechecks the Personal Tenant and never charges points again.
     */
    public function activate(User $user, RewardRedemption $redemption): RewardRedemption
    {
        return DB::transaction(function () use ($user, $redemption): RewardRedemption {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot activate reward vouchers.');
            }

            $lockedRedemption = RewardRedemption::query()
                ->whereKey($redemption->getKey())
                ->where('user_id', $lockedUser->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedRedemption->status, ['active', 'scheduled'], true)) {
                return $lockedRedemption;
            }
            if ($lockedRedemption->status !== 'voucher') {
                throw ValidationException::withMessages(['reward' => 'این اعتبار در وضعیت قابل فعال‌سازی نیست.']);
            }

            $grant = SubscriptionRewardGrant::query()
                ->with('plan')
                ->where('source_redemption_id', $lockedRedemption->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            if ($grant->status !== 'voucher') {
                throw ValidationException::withMessages(['reward' => 'وضعیت اعتبار پاداش تغییر کرده است؛ صفحه را تازه‌سازی کنید.']);
            }

            $tenant = $lockedUser->personalTenant()->lockForUpdate()->first();
            if (! $tenant
                || (int) $tenant->personal_owner_id !== (int) $lockedUser->getKey()
                || (int) $tenant->getKey() !== (int) $grant->tenant_id) {
                throw new AuthorizationException('Reward voucher does not belong to the user Personal Tenant.');
            }

            $targetPlan = Plan::query()
                ->with('entitlements')
                ->whereKey($grant->plan_id)
                ->lockForUpdate()
                ->first();
            if (! $targetPlan || ! $targetPlan->is_active || $targetPlan->entitlements->isEmpty()) {
                throw ValidationException::withMessages(['reward' => 'پلن هدف این اعتبار دیگر فعال یا معتبر نیست.']);
            }

            $baseSubscription = $this->activeSubscription((int) $tenant->getKey(), true);
            $activeGrant = $this->activeGrant((int) $tenant->getKey(), true);
            $scheduledGrant = $this->latestScheduledGrant((int) $tenant->getKey(), (int) $grant->getKey(), true);
            $window = $this->resolveActivationWindow($targetPlan, $baseSubscription, $activeGrant, $scheduledGrant);

            if ($window['status'] === 'voucher') {
                throw ValidationException::withMessages([
                    'reward' => 'پلن شخصی فعلی هنوز هم‌سطح یا بالاتر است. اعتبار شما محفوظ می‌ماند و پس از واجدشرایط‌شدن دوباره فعال‌سازی کنید.',
                ]);
            }

            $durationDays = max(1, min(3650, (int) ($grant->duration_days_snapshot ?: 30)));
            $startsAt = $window['starts_at'];
            $endsAt = $startsAt->copy()->addDays($durationDays);

            $grant->forceFill([
                'status' => $window['status'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'effective_starts_at' => $startsAt,
                'effective_ends_at' => $endsAt,
                'activated_at' => $window['status'] === 'active' ? $startsAt : null,
            ])->save();

            $lockedRedemption->forceFill([
                'status' => $window['status'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ])->save();

            $this->audit(
                $lockedUser,
                $targetPlan,
                $grant,
                $lockedRedemption,
                $window['status'] === 'scheduled' ? 'reward.voucher_scheduled' : 'reward.voucher_activated',
                ['duration_days' => $durationDays, 'starts_at' => $startsAt->toIso8601String(), 'ends_at' => $endsAt->toIso8601String()],
            );

            return $lockedRedemption->fresh();
        }, 3);
    }

    /**
     * Activate a user-claimed scheduled grant. The subscription is checked again
     * at the due time so renewals or plan changes cannot cause a downgrade.
     */
    public function activateDueScheduledGrant(int $grantId): bool
    {
        return DB::transaction(function () use ($grantId): bool {
            $candidate = SubscriptionRewardGrant::query()->whereKey($grantId)->first();
            if (! $candidate) {
                return false;
            }

            $lockedUser = User::query()->whereKey($candidate->user_id)->lockForUpdate()->first();
            if (! $lockedUser || $lockedUser->disabled_at !== null) {
                return false;
            }

            $grant = SubscriptionRewardGrant::query()
                ->with('plan')
                ->whereKey($grantId)
                ->lockForUpdate()
                ->first();
            if (! $grant || $grant->status !== 'scheduled'
                || $grant->effective_starts_at === null
                || $grant->effective_starts_at->isFuture()) {
                return false;
            }

            $redemption = RewardRedemption::query()
                ->whereKey($grant->source_redemption_id)
                ->lockForUpdate()
                ->first();
            if (! $redemption || $redemption->status !== 'scheduled') {
                return false;
            }

            $tenant = $lockedUser->personalTenant()->lockForUpdate()->first();
            if (! $tenant
                || (int) $tenant->personal_owner_id !== (int) $lockedUser->getKey()
                || (int) $tenant->getKey() !== (int) $grant->tenant_id) {
                return false;
            }

            $targetPlan = Plan::query()
                ->with('entitlements')
                ->whereKey($grant->plan_id)
                ->lockForUpdate()
                ->first();
            if (! $targetPlan || ! $targetPlan->is_active || $targetPlan->entitlements->isEmpty()) {
                $this->convertToVoucher($lockedUser, $grant->plan, $grant, $redemption, 'reward_grant.plan_unavailable');

                return true;
            }

            $baseSubscription = $this->activeSubscription((int) $tenant->getKey(), true);
            $activeGrant = $this->activeGrant((int) $tenant->getKey(), true);
            $scheduledGrant = $this->latestScheduledGrant((int) $tenant->getKey(), (int) $grant->getKey(), true);
            $window = $this->resolveActivationWindow($targetPlan, $baseSubscription, $activeGrant, $scheduledGrant);

            if ($window['status'] === 'voucher') {
                $this->convertToVoucher($lockedUser, $targetPlan, $grant, $redemption, 'reward_grant.waiting_for_eligibility');

                return true;
            }

            $durationDays = max(1, min(3650, (int) ($grant->duration_days_snapshot ?: 30)));
            if ($window['status'] === 'scheduled') {
                $startsAt = $window['starts_at'];
                $endsAt = $startsAt->copy()->addDays($durationDays);
                $grant->forceFill([
                    'status' => 'scheduled',
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'effective_starts_at' => $startsAt,
                    'effective_ends_at' => $endsAt,
                    'activated_at' => null,
                ])->save();
                $redemption->forceFill(['status' => 'scheduled', 'starts_at' => $startsAt, 'ends_at' => $endsAt])->save();
                $this->audit($lockedUser, $targetPlan, $grant, $redemption, 'reward_grant.rescheduled', [
                    'starts_at' => $startsAt->toIso8601String(),
                    'reason' => 'personal_plan_or_grant_still_active',
                ]);

                return true;
            }

            // Give the full duration from the actual activation timestamp.
            $activatedAt = now();
            $endsAt = $activatedAt->copy()->addDays($durationDays);
            $grant->forceFill([
                'status' => 'active',
                'starts_at' => $activatedAt,
                'ends_at' => $endsAt,
                'effective_starts_at' => $activatedAt,
                'effective_ends_at' => $endsAt,
                'activated_at' => $activatedAt,
            ])->save();
            $redemption->forceFill(['status' => 'active', 'starts_at' => $activatedAt, 'ends_at' => $endsAt])->save();

            $this->audit($lockedUser, $targetPlan, $grant, $redemption, 'reward_grant.activated', [
                'starts_at' => $activatedAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
            ]);

            return true;
        }, 3);
    }

    private function activeSubscription(int $tenantId, bool $lock): ?Subscription
    {
        $query = Subscription::withoutGlobalScopes()
            ->with('plan')
            ->where('tenant_id', $tenantId)
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('starts_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function activeGrant(int $tenantId, bool $lock): ?SubscriptionRewardGrant
    {
        $query = SubscriptionRewardGrant::query()
            ->with('plan')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->whereNotNull('effective_starts_at')
            ->whereNotNull('effective_ends_at')
            ->where('effective_starts_at', '<=', now())
            ->where('effective_ends_at', '>', now())
            ->orderByDesc('effective_ends_at');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function latestScheduledGrant(int $tenantId, ?int $exceptGrantId, bool $lock): ?SubscriptionRewardGrant
    {
        $query = SubscriptionRewardGrant::query()
            ->with('plan')
            ->where('tenant_id', $tenantId)
            ->where('status', 'scheduled')
            ->whereNotNull('effective_ends_at')
            ->where('effective_ends_at', '>', now())
            ->when($exceptGrantId !== null, fn ($query) => $query->where('id', '<>', $exceptGrantId))
            ->orderByDesc('effective_ends_at');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /**
     * @return array{status: 'active'|'scheduled'|'voucher', starts_at: ?Carbon}
     */
    private function resolveActivationWindow(
        Plan $targetPlan,
        ?Subscription $baseSubscription,
        ?SubscriptionRewardGrant $activeGrant,
        ?SubscriptionRewardGrant $scheduledGrant,
    ): array {
        $startsAt = now()->toImmutable()->toMutable();
        $targetLevel = (int) $targetPlan->level;
        $targetPlanId = (int) $targetPlan->getKey();

        if ($baseSubscription?->plan) {
            $baseLevel = (int) $baseSubscription->plan->level;
            $basePlanId = (int) $baseSubscription->plan_id;

            if ($baseLevel > $targetLevel || ($baseLevel === $targetLevel && $basePlanId !== $targetPlanId)) {
                return ['status' => 'voucher', 'starts_at' => null];
            }

            if ($basePlanId === $targetPlanId) {
                if ($baseSubscription->ends_at === null) {
                    return ['status' => 'voucher', 'starts_at' => null];
                }
                $startsAt = $this->laterDate($startsAt, $baseSubscription->ends_at);
            }
        }

        foreach ([$activeGrant, $scheduledGrant] as $existingGrant) {
            if (! $existingGrant || ! $existingGrant->plan) {
                continue;
            }

            $existingLevel = (int) $existingGrant->plan->level;
            $existingPlanId = (int) $existingGrant->plan_id;
            if ($existingLevel > $targetLevel || ($existingLevel === $targetLevel && $existingPlanId !== $targetPlanId)) {
                return ['status' => 'voucher', 'starts_at' => null];
            }

            $existingEnd = $existingGrant->effective_ends_at ?? $existingGrant->ends_at;
            if ($existingEnd === null) {
                return ['status' => 'voucher', 'starts_at' => null];
            }
            $startsAt = $this->laterDate($startsAt, $existingEnd);
        }

        return [
            'status' => $startsAt->isFuture() ? 'scheduled' : 'active',
            'starts_at' => $startsAt,
        ];
    }

    private function laterDate(Carbon $current, \DateTimeInterface $candidate): Carbon
    {
        $candidateDate = Carbon::instance($candidate);

        return $candidateDate->greaterThan($current) ? $candidateDate : $current;
    }

    private function quotaSnapshot(int $planId): array
    {
        if (! DB::getSchemaBuilder()->hasTable('plan_quotas')) {
            return [];
        }

        return DB::table('plan_quotas')
            ->where('plan_id', $planId)
            ->orderBy('quota_key')
            ->get(['quota_key', 'quota_limit'])
            ->mapWithKeys(static fn ($quota): array => [(string) $quota->quota_key => (int) $quota->quota_limit])
            ->all();
    }

    private function convertToVoucher(
        ?User $actor,
        ?Plan $targetPlan,
        SubscriptionRewardGrant $grant,
        RewardRedemption $redemption,
        string $eventKey,
    ): void {
        $grant->forceFill([
            'status' => 'voucher',
            'effective_starts_at' => null,
            'effective_ends_at' => null,
            'activated_at' => null,
        ])->save();
        $redemption->forceFill(['status' => 'voucher', 'starts_at' => null, 'ends_at' => null])->save();

        if ($targetPlan) {
            $this->audit($actor, $targetPlan, $grant, $redemption, $eventKey, []);
        }
    }

    private function audit(
        ?User $actor,
        Plan|PlatformReward $subject,
        SubscriptionRewardGrant $grant,
        RewardRedemption $redemption,
        string $eventKey,
        array $metadata,
    ): void {
        PlatformMissionAuditEvent::query()->create([
            'actor_user_id' => $actor?->getKey(),
            'subject_user_id' => $grant->user_id,
            'event_key' => $eventKey,
            'subject_type' => SubscriptionRewardGrant::class,
            'subject_id' => $grant->getKey(),
            'metadata' => [
                'redemption_id' => $redemption->getKey(),
                'plan_id' => $grant->plan_id,
                'subject_id' => $subject->getKey(),
                ...$metadata,
            ],
            'occurred_at' => now(),
        ]);
    }
}
