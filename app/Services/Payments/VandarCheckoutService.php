<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VandarCheckoutService
{
    public function create(
        Tenant $tenant,
        Plan $plan,
        ?string $mobile = null,
        ?string $billingInterval = null,
    ): string {
        $apiKey = (string) config('services.vandar.api_key');
        $billingInterval ??= $plan->billing_interval;
        $amount = $billingInterval === 'year'
            ? (int) $plan->yearly_price_amount
            : (int) $plan->price_amount;

        if ($apiKey === '' || config('services.vandar.tax_policy_confirmed') !== true
            || $plan->is_active !== true || $amount < 1000
            || strtoupper((string) $plan->price_currency) !== 'IRR'
            || in_array($billingInterval, ['month', 'year'], true) === false) {
            throw ValidationException::withMessages([
                'payment' => 'قیمت ریالی یا تنظیمات درگاه این پلن معتبر و کامل نیست.',
            ]);
        }

        return DB::transaction(function () use ($tenant, $plan, $mobile, $apiKey, $amount, $billingInterval): string {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->getKey());

            $pending = Payment::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('provider', 'vandar')
                ->where('status', 'pending')
                ->where('tax_snapshot->vandar_flow', 'ipg')
                ->lockForUpdate()
                ->first();

            if ($pending !== null) {
                if ($pending->created_at?->greaterThanOrEqualTo(now()->subMinutes(20))
                    && filled($pending->provider_checkout_id)
                    && (int) $pending->plan_id === (int) $plan->getKey()
                    && $pending->billing_interval === $billingInterval
                    && (int) $pending->amount === $amount) {
                    return 'https://ipg.vandar.io/v3/'.rawurlencode($pending->provider_checkout_id);
                }

                throw ValidationException::withMessages([
                    'payment' => 'یک پرداخت قبلی هنوز تعیین تکلیف نشده است؛ برای جلوگیری از برداشت تکراری، ابتدا وضعیت آن باید از پنل درگاه بررسی شود.',
                ]);
            }

            $unknownPayment = Payment::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('provider', 'vandar')
                ->where('status', 'gateway_unknown')
                ->where('tax_snapshot->vandar_flow', 'ipg')
                ->lockForUpdate()
                ->exists();

            if ($unknownPayment) {
                throw ValidationException::withMessages([
                    'payment' => 'وضعیت درخواست قبلی نامشخص است؛ پیش از ایجاد پرداخت جدید باید از پنل درگاه استعلام شود.',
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

    public function complete(string $token, bool $paymentStatusOk): Payment
    {
        $apiKey = (string) config('services.vandar.api_key');

        if ($apiKey === '' || $token === '') {
            throw ValidationException::withMessages([
                'payment' => 'اطلاعات بازگشت درگاه معتبر نیست.',
            ]);
        }

        return DB::transaction(function () use ($token, $paymentStatusOk, $apiKey): Payment {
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

            if ($paymentStatusOk === false) {
                $payment->forceFill(['status' => 'failed'])->save();

                return $payment;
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

            $subscription = \App\Models\Subscription::withoutGlobalScopes()
                ->where('tenant_id', $payment->tenant_id)
                ->lockForUpdate()
                ->firstOrFail();

            $subscription->forceFill([
                'plan_id' => $payment->plan_id,
                'status' => \App\Models\Subscription::STATUS_ACTIVE,
                'starts_at' => now(),
                'ends_at' => now()->add($payment->billing_interval === 'year' ? '1 year' : '1 month'),
                'cancel_at_period_end' => false,
                'canceled_at' => null,
            ])->save();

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
}
