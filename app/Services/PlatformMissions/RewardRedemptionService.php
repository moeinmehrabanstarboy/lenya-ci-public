<?php

namespace App\Services\PlatformMissions;

use App\Models\Plan;
use App\Models\PlatformMissionAuditEvent;
use App\Models\PlatformReward;
use App\Models\RewardRedemption;
use App\Models\Subscription;
use App\Models\SubscriptionRewardGrant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RewardRedemptionService
{
    public function __construct(private readonly PointsLedgerService $points) {}

    public function redeem(User $user, PlatformReward $reward, string $idempotencyKey): RewardRedemption
    {
        if (! preg_match('/^[A-Za-z0-9._:-]{12,120}$/', $idempotencyKey)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای دریافت پاداش معتبر نیست.',
            ]);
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

            $tenant = $lockedUser->personalTenant()->first();
            if (! $tenant || (int) $tenant->personal_owner_id !== (int) $lockedUser->getKey()) {
                throw ValidationException::withMessages([
                    'reward' => 'برای دریافت این پاداش، فضای شخصی معتبر حساب لازم است.',
                ]);
            }

            // Do not charge points when an active paid plan already grants
            // this level or a stronger one.
            $baseSubscription = Subscription::withoutGlobalScopes()
                ->with('plan')
                ->where('tenant_id', $tenant->getKey())
                ->where('status', Subscription::STATUS_ACTIVE)
                ->where('starts_at', '<=', now())
                ->where(function ($query): void {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
                })
                ->lockForUpdate()
                ->first();

            if (! $baseSubscription?->plan) {
                throw ValidationException::withMessages([
                    'reward' => 'برای دریافت پاداش، اشتراک پایه فعال فضای شخصی لازم است.',
                ]);
            }

            if ((int) $baseSubscription->plan->level >= (int) $plan->level) {
                throw ValidationException::withMessages([
                    'reward' => 'پلن فعلی فضای شخصی شما همین سطح یا سطح بالاتری را فعال کرده است؛ امتیاز شما کسر نشد.',
                ]);
            }

            $activeGrant = SubscriptionRewardGrant::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('status', 'active')
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>', now())
                ->lockForUpdate()
                ->exists();
            if ($activeGrant) {
                throw ValidationException::withMessages([
                    'reward' => 'تا پایان دسترسی پاداش فعلی، امکان دریافت پاداش پلن دیگری وجود ندارد.',
                ]);
            }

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

            $redemption = RewardRedemption::query()->create([
                'user_id' => $lockedUser->getKey(),
                'platform_reward_id' => $lockedReward->getKey(),
                'points_cost_snapshot' => $lockedReward->points_cost,
                'idempotency_key' => $idempotencyKey,
                'status' => 'pending',
            ]);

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
            $quotaSnapshot = [];

            if (DB::getSchemaBuilder()->hasTable('plan_quotas')) {
                foreach (DB::table('plan_quotas')
                    ->where('plan_id', $plan->getKey())
                    ->orderBy('quota_key')
                    ->get(['quota_key', 'quota_limit']) as $quota) {
                    $quotaSnapshot[(string) $quota->quota_key] = (int) $quota->quota_limit;
                }
            }

            $localStartsAt = Carbon::now(config('platform_missions.timezone', 'Asia/Tehran'));
            $startsAt = $localStartsAt->copy()->utc();
            $endsAt = $localStartsAt->copy()->addDays((int) $lockedReward->duration_days)->utc();
            $grant = SubscriptionRewardGrant::query()->create([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $lockedUser->getKey(),
                'plan_id' => $plan->getKey(),
                'source_redemption_id' => $redemption->getKey(),
                'entitlement_snapshot' => $entitlementSnapshot,
                'quota_snapshot' => $quotaSnapshot,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => 'active',
            ]);

            $redemption->forceFill([
                'status' => 'active',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ])->save();

            PlatformMissionAuditEvent::query()->create([
                'actor_user_id' => null,
                'subject_user_id' => $lockedUser->getKey(),
                'event_key' => 'reward.redeemed',
                'subject_type' => PlatformReward::class,
                'subject_id' => $lockedReward->getKey(),
                'metadata' => [
                    'redemption_id' => $redemption->getKey(),
                    'grant_id' => $grant->getKey(),
                    'points_cost' => $lockedReward->points_cost,
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => $endsAt->toIso8601String(),
                ],
                'occurred_at' => now(),
            ]);

            return $redemption->fresh();
        }, 3);
    }
}
