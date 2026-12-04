<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentWebhookEvent;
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
}
