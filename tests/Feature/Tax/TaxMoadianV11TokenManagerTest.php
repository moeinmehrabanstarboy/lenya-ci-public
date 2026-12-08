<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\TaxMoadianV11TokenManager;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TaxMoadianV11TokenManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_token_is_encrypted_and_reused_only_within_its_exact_workspace_and_fiscal_memory_context(): void
    {
        Cache::flush();

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspaceService = app(CreateBusinessWorkspace::class);
        $workspace = $workspaceService->execute(
            $owner,
            ['name' => 'Moadian token workspace'],
            ['name' => 'Moadian token organization', 'business_type' => 'retail'],
        );
        $secondWorkspace = $workspaceService->execute(
            $owner,
            ['name' => 'Moadian second token workspace'],
            ['name' => 'Moadian second token organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $expiresAt = time() + 1800;
        $token = $this->jwt(['exp' => $expiresAt]);
        Http::fake([
            'tp.tax.gov.ir/*' => Http::response([
                'result' => [
                    'packetType' => 'TOKEN_RESULT',
                    'data' => [
                        'token' => $token,
                        'expiresIn' => $expiresAt * 1000,
                    ],
                ],
            ], 200),
        ]);

        // The HTTP fake is a local contract test; protocol approval is explicit and must not imply production readiness.
        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.protocol_version' => 'RC_TICS.IS_V1.1',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
            'tax.self_tsp.client_type' => 'self-tsp',
        ]);

        $provider = new class implements TaxCredentialKeyProvider
        {
            public function driverName(): string
            {
                return 'token-manager-test';
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function assertKeyMatchesCertificate(string $keyReference, string $certificatePem): void {}

            public function sign(string $keyReference, string $algorithm, string $message): string
            {
                return base64_encode(hash('sha256', $message, true));
            }
        };

        $this->app->instance(TaxCredentialKeyProvider::class, $provider);
        $manager = app(TaxMoadianV11TokenManager::class);

        $first = $manager->tokenFor($workspace, 'FM-TEST-1', 'taxpayer-user', 'kms:signing-key-1', 'signature-key-1');
        $second = $manager->tokenFor($workspace, 'FM-TEST-1', 'taxpayer-user', 'kms:signing-key-1', 'signature-key-1');

        $this->assertSame($token, $first);
        $this->assertSame($first, $second);

        $scope = implode('|', [
            $tenant->getKey(),
            $workspace->getKey(),
            hash('sha256', 'FM-TEST-1'),
            hash('sha256', 'taxpayer-user'),
            hash('sha256', 'kms:signing-key-1'),
            hash('sha256', 'signature-key-1'),
            'sandbox',
            'RC_TICS.IS_V1.1',
        ]);
        $ciphertext = Cache::get('tax:moadian:token:'.hash('sha256', $scope));
        $this->assertIsString($ciphertext);
        $this->assertNotSame($token, $ciphertext);
        $this->assertSame($token, Crypt::decryptString($ciphertext));

        $otherWorkspaceToken = $manager->tokenFor(
            $secondWorkspace,
            'FM-TEST-1',
            'taxpayer-user',
            'kms:signing-key-1',
            'signature-key-1',
        );
        $this->assertSame($token, $otherWorkspaceToken);

        Http::assertSentCount(2);
        Http::assertSent(function ($request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://tp.tax.gov.ir/req/api/self-tsp/sync/GET_TOKEN'
                && ! $request->hasHeader('Authorization')
                && ($request['packet']['packetType'] ?? null) === 'GET_TOKEN'
                && ($request['packet']['data']['username'] ?? null) === 'taxpayer-user';
        });
    }

    private function jwt(array $claims): string
    {
        $encode = static fn (array $value): string => rtrim(
            strtr(base64_encode(json_encode($value, JSON_THROW_ON_ERROR)), '+/', '-_'),
            '=',
        );

        return $encode(['alg' => 'HS512']).'.'.$encode($claims).'.'.rtrim(
            strtr(base64_encode('test-signature'), '+/', '-_'),
            '=',
        );
    }
}
