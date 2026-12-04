<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Payments\StripeRefundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StripeRefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_full_refund_uses_provider_idempotency_key_and_records_confirmation(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);

        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Refund tenant',
            'created_by' => $user->getKey(),
        ]);
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => \App\Models\Plan::query()->where('code', 'business')->value('id'),
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_refund_test',
            'status' => 'paid',
            'amount' => 1299,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        Http::fake([
            'api.stripe.com/v1/refunds' => Http::response([
                'id' => 're_test_success',
                'object' => 'refund',
                'status' => 'succeeded',
                'payment_intent' => 'pi_refund_test',
                'amount' => 1299,
                'currency' => 'eur',
            ], 200),
        ]);

        $refunded = app(StripeRefundService::class)->requestFullRefund($payment);

        $this->assertSame('refunded', $refunded->status);
        $this->assertSame('re_test_success', $refunded->tax_snapshot['stripe_refund_id']);
        $this->assertSame('succeeded', $refunded->tax_snapshot['stripe_refund_status']);
        $this->assertNotNull($refunded->refunded_at);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v1/refunds'
            && $request->hasHeader('Idempotency-Key', 'lenya-refund-'.$payment->getKey())
            && $request['payment_intent'] === 'pi_refund_test');
        Http::assertSentCount(1);

        try {
            app(StripeRefundService::class)->requestFullRefund($refunded);
            $this->fail('A finalized refund must not be submitted a second time.');
        } catch (ValidationException) {
            Http::assertSentCount(1);
        }
    }

    public function test_ambiguous_refund_retry_reuses_same_idempotency_key(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);

        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Retry refund tenant',
            'created_by' => $user->getKey(),
        ]);
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => \App\Models\Plan::query()->where('code', 'business')->value('id'),
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_refund_retry',
            'status' => 'paid',
            'amount' => 2500,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        Http::fake([
            'api.stripe.com/v1/refunds' => Http::sequence()
                ->push(['error' => ['type' => 'api_error']], 500)
                ->push([
                    'id' => 're_test_retry',
                    'object' => 'refund',
                    'status' => 'succeeded',
                    'payment_intent' => 'pi_refund_retry',
                    'amount' => 2500,
                    'currency' => 'eur',
                ], 200),
        ]);

        try {
            app(StripeRefundService::class)->requestFullRefund($payment);
            $this->fail('A provider 500 response must remain ambiguous.');
        } catch (ValidationException) {
            $this->assertSame('refund_pending', $payment->fresh()->status);
        }

        $refunded = app(StripeRefundService::class)->requestFullRefund($payment->fresh());

        $this->assertSame('refunded', $refunded->status);
        $this->assertSame('lenya-refund-'.$payment->getKey(), $refunded->tax_snapshot['stripe_refund_idempotency_key']);

        $requests = Http::recorded()->filter(
            fn ($request) => $request->url() === 'https://api.stripe.com/v1/refunds',
        );
        $this->assertCount(2, $requests);
        $this->assertSame(
            'lenya-refund-'.$payment->getKey(),
            $requests->first()->header('Idempotency-Key')[0],
        );
        $this->assertSame(
            $requests->first()->header('Idempotency-Key')[0],
            $requests->last()->header('Idempotency-Key')[0],
        );
    }
}
