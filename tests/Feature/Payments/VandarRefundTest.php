<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\VandarRefundService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VandarRefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_vandar_full_refund_uses_a_stable_payment_number_and_waits_for_reconciliation(): void
    {
        config([
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-transaction-123',
            'status' => 'paid',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/transaction/vandar-transaction-123/refund' => Http::response([
                'status' => 1,
                'data' => ['results' => [
                    ['id' => 'refund-123', 'status' => 'PENDING', 'amount' => '1200000'],
                ]],
            ], 200),
        ]);

        $service = app(VandarRefundService::class);
        $refunds = $service->requestFullRefund($payment);

        $this->assertSame('refund-123', $refunds[0]['id']);
        $this->assertSame('refund_pending', $payment->fresh()->status);
        $this->assertSame(
            'LENYA-REFUND-'.$payment->getKey(),
            $payment->fresh()->tax_snapshot['vandar_refund_payment_number'],
        );

        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer vandar_subscription_test')
            && $request->url() === 'https://api.vandar.io/v3/business/lenya/transaction/vandar-transaction-123/refund'
            && $request['payment_number'] === 'LENYA-REFUND-'.$payment->getKey()
            && ! isset($request['amount']));

        try {
            $service->requestFullRefund($payment->fresh());
            $this->fail('A pending refund must not be submitted a second time.');
        } catch (ValidationException) {
            Http::assertSentCount(1);
        }
    }
}
