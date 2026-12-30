<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Subscriptions\ApplySubscriptionProviderTransition;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VandarSubscriptionBillingService
{
    private const CONSENT_VERSION = 'lenya-vandar-direct-debit-v1';

    private const CONSENT_TEXT = 'با فعال‌سازی این گزینه، به وندار اجازه می‌دهم مبلغ و دوره اشتراک نمایش‌داده‌شده را در هر دوره از حساب بانکی انتخاب‌شده برداشت کند. این مجوز تا زمان لغو معتبر است و برداشت‌ها تابع شرایط بانک و وندار هستند. می‌توانم تمدیدهای آینده را لغو کنم؛ لغو، مبالغ سررسیدشده را از بین نمی‌برد.';

    public function __construct(
        private readonly VandarDirectDebitService $directDebit,
    ) {}

    public function beginAuthorization(
        Tenant $tenant,
        Plan $plan,
        User $user,
        string $bankCode,
        string $mobile,
        bool $consentAccepted,
        ?string $ipHash,
        ?string $userAgentHash,
    ): string {
        if ($consentAccepted !== true) {
            throw ValidationException::withMessages([
                'direct_debit_consent' => 'برای فعال‌سازی برداشت خودکار، رضایت صریح شما الزامی است.',
            ]);
        }

        if (config('services.vandar.tax_policy_confirmed') !== true
            || $plan->is_active !== true || $plan->is_published !== true || (int) $plan->price_amount < 1
            || strtoupper((string) $plan->price_currency) !== 'IRR'
            || in_array($plan->billing_interval, ['month', 'year'], true) === false) {
            throw ValidationException::withMessages([
                'payment' => 'پلن انتخاب‌شده برای پرداخت خودکار معتبر نیست.',
            ]);
        }

        $payment = DB::transaction(function () use (
            $tenant,
            $plan,
            $user,
            $bankCode,
            $mobile,
            $ipHash,
            $userAgentHash,
        ): Payment {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->getKey());

            $hasPendingAuthorization = Payment::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('provider', 'vandar')
                ->whereIn('status', ['pending', 'gateway_unknown'])
                ->where('created_at', '>=', now()->subMinutes(20))
                ->where('tax_snapshot->vandar_flow', 'direct_debit_initial')
                ->exists();

            if ($hasPendingAuthorization) {
                throw ValidationException::withMessages([
                    'payment' => 'یک درخواست مجوز برداشت قبلی هنوز تعیین تکلیف نشده است.',
                ]);
            }

            $payment = Payment::query()->create([
                'tenant_id' => $tenant->getKey(),
                'plan_id' => $plan->getKey(),
                'provider' => 'vandar',
                'status' => 'pending',
                'amount' => (int) $plan->price_amount,
                'currency' => 'IRR',
                'billing_interval' => $plan->billing_interval,
                'tax_snapshot' => [
                    'country' => 'IR',
                    'currency_unit' => 'rial',
                    'vandar_flow' => 'direct_debit_initial',
                    'consent_version' => self::CONSENT_VERSION,
                    'tax_policy' => 'manual_configuration_required',
                ],
            ]);

            $now = now();
            DB::table('vandar_direct_debit_consents')->insert([
                'tenant_id' => $tenant->getKey(),
                'payment_id' => $payment->getKey(),
                'user_id' => $user->getKey(),
                'consent_version' => self::CONSENT_VERSION,
                'terms_sha256' => hash('sha256', self::CONSENT_TEXT),
                'bank_code' => $bankCode,
                'mobile_sha256' => hash_hmac('sha256', $mobile, (string) config('app.key')),
                'ip_sha256' => $ipHash,
                'user_agent_sha256' => $userAgentHash,
                'consented_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $payment;
        }, attempts: 1);

        try {
            $token = $this->directDebit->requestAuthorization(
                $bankCode,
                $mobile,
                route('payments.vandar.authorization.callback', absolute: true),
                (int) $plan->price_amount,
                now()->addYears(3)->toDateString(),
                (string) $user->name,
                (string) $user->email,
                1,
            );
        } catch (ConnectionException $exception) {
            $payment->forceFill(['status' => 'gateway_unknown'])->save();
            report($exception);

            throw ValidationException::withMessages([
                'payment' => 'پاسخ درخواست مجوز بانکی دریافت نشد؛ قبل از تلاش دوباره وضعیت را بررسی کنید.',
            ]);
        } catch (ValidationException $exception) {
            $payment->forceFill(['status' => 'failed'])->save();

            throw $exception;
        }

        $payment->forceFill(['provider_checkout_id' => $token])->save();

        return 'https://subscription.vandar.io/authorizations/'.rawurlencode($token);
    }

    public function completeAuthorization(string $token, string $status, ?string $authorizationId): Payment
    {
        return DB::transaction(function () use ($token, $status, $authorizationId): Payment {
            $payment = Payment::query()
                ->where('provider', 'vandar')
                ->where('provider_checkout_id', $token)
                ->lockForUpdate()
                ->firstOrFail();

            if ($payment->provider_withdrawal_id !== null) {
                return $payment;
            }

            $hasConsent = DB::table('vandar_direct_debit_consents')
                ->where('tenant_id', $payment->tenant_id)
                ->where('payment_id', $payment->getKey())
                ->exists();

            if (! $hasConsent) {
                throw ValidationException::withMessages([
                    'payment' => 'برای این مجوز برداشت، رضایت معتبر و ثبت‌شده‌ای وجود ندارد.',
                ]);
            }

            if ($payment->status !== 'pending'
                || ($payment->tax_snapshot['vandar_flow'] ?? null) !== 'direct_debit_initial') {
                throw ValidationException::withMessages([
                    'payment' => 'این درخواست مجوز برداشت در وضعیت قابل تکمیل نیست.',
                ]);
            }

            if ($status !== 'SUCCEED' || ! is_string($authorizationId) || $authorizationId === '') {
                $payment->forceFill(['status' => 'failed'])->save();

                return $payment;
            }

            if ($payment->provider_subscription_id !== null
                && $payment->provider_subscription_id !== $authorizationId) {
                throw ValidationException::withMessages([
                    'payment' => 'شناسه مجوز بانکی با درخواست اولیه مطابقت ندارد.',
                ]);
            }

            if ($payment->provider_subscription_id === null) {
                try {
                    $this->directDebit->verifyAuthorization($authorizationId);
                } catch (ValidationException $exception) {
                    $authorization = $this->directDebit->showAuthorization($authorizationId);

                    if (($authorization['status'] ?? null) !== 'ACTIVE') {
                        throw $exception;
                    }
                }

                $payment->forceFill([
                    'provider_subscription_id' => $authorizationId,
                ])->save();
            }

            $subscription = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $payment->tenant_id)
                ->lockForUpdate()
                ->firstOrFail();

            $trackId = 'lenya-initial-payment-'.$payment->getKey();
            $withdrawal = $this->directDebit->showWithdrawalByTrackId($trackId)
                ?? $this->directDebit->createWithdrawal(
                    $authorizationId,
                    (int) $payment->amount,
                    $trackId,
                    route('payments.vandar.withdrawal.notify', absolute: true),
                );

            if (! is_string($withdrawal['id'] ?? null)
                || ! hash_equals($authorizationId, (string) ($withdrawal['authorization_id'] ?? ''))
                || ! hash_equals($trackId, (string) ($withdrawal['track_id'] ?? ''))
                || (int) ($withdrawal['amount'] ?? 0) !== (int) $payment->amount) {
                throw ValidationException::withMessages([
                    'payment' => 'اطلاعات برداشت اولیه با مجوز، مبلغ یا شناسه پیگیری مطابقت ندارد.',
                ]);
            }

            $payment->forceFill([
                'subscription_id' => $subscription->getKey(),
                'provider_withdrawal_id' => $withdrawal['id'],
                'tax_snapshot' => [
                    ...($payment->tax_snapshot ?? []),
                    'vandar_track_id' => $trackId,
                    'vandar_authorization_status' => 'ACTIVE',
                ],
            ])->save();

            return $payment->fresh();
        }, attempts: 1);
    }

    public function reconcileWithdrawal(string $withdrawalId, string $authorizationId): Payment
    {
        $payment = Payment::query()
            ->where('provider', 'vandar')
            ->where('provider_withdrawal_id', $withdrawalId)
            ->where('provider_subscription_id', $authorizationId)
            ->firstOrFail();

        $withdrawal = $this->directDebit->showWithdrawal($withdrawalId);
        $expectedTrackId = $payment->tax_snapshot['vandar_track_id'] ?? null;

        if (($withdrawal['id'] ?? null) !== $withdrawalId
            || ($withdrawal['authorization_id'] ?? null) !== $authorizationId
            || (int) ($withdrawal['amount'] ?? 0) !== (int) $payment->amount
            || ($withdrawal['track_id'] ?? null) !== $expectedTrackId) {
            throw ValidationException::withMessages([
                'payment' => 'اطلاعات برداشت بانکی با درخواست ثبت‌شده در لنیا مطابقت ندارد.',
            ]);
        }

        $status = strtoupper((string) ($withdrawal['status'] ?? ''));

        $updated = DB::transaction(function () use ($payment, $withdrawal, $status, $authorizationId): Payment {
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if (in_array($lockedPayment->status, ['paid', 'refunded', 'failed', 'canceled'], true)) {
                return $lockedPayment;
            }

            if ($status === 'DONE') {
                $gatewayTransactionId = (string) ($withdrawal['gateway_transaction_id'] ?? '');

                if ($gatewayTransactionId === '') {
                    throw ValidationException::withMessages([
                        'payment' => 'شناسه تراکنش نهایی برداشت از وندار دریافت نشد.',
                    ]);
                }

                $snapshot = $lockedPayment->tax_snapshot ?? [];
                $isInitial = ($snapshot['vandar_flow'] ?? null) === 'direct_debit_initial';

                $periodStart = $isInitial
                    ? now()
                    : Carbon::parse($snapshot['period_start']);
                $periodEnd = $isInitial
                    ? $periodStart->copy()->add($lockedPayment->billing_interval === 'year' ? '1 year' : '1 month')
                    : Carbon::parse($snapshot['period_end']);

                if ($isInitial) {
                    $subscription = Subscription::withoutGlobalScopes()
                        ->where('tenant_id', $lockedPayment->tenant_id)
                        ->lockForUpdate()
                        ->firstOrFail();
                } else {
                    $subscription = $this->subscriptionForSuccessfulWithdrawalPeriod(
                        $lockedPayment,
                        $authorizationId,
                        $periodEnd,
                    );

                    if ($subscription === null) {
                        // Record the confirmed bank debit, but never let a late,
                        // duplicate or plan-mismatched renewal overwrite a newer
                        // subscription period or restore a canceled subscription.
                        $lockedPayment->forceFill([
                            'provider_payment_id' => $gatewayTransactionId,
                            'status' => 'paid',
                            'paid_at' => now(),
                            'invoice_number' => 'LEN-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                            'tax_snapshot' => [
                                ...$snapshot,
                                'vandar_withdrawal_status' => 'DONE',
                                'vandar_payment_number' => $withdrawal['payment_number'] ?? null,
                                'vandar_subscription_transition_skipped' => 'stale_or_mismatched_period',
                            ],
                        ])->save();

                        return $lockedPayment->fresh();
                    }
                }

                app(ApplySubscriptionProviderTransition::class)->execute(
                    $subscription,
                    [
                        'plan_id' => $lockedPayment->plan_id,
                        'status' => Subscription::STATUS_ACTIVE,
                        'payment_provider' => 'vandar',
                        'provider_subscription_id' => $authorizationId,
                        'starts_at' => $isInitial ? $periodStart : $subscription->starts_at,
                        'ends_at' => $periodEnd,
                        'cancel_at_period_end' => $isInitial ? false : $subscription->cancel_at_period_end,
                        'canceled_at' => null,
                    ],
                    $isInitial ? 'activated' : 'renewed',
                    [
                        'provider' => 'vandar',
                        'provider_withdrawal_id' => $withdrawal['id'],
                        'provider_transaction_id' => $gatewayTransactionId,
                        'track_id' => $snapshot['vandar_track_id'] ?? null,
                    ],
                );

                $lockedPayment->forceFill([
                    'subscription_id' => $subscription->getKey(),
                    'provider_payment_id' => $gatewayTransactionId,
                    'status' => 'paid',
                    'paid_at' => now(),
                    'invoice_number' => 'LEN-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                    'tax_snapshot' => [
                        ...$snapshot,
                        'vandar_withdrawal_status' => 'DONE',
                        'vandar_payment_number' => $withdrawal['payment_number'] ?? null,
                    ],
                ])->save();

                return $lockedPayment->fresh();
            }

            if (in_array($status, ['FAILED', 'CANCELED'], true)) {
                $lockedPayment->forceFill([
                    'status' => 'failed',
                    'tax_snapshot' => [
                        ...($lockedPayment->tax_snapshot ?? []),
                        'vandar_withdrawal_status' => $status,
                        'vandar_error_code' => $withdrawal['error_code'] ?? null,
                        'vandar_error_message' => $withdrawal['error_message'] ?? null,
                    ],
                ])->save();

                $subscription = $this->subscriptionForCurrentWithdrawalPeriod(
                    $lockedPayment,
                    $authorizationId,
                );

                if ($subscription !== null) {
                    app(ApplySubscriptionProviderTransition::class)->execute(
                        $subscription,
                        ['status' => Subscription::STATUS_PAST_DUE],
                        'payment_past_due',
                        [
                            'provider' => 'vandar',
                            'provider_withdrawal_id' => $withdrawalId,
                            'withdrawal_status' => $status,
                        ],
                    );
                }

                return $lockedPayment->fresh();
            }

            if ($status === 'REFUND') {
                $lockedPayment->forceFill([
                    'status' => 'refunded',
                    'refunded_at' => now(),
                    'tax_snapshot' => [
                        ...($lockedPayment->tax_snapshot ?? []),
                        'vandar_withdrawal_status' => $status,
                    ],
                ])->save();

                $subscription = $this->subscriptionForCurrentWithdrawalPeriod(
                    $lockedPayment,
                    $authorizationId,
                );

                if ($subscription !== null) {
                    app(ApplySubscriptionProviderTransition::class)->execute(
                        $subscription,
                        ['status' => Subscription::STATUS_PAST_DUE],
                        'payment_refunded',
                        [
                            'provider' => 'vandar',
                            'provider_withdrawal_id' => $withdrawalId,
                            'withdrawal_status' => $status,
                        ],
                    );
                }

                return $lockedPayment->fresh();
            }

            return $lockedPayment;
        }, attempts: 1);

        if ($updated->status === 'paid'
            && ! isset($updated->tax_snapshot['vandar_subscription_transition_skipped'])) {
            $subscription = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $updated->tenant_id)
                ->first();

            if ($subscription !== null && $subscription->cancel_at_period_end === false) {
                $this->scheduleNextRenewal($subscription);
            }
        }

        return $updated;
    }

    private function subscriptionForSuccessfulWithdrawalPeriod(
        Payment $payment,
        string $authorizationId,
        Carbon $paymentPeriodEnd,
    ): ?Subscription {
        if ($payment->subscription_id === null) {
            return null;
        }

        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $payment->tenant_id)
            ->whereKey($payment->subscription_id)
            ->where('payment_provider', 'vandar')
            ->where('provider_subscription_id', $authorizationId)
            ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_PAST_DUE])
            ->lockForUpdate()
            ->first();

        if ($subscription === null
            || (int) $subscription->plan_id !== (int) $payment->plan_id
            || $subscription->ends_at === null
            || $paymentPeriodEnd->lessThanOrEqualTo($subscription->ends_at)) {
            return null;
        }

        return $subscription;
    }

    private function subscriptionForCurrentWithdrawalPeriod(
        Payment $payment,
        string $authorizationId,
    ): ?Subscription {
        if ($payment->subscription_id === null) {
            return null;
        }

        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $payment->tenant_id)
            ->whereKey($payment->subscription_id)
            ->where('payment_provider', 'vandar')
            ->where('provider_subscription_id', $authorizationId)
            ->where('status', Subscription::STATUS_ACTIVE)
            ->lockForUpdate()
            ->first();

        if ($subscription === null
            || (int) $subscription->plan_id !== (int) $payment->plan_id) {
            return null;
        }

        $snapshot = $payment->tax_snapshot ?? [];
        if (($snapshot['vandar_flow'] ?? null) === 'direct_debit_renewal') {
            $periodEnd = $snapshot['period_end'] ?? null;

            if (! is_string($periodEnd) || $periodEnd === '' || $subscription->ends_at === null) {
                return null;
            }

            try {
                $paymentPeriodEnd = Carbon::parse($periodEnd);
            } catch (\Throwable) {
                return null;
            }

            // A late failure/refund from a previous renewal period is still
            // recorded against its Payment, but must not regress a newer,
            // already-paid Subscription period or overwrite a newer plan.
            if ($paymentPeriodEnd->lessThan($subscription->ends_at)) {
                return null;
            }
        }

        return $subscription;
    }

    public function scheduleNextRenewal(
        Subscription $subscription,
        bool $allowWhenCancellationResumed = false,
    ): ?Payment {
        $subscription->refresh();

        if ($subscription->status !== Subscription::STATUS_ACTIVE
            || $subscription->payment_provider !== 'vandar'
            || ! filled($subscription->provider_subscription_id)
            || ($subscription->cancel_at_period_end && $allowWhenCancellationResumed === false)
            || $subscription->ends_at === null
            || $subscription->ends_at->isPast()) {
            return null;
        }

        $plan = Plan::query()->findOrFail($subscription->plan_id);

        if ((int) $plan->price_amount < 1 || strtoupper((string) $plan->price_currency) !== 'IRR') {
            throw ValidationException::withMessages([
                'subscription' => 'قیمت پلن برای تمدید خودکار معتبر نیست.',
            ]);
        }

        $periodStart = $subscription->ends_at->copy();
        $periodEnd = $periodStart->copy()->add($plan->billing_interval === 'year' ? '1 year' : '1 month');
        $periodKey = 'vandar:subscription:'.$subscription->getKey().':'.$periodStart->format('Ymd');

        // Keep canceled and failed attempts as immutable history. A new withdrawal
        // receives a distinct idempotency key and stable provider tracking ID.
        [$payment, $trackId] = DB::transaction(function () use (
            $subscription, $plan, $periodStart, $periodEnd, $periodKey, $allowWhenCancellationResumed,
        ): array {
            $lockedSubscription = Subscription::withoutGlobalScopes()
                ->whereKey($subscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Revalidate the subscription after acquiring its row lock. The
            // preflight check above may have raced a cancellation or plan change.
            if ($lockedSubscription->status !== Subscription::STATUS_ACTIVE
                || $lockedSubscription->payment_provider !== 'vandar'
                || ! hash_equals(
                    (string) $subscription->provider_subscription_id,
                    (string) $lockedSubscription->provider_subscription_id,
                )
                || (int) $lockedSubscription->plan_id !== (int) $plan->getKey()
                || $lockedSubscription->ends_at === null
                || ! $lockedSubscription->ends_at->equalTo($periodStart)
                || $lockedSubscription->ends_at->isPast()
                || ($lockedSubscription->cancel_at_period_end && ! $allowWhenCancellationResumed)) {
                return [null, ''];
            }

            $latestAttempt = Payment::query()
                ->where('tenant_id', $lockedSubscription->tenant_id)
                ->where('subscription_id', $lockedSubscription->getKey())
                ->where(function ($query) use ($periodKey): void {
                    $query->where('billing_period_key', $periodKey)
                        ->orWhere('billing_period_key', 'like', $periodKey.':attempt:%');
                })
                ->orderByDesc('billing_attempt')
                ->lockForUpdate()
                ->first();

            if ($latestAttempt !== null
                && ! in_array($latestAttempt->status, ['canceled', 'failed', 'expired'], true)) {
                return [
                    $latestAttempt,
                    (string) ($latestAttempt->tax_snapshot['vandar_track_id'] ?? ''),
                ];
            }

            $attempt = $latestAttempt === null ? 1 : ((int) $latestAttempt->billing_attempt + 1);
            $attemptKey = $attempt === 1 ? $periodKey : $periodKey.':attempt:'.$attempt;
            $trackId = 'lenya-renewal-'.$lockedSubscription->getKey().'-'.$periodStart->format('Ymd').'-a'.$attempt;

            $payment = Payment::query()->create([
                'tenant_id' => $lockedSubscription->tenant_id,
                'subscription_id' => $lockedSubscription->getKey(),
                'plan_id' => $plan->getKey(),
                'provider' => 'vandar',
                'provider_subscription_id' => $lockedSubscription->provider_subscription_id,
                'billing_period_key' => $attemptKey,
                'billing_attempt' => $attempt,
                'status' => 'pending',
                'amount' => (int) $plan->price_amount,
                'currency' => 'IRR',
                'billing_interval' => $plan->billing_interval,
                'tax_snapshot' => [
                    'vandar_flow' => 'direct_debit_renewal',
                    'billing_period_base_key' => $periodKey,
                    'billing_attempt' => $attempt,
                    'period_start' => $periodStart->toIso8601String(),
                    'period_end' => $periodEnd->toIso8601String(),
                    'vandar_track_id' => $trackId,
                ],
            ]);

            return [$payment, $trackId];
        }, attempts: 1);

        if ($payment === null) {
            return null;
        }

        if ($payment->status === 'paid' || filled($payment->provider_withdrawal_id)) {
            return $payment;
        }

        if ($trackId === '') {
            throw ValidationException::withMessages([
                'subscription' => 'شناسه پیگیری برداشت خودکار موجود نیست؛ از ایجاد درخواست جدید جلوگیری شد.',
            ]);
        }

        if ($payment->provider_withdrawal_id !== null) {
            return $payment;
        }

        $withdrawal = $this->directDebit->showWithdrawalByTrackId($trackId)
            ?? $this->directDebit->createWithdrawal(
                $subscription->provider_subscription_id,
                (int) $plan->price_amount,
                $trackId,
                route('payments.vandar.withdrawal.notify', absolute: true),
                instant: false,
                withdrawalDate: $periodStart->toDateString(),
                maxRetryCount: 3,
            );

        if (! is_string($withdrawal['id'] ?? null)
            || ! hash_equals((string) $subscription->provider_subscription_id, (string) ($withdrawal['authorization_id'] ?? ''))
            || ! hash_equals($trackId, (string) ($withdrawal['track_id'] ?? ''))
            || (int) ($withdrawal['amount'] ?? 0) !== (int) $plan->price_amount) {
            throw ValidationException::withMessages([
                'subscription' => 'اطلاعات برداشت برگشتی با مجوز، مبلغ یا شناسه پیگیری مطابقت ندارد.',
            ]);
        }

        // Persist the provider reference only after re-locking both rows.
        // If cancellation won the race while the provider request was in flight,
        // keep a durable cancel marker and immediately cancel the remote withdrawal.
        $cancelRequested = DB::transaction(function () use (
            $subscription,
            $payment,
            $withdrawal,
            $periodStart,
            $allowWhenCancellationResumed,
        ): bool {
            $lockedSubscription = Subscription::withoutGlobalScopes()
                ->whereKey($subscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $lockedPayment = Payment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $snapshot = $lockedPayment->tax_snapshot ?? [];
            $subscriptionStillEligible = $lockedSubscription->status === Subscription::STATUS_ACTIVE
                && $lockedSubscription->payment_provider === 'vandar'
                && hash_equals(
                    (string) $subscription->provider_subscription_id,
                    (string) $lockedSubscription->provider_subscription_id,
                )
                && (int) $lockedSubscription->plan_id === (int) $lockedPayment->plan_id
                && $lockedSubscription->ends_at !== null
                && $lockedSubscription->ends_at->equalTo($periodStart)
                && ! ($lockedSubscription->cancel_at_period_end && ! $allowWhenCancellationResumed);

            $mustCancel = ($snapshot['vandar_cancel_requested'] ?? false) === true
                || $lockedPayment->status === 'canceled'
                || ! $subscriptionStillEligible;

            if (in_array($lockedPayment->status, ['pending', 'gateway_unknown'], true)) {
                $lockedPayment->forceFill([
                    'provider_withdrawal_id' => $withdrawal['id'],
                    'tax_snapshot' => $mustCancel
                        ? [
                            ...$snapshot,
                            'vandar_cancel_requested' => true,
                            'vandar_cancel_requested_at' => $snapshot['vandar_cancel_requested_at'] ?? now()->toIso8601String(),
                        ]
                        : $snapshot,
                ])->save();
            } elseif ($lockedPayment->status === 'canceled') {
                $lockedPayment->forceFill([
                    'tax_snapshot' => [
                        ...$snapshot,
                        'vandar_cancel_requested' => true,
                        'vandar_cancel_requested_at' => $snapshot['vandar_cancel_requested_at'] ?? now()->toIso8601String(),
                    ],
                ])->save();
            } else {
                return false;
            }

            return $mustCancel;
        }, attempts: 1);

        if ($cancelRequested) {
            $this->directDebit->cancelWithdrawal((string) $withdrawal['id']);
            $this->finalizeCanceledRenewalWithdrawal((int) $payment->getKey(), (string) $withdrawal['id'], (int) $subscription->tenant_id);

            return $payment->fresh();
        }

        return $payment->fresh();
    }

    public function cancelScheduledRenewal(Subscription $subscription): void
    {
        $pending = DB::transaction(function () use ($subscription): array {
            $payments = Payment::query()
                ->where('tenant_id', $subscription->tenant_id)
                ->where('subscription_id', $subscription->getKey())
                ->where('provider', 'vandar')
                ->whereNotNull('billing_period_key')
                ->whereIn('status', ['pending', 'gateway_unknown'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $marked = [];

            foreach ($payments as $payment) {
                $snapshot = $payment->tax_snapshot ?? [];
                unset($snapshot['vandar_cancel_track_not_found_at']);
                $snapshot['vandar_cancel_requested'] = true;
                $snapshot['vandar_cancel_requested_at'] = now()->toIso8601String();
                $payment->forceFill(['tax_snapshot' => $snapshot])->save();

                $marked[] = [
                    'payment_id' => (int) $payment->getKey(),
                    'withdrawal_id' => filled($payment->provider_withdrawal_id)
                        ? (string) $payment->provider_withdrawal_id
                        : null,
                ];
            }

            return $marked;
        }, attempts: 1);

        foreach ($pending as $item) {
            if ($item['withdrawal_id'] === null) {
                // The provider request may still be in flight. Its completion
                // path observes the durable marker and cancels the returned ID.
                continue;
            }

            $this->directDebit->cancelWithdrawal($item['withdrawal_id']);
            $this->finalizeCanceledRenewalWithdrawal($item['payment_id'], $item['withdrawal_id'], (int) $subscription->tenant_id);
        }
    }

    private function finalizeCanceledRenewalWithdrawal(int $paymentId, ?string $withdrawalId, int $tenantId): void
    {
        DB::transaction(function () use ($paymentId, $withdrawalId, $tenantId): void {
            $payment = Payment::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($paymentId)
                ->lockForUpdate()
                ->first();

            if ($payment === null || ! in_array($payment->status, ['pending', 'gateway_unknown', 'canceled'], true)) {
                return;
            }

            $snapshot = $payment->tax_snapshot ?? [];
            $cancelledTrackId = $snapshot['vandar_track_id'] ?? null;
            unset(
                $snapshot['vandar_cancel_requested'],
                $snapshot['vandar_cancel_requested_at'],
                $snapshot['vandar_cancel_track_not_found_at'],
            );
            $snapshot['vandar_withdrawal_status'] = 'CANCELED';
            $snapshot['vandar_cancelled_withdrawal_id'] = $withdrawalId
                ?? ($snapshot['vandar_cancelled_withdrawal_id'] ?? null);
            $snapshot['vandar_cancelled_track_id'] = $cancelledTrackId;
            $snapshot['vandar_track_id'] = null;

            $payment->forceFill([
                'status' => 'canceled',
                'provider_withdrawal_id' => null,
                'tax_snapshot' => $snapshot,
            ])->save();
        }, attempts: 1);
    }

    public function reconcilePendingWithdrawals(int $chunkSize = 100): int
    {
        $processed = 0;

        Payment::query()
            ->where('provider', 'vandar')
            ->whereIn('status', ['pending', 'gateway_unknown', 'canceled'])
            ->orderBy('id')
            ->chunkById(max(1, min(500, $chunkSize)), function ($payments) use (&$processed): void {
                foreach ($payments as $payment) {
                    try {
                        $snapshot = $payment->tax_snapshot ?? [];
                        if ($payment->status === 'canceled'
                            && ($snapshot['vandar_cancel_requested'] ?? false) !== true) {
                            continue;
                        }

                        if (($snapshot['vandar_cancel_requested'] ?? false) === true) {
                            $withdrawalId = filled($payment->provider_withdrawal_id)
                                ? (string) $payment->provider_withdrawal_id
                                : null;
                            $requestedAt = $snapshot['vandar_cancel_requested_at'] ?? null;
                            $requestIsStale = false;

                            if (is_string($requestedAt) && $requestedAt !== '') {
                                try {
                                    $requestIsStale = Carbon::parse($requestedAt)->lessThanOrEqualTo(now()->subMinutes(30));
                                } catch (\Throwable) {
                                    $requestIsStale = true;
                                }
                            }

                            if ($withdrawalId !== null) {
                                $this->directDebit->cancelWithdrawal($withdrawalId);
                                $this->finalizeCanceledRenewalWithdrawal((int) $payment->getKey(), $withdrawalId, (int) $payment->tenant_id);
                                $processed++;
                                continue;
                            }

                            if ($requestIsStale) {
                                $trackId = $snapshot['vandar_track_id'] ?? null;

                                if (! is_string($trackId) || $trackId === '') {
                                    throw ValidationException::withMessages([
                                        'payment' => 'شناسه پیگیری برداشت برای بازیابی لغو موجود نیست.',
                                    ]);
                                }

                                // A provider timeout may have created the withdrawal
                                // even though its ID never reached our database.
                                // Recover it by the stable track ID before deciding
                                // that no remote withdrawal exists.
                                $remoteWithdrawal = $this->directDebit->showWithdrawalByTrackId($trackId);

                                if ($remoteWithdrawal !== null) {
                                    $remoteId = $remoteWithdrawal['id'] ?? null;
                                    if (! is_string($remoteId)
                                        || ! hash_equals(
                                            (string) $payment->provider_subscription_id,
                                            (string) ($remoteWithdrawal['authorization_id'] ?? ''),
                                        )
                                        || ! hash_equals($trackId, (string) ($remoteWithdrawal['track_id'] ?? ''))
                                        || (int) ($remoteWithdrawal['amount'] ?? 0) !== (int) $payment->amount) {
                                        throw ValidationException::withMessages([
                                            'payment' => 'برداشت بازیابی‌شده با مجوز، مبلغ یا شناسه پیگیری این تمدید مطابقت ندارد.',
                                        ]);
                                    }

                                    $this->directDebit->cancelWithdrawal($remoteId);
                                    $this->finalizeCanceledRenewalWithdrawal((int) $payment->getKey(), $remoteId, (int) $payment->tenant_id);
                                    $processed++;

                                    continue;
                                }

                                // One 404 is not sufficient proof that an in-flight
                                // provider request did not create a withdrawal.
                                // Require a second independent not-found lookup
                                // after a grace period before finalizing locally.
                                $notFoundAt = $snapshot['vandar_cancel_track_not_found_at'] ?? null;
                                $confirmedAbsent = false;

                                if (is_string($notFoundAt) && $notFoundAt !== '') {
                                    try {
                                        $confirmedAbsent = Carbon::parse($notFoundAt)
                                            ->lessThanOrEqualTo(now()->subMinutes(15));
                                    } catch (\Throwable) {
                                        $confirmedAbsent = false;
                                    }
                                }

                                if (! $confirmedAbsent) {
                                    $snapshot['vandar_cancel_track_not_found_at'] = now()->toIso8601String();
                                    DB::table('payments')
                                        ->where('tenant_id', $payment->tenant_id)
                                        ->where('id', $payment->getKey())
                                        ->whereIn('status', ['pending', 'gateway_unknown', 'canceled'])
                                        ->update([
                                            'tax_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                                            'updated_at' => now(),
                                        ]);

                                    continue;
                                }

                                $this->finalizeCanceledRenewalWithdrawal((int) $payment->getKey(), null, (int) $payment->tenant_id);
                                $processed++;

                                continue;
                            }

                            // Give an in-flight provider request time to return its
                            // withdrawal ID; the request path will cancel it then.
                            continue;
                        }

                        if (filled($payment->provider_withdrawal_id)
                            && filled($payment->provider_subscription_id)) {
                            $this->reconcileWithdrawal(
                                $payment->provider_withdrawal_id,
                                $payment->provider_subscription_id,
                            );
                            $processed++;

                            continue;
                        }

                        $flow = $payment->tax_snapshot['vandar_flow'] ?? null;

                        if ($flow === 'direct_debit_initial'
                            && filled($payment->provider_checkout_id)
                            && filled($payment->provider_subscription_id)) {
                            $this->completeAuthorization(
                                $payment->provider_checkout_id,
                                'SUCCEED',
                                $payment->provider_subscription_id,
                            );
                            $processed++;

                            continue;
                        }

                        if ($flow === 'direct_debit_renewal' && filled($payment->subscription_id)) {
                            $subscription = Subscription::withoutGlobalScopes()
                                ->where('tenant_id', $payment->tenant_id)
                                ->whereKey($payment->subscription_id)
                                ->first();

                            if ($subscription !== null) {
                                $this->scheduleNextRenewal($subscription);
                                $processed++;
                            }
                        }
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            });

        return $processed;
    }

    public function revokeExpiredMandates(int $chunkSize = 100): int
    {
        if (config('services.vandar.direct_debit_enabled') !== true) {
            return 0;
        }

        $processed = 0;

        Subscription::withoutGlobalScopes()
            ->where('status', Subscription::STATUS_CANCELED)
            ->where('payment_provider', 'vandar')
            ->whereNotNull('provider_subscription_id')
            ->orderBy('id')
            ->chunkById(max(1, min(500, $chunkSize)), function ($subscriptions) use (&$processed): void {
                foreach ($subscriptions as $subscription) {
                    try {
                        $this->directDebit->revokeAuthorization($subscription->provider_subscription_id);

                        $authorizationId = (string) $subscription->provider_subscription_id;

                        DB::transaction(function () use ($subscription, $authorizationId): void {
                            $lockedSubscription = Subscription::withoutGlobalScopes()
                                ->where('tenant_id', $subscription->tenant_id)
                                ->whereKey($subscription->getKey())
                                ->lockForUpdate()
                                ->first();

                            if ($lockedSubscription === null
                                || $lockedSubscription->provider_subscription_id !== $authorizationId) {
                                return;
                            }

                            app(ApplySubscriptionProviderTransition::class)->execute(
                                $lockedSubscription,
                                ['provider_subscription_id' => null],
                                'provider_mandate_revoked',
                                [
                                    'provider' => 'vandar',
                                    'authorization_id' => $authorizationId,
                                ],
                            );
                        });

                        $processed++;
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            });

        return $processed;
    }

    public function revokeMandate(Subscription $subscription): void
    {
        if ($subscription->payment_provider === 'vandar'
            && filled($subscription->provider_subscription_id)) {
            $this->directDebit->revokeAuthorization($subscription->provider_subscription_id);
        }
    }
}
