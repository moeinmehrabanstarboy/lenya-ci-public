<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\Subscriptions\ApplySubscriptionProviderTransition;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VandarCheckoutService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {}

    public function create(
        Tenant $tenant,
        Plan $plan,
        User $actor,
        ?string $mobile = null,
        ?string $billingInterval = null,
    ): string {
        $this->assertActiveTenantOwner($tenant, $actor);

        $apiKey = (string) config('services.vandar.api_key');
        $billingInterval ??= $plan->billing_interval;
        $amount = $billingInterval === 'year'
            ? (int) $plan->yearly_price_amount
            : (int) $plan->price_amount;

        if (config('services.vandar.checkout_enabled') !== true
            || $apiKey === '' || config('services.vandar.tax_policy_confirmed') !== true
            || $plan->is_active !== true || $plan->is_published !== true || $amount < 1000
            || strtoupper((string) $plan->price_currency) !== 'IRR'
            || in_array($billingInterval, ['month', 'year'], true) === false) {
            throw ValidationException::withMessages([
                'payment' => 'قیمت ریالی یا تنظیمات درگاه این پلن معتبر و کامل نیست.',
            ]);
        }

        return DB::transaction(function () use ($tenant, $plan, $actor, $mobile, $apiKey, $amount, $billingInterval): string {
            $this->assertActiveTenantOwner($tenant, $actor, true);
            Tenant::query()->lockForUpdate()->findOrFail($tenant->getKey());

            $openPayment = Payment::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('status', ['pending', 'gateway_unknown', 'refund_pending'])
                ->lockForUpdate()
                ->first();

            if ($openPayment !== null) {
                if ($openPayment->provider === 'vandar'
                    && $openPayment->status === 'pending'
                    && ($openPayment->tax_snapshot['vandar_flow'] ?? null) === 'ipg'
                    && $openPayment->created_at?->greaterThanOrEqualTo(now()->subMinutes(20))
                    && filled($openPayment->provider_checkout_id)
                    && (int) $openPayment->plan_id === (int) $plan->getKey()
                    && $openPayment->billing_interval === $billingInterval
                    && (int) $openPayment->amount === $amount) {
                    return 'https://ipg.vandar.io/v3/'.rawurlencode($openPayment->provider_checkout_id);
                }

                throw ValidationException::withMessages([
                    'payment' => 'یک پرداخت یا بازپرداخت قبلی برای این فضای کار هنوز تعیین تکلیف نشده است؛ برای جلوگیری از تراکنش تکراری ابتدا وضعیت آن را بررسی کنید.',
                ]);
            }

            $payment = Payment::query()->create([
                'tenant_id' => $tenant->getKey(),
                'plan_id' => $plan->getKey(),
                'provider' => 'vandar',
                'status' => 'pending',
                'amount' => $amount,
                'currency' => 'IRR',
                'billing_interval' => $billingInterval,
                'tax_snapshot' => [
                    'country' => 'IR',
                    'currency_unit' => 'rial',
                    'vandar_flow' => 'ipg',
                    'tax_policy' => 'manual_configuration_required',
                ],
            ]);

            $callbackUrl = route('payments.vandar.callback', absolute: true);

            if (strlen($callbackUrl) >= 255) {
                $payment->forceFill(['status' => 'failed'])->save();

                throw ValidationException::withMessages([
                    'payment' => 'آدرس بازگشت درگاه بیش از حد مجاز است.',
                ]);
            }

            $payload = [
                'api_key' => $apiKey,
                'amount' => $amount,
                'callback_url' => $callbackUrl,
                'factorNumber' => (string) $payment->getKey(),
                'description' => Str::limit(
                    'Lenya plan '.$plan->code.' payment '.$payment->getKey(),
                    200,
                    '',
                ),
            ];

            if (is_string($mobile) && preg_match('/^09\d{9}$/', $mobile) === 1) {
                $payload['mobile_number'] = $mobile;
            }

            try {
                $response = Http::asForm()
                    ->acceptJson()
                    ->timeout(15)
                    ->post('https://ipg.vandar.io/api/v3/send', $payload);
            } catch (ConnectionException $exception) {
                $payment->forceFill(['status' => 'gateway_unknown'])->save();
                report($exception);

                throw ValidationException::withMessages([
                    'payment' => 'پاسخ درگاه دریافت نشد؛ برای جلوگیری از پرداخت تکراری، وضعیت تراکنش باید بررسی شود.',
                ]);
            }

            $token = $response->json('token');

            if ($response->successful() === false || $response->json('status') !== 1
                || is_string($token) === false || $token === '') {
                $payment->forceFill(['status' => 'failed'])->save();
                report(new \RuntimeException('Vandar payment token request failed: '.$response->status()));

                throw ValidationException::withMessages([
                    'payment' => 'درگاه نتوانست درخواست پرداخت را ایجاد کند.',
                ]);
            }

            $payment->forceFill(['provider_checkout_id' => $token])->save();

            return 'https://ipg.vandar.io/v3/'.rawurlencode($token);
        }, attempts: 1);
    }

    /**
     * Reconcile abandoned Vandar IPG sessions using the same server-side
     * transaction and verification flow used by the browser return.
     *
     * @return array{checked:int,paid:int}
     */
    public function reconcilePendingPayments(int $chunkSize = 100): array
    {
        if (! filled(config('services.vandar.api_key'))) {
            return ['checked' => 0, 'paid' => 0];
        }

        $cutoff = now()->subMinutes(5);
        $checked = 0;
        $paid = 0;

        Payment::query()
            ->where('provider', 'vandar')
            ->where('status', 'pending')
            ->whereNotNull('provider_checkout_id')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(max(1, min(500, $chunkSize)), function ($payments) use (
                $cutoff,
                &$checked,
                &$paid,
            ): void {
                foreach ($payments as $candidate) {
                    if (($candidate->tax_snapshot['vandar_flow'] ?? null) !== 'ipg') {
                        continue;
                    }

                    $token = $this->claimPendingIpgPayment((int) $candidate->getKey(), $cutoff);
                    if ($token === null) {
                        continue;
                    }

                    $checked++;

                    try {
                        $payment = $this->complete($token);

                        if ($payment->status === 'paid') {
                            $paid++;
                        }
                    } catch (\Throwable $exception) {
                        // An unknown or not-yet-final Provider response must not
                        // be translated into failed. The same Payment remains
                        // pending and becomes eligible for another bounded check.
                        report($exception);
                    }
                }
            });

        return ['checked' => $checked, 'paid' => $paid];
    }

    private function claimPendingIpgPayment(int $paymentId, \DateTimeInterface $cutoff): ?string
    {
        return DB::transaction(function () use ($paymentId, $cutoff): ?string {
            $payment = Payment::query()
                ->whereKey($paymentId)
                ->lockForUpdate()
                ->first();

            if (! $payment
                || $payment->provider !== 'vandar'
                || $payment->status !== 'pending'
                || ! filled($payment->provider_checkout_id)
                || ($payment->tax_snapshot['vandar_flow'] ?? null) !== 'ipg'
                || $payment->created_at === null
                || $payment->created_at->greaterThan($cutoff)) {
                return null;
            }

            $snapshot = $payment->tax_snapshot ?? [];
            $lastAttempt = $snapshot['vandar_last_reconciliation_at'] ?? null;

            if (is_string($lastAttempt)) {
                try {
                    if (Carbon::parse($lastAttempt)->greaterThan($cutoff)) {
                        return null;
                    }
                } catch (\Throwable) {
                    // A malformed checkpoint must not lock the payment out of
                    // reconciliation forever; the row lock still serializes claims.
                }
            }

            $token = (string) $payment->provider_checkout_id;
            $attemptedAt = now();

            $payment->forceFill([
                'tax_snapshot' => [
                    ...$snapshot,
                    'vandar_last_reconciliation_at' => $attemptedAt->toIso8601String(),
                ],
            ])->save();

            PaymentEvent::query()->create([
                'tenant_id' => $payment->tenant_id,
                'payment_id' => $payment->getKey(),
                'event_type' => 'payment.reconciliation_started',
                'from_status' => 'pending',
                'to_status' => 'pending',
                'actor_user_id' => null,
                'metadata' => [
                    'provider' => 'vandar',
                    'flow' => 'ipg',
                    'source' => 'payments:vandar-reconcile',
                ],
                'created_at' => $attemptedAt,
            ]);

            return $token;
        }, attempts: 1);
    }

    public function complete(string $token): Payment
    {
        $apiKey = (string) config('services.vandar.api_key');

        if ($apiKey === '' || $token === '') {
            throw ValidationException::withMessages([
                'payment' => 'اطلاعات بازگشت درگاه معتبر نیست.',
            ]);
        }

        return DB::transaction(function () use ($token, $apiKey): Payment {
            $payment = Payment::query()
                ->where('provider', 'vandar')
                ->where('provider_checkout_id', $token)
                ->lockForUpdate()
                ->firstOrFail();

            if ($payment->status === 'paid') {
                return $payment;
            }

            if ($payment->status !== 'pending') {
                throw ValidationException::withMessages([
                    'payment' => 'این پرداخت در وضعیت قابل تأیید نیست.',
                ]);
            }

            $transactionResponse = Http::asForm()
                ->acceptJson()
                ->timeout(15)
                ->post('https://ipg.vandar.io/api/v3/transaction', [
                    'api_key' => $apiKey,
                    'token' => $token,
                ]);

            if ($transactionResponse->successful() === false
                || $transactionResponse->json('status') !== 1
                || ! in_array((int) $transactionResponse->json('code'), [1, 2], true)
                || (int) $transactionResponse->json('amount') !== (int) $payment->amount
                || (string) $transactionResponse->json('factorNumber') !== (string) $payment->getKey()) {
                throw ValidationException::withMessages([
                    'payment' => 'اطلاعات تراکنش با سفارش لنیا مطابقت ندارد.',
                ]);
            }

            $verifyResponse = Http::asForm()
                ->acceptJson()
                ->timeout(15)
                ->post('https://ipg.vandar.io/api/v3/verify', [
                    'api_key' => $apiKey,
                    'token' => $token,
                ]);

            $verifyStatus = (int) $verifyResponse->json('status', 0);
            $transactionCode = (int) $transactionResponse->json('code', 0);
            $alreadyVerified = $verifyStatus === 2 && $transactionCode === 2;
            $verifiedAmount = $verifyResponse->json(
                'realAmount',
                $verifyResponse->json('amount', $transactionResponse->json('amount')),
            );
            $verifiedFactor = $verifyResponse->json(
                'factorNumber',
                $transactionResponse->json('factorNumber'),
            );

            if (($verifyResponse->successful() === false && $alreadyVerified === false)
                || ($verifyStatus !== 1 && $alreadyVerified === false)
                || (int) $verifiedAmount !== (int) $payment->amount
                || (string) $verifiedFactor !== (string) $payment->getKey()) {
                throw ValidationException::withMessages([
                    'payment' => 'تأیید نهایی درگاه موفق نبود یا مبلغ پرداختی صحیح نیست.',
                ]);
            }

            $transactionId = (string) $verifyResponse->json(
                'transId',
                $transactionResponse->json('transId'),
            );

            if ($transactionId === '') {
                throw ValidationException::withMessages([
                    'payment' => 'شناسه نهایی تراکنش از درگاه دریافت نشد.',
                ]);
            }

            $subscription = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $payment->tenant_id)
                ->lockForUpdate()
                ->firstOrFail();

            app(ApplySubscriptionProviderTransition::class)->execute(
                $subscription,
                [
                    'plan_id' => $payment->plan_id,
                    'status' => Subscription::STATUS_ACTIVE,
                    'starts_at' => now(),
                    'ends_at' => now()->add($payment->billing_interval === 'year' ? '1 year' : '1 month'),
                    'cancel_at_period_end' => false,
                    'canceled_at' => null,
                ],
                'activated',
                [
                    'provider' => 'vandar',
                    'payment_id' => (int) $payment->getKey(),
                    'provider_transaction_id' => $transactionId,
                    'provider_checkout_id' => $payment->provider_checkout_id,
                ],
            );

            $payment->forceFill([
                'subscription_id' => $subscription->getKey(),
                'provider_payment_id' => $transactionId,
                'status' => 'paid',
                'paid_at' => now(),
                'invoice_number' => 'LEN-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                'tax_snapshot' => [
                    ...($payment->tax_snapshot ?? []),
                    'vandar_transaction_id' => $transactionId,
                    'vandar_tracking_code' => $verifyResponse->json('trackingCode'),
                    'vandar_reference_number' => $verifyResponse->json('refnumber'),
                ],
            ])->save();

            return $payment->fresh();
        }, attempts: 1);
    }
    private function assertActiveTenantOwner(Tenant $tenant, User $actor, bool $forUpdate = false): void
    {
        if ($this->currentTenant->id() !== (int) $tenant->getKey()) {
            throw new AuthorizationException('The active Tenant context does not match the checkout owner.');
        }

        $accountQuery = DB::table('users')->where('id', $actor->getKey());
        if ($forUpdate) {
            $accountQuery->lockForUpdate();
        }

        $account = $accountQuery->first(['disabled_at']);

        $membershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('role', 'owner')
            ->where('status', 'active');
        if ($forUpdate) {
            $membershipQuery->lockForUpdate();
        }

        if ($account === null || $account->disabled_at !== null || ! $membershipQuery->first(['user_id'])) {
            throw new AuthorizationException('An enabled active Tenant owner is required to create a Vandar checkout.');
        }
    }

}
