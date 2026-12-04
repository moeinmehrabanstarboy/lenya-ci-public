<?php

namespace Tests\Feature\Payments;

use App\Services\Payments\VandarDirectDebitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VandarDirectDebitTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_debit_is_disabled_until_explicitly_configured(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => false,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $this->expectException(ValidationException::class);

        app(VandarDirectDebitService::class)->requestAuthorization(
            '012',
            '09120000000',
            'https://lenya.test/payments/vandar/authorization/callback',
            1200000,
            now()->addYears(2)->toDateString(),
        );
    }

    public function test_direct_debit_authorization_uses_customer_consent_and_bank_limits(): void
    {
        $this->configureDirectDebit();

        Http::fake([
            'api.vandar.io/v3/business/lenya/subscription/authorization/store' => Http::response([
                'result' => ['authorization' => ['token' => 'authorization-token']],
            ], 200),
        ]);

        $token = app(VandarDirectDebitService::class)->requestAuthorization(
            '012',
            '09120000000',
            'https://lenya.test/payments/vandar/authorization/callback',
            1200000,
            now()->addYears(2)->toDateString(),
            'Test customer',
            'customer@example.test',
            1,
        );

        $this->assertSame('authorization-token', $token);

        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.vandar.io/v3/business/lenya/subscription/authorization/store'
            && $request->hasHeader('Authorization', 'Bearer vandar_subscription_test')
            && $request['bank_code'] === '012'
            && $request['mobile'] === '09120000000'
            && (int) $request['limit'] === 1200000
            && (int) $request['count'] === 1
            && $request['wage_type'] === 'APPLICATION_SELF');
    }

    public function test_direct_debit_withdrawal_uses_a_stable_tracking_id_and_checks_final_status_api(): void
    {
        $this->configureDirectDebit();

        Http::fake([
            'api.vandar.io/v3/business/lenya/subscription/withdrawal/store' => Http::response([
                'result' => ['withdrawal' => [
                    'id' => 'withdrawal-123',
                    'authorization_id' => 'authorization-123',
                    'track_id' => 'lenya-renewal-42',
                    'status' => 'PENDING',
                ]],
            ], 200),
            'api.vandar.io/v3/business/lenya/subscription/withdrawal/withdrawal-123' => Http::response([
                'result' => ['withdrawal' => [
                    'id' => 'withdrawal-123',
                    'authorization_id' => 'authorization-123',
                    'track_id' => 'lenya-renewal-42',
                    'amount' => 1200000,
                    'status' => 'DONE',
                ]],
            ], 200),
        ]);

        $service = app(VandarDirectDebitService::class);
        $created = $service->createWithdrawal(
            'authorization-123',
            1200000,
            'lenya-renewal-42',
            'https://lenya.test/payments/vandar/withdrawal/notify',
            instant: false,
            withdrawalDate: now()->addMonth()->toDateString(),
            maxRetryCount: 3,
        );
        $confirmed = $service->showWithdrawal('withdrawal-123');

        $this->assertSame('withdrawal-123', $created['id']);
        $this->assertSame('DONE', $confirmed['status']);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.vandar.io/v3/business/lenya/subscription/withdrawal/store'
            && (int) $request['is_instant'] === 0
            && $request['withdrawal_date'] === now()->addMonth()->toDateString()
            && (int) $request['max_retry_count'] === 3
            && $request['track_id'] === 'lenya-renewal-42');
    }

    private function configureDirectDebit(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);
    }
}
