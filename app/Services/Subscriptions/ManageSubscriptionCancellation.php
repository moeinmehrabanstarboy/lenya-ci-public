<?php

namespace App\Services\Subscriptions;

use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageSubscriptionCancellation
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function schedule(Tenant $tenant, User $actor): Subscription
    {
        return $this->change($tenant, $actor, true);
    }

    public function resume(Tenant $tenant, User $actor): Subscription
    {
        return $this->change($tenant, $actor, false);
    }

    private function change(Tenant $tenant, User $actor, bool $schedule): Subscription
    {
        if ($this->currentTenant->id() !== (int) $tenant->getKey()) {
            throw new AuthorizationException(
                'The active tenant does not match the subscription owner.'
            );
        }

        return DB::transaction(function () use ($tenant, $actor, $schedule): Subscription {
            $membership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->lockForUpdate()
                ->first();

            if (! $membership || $membership->role !== 'owner') {
                throw new AuthorizationException(
                    'Only a tenant owner can manage subscription cancellation.'
                );
            }

            $subscription = Subscription::query()
                ->where('tenant_id', $tenant->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $subscription->isActive()) {
                throw ValidationException::withMessages([
                    'subscription' => 'برای مدیریت لغو، اشتراک فعال لازم است.',
                ]);
            }

            if ($schedule) {
                if ($subscription->ends_at === null) {
                    throw ValidationException::withMessages([
                        'subscription' => 'این اشتراک دوره پرداخت و تاریخ پایان مشخصی ندارد.',
                    ]);
                }

                if ($subscription->cancel_at_period_end) {
                    return $subscription->load('plan');
                }
            } elseif (! $subscription->cancel_at_period_end) {
                return $subscription->load('plan');
            }

            $subscription->forceFill([
                'cancel_at_period_end' => $schedule,
                'canceled_at' => null,
            ])->save();

            $eventType = $schedule ? 'cancellation_scheduled' : 'cancellation_resumed';
            $effectiveAt = $subscription->ends_at?->toIso8601String();

            $subscription->events()->create([
                'event_type' => $eventType,
                'from_plan_id' => $subscription->plan_id,
                'to_plan_id' => $subscription->plan_id,
                'actor_user_id' => $actor->getKey(),
                'metadata' => [
                    'effective_at' => $effectiveAt,
                ],
                'occurred_at' => now(),
            ]);

            $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();

            $this->auditEvents->execute(
                $tenant,
                $personalWorkspace,
                $actor,
                $schedule
                    ? 'subscription.cancellation_scheduled'
                    : 'subscription.cancellation_resumed',
                (int) $subscription->getKey(),
                ['effective_at' => $effectiveAt],
            );

            return $subscription->load('plan');
        });
    }
}
