<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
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

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $this->assertSame(
            1,
            Payment::query()->where('provider_invoice_id', 'in_test_failed_invoice')->count(),
        );
    }
}
