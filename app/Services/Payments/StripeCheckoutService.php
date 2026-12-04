<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class StripeCheckoutService
{
    public function create(Tenant $tenant, Plan $plan, string $email): string
    {
        $secret = (string) config('services.stripe.secret');
        $priceId = (string) $plan->stripe_price_id;

        if ($secret === '' || $priceId === '' || $plan->price_amount === null || (int) $plan->price_amount <= 0 || $plan->is_active === false) {
            throw ValidationException::withMessages([
                'payment' => 'پرداخت این پلن هنوز پیکربندی نشده است.',
            ]);
        }

        if (in_array($plan->billing_interval, ['month', 'year'], true) === false) {
            throw ValidationException::withMessages([
                'payment' => 'دوره پرداخت پلن معتبر نیست.',
            ]);
        }

        $payment = Payment::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('plan_id', $plan->getKey())
            ->where('provider', 'stripe')
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subHours(23))
            ->latest('id')
            ->first();

        try {
            if ($payment?->provider_checkout_id) {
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
                $payment = null;
            }

            $payment ??= Payment::query()->create([
                'tenant_id' => $tenant->getKey(),
                'plan_id' => $plan->getKey(),
                'provider' => 'stripe',
                'status' => 'pending',
                'amount' => $plan->price_amount,
                'currency' => strtoupper($plan->price_currency),
                'billing_interval' => $plan->billing_interval,
                'tax_snapshot' => [
                    'tax_inclusive' => (bool) $plan->tax_inclusive,
                    'tax_calculation' => 'stripe_automatic_tax',
                ],
            ]);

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
            report($exception);

            throw ValidationException::withMessages([
                'payment' => 'ارتباط با درگاه برقرار نشد؛ می‌توانید بدون ایجاد پرداخت تکراری دوباره تلاش کنید.',
            ]);
        }

        if ($response->successful() === false || is_string($response->json('url')) === false) {
            $payment->forceFill(['status' => 'failed'])->save();

            report(new \RuntimeException('Stripe Checkout session creation failed: '.$response->status()));

            throw ValidationException::withMessages([
                'payment' => 'در حال حاضر امکان ایجاد پرداخت وجود ندارد.',
            ]);
        }

        $payment->forceFill([
            'provider_checkout_id' => $response->json('id'),
        ])->save();

        return $response->json('url');
    }
}
