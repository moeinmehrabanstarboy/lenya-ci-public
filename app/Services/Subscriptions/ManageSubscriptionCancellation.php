<?php

namespace App\Services\Subscriptions;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Payments\VandarSubscriptionBillingService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class ManageSubscriptionCancellation
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $auditEvents,
        private readonly VandarSubscriptionBillingService $vandarBilling,
    ) {}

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
            $lockedTenant = Tenant::query()
                ->whereKey($tenant->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $account = DB::table('users')
                ->where('id', $actor->getKey())
                ->lockForUpdate()
                ->first();

            $membership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $account || $account->disabled_at !== null
                || $membership === null || $membership->role !== 'owner') {
                throw new AuthorizationException(
                    'Only a tenant owner can manage subscription cancellation.'
                );
            }

            $subscription = Subscription::query()
                ->where('tenant_id', $tenant->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($subscription->isActive() === false) {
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
            } elseif ($subscription->cancel_at_period_end === false) {
                return $subscription->load('plan');
            }

            $latestPayment = Payment::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('subscription_id', $subscription->getKey())
                ->where('status', 'paid')
                ->latest('id')
                ->first();

            $provider = $subscription->payment_provider ?? $latestPayment?->provider;
            $providerSubscriptionId = $subscription->provider_subscription_id
                ?? $latestPayment?->provider_subscription_id;

            // Null provider + null remote ID is reserved for locally managed
            // subscriptions. A configured gateway must have an identity and an
            // implemented adapter before local cancellation state can change.
            if ($provider !== null || filled($providerSubscriptionId)) {
                if (! in_array($provider, ['vandar', 'stripe'], true) || ! filled($providerSubscriptionId)) {
                    throw ValidationException::withMessages([
                        'subscription' => 'درگاه و شناسه اشتراک ارائه‌دهنده برای مدیریت تمدید معتبر نیستند؛ وضعیت محلی تغییر نکرد.',
                    ]);
                }
            }

            // Vandar schedules the next debit from the subscription's own provider
            // identity. A payment-only fallback would make its scheduler return
            // null while this service incorrectly marked the subscription resumed.
            if ($provider === 'vandar'
                && ($subscription->payment_provider !== 'vandar'
                    || ! filled($subscription->provider_subscription_id)
                    || ! hash_equals(
                        (string) $subscription->provider_subscription_id,
                        (string) $providerSubscriptionId,
                    ))) {
                throw ValidationException::withMessages([
                    'subscription' => 'شناسه اشتراک Vandar روی رکورد اشتراک با اطلاعات پرداخت سازگار نیست؛ وضعیت محلی تغییر نکرد.',
                ]);
            }

            if ($provider === 'vandar' && filled($providerSubscriptionId)) {
                if ($schedule) {
                    $this->vandarBilling->cancelScheduledRenewal($subscription);
                } else {
                    $resumedPayment = $this->vandarBilling->scheduleNextRenewal(
                        $subscription,
                        allowWhenCancellationResumed: true,
                    );

                    if ($resumedPayment === null
                        || in_array($resumedPayment->status, ['canceled', 'failed', 'expired'], true)) {
                        throw ValidationException::withMessages([
                            'subscription' => 'تمدید بعدی Vandar آماده نشد؛ لغو اشتراک در وضعیت محلی حفظ شد.',
                        ]);
                    }
                }
            } elseif ($provider === 'stripe' && filled($providerSubscriptionId)) {
                $secret = (string) config('services.stripe.secret');

                if ($secret === '') {
                    throw ValidationException::withMessages([
                        'subscription' => 'اتصال درگاه برای مدیریت تمدید در دسترس نیست.',
                    ]);
                }

                // The last immutable cancellation event versions each provider state transition.
                // A retry after a rolled-back local transaction keeps the same key, while
                // scheduling again after a resume gets a fresh Stripe idempotency key.
                $cancellationRevision = (int) DB::table('subscription_events')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('subscription_id', $subscription->getKey())
                    ->whereIn('event_type', ['cancellation_scheduled', 'cancellation_resumed'])
                    ->max('id');

                $providerIdempotencyKey = 'lenya-subscription-'.$subscription->getKey()
                    .'-'.($schedule ? 'cancel' : 'resume')
                    .'-'.$cancellationRevision
                    .'-'.($subscription->ends_at?->timestamp ?? 'period');

                $providerResponse = Http::asForm()
                    ->withToken($secret)
                    ->withHeaders([
                        'Idempotency-Key' => $providerIdempotencyKey,
                    ])
                    ->timeout(15)
                    ->post('https://api.stripe.com/v1/subscriptions/'.rawurlencode($providerSubscriptionId), [
                        'cancel_at_period_end' => $schedule ? 'true' : 'false',
                    ]);

                $providerSubscription = $providerResponse->json();
                $providerStateMatches = $providerResponse->successful()
                    && is_array($providerSubscription)
                    && ($providerSubscription['id'] ?? null) === $providerSubscriptionId
                    && is_bool($providerSubscription['cancel_at_period_end'] ?? null)
                    && $providerSubscription['cancel_at_period_end'] === $schedule;

                if (! $providerStateMatches) {
                    report(new \RuntimeException(
                        'Stripe subscription update did not confirm the requested subscription identity and cancellation state: HTTP '
                            .$providerResponse->status(),
                    ));

                    throw ValidationException::withMessages([
                        'subscription' => 'درگاه پرداخت هویت اشتراک یا وضعیت مورد انتظار تمدید را تأیید نکرد؛ وضعیت محلی تغییر نکرد.',
                    ]);
                }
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
