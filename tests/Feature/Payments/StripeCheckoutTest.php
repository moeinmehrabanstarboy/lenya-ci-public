<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Auth\Access\AuthorizationException;
use App\Models\User;
use App\Services\Payments\StripeCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StripeCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.stripe.checkout_enabled' => true]);
    }

    public function test_checkout_uses_configured_plan_price_and_a_stable_provider_idempotency_key(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'price_amount' => 3800000,
            'price_currency' => 'IRR',
            'billing_interval' => 'month',
            'stripe_price_id' => 'price_test_business',
            'tax_inclusive' => false,
            'is_published' => true,
        ])->save();

        Http::fake([
            'api.stripe.com/v1/prices/price_test_business' => Http::response([
                'id' => 'price_test_business',
                'active' => true,
                'type' => 'recurring',
                'currency' => 'eur',
                'unit_amount' => 1299,
                'tax_behavior' => 'exclusive',
                'recurring' => ['interval' => 'month', 'interval_count' => 1],
            ], 200),
            'api.stripe.com/v1/checkout/sessions/cs_test_checkout' => Http::response([
                'id' => 'cs_test_checkout',
                'status' => 'open',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_checkout',
            ], 200),
            'api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_checkout',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_checkout',
            ], 200),
        ]);

        $service = app(StripeCheckoutService::class);
        $url = $service->create($tenant, $plan, $user, $user->email);
        $retryUrl = $service->create($tenant, $plan, $user, $user->email);
        $payment = Payment::query()->sole();

        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_checkout', $url);
        $this->assertSame($url, $retryUrl);
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame('cs_test_checkout', $payment->provider_checkout_id);
        $this->assertSame(1299, $payment->amount);
        $this->assertSame('EUR', $payment->currency);
        $this->assertSame('price_test_business', $payment->tax_snapshot['stripe_price_id']);
        $this->assertSame(3800000, $payment->tax_snapshot['local_plan_amount']);
        $this->assertSame('IRR', $payment->tax_snapshot['local_plan_currency']);
        $this->assertSame('pending', $payment->status);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v1/prices/price_test_business');
        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request->hasHeader('Idempotency-Key', 'lenya-checkout-payment-'.$payment->getKey())
            && $request['line_items[0][price]'] === 'price_test_business'
            && $request['automatic_tax[enabled]'] === 'true');
    }

    public function test_inactive_or_wrong_interval_stripe_price_is_rejected_before_a_payment_is_created(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);

        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Billing tenant',
            'created_by' => $user->getKey(),
        ]);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'price_amount' => 3800000,
            'price_currency' => 'IRR',
            'billing_interval' => 'month',
            'stripe_price_id' => 'price_test_yearly',
            'is_published' => true,
        ])->save();

        Http::fake([
            'api.stripe.com/v1/prices/price_test_yearly' => Http::response([
                'id' => 'price_test_yearly',
                'active' => true,
                'type' => 'recurring',
                'currency' => 'eur',
                'unit_amount' => 1299,
                'tax_behavior' => 'exclusive',
                'recurring' => ['interval' => 'year', 'interval_count' => 1],
            ], 200),
        ]);

        try {
            app(StripeCheckoutService::class)->create($tenant, $plan, $user, $user->email, 'month');
            $this->fail('A yearly Stripe Price must not be used for monthly checkout.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('payments', 0);
            Http::assertNotSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v1/checkout/sessions');
        }
    }

    public function test_unpublished_legacy_plan_cannot_create_a_new_stripe_checkout(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);

        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Billing tenant',
            'created_by' => $user->getKey(),
        ]);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'stripe_price_id' => 'price_test_business',
            'is_published' => false,
        ])->save();

        Http::preventStrayRequests();

        try {
            app(StripeCheckoutService::class)->create($tenant, $plan, $user, $user->email);
            $this->fail('An unpublished plan must not create a Stripe checkout.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('payments', 0);
            Http::assertNothingSent();
        }
    }

    public function test_stripe_checkout_is_disabled_until_the_owner_approves_provider_activation(): void
    {
        config([
            'services.stripe.checkout_enabled' => false,
            'services.stripe.secret' => 'sk_test_fake',
        ]);

        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Billing tenant',
            'created_by' => $user->getKey(),
        ]);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill(['stripe_price_id' => 'price_test_business', 'is_published' => true])->save();

        Http::preventStrayRequests();

        $this->expectException(ValidationException::class);
        app(StripeCheckoutService::class)->create($tenant, $plan, $user, $user->email);
    }
    public function test_stripe_checkout_service_rejects_disabled_and_inactive_tenant_owners(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        Http::preventStrayRequests();

        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => now()]);

        try {
            app(StripeCheckoutService::class)->create($tenant, $plan, $user, $user->email);
            $this->fail('A disabled account must not create a Stripe checkout.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('payments', 0);
        }

        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => null]);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(StripeCheckoutService::class)->create($tenant, $plan, $user, $user->email);
            $this->fail('An inactive Tenant owner membership must not create a Stripe checkout.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('payments', 0);
        }

        Http::assertNothingSent();
    }

}
