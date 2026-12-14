<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class StripeCheckoutService
{
    public function create(Tenant $tenant, Plan $plan, string $email, string $billingInterval = 'month'): string
    {
        $secret = (string) config('services.stripe.secret');
        $priceId = (string) ($billingInterval === 'year' ? $plan->stripe_yearly_price_id : $plan->stripe_price_id);

        if (config('services.stripe.checkout_enabled') !== true
            || $secret === '' || $priceId === '' || $plan->is_active !== true || $plan->is_published !== true
            || in_array($billingInterval, ['month', 'year'], true) === false) {
            throw ValidationException::withMessages([
                'payment' => 'پرداخت این پلن یا دوره انتخاب‌شده در Stripe پیکربندی نشده است.',
            ]);
        }

        try {
            $priceResponse = Http::withToken($secret)
                ->acceptJson()
                ->timeout(10)
                ->get('https://api.stripe.com/v1/prices/'.rawurlencode($priceId));
        } catch (ConnectionException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'payment' => 'قیمت Stripe قابل استعلام نیست؛ هیچ پرداخت جدیدی ایجاد نشد.',
            ]);
        }

        $stripePrice = $priceResponse->json();
        $amount = $stripePrice['unit_amount'] ?? null;
        $currency = strtoupper((string) ($stripePrice['currency'] ?? ''));
        $recurringInterval = $stripePrice['recurring']['interval'] ?? null;
        $recurringIntervalCount = (int) ($stripePrice['recurring']['interval_count'] ?? 0);
        $taxBehavior = $stripePrice['tax_behavior'] ?? null;

        if ($priceResponse->successful() === false
            || ($stripePrice['id'] ?? null) !== $priceId
            || ($stripePrice['active'] ?? false) !== true
            || ($stripePrice['type'] ?? null) !== 'recurring'
            || $recurringInterval !== $billingInterval
            || $recurringIntervalCount !== 1
            || ! in_array($taxBehavior, ['inclusive', 'exclusive'], true)
            || filter_var($amount, FILTER_VALIDATE_INT) === false
            || (int) $amount < 1
            || preg_match('/^[A-Z]{3}$/', $currency) !== 1
            || $currency === 'IRR') {
            report(new \RuntimeException('Stripe recurring Price is invalid or does not match the requested billing interval.'));

            throw ValidationException::withMessages([
                'payment' => 'Price ثبت‌شده در Stripe فعال نیست یا ارز و دوره آن با درخواست خرید مطابقت ندارد.',
            ]);
        }

        $priceAmount = (int) $amount;

        $payment = DB::transaction(function () use (
            $tenant,
            $plan,
            $billingInterval,
            $priceId,
            $priceAmount,
            $currency,
            $taxBehavior,
        ): Payment {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->getKey());

            $pending = Payment::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('status', ['pending', 'gateway_unknown', 'refund_pending'])
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($pending !== null) {
                if ($pending->provider !== 'stripe'
                    || (int) $pending->plan_id !== (int) $plan->getKey()
                    || $pending->billing_interval !== $billingInterval
                    || (int) $pending->amount !== $priceAmount
                    || strtoupper((string) $pending->currency) !== $currency
                    || ($pending->tax_snapshot['stripe_price_id'] ?? null) !== $priceId
                    || $pending->created_at?->lessThan(now()->subHours(24))) {
                    throw ValidationException::withMessages([
                        'payment' => 'یک پرداخت یا بازپرداخت قبلی برای این فضای کار هنوز تعیین تکلیف نشده است؛ ابتدا همان درخواست را تکمیل یا بررسی کنید.',
                    ]);
                }

                return $pending;
            }

            return Payment::query()->create([
                'tenant_id' => $tenant->getKey(),
                'plan_id' => $plan->getKey(),
                'provider' => 'stripe',
                'status' => 'pending',
                'amount' => $priceAmount,
                'currency' => $currency,
                'billing_interval' => $billingInterval,
                'tax_snapshot' => [
                    'local_plan_amount' => $billingInterval === 'year'
                        ? $plan->yearly_price_amount
                        : $plan->price_amount,
                    'local_plan_currency' => strtoupper((string) $plan->price_currency),
                    'stripe_price_id' => $priceId,
                    'stripe_price_amount' => $priceAmount,
                    'stripe_price_currency' => $currency,
                    'stripe_tax_behavior' => $taxBehavior,
                    'stripe_tax_calculation' => 'automatic_tax',
                ],
            ]);
        }, attempts: 1);

        try {
            if (filled($payment->provider_checkout_id)) {
                $existingSession = Http::withToken($secret)
                    ->acceptJson()
                    ->timeout(10)
                    ->get('https://api.stripe.com/v1/checkout/sessions/'.rawurlencode($payment->provider_checkout_id));

                if ($existingSession->successful() === false) {
                    throw ValidationException::withMessages([
                        'payment' => 'وضعیت پرداخت قبلی قابل بررسی نیست؛ از ایجاد پرداخت جدید خودداری شد.',
                    ]);
                }

                if ($existingSession->json('status') === 'open' && is_string($existingSession->json('url'))) {
                    return $existingSession->json('url');
                }

                if ($existingSession->json('status') !== 'expired') {
                    throw ValidationException::withMessages([
                        'payment' => 'پرداخت قبلی در حال تکمیل یا بررسی است.',
                    ]);
                }

                $payment->forceFill(['status' => 'expired'])->save();

                return $this->create($tenant, $plan, $email, $billingInterval);
            }

            $response = Http::asForm()
                ->withToken($secret)
                ->withHeaders(['Idempotency-Key' => 'lenya-checkout-payment-'.$payment->getKey()])
                ->acceptJson()
                ->timeout(15)
                ->post('https://api.stripe.com/v1/checkout/sessions', [
                    'mode' => 'subscription',
                    'success_url' => route('payments.success').'?session_id={CHECKOUT_SESSION_ID}',
                    'cancel_url' => route('plans.index', absolute: true),
                    'customer_email' => $email,
                    'billing_address_collection' => 'required',
                    'client_reference_id' => (string) $payment->getKey(),
                    'line_items[0][price]' => $priceId,
                    'line_items[0][quantity]' => 1,
                    'metadata[payment_id]' => (string) $payment->getKey(),
                    'metadata[tenant_id]' => (string) $tenant->getKey(),
                    'metadata[plan_id]' => (string) $plan->getKey(),
                    'subscription_data[metadata][payment_id]' => (string) $payment->getKey(),
                    'subscription_data[metadata][tenant_id]' => (string) $tenant->getKey(),
                    'subscription_data[metadata][plan_id]' => (string) $plan->getKey(),
                    'automatic_tax[enabled]' => 'true',
                ]);
        } catch (ConnectionException $exception) {
            $payment->forceFill(['status' => 'gateway_unknown'])->save();
            report($exception);

            throw ValidationException::withMessages([
                'payment' => 'پاسخ Stripe دریافت نشد؛ برای جلوگیری از پرداخت تکراری، تلاش بعدی با همان شناسه یکتا انجام می‌شود.',
            ]);
        }

        if ($response->successful() === false || ! is_string($response->json('url'))
            || ! is_string($response->json('id'))) {
            $payment->forceFill([
                'status' => $response->serverError() ? 'gateway_unknown' : 'failed',
            ])->save();

            report(new \RuntimeException('Stripe Checkout session creation failed: '.$response->status()));

            throw ValidationException::withMessages([
                'payment' => 'در حال حاضر امکان ایجاد پرداخت وجود ندارد.',
            ]);
        }

        $payment->forceFill([
            'provider_checkout_id' => $response->json('id'),
            'status' => 'pending',
        ])->save();

        return $response->json('url');
    }
}
