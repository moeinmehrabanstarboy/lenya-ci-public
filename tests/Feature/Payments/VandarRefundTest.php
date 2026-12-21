<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use Illuminate\Auth\Access\AuthorizationException;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\VandarRefundService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VandarRefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspended_tenant_owner_cannot_request_a_subscription_refund(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-suspended-owner-refund',
            'status' => 'paid',
            'amount' => 300000000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
            ->update(['status' => 'suspended']);

        Http::fake();

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('payments.refund', $payment))
            ->assertForbidden();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->getKey(),
            'status' => 'paid',
        ]);

        try {
            app(VandarRefundService::class)->requestFullRefund($payment->fresh(), (int) $user->getKey());
            $this->fail('A suspended Tenant owner must not invoke the refund service directly.');
        } catch (AuthorizationException) {
            // Direct service invocation must enforce the persisted actor boundary too.
        }

        Http::assertNothingSent();
    }

    public function test_vandar_full_refund_sums_all_provider_refund_entries_and_waits_for_reconciliation(): void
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
            'amount' => 300000000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/transaction/vandar-transaction-123/refund' => Http::response([
                'status' => 1,
                'data' => ['results' => [
                    [
                        'id' => 'refund-123',
                        'gateway_transaction_id' => '162203075684',
                        'status' => 'PENDING',
                        'amount' => '150000000',
                    ],
                    [
                        'id' => 'refund-124',
                        'gateway_transaction_id' => '162203075685',
                        'status' => 'PENDING',
                        'amount' => '150000000',
                    ],
                ]],
            ], 200),
        ]);

        $service = app(VandarRefundService::class);
        $refunds = $service->requestFullRefund($payment, (int) $user->getKey());

        $this->assertCount(2, $refunds);
        $this->assertSame('refund-123', $refunds[0]['id']);
        $this->assertSame(300000000, $payment->fresh()->tax_snapshot['refund_provider_total']);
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
            $service->requestFullRefund($payment->fresh(), (int) $user->getKey());
            $this->fail('A pending refund must not be submitted a second time.');
        } catch (ValidationException) {
            Http::assertSentCount(1);
        }
    }

    public function test_vandar_refund_with_mismatched_total_stays_pending_and_is_not_resubmitted(): void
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
            'provider_payment_id' => 'vandar-transaction-mismatch',
            'status' => 'paid',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/transaction/vandar-transaction-mismatch/refund' => Http::response([
                'status' => 1,
                'data' => ['results' => [[
                    'id' => 'refund-short',
                    'gateway_transaction_id' => '162203075699',
                    'status' => 'PENDING',
                    'amount' => '1100000',
                ]]],
            ], 200),
        ]);

        $service = app(VandarRefundService::class);

        try {
            $service->requestFullRefund($payment, (int) $user->getKey());
            $this->fail('A partial provider refund must not be accepted as a full refund.');
        } catch (ValidationException) {
            $pending = $payment->fresh();
            $this->assertSame('refund_pending', $pending->status);
            $this->assertSame('manual_review_required', $pending->tax_snapshot['refund_provider_status']);
            $this->assertSame(1100000, $pending->tax_snapshot['refund_provider_total']);
            $this->assertSame(1200000, $pending->tax_snapshot['refund_expected_total']);
        }

        try {
            $service->requestFullRefund($payment->fresh(), (int) $user->getKey());
            $this->fail('A refund requiring manual review must not be submitted again.');
        } catch (ValidationException) {
            Http::assertSentCount(1);
        }
    }
}
