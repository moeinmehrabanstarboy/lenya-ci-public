<?php

namespace App\Services\Ai;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PersonalFlameQuota
{
    public const METER_KEY = 'personal_flame_requests';

    public const PERSONAL_REQUEST_LIMIT = 30;

    /**
     * Reserve one accepted Flame request for the user's Personal plan.
     *
     * The allowance is a one-time initial quota because no recurring reset
     * period has been approved. Any active non-Personal subscription on the
     * conversation's Tenant is exempt from this plan-level counter.
     *
     * Call inside the same transaction that creates the AiRequest.
     */
    public function reserve(User $user, ?int $tenantId): bool
    {
        $tenantId ??= $user->personalTenant()->value('id');

        $subscription = $tenantId === null
            ? null
            : Subscription::withoutGlobalScopes()
                ->with('plan')
                ->where('tenant_id', $tenantId)
                ->where('status', Subscription::STATUS_ACTIVE)
                ->where('starts_at', '<=', now())
                ->where(function ($query): void {
                    $query->whereNull('ends_at')
                        ->orWhere('ends_at', '>', now());
                })
                ->lockForUpdate()
                ->first();

        if ($subscription?->plan && $subscription->plan->code !== 'personal') {
            return true;
        }

        $now = now();

        DB::table('ai_usage_counters')->insertOrIgnore([
            'user_id' => $user->getKey(),
            'meter_key' => self::METER_KEY,
            'used_count' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $counter = DB::table('ai_usage_counters')
            ->where('user_id', $user->getKey())
            ->where('meter_key', self::METER_KEY)
            ->lockForUpdate()
            ->first();

        if ($counter === null) {
            throw new RuntimeException('Personal Flame usage counter could not be initialized.');
        }

        if ((int) $counter->used_count >= self::PERSONAL_REQUEST_LIMIT) {
            return false;
        }

        DB::table('ai_usage_counters')
            ->where('id', $counter->id)
            ->increment('used_count', 1, ['updated_at' => $now]);

        return true;
    }
}
