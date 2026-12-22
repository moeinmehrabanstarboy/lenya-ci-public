<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\VandarCheckoutService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VandarCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.vandar.checkout_enabled' => true]);
    }

    public function test_vandar_checkout_is_blocked_until_merchant_tax_policy_is_confirmed(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => false,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();

        $this->expectException(ValidationException::class);

        app(VandarCheckoutService::class)->create($tenant, $plan, $user, '09120000000');
    }

    public function test_retry_reuses_a_recent_pending_vandar_checkout_without_creating_another_payment(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();
        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_checkout_id' => 'vandar-existing-token',
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        $url = app(VandarCheckoutService::class)->create($tenant, $plan, $user, '09120000000');

        $this->assertSame('https://ipg.vandar.io/v3/vandar-existing-token', $url);
        $this->assertDatabaseCount('payments', 1);
        Http::assertNothingSent();
    }

    public function test_vandar_checkout_creates_iranian_rial_payment_and_redirect_url(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();

        Http::fake([
            'ipg.vandar.io/api/v3/send' => Http::response([
                'status' => 1,
                'token' => 'vandar-token-123',
            ], 200),
        ]);

        $url = app(VandarCheckoutService::class)->create(
            $tenant,
            $plan,
            $user,
            '09120000000',
        );

        $payment = Payment::query()->sole();

        $this->assertSame('https://ipg.vandar.io/v3/vandar-token-123', $url);
        $this->assertSame('vandar', $payment->provider);
        $this->assertSame('vandar-token-123', $payment->provider_checkout_id);
        $this->assertSame(1200000, $payment->amount);
        $this->assertSame('IRR', $payment->currency);
        $this->assertSame('pending', $payment->status);
        $this->assertSame('ipg', $payment->tax_snapshot['vandar_flow']);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://ipg.vandar.io/api/v3/send'
            && (int) $request['amount'] === 1200000
            && $request['factorNumber'] === (string) $payment->getKey()
            && $request['mobile_number'] === '09120000000');
    }

    public function test_monthly_and_yearly_prices_are_seeded_for_all_three_plans_in_rial(): void
    {
        $prices = Plan::query()
            ->whereIn('code', ['personal', 'business', 'growth'])
            ->get()
            ->keyBy('code');

        $this->assertSame(2_000_000, $prices['personal']->price_amount);
        $this->assertSame(24_000_000, $prices['personal']->yearly_price_amount);
        $this->assertSame(3_800_000, $prices['business']->price_amount);
        $this->assertSame(45_600_000, $prices['business']->yearly_price_amount);
        $this->assertSame(4_900_000, $prices['growth']->price_amount);
        $this->assertSame(58_800_000, $prices['growth']->yearly_price_amount);
        $this->assertSame('IRR', $prices['personal']->price_currency);
        $this->assertSame('IRR', $prices['business']->price_currency);
        $this->assertSame('IRR', $prices['growth']->price_currency);
    }

    public function test_vandar_yearly_checkout_uses_the_configured_yearly_rial_price(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();

        Http::fake([
            'ipg.vandar.io/api/v3/send' => Http::response([
                'status' => 1,
                'token' => 'vandar-yearly-token',
            ], 200),
        ]);

        $url = app(VandarCheckoutService::class)->create(
            $tenant,
            $plan,
            $user,
            '09120000000',
            'year',
        );

        $payment = Payment::query()->sole();

        $this->assertSame('https://ipg.vandar.io/v3/vandar-yearly-token', $url);
        $this->assertSame(45_600_000, $payment->amount);
        $this->assertSame('year', $payment->billing_interval);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://ipg.vandar.io/api/v3/send'
            && (int) $request['amount'] === 45_600_000
            && $request['factorNumber'] === (string) $payment->getKey());
    }

    public function test_vandar_callback_verifies_amount_and_activates_subscription_once(): void
    {
        config(['services.vandar.api_key' => 'vandar_test_key']);

        [$user, $tenant, $plan] = $this->billingContext();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_checkout_id' => 'vandar-token-456',
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
        ]);

        Http::fake([
            'ipg.vandar.io/api/v3/transaction' => Http::response([
                'status' => 1,
                'code' => 1,
                'amount' => '1200000',
                'factorNumber' => (string) $payment->getKey(),
            ], 200),
            'ipg.vandar.io/api/v3/verify' => Http::response([
                'status' => 1,
                'amount' => '1200000',
                'realAmount' => 1200000,
                'factorNumber' => (string) $payment->getKey(),
                'transId' => 987654321,
                'trackingCode' => 'track-123',
                'refnumber' => 'ref-123',
            ], 200),
        ]);

        $service = app(VandarCheckoutService::class);
        $confirmed = $service->complete('vandar-token-456');
        $replayed = $service->complete('vandar-token-456', true);

        $this->assertSame('paid', $confirmed->status);
        $this->assertSame('paid', $replayed->status);
        $this->assertSame('987654321', $confirmed->provider_payment_id);
        $this->assertSame((int) $plan->getKey(), (int) DB::table('subscriptions')->where('tenant_id', $tenant->getKey())->value('plan_id'));
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'event_type' => 'activated',
            'from_plan_id' => Plan::query()->where('code', 'personal')->value('id'),
            'to_plan_id' => $plan->getKey(),
            'metadata->provider' => 'vandar',
            'metadata->payment_id' => $payment->getKey(),
            'metadata->provider_transaction_id' => '987654321',
            'metadata->before->status' => 'active',
            'metadata->after->status' => 'active',
        ]);
        $this->assertSame(
            1,
            DB::table('subscription_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('subscription_id', $tenant->subscription()->firstOrFail()->getKey())
                ->where('event_type', 'activated')
                ->count(),
        );

        Http::assertSentCount(2);
    }

    public function test_browser_failure_query_cannot_override_a_server_verified_vandar_payment(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_checkout_id' => 'vandar-token-browser-failed',
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
        ]);

        Http::fake([
            'ipg.vandar.io/api/v3/transaction' => Http::response([
                'status' => 1,
                'code' => 1,
                'amount' => '1200000',
                'factorNumber' => (string) $payment->getKey(),
                'transId' => 987654322,
            ], 200),
            'ipg.vandar.io/api/v3/verify' => Http::response([
                'status' => 1,
                'amount' => '1200000',
                'realAmount' => 1200000,
                'factorNumber' => (string) $payment->getKey(),
                'transId' => 987654322,
            ], 200),
        ]);

        $this->get(route('payments.vandar.callback', [
            'token' => 'vandar-token-browser-failed',
            'payment_status' => 'FAIL',
        ]))->assertRedirect(route('plans.index'));

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('987654322', $payment->fresh()->provider_payment_id);
        $this->assertSame((int) $plan->getKey(), (int) DB::table('subscriptions')->where('tenant_id', $tenant->getKey())->value('plan_id'));
        Http::assertSentCount(2);
    }

    public function test_ambiguous_vandar_transaction_response_keeps_payment_pending_for_reconciliation(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_checkout_id' => 'vandar-token-ambiguous',
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'ipg.vandar.io/api/v3/transaction' => Http::response([
                'status' => 0,
                'code' => 0,
            ], 200),
        ]);

        $this->get(route('payments.vandar.callback', [
            'token' => 'vandar-token-ambiguous',
            'payment_status' => 'OK',
        ]))->assertRedirect(route('plans.index'));

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('personal', Plan::query()->where('id', DB::table('subscriptions')->where('tenant_id', $tenant->getKey())->value('plan_id'))->value('code'));
        $this->assertDatabaseCount('payments', 1);
        Http::assertSentCount(1);

        $url = app(VandarCheckoutService::class)->create($tenant, $plan, $user, '09120000000');
        $this->assertSame('https://ipg.vandar.io/v3/vandar-token-ambiguous', $url);
        $this->assertDatabaseCount('payments', 1);
        Http::assertSentCount(1);
    }

    public function test_scheduled_reconciliation_verifies_and_activates_an_abandoned_ipg_payment(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_checkout_id' => 'vandar-token-reconcile-paid',
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(10),
        ]);
        $payment->forceFill([
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(10),
        ])->save();

        Http::fake([
            'ipg.vandar.io/api/v3/transaction' => Http::response([
                'status' => 1,
                'code' => 1,
                'amount' => 1200000,
                'factorNumber' => (string) $payment->getKey(),
                'transId' => 987654323,
            ], 200),
            'ipg.vandar.io/api/v3/verify' => Http::response([
                'status' => 1,
                'amount' => 1200000,
                'realAmount' => 1200000,
                'factorNumber' => (string) $payment->getKey(),
                'transId' => 987654323,
                'trackingCode' => 'scheduled-track-1',
                'refnumber' => 'scheduled-ref-1',
            ], 200),
        ]);

        $result = app(VandarCheckoutService::class)->reconcilePendingPayments();

        $this->assertSame(['checked' => 1, 'paid' => 1], $result);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('987654323', $payment->fresh()->provider_payment_id);
        $this->assertDatabaseHas('payment_events', [
            'tenant_id' => $tenant->getKey(),
            'payment_id' => $payment->getKey(),
            'event_type' => 'payment.reconciliation_started',
            'from_status' => 'pending',
            'to_status' => 'pending',
            'metadata->provider' => 'vandar',
            'metadata->source' => 'payments:vandar-reconcile',
        ]);
        $this->assertNotNull($payment->fresh()->tax_snapshot['vandar_last_reconciliation_at']);
        $this->assertSame($plan->getKey(), $tenant->subscription()->firstOrFail()->fresh()->plan_id);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->getKey(),
            'event_type' => 'activated',
            'metadata->provider' => 'vandar',
            'metadata->payment_id' => $payment->getKey(),
        ]);
        Http::assertSentCount(2);
    }

    public function test_ambiguous_ipg_reconciliation_keeps_payment_pending_and_respects_cooldown(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_checkout_id' => 'vandar-token-reconcile-unknown',
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(10),
        ]);
        $payment->forceFill([
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(10),
        ])->save();

        Http::preventStrayRequests();
        Http::fake([
            'ipg.vandar.io/api/v3/transaction' => Http::response([
                'status' => 0,
                'code' => 0,
            ], 200),
        ]);

        $first = app(VandarCheckoutService::class)->reconcilePendingPayments();
        $second = app(VandarCheckoutService::class)->reconcilePendingPayments();

        $this->assertSame(['checked' => 1, 'paid' => 0], $first);
        $this->assertSame(['checked' => 0, 'paid' => 0], $second);
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->tax_snapshot['vandar_last_reconciliation_at']);
        $this->assertSame(
            1,
            DB::table('payment_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('payment_id', $payment->getKey())
                ->where('event_type', 'payment.reconciliation_started')
                ->count(),
        );
        $this->assertSame('personal', $tenant->subscription()->firstOrFail()->plan->code);
        $this->assertDatabaseCount('payments', 1);
        Http::assertSentCount(1);
    }

    public function test_vandar_callback_rejects_a_mismatched_verified_amount(): void
    {
        config(['services.vandar.api_key' => 'vandar_test_key']);

        [$user, $tenant, $plan] = $this->billingContext();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_checkout_id' => 'vandar-token-wrong-amount',
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'ipg.vandar.io/api/v3/transaction' => Http::response([
                'status' => 1,
                'code' => 1,
                'amount' => '1100000',
                'factorNumber' => (string) $payment->getKey(),
            ], 200),
        ]);

        try {
            app(VandarCheckoutService::class)->complete('vandar-token-wrong-amount');
            $this->fail('A mismatched transaction amount must not be accepted.');
        } catch (ValidationException) {
            $this->assertSame('pending', $payment->fresh()->status);
            $this->assertSame('personal', $tenant->subscription()->firstOrFail()->plan->code);
            Http::assertSentCount(1);
        }
    }

    private function billingContext(): array
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'price_amount' => 1200000,
            'price_currency' => 'IRR',
            'billing_interval' => 'month',
            'is_active' => true,
            'is_published' => true,
        ])->save();

        return [$user, $tenant, $plan];
    }

    public function test_vandar_checkout_service_rejects_disabled_and_inactive_tenant_owners(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();
        $checkout = app(VandarCheckoutService::class);
        Http::preventStrayRequests();

        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => now()]);

        try {
            $checkout->create($tenant, $plan, $user, '09120000000');
            $this->fail('A disabled account must not create a Vandar checkout.');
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
            $checkout->create($tenant, $plan, $user, '09120000000');
            $this->fail('An inactive Tenant owner membership must not create a Vandar checkout.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('payments', 0);
        }

        Http::assertNothingSent();
    }

    public function test_unpublished_legacy_plan_cannot_create_a_new_vandar_payment(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();
        $plan->forceFill(['is_published' => false])->save();

        Http::preventStrayRequests();

        try {
            app(VandarCheckoutService::class)->create($tenant, $plan, $user, '09120000000');
            $this->fail('An unpublished plan must not create a checkout payment.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('payments', 0);
            Http::assertNothingSent();
        }
    }

    public function test_vandar_checkout_is_disabled_until_the_owner_approves_provider_activation(): void
    {
        config([
            'services.vandar.checkout_enabled' => false,
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
        ]);

        [$user, $tenant, $plan] = $this->billingContext();

        Http::preventStrayRequests();

        $this->expectException(ValidationException::class);
        app(VandarCheckoutService::class)->create($tenant, $plan, $user, '09120000000');
    }
}
