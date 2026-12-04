<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\VandarSubscriptionBillingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VandarSubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_authorizes_bank_debit_and_successful_first_charge_schedules_the_next_period(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'price_amount' => 1200000,
            'price_currency' => 'IRR',
            'billing_interval' => 'month',
            'is_active' => true,
        ])->save();

        Http::fake(function ($request) {
            $url = $request->url();

            if (str_ends_with($url, '/subscription/authorization/store')) {
                return Http::response([
                    'result' => ['authorization' => ['token' => 'authorization-token-1']],
                ], 200);
            }

            if (str_ends_with($url, '/subscription/authorization/authorization-123/verify')) {
                return Http::response(['status' => 1], 200);
            }

            if (str_ends_with($url, '/subscription/withdrawal/track-id/lenya-initial-payment-1')) {
                return Http::response([], 404);
            }

            if (str_ends_with($url, '/subscription/withdrawal/store')) {
                $trackId = $request['track_id'];

                return Http::response([
                    'result' => ['withdrawal' => [
                        'id' => str_contains($trackId, 'initial') ? 'withdrawal-initial' : 'withdrawal-renewal',
                        'authorization_id' => 'authorization-123',
                        'track_id' => $trackId,
                        'amount' => 1200000,
                        'status' => 'PENDING',
                    ]],
                ], 200);
            }

            if (str_ends_with($url, '/subscription/withdrawal/withdrawal-initial')) {
                return Http::response([
                    'result' => ['withdrawal' => [
                        'id' => 'withdrawal-initial',
                        'authorization_id' => 'authorization-123',
                        'track_id' => 'lenya-initial-payment-1',
                        'amount' => 1200000,
                        'gateway_transaction_id' => 123456789,
                        'status' => 'DONE',
                    ]],
                ], 200);
            }

            if (str_contains($url, '/subscription/withdrawal/track-id/lenya-renewal-')) {
                return Http::response([], 404);
            }

            return Http::response(['message' => 'Unexpected Vandar request.'], 500);
        });

        $billing = app(VandarSubscriptionBillingService::class);
        $checkoutUrl = $billing->beginAuthorization(
            $tenant,
            $plan,
            $user,
            '012',
            '09120000000',
        );

        $payment = Payment::query()->sole();
        $this->assertSame(
            'https://subscription.vandar.io/authorizations/authorization-token-1',
            $checkoutUrl,
        );

        $pending = $billing->completeAuthorization(
            'authorization-token-1',
            'SUCCEED',
            'authorization-123',
        );

        $this->assertSame('withdrawal-initial', $pending->provider_withdrawal_id);
        $this->assertSame('pending', $pending->status);

        $paid = $billing->reconcileWithdrawal('withdrawal-initial', 'authorization-123');

        $this->assertSame('paid', $paid->status);
        $this->assertSame('123456789', $paid->provider_payment_id);
        $this->assertSame('vandar', $tenant->subscription()->firstOrFail()->fresh()->payment_provider);
        $this->assertSame('authorization-123', $tenant->subscription()->firstOrFail()->fresh()->provider_subscription_id);
        $this->assertSame(2, Payment::query()->count());

        $renewal = Payment::query()->whereNotNull('billing_period_key')->sole();
        $this->assertSame('pending', $renewal->status);
        $this->assertSame('withdrawal-renewal', $renewal->provider_withdrawal_id);
    }
}
