<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VandarSubscriptionBillingService
{
    public function __construct(
        private readonly VandarDirectDebitService $directDebit,
    ) {}

    public function beginAuthorization(
        Tenant $tenant,
        Plan $plan,
        User $user,
        string $bankCode,
        string $mobile,
    ): string {
        if (config('services.vandar.tax_policy_confirmed') !== true
            || $plan->is_active !== true || (int) $plan->price_amount < 1
            || strtoupper((string) $plan->price_currency) !== 'IRR'
            || in_array($plan->billing_interval, ['month', 'year'], true) === false) {
            throw ValidationException::withMessages([
                'payment' => 'پلن انتخاب‌شده برای پرداخت خودکار معتبر نیست.',
            ]);
        }

        $payment = DB::transaction(function () use ($tenant, $plan): Payment {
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

            return Payment::query()->create([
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
                    'tax_policy' => 'manual_configuration_required',
                ],
            ]);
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

                $subscription = Subscription::withoutGlobalScopes()
                    ->where('tenant_id', $lockedPayment->tenant_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $snapshot = $lockedPayment->tax_snapshot ?? [];
                $isInitial = ($snapshot['vandar_flow'] ?? null) === 'direct_debit_initial';

                $periodStart = $isInitial
                    ? now()
                    : Carbon::parse($snapshot['period_start']);
                $periodEnd = $isInitial
                    ? $periodStart->copy()->add($lockedPayment->billing_interval === 'year' ? '1 year' : '1 month')
                    : Carbon::parse($snapshot['period_end']);

                $subscription->forceFill([
                    'plan_id' => $lockedPayment->plan_id,
                    'status' => Subscription::STATUS_ACTIVE,
                    'payment_provider' => 'vandar',
                    'provider_subscription_id' => $authorizationId,
                    'starts_at' => $isInitial ? $periodStart : $subscription->starts_at,
                    'ends_at' => $periodEnd,
                    'cancel_at_period_end' => $isInitial ? false : $subscription->cancel_at_period_end,
                    'canceled_at' => null,
                ])->save();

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

                Subscription::withoutGlobalScopes()
                    ->where('tenant_id', $lockedPayment->tenant_id)
                    ->where('payment_provider', 'vandar')
                    ->where('status', Subscription::STATUS_ACTIVE)
                    ->update(['status' => Subscription::STATUS_PAST_DUE]);

                return $lockedPayment->fresh();
            }

            if ($status === 'REFUND') {
                $lockedPayment->forceFill([
                    'status' => 'refunded',
                    'refunded_at' => now(),
                ])->save();

                Subscription::withoutGlobalScopes()
                    ->where('tenant_id', $lockedPayment->tenant_id)
                    ->where('payment_provider', 'vandar')
                    ->where('status', Subscription::STATUS_ACTIVE)
                    ->update(['status' => Subscription::STATUS_PAST_DUE]);

                return $lockedPayment->fresh();
            }

            return $lockedPayment;
        }, attempts: 1);

        if ($updated->status === 'paid') {
            $subscription = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $updated->tenant_id)
                ->first();

            if ($subscription !== null && $subscription->cancel_at_period_end === false) {
                $this->scheduleNextRenewal($subscription);
            }
        }

        return $updated;
    }

    public function scheduleNextRenewal(
        Subscription $subscription,
        bool $allowWhenCancellationResumed = false,
    ): ?Payment
    {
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
        $trackId = 'lenya-renewal-'.$subscription->getKey().'-'.$periodStart->format('Ymd');

        $payment = Payment::query()->firstOrCreate(
            ['billing_period_key' => $periodKey],
            [
                'tenant_id' => $subscription->tenant_id,
                'subscription_id' => $subscription->getKey(),
                'plan_id' => $plan->getKey(),
                'provider' => 'vandar',
                'provider_subscription_id' => $subscription->provider_subscription_id,
                'status' => 'pending',
                'amount' => (int) $plan->price_amount,
                'currency' => 'IRR',
                'billing_interval' => $plan->billing_interval,
                'tax_snapshot' => [
                    'vandar_flow' => 'direct_debit_renewal',
                    'period_start' => $periodStart->toIso8601String(),
                    'period_end' => $periodEnd->toIso8601String(),
                    'vandar_track_id' => $trackId,
                ],
            ],
        );

        if ($payment->status === 'canceled') {
            $trackId .= '-'.Str::lower(Str::random(8));
            $payment->forceFill([
                'status' => 'pending',
                'provider_withdrawal_id' => null,
                'tax_snapshot' => [
                    ...($payment->tax_snapshot ?? []),
                    'vandar_track_id' => $trackId,
                    'vandar_cancelled_withdrawal_id' => $payment->tax_snapshot['vandar_cancelled_withdrawal_id'] ?? null,
                ],
            ])->save();
        } else {
            $trackId = $payment->tax_snapshot['vandar_track_id'] ?? $trackId;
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

        $payment->forceFill([
            'provider_withdrawal_id' => $withdrawal['id'],
        ])->save();

        return $payment->fresh();
    }

    public function cancelScheduledRenewal(Subscription $subscription): void
    {
        $payment = Payment::query()
            ->where('subscription_id', $subscription->getKey())
            ->where('provider', 'vandar')
            ->whereNotNull('billing_period_key')
            ->whereNotNull('provider_withdrawal_id')
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        if ($payment === null) {
            return;
        }

        $withdrawalId = $payment->provider_withdrawal_id;
        $this->directDebit->cancelWithdrawal($withdrawalId);

        $payment->forceFill([
            'status' => 'canceled',
            'provider_withdrawal_id' => null,
            'tax_snapshot' => [
                ...($payment->tax_snapshot ?? []),
                'vandar_withdrawal_status' => 'CANCELED',
                'vandar_cancelled_withdrawal_id' => $withdrawalId,
                'vandar_track_id' => null,
            ],
        ])->save();
    }

    public function reconcilePendingWithdrawals(int $chunkSize = 100): int
    {
        $processed = 0;

        Payment::query()
            ->where('provider', 'vandar')
            ->where('status', 'pending')
            ->orderBy('id')
            ->chunkById(max(1, min(500, $chunkSize)), function ($payments) use (&$processed): void {
                foreach ($payments as $payment) {
                    try {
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
                                ->find($payment->subscription_id);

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

                        Subscription::withoutGlobalScopes()
                            ->whereKey($subscription->getKey())
                            ->where('provider_subscription_id', $subscription->provider_subscription_id)
                            ->update(['provider_subscription_id' => null]);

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
