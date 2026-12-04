<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Payments\StripeCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StripeCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_uses_configured_plan_price_and_a_stable_provider_idempotency_key(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);

        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Billing tenant',
            'created_by' => $user->getKey(),
        ]);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'price_amount' => 1299,
            'price_currency' => 'EUR',
            'billing_interval' => 'month',
            'stripe_price_id' => 'price_test_business',
            'tax_inclusive' => false,
        ])->save();

        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_checkout',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_checkout',
            ], 200),
        ]);

        $url = app(StripeCheckoutService::class)->create($tenant, $plan, $user->email);
        $payment = Payment::query()->sole();

        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_checkout', $url);
        $this->assertSame('cs_test_checkout', $payment->provider_checkout_id);
        $this->assertSame(1299, $payment->amount);
        $this->assertSame('EUR', $payment->currency);
        $this->assertSame('pending', $payment->status);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request->hasHeader('Idempotency-Key', 'lenya-checkout-payment-'.$payment->getKey())
            && $request['line_items[0][price]'] === 'price_test_business'
            && $request['automatic_tax[enabled]'] === 'true');
    }
}
