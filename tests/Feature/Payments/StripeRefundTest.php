<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\Plan;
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
            'plan_id' => Plan::query()->where('code', 'business')->value('id'),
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

    public function test_ambiguous_refund_retry_reconciles_provider_before_any_new_post(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);

        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Retry refund tenant',
            'created_by' => $user->getKey(),
        ]);
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => Plan::query()->where('code', 'business')->value('id'),
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_refund_retry',
            'status' => 'paid',
            'amount' => 2500,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        $requests = [];
        Http::fake(function ($request) use (&$requests, $payment) {
            $requests[] = [
                'method' => $request->method(),
                'url' => $request->url(),
                'idempotency_key' => $request->header('Idempotency-Key')[0] ?? null,
            ];

            if ($request->method() === 'POST') {
                return Http::response(['error' => ['type' => 'api_error']], 500);
            }

            return Http::response([
                'object' => 'list',
                'has_more' => false,
                'data' => [[
                    'id' => 're_test_retry',
                    'object' => 'refund',
                    'status' => 'succeeded',
                    'payment_intent' => 'pi_refund_retry',
                    'amount' => 2500,
                    'currency' => 'eur',
                    'metadata' => ['payment_id' => (string) $payment->getKey()],
                ]],
            ], 200);
        });

        try {
            app(StripeRefundService::class)->requestFullRefund($payment);
            $this->fail('A provider 500 response must remain ambiguous until reconciled.');
        } catch (ValidationException) {
            $pending = $payment->fresh();
            $this->assertSame('refund_pending', $pending->status);
            $this->assertTrue($pending->tax_snapshot['stripe_refund_reconcile_required']);
        }

        $refunded = app(StripeRefundService::class)->requestFullRefund($payment->fresh());

        $this->assertSame('refunded', $refunded->status);
        $this->assertSame('re_test_retry', $refunded->tax_snapshot['stripe_refund_id']);
        $this->assertSame('succeeded', $refunded->tax_snapshot['stripe_refund_status']);
        $this->assertFalse($refunded->tax_snapshot['stripe_refund_reconcile_required']);
        $this->assertSame(['POST', 'GET'], array_column($requests, 'method'));
        $this->assertSame('lenya-refund-'.$payment->getKey(), $requests[0]['idempotency_key']);
        $this->assertStringContainsString('payment_intent=pi_refund_retry', $requests[1]['url']);
    }

    public function test_ambiguous_stripe_refund_without_provider_evidence_is_not_resubmitted(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);

        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Unresolved retry refund tenant',
            'created_by' => $user->getKey(),
        ]);
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => Plan::query()->where('code', 'business')->value('id'),
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_refund_unresolved',
            'status' => 'paid',
            'amount' => 2500,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        $methods = [];
        Http::fake(function ($request) use (&$methods) {
            $methods[] = $request->method();

            return $request->method() === 'POST'
                ? Http::response(['error' => ['type' => 'api_error']], 500)
                : Http::response(['object' => 'list', 'has_more' => false, 'data' => []], 200);
        });

        try {
            app(StripeRefundService::class)->requestFullRefund($payment);
            $this->fail('A provider 500 response must not be treated as a definitive refund result.');
        } catch (ValidationException) {
            $this->assertSame('refund_pending', $payment->fresh()->status);
        }

        try {
            app(StripeRefundService::class)->requestFullRefund($payment->fresh());
            $this->fail('No second POST may be sent without verified provider evidence.');
        } catch (ValidationException) {
            $fresh = $payment->fresh();
            $this->assertSame('refund_pending', $fresh->status);
            $this->assertTrue($fresh->tax_snapshot['stripe_refund_reconcile_required']);
        }

        $this->assertSame(['POST', 'GET'], $methods);
    }

    {
        config(['services.stripe.secret' => 'sk_test_fake']);

        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Retry refund tenant',
            'created_by' => $user->getKey(),
        ]);
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => Plan::query()->where('code', 'business')->value('id'),
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_refund_retry',
            'status' => 'paid',
            'amount' => 2500,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        $idempotencyKeys = [];

        Http::fake(function ($request) use (&$idempotencyKeys) {
            $idempotencyKeys[] = $request->header('Idempotency-Key')[0] ?? null;

            if (count($idempotencyKeys) === 1) {
                return Http::response(['error' => ['type' => 'api_error']], 500);
            }

            return Http::response([
                'id' => 're_test_retry',
                'object' => 'refund',
                'status' => 'succeeded',
                'payment_intent' => 'pi_refund_retry',
                'amount' => 2500,
                'currency' => 'eur',
            ], 200);
        });

        try {
            app(StripeRefundService::class)->requestFullRefund($payment);
            $this->fail('A provider 500 response must remain ambiguous.');
        } catch (ValidationException) {
            $this->assertSame('refund_pending', $payment->fresh()->status);
        }

        $refunded = app(StripeRefundService::class)->requestFullRefund($payment->fresh());

        $this->assertSame('refunded', $refunded->status);
        $this->assertSame('lenya-refund-'.$payment->getKey(), $refunded->tax_snapshot['stripe_refund_idempotency_key']);

        $this->assertSame([
            'lenya-refund-'.$payment->getKey(),
            'lenya-refund-'.$payment->getKey(),
        ], $idempotencyKeys);
    }
}
