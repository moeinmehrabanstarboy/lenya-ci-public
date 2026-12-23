<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentWebhookEvent;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_stripe_webhook_rejects_missing_or_invalid_signature(): void
    {
        Config::set('services.stripe.webhook_secret', 'whsec_test');

        $response = $this->postJson('/webhooks/stripe', [
            'id' => 'evt_invalid',
            'type' => 'checkout.session.completed',
            'data' => ['object' => []],
        ]);

        $response->assertBadRequest();
        $this->assertDatabaseCount('payment_webhook_events', 0);
    }

    public function test_signed_unknown_event_is_recorded_once_and_replay_is_idempotent(): void
    {
        $secret = 'whsec_test';
        Config::set('services.stripe.webhook_secret', $secret);

        $payload = json_encode([
            'id' => 'evt_test_replay',
            'type' => 'customer.updated',
            'data' => ['object' => ['id' => 'cus_test']],
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        $header = 't='.$timestamp.',v1='.$signature;

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => $header,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => $header,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $this->assertSame(
            1,
            PaymentWebhookEvent::query()->where('provider', 'stripe')->where('event_id', 'evt_test_replay')->count(),
        );
        $record = PaymentWebhookEvent::query()
            ->where('provider', 'stripe')
            ->where('event_id', 'evt_test_replay')
            ->firstOrFail();
        $this->assertNotNull($record->processed_at);
    }

    public function test_preexisting_incomplete_stripe_event_is_reprocessed_on_a_valid_signed_replay(): void
    {
        Config::set('services.stripe.webhook_secret', 'whsec_test');
        PaymentWebhookEvent::query()->create([
            'provider' => 'stripe',
            'event_id' => 'evt_legacy_unprocessed',
            'event_type' => 'customer.updated',
            'processed_at' => null,
        ]);

        $this->sendStripeEvent([
            'id' => 'evt_legacy_unprocessed',
            'type' => 'customer.updated',
            'data' => ['object' => ['id' => 'cus_legacy']],
        ]);

        $record = PaymentWebhookEvent::query()
            ->where('provider', 'stripe')
            ->where('event_id', 'evt_legacy_unprocessed')
            ->firstOrFail();
        $this->assertNotNull($record->processed_at);
        $this->assertSame('customer.updated', $record->event_type);
        $this->assertSame(1, PaymentWebhookEvent::query()
            ->where('provider', 'stripe')
            ->where('event_id', 'evt_legacy_unprocessed')
            ->count());
    }

    public function test_incomplete_stripe_event_is_not_acknowledged_when_processing_fails(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('This deterministic trigger regression currently targets SQLite.');
        }

        Config::set('services.stripe.webhook_secret', 'whsec_test');
        PaymentWebhookEvent::query()->create([
            'provider' => 'stripe',
            'event_id' => 'evt_legacy_db_failure',
            'event_type' => 'customer.updated',
            'processed_at' => null,
        ]);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER stripe_webhook_test_fail_processing
BEFORE UPDATE OF processed_at ON payment_webhook_events
WHEN NEW.processed_at IS NOT NULL
BEGIN
    SELECT RAISE(ABORT, 'simulated transient processing failure');
END;
SQL);

        $payload = json_encode([
            'id' => 'evt_legacy_db_failure',
            'type' => 'customer.updated',
            'data' => ['object' => ['id' => 'cus_retry_required']],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        try {
            $this->call('POST', '/webhooks/stripe', [], [], [], [
                'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
                'CONTENT_TYPE' => 'application/json',
            ], $payload)->assertServerError();
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS stripe_webhook_test_fail_processing');
        }

        $record = PaymentWebhookEvent::query()
            ->where('provider', 'stripe')
            ->where('event_id', 'evt_legacy_db_failure')
            ->firstOrFail();

        $this->assertNull($record->processed_at);
        $this->assertDatabaseCount('payment_webhook_events', 1);
    }

    public function test_incomplete_stripe_event_replay_with_a_different_type_is_rejected(): void
    {
        Config::set('services.stripe.webhook_secret', 'whsec_test');
        PaymentWebhookEvent::query()->create([
            'provider' => 'stripe',
            'event_id' => 'evt_legacy_type_conflict',
            'event_type' => 'customer.updated',
            'processed_at' => null,
        ]);

        $payload = json_encode([
            'id' => 'evt_legacy_type_conflict',
            'type' => 'invoice.paid',
            'data' => ['object' => []],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertBadRequest();

        $record = PaymentWebhookEvent::query()
            ->where('provider', 'stripe')
            ->where('event_id', 'evt_legacy_type_conflict')
            ->firstOrFail();
        $this->assertNull($record->processed_at);
        $this->assertSame('customer.updated', $record->event_type);
    }

    public function test_checkout_webhook_accepts_exact_plan_subtotal_with_additional_tax(): void
    {
        $secret = 'whsec_test';
        Config::set('services.stripe.webhook_secret', $secret);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'stripe',
            'provider_checkout_id' => 'cs_test_exact_amount',
            'status' => 'pending',
            'amount' => 1299,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);
        $payload = json_encode([
            'id' => 'evt_checkout_exact_amount',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_test_exact_amount',
                'payment_status' => 'paid',
                'amount_subtotal' => 1299,
                'amount_total' => 1540,
                'currency' => 'eur',
                'payment_intent' => 'pi_test_exact_amount',
                'subscription' => 'sub_test_exact_amount',
                'metadata' => [
                    'payment_id' => (string) $payment->getKey(),
                    'tenant_id' => (string) $tenant->getKey(),
                    'plan_id' => (string) $plan->getKey(),
                ],
            ]],
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('pi_test_exact_amount', $payment->fresh()->provider_payment_id);
        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->firstOrFail();
        $this->assertSame($plan->getKey(), $subscription->plan_id);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'event_type' => 'activated',
        ]);
    }

    public function test_expired_webhook_timestamp_is_rejected(): void
    {
        Config::set('services.stripe.webhook_secret', 'whsec_test');

        $payload = '{"id":"evt_old","type":"customer.updated","data":{"object":{}}}';
        $timestamp = time() - 600;
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertBadRequest();

        $this->assertDatabaseCount('payment_webhook_events', 0);
    }

    public function test_signed_event_identifiers_are_bounded_before_persistence(): void
    {
        $secret = 'whsec_test';
        Config::set('services.stripe.webhook_secret', $secret);

        $invalidEvents = [
            ['id' => str_repeat('e', 256), 'type' => 'customer.updated'],
            ['id' => 'evt_type_too_long', 'type' => str_repeat('a', 121)],
        ];

        foreach ($invalidEvents as $invalidEvent) {
            $payload = json_encode([
                ...$invalidEvent,
                'data' => ['object' => ['id' => 'cus_test']],
            ], JSON_THROW_ON_ERROR);
            $timestamp = time();
            $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

            $this->call('POST', '/webhooks/stripe', [], [], [], [
                'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
                'CONTENT_TYPE' => 'application/json',
            ], $payload)->assertBadRequest();
        }

        $this->assertDatabaseCount('payment_webhook_events', 0);
    }

    public function test_invoice_payment_failed_creates_a_failed_payment_record_and_marks_subscription_past_due(): void
    {
        $secret = 'whsec_test';
        config(['services.stripe.webhook_secret' => $secret]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'stripe',
            'provider_subscription_id' => 'sub_test_failed_invoice',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->addMonth(),
        ])->save();

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_test_initial',
            'provider_subscription_id' => 'sub_test_failed_invoice',
            'status' => 'paid',
            'amount' => 1299,
            'currency' => 'EUR',
            'billing_interval' => 'month',
            'invoice_number' => 'LEN-INITIAL-TEST',
        ]);

        $payload = json_encode([
            'id' => 'evt_invoice_payment_failed',
            'type' => 'invoice.payment_failed',
            'data' => ['object' => [
                'id' => 'in_test_failed_invoice',
                'number' => 'INV-FAILED-01',
                'subscription' => 'sub_test_failed_invoice',
                'amount_due' => 1299,
                'currency' => 'eur',
                'attempt_count' => 2,
                'hosted_invoice_url' => 'https://invoice.stripe.com/test',
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $failedPayment = Payment::query()
            ->where('provider_invoice_id', 'in_test_failed_invoice')
            ->sole();

        $this->assertSame('failed', $failedPayment->status);
        $this->assertSame(1299, $failedPayment->amount);
        $this->assertSame('EUR', $failedPayment->currency);
        $this->assertSame('past_due', $subscription->fresh()->status);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'event_type' => 'payment_past_due',
            'metadata->provider_event_id' => 'evt_invoice_payment_failed',
        ]);

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $this->assertSame(
            1,
            Payment::query()->where('provider_invoice_id', 'in_test_failed_invoice')->count(),
        );
    }

    public function test_failed_invoice_with_zero_amount_or_different_currency_is_not_recorded_as_a_payment(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test']);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'stripe',
            'provider_subscription_id' => 'sub_invalid_failed_invoice',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->addMonth(),
        ])->save();

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_invalid_failed_invoice',
            'provider_subscription_id' => 'sub_invalid_failed_invoice',
            'status' => 'paid',
            'amount' => 1299,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        $this->sendStripeEvent([
            'id' => 'evt_failed_invoice_currency_mismatch',
            'type' => 'invoice.payment_failed',
            'created' => time(),
            'data' => ['object' => [
                'id' => 'in_failed_invoice_currency_mismatch',
                'subscription' => 'sub_invalid_failed_invoice',
                'amount_due' => 1299,
                'currency' => 'usd',
            ]],
        ]);

        $this->sendStripeEvent([
            'id' => 'evt_failed_invoice_zero_amount',
            'type' => 'invoice.payment_failed',
            'created' => time(),
            'data' => ['object' => [
                'id' => 'in_failed_invoice_zero_amount',
                'subscription' => 'sub_invalid_failed_invoice',
                'amount_due' => 0,
                'currency' => 'eur',
            ]],
        ]);

        $this->assertDatabaseMissing('payments', [
            'provider_invoice_id' => 'in_failed_invoice_currency_mismatch',
        ]);
        $this->assertDatabaseMissing('payments', [
            'provider_invoice_id' => 'in_failed_invoice_zero_amount',
        ]);
        $this->assertSame(Subscription::STATUS_PAST_DUE, $subscription->fresh()->status);
    }

    public function test_partial_stripe_refund_does_not_mark_payment_fully_refunded_and_replay_is_idempotent(): void
    {
        $payment = $this->createStripeRefundPayment('pi_partial');
        $this->sendStripeRefund('evt_partial', 'pi_partial', 1299, 500, 'eur', false);
        $payment = $payment->fresh();
        $this->assertSame('paid', $payment->status);
        $this->assertNull($payment->refunded_at);
        $this->assertSame(500, $payment->tax_snapshot['stripe_amount_refunded']);
        $this->assertDatabaseHas('payment_events', [
            'payment_id' => $payment->getKey(), 'provider_event_id' => 'evt_partial',
            'event_type' => 'payment.partial_refunded',
        ]);
        $this->sendStripeRefund('evt_partial', 'pi_partial', 1299, 500, 'eur', false);
        $this->assertSame(1, PaymentEvent::query()->where('payment_id', $payment->getKey())
            ->where('provider_event_id', 'evt_partial')->count());
        $this->assertDatabaseCount('payment_webhook_events', 1);
    }

    public function test_full_stripe_refund_is_recorded_when_cumulative_refund_matches_original_amount(): void
    {
        $payment = $this->createStripeRefundPayment('pi_full');
        $this->sendStripeRefund('evt_full', 'pi_full', 1299, 1299, 'eur', true);
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->refunded_at);
        $this->assertDatabaseHas('payment_events', [
            'payment_id' => $payment->getKey(), 'provider_event_id' => 'evt_full',
            'event_type' => 'payment.provider_refunded', 'to_status' => 'refunded',
        ]);
    }

    public function test_out_of_order_stripe_refund_event_cannot_reduce_cumulative_refund_amount(): void
    {
        $payment = $this->createStripeRefundPayment('pi_ordered');
        $this->sendStripeRefund('evt_newer', 'pi_ordered', 1299, 700, 'eur', false);
        $this->sendStripeRefund('evt_older', 'pi_ordered', 1299, 300, 'eur', false);
        $this->assertSame(700, $payment->fresh()->tax_snapshot['stripe_amount_refunded']);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame(1, PaymentEvent::query()->where('payment_id', $payment->getKey())
            ->where('event_type', 'payment.partial_refunded')->count());
    }

    public function test_stripe_refund_with_mismatched_amount_or_currency_is_ignored(): void
    {
        $payment = $this->createStripeRefundPayment('pi_mismatch');
        $this->sendStripeRefund('evt_mismatch', 'pi_mismatch', 1300, 1300, 'usd', true);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->refunded_at);
        $this->assertArrayNotHasKey('stripe_amount_refunded', $payment->fresh()->tax_snapshot ?? []);
        $this->assertSame(0, PaymentEvent::query()->where('payment_id', $payment->getKey())
            ->where('provider_event_id', 'evt_mismatch')->count());
    }

    public function test_invoice_paid_requires_a_collected_invoice_and_the_configured_recurring_price(): void
    {
        $secret = 'whsec_test';
        config(['services.stripe.webhook_secret' => $secret]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'stripe',
            'provider_subscription_id' => 'sub_invoice_paid_guard',
            'ends_at' => now()->addMonth(),
        ])->save();

        $original = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_initial_invoice_guard',
            'provider_subscription_id' => 'sub_invoice_paid_guard',
            'status' => 'paid',
            'amount' => 1299,
            'currency' => 'EUR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'stripe_price_id' => 'price_guard_month',
                'stripe_price_amount' => 1299,
                'stripe_charge_amount' => 1540,
            ],
        ]);

        $periodStart = now()->timestamp;
        $periodEnd = now()->addMonth()->timestamp;
        $validBase = [
            'id' => 'in_guard_valid',
            'subscription' => 'sub_invoice_paid_guard',
            'payment_intent' => 'pi_invoice_guard_valid',
            'status' => 'paid',
            'paid' => true,
            'paid_out_of_band' => false,
            'amount_paid' => 1540,
            'amount_remaining' => 0,
            'subtotal' => 1299,
            'currency' => 'eur',
            'billing_reason' => 'subscription_cycle',
            'lines' => [
                'has_more' => false,
                'data' => [[
                    'type' => 'subscription',
                    'proration' => false,
                    'quantity' => 1,
                    'price' => ['id' => 'price_guard_month'],
                    'period' => ['start' => $periodStart, 'end' => $periodEnd],
                ]],
            ],
            'total_tax_amounts' => [['amount' => 241]],
            'status_transitions' => ['paid_at' => $periodStart],
        ];

        $this->sendStripeEvent([
            'id' => 'evt_invoice_guard_valid',
            'type' => 'invoice.paid',
            'created' => time(),
            'data' => ['object' => $validBase],
        ]);

        $renewal = Payment::query()->where('provider_payment_id', 'pi_invoice_guard_valid')->sole();
        $this->assertSame(1540, $renewal->amount);
        $this->assertSame('EUR', $renewal->currency);
        $this->assertSame(1299, $renewal->tax_snapshot['stripe_invoice_subtotal']);
        $this->assertSame(241, $renewal->tax_snapshot['stripe_invoice_tax']);
        $this->assertSame(1540, $renewal->tax_snapshot['stripe_charge_amount']);
        $this->assertSame('price_guard_month', $renewal->tax_snapshot['stripe_price_id']);
        $this->assertSame(
            $periodEnd,
            $subscription->fresh()->ends_at->getTimestamp(),
        );

        $invalidCases = [
            'out_of_band' => ['paid_out_of_band' => true],
            'not_paid' => ['status' => 'open', 'paid' => false, 'amount_remaining' => 1540],
            'wrong_price' => ['lines' => [
                'has_more' => false,
                'data' => [[
                    'type' => 'subscription',
                    'proration' => false,
                    'quantity' => 1,
                    'price' => ['id' => 'price_not_configured'],
                    'period' => ['start' => $periodStart, 'end' => $periodEnd + 86400],
                ]],
            ]],
            'wrong_currency' => ['currency' => 'usd'],
            'incomplete_lines' => ['lines' => [
                'has_more' => true,
                'data' => $validBase['lines']['data'],
            ]],
        ];

        $expectedPaymentCount = Payment::query()->count();

        foreach ($invalidCases as $case => $overrides) {
            $invoice = array_replace_recursive(
                $validBase,
                $overrides,
                [
                    'id' => 'in_guard_invalid_'.$case,
                    'payment_intent' => 'pi_invoice_guard_invalid_'.$case,
                ],
            );

            $this->sendStripeEvent([
                'id' => 'evt_invoice_guard_invalid_'.$case,
                'type' => 'invoice.paid',
                'created' => time(),
                'data' => ['object' => $invoice],
            ]);
        }

        $this->assertSame($expectedPaymentCount, Payment::query()->count());
        $this->assertSame(
            'pi_invoice_guard_valid',
            Payment::query()->where('subscription_id', $subscription->getKey())
                ->where('id', '!=', $original->getKey())
                ->value('provider_payment_id'),
        );
        $this->assertSame(
            $periodEnd,
            $subscription->fresh()->ends_at->getTimestamp(),
        );
    }

    public function test_older_stripe_subscription_event_cannot_regress_a_newer_provider_state(): void
    {
        $secret = 'whsec_test';
        config(['services.stripe.webhook_secret' => $secret]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'stripe',
            'provider_subscription_id' => 'sub_ordered_events',
            'provider_event_created_at' => null,
            'provider_event_id' => null,
        ])->save();

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_ordered_events',
            'provider_subscription_id' => 'sub_ordered_events',
            'status' => 'paid',
            'amount' => 1299,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        $newerCreated = time() - 10;
        $olderCreated = $newerCreated - 20;

        $this->sendStripeEvent([
            'id' => 'evt_subscription_newer',
            'type' => 'customer.subscription.updated',
            'created' => $newerCreated,
            'data' => ['object' => [
                'id' => 'sub_ordered_events',
                'status' => 'past_due',
                'cancel_at_period_end' => false,
            ]],
        ]);

        $this->assertSame(Subscription::STATUS_PAST_DUE, $subscription->fresh()->status);
        $this->assertSame('evt_subscription_newer', $subscription->fresh()->provider_event_id);
        $this->assertSame($newerCreated, $subscription->fresh()->provider_event_created_at->getTimestamp());

        $this->sendStripeEvent([
            'id' => 'evt_subscription_older',
            'type' => 'customer.subscription.updated',
            'created' => $olderCreated,
            'data' => ['object' => [
                'id' => 'sub_ordered_events',
                'status' => 'active',
                'cancel_at_period_end' => false,
            ]],
        ]);

        $this->assertSame(Subscription::STATUS_PAST_DUE, $subscription->fresh()->status);
        $this->assertSame('evt_subscription_newer', $subscription->fresh()->provider_event_id);
        $this->assertSame($newerCreated, $subscription->fresh()->provider_event_created_at->getTimestamp());
        $this->assertSame(
            1,
            DB::table('subscription_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('subscription_id', $subscription->getKey())
                ->where('event_type', 'provider_status_changed')
                ->count(),
        );
    }

    private function sendStripeEvent(array $event): void
    {
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();
    }

    private function createStripeRefundPayment(string $paymentIntent): Payment
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();

        return Payment::query()->create([
            'tenant_id' => $tenant->getKey(), 'plan_id' => $plan->getKey(),
            'provider' => 'stripe', 'provider_payment_id' => $paymentIntent,
            'status' => 'paid', 'amount' => 1299, 'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);
    }

    private function sendStripeRefund(
        string $eventId, string $paymentIntent, int $amount, int $amountRefunded,
        string $currency, bool $refunded,
    ): void {
        config(['services.stripe.webhook_secret' => 'whsec_test']);
        $payload = json_encode([
            'id' => $eventId, 'type' => 'charge.refunded',
            'data' => ['object' => [
                'id' => 'ch_'.$eventId, 'payment_intent' => $paymentIntent,
                'amount' => $amount, 'amount_refunded' => $amountRefunded,
                'currency' => $currency, 'refunded' => $refunded,
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');
        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();
    }

    public function test_partial_refund_validates_against_captured_total_when_automatic_tax_exceeds_plan_subtotal(): void
    {
        $payment = $this->createStripeRefundPayment('pi_taxed');
        $payment->forceFill(['tax_snapshot' => ['stripe_charge_amount' => 1540]])->save();

        $this->sendStripeRefund('evt_taxed_partial', 'pi_taxed', 1540, 1300, 'eur', false);

        $updated = $payment->fresh();
        $this->assertSame('paid', $updated->status);
        $this->assertSame(1300, $updated->tax_snapshot['stripe_amount_refunded']);
        $this->assertDatabaseHas('payment_events', [
            'payment_id' => $payment->getKey(),
            'provider_event_id' => 'evt_taxed_partial',
            'event_type' => 'payment.partial_refunded',
        ]);
    }
}
