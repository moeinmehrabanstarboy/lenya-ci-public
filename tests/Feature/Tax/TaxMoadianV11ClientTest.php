<?php

namespace Tests\Feature\Tax;

use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Protocol\TaxMoadianV11Canonicalizer;
use App\Services\Tax\Protocol\TaxMoadianV11Client;
use App\Services\Tax\Protocol\TaxMoadianV11EndpointRegistry;
use App\Services\Tax\Protocol\TaxMoadianV11RequestSigner;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class TaxMoadianV11ClientTest extends TestCase
{
    public function test_direct_transmission_is_disabled_by_default(): void
    {
        Http::fake();

        config(['tax.self_tsp.enabled' => false]);

        $provider = $this->provider();
        $client = $this->client($provider);

        $this->expectException(RuntimeException::class);

        try {
            $client->sendSynchronous('GET_SERVER_INFORMATION', null, 'kms:tax-key', 'key-id');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_sync_request_uses_documented_route_signed_protocol_headers_and_bearer_token(): void
    {
        Http::fake([
            'tp.tax.gov.ir/*' => Http::response(['result' => ['packetType' => 'SERVER_INFORMATION']], 200),
        ]);

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
            'tax.self_tsp.client_type' => 'self-tsp',
            'tax.self_tsp.timeout' => 20,
        ]);

        $provider = $this->provider();
        $client = $this->client($provider);
        $result = $client->sendSynchronous(
            'GET_SERVER_INFORMATION',
            null,
            'kms:tax-key',
            'signing-key-id',
            null,
            'test-token',
        );

        $this->assertSame('SERVER_INFORMATION', $result['result']['packetType']);
        $this->assertStringNotContainsString('Content-Type', $provider->message);

        Http::assertSent(function ($request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://tp.tax.gov.ir/req/api/self-tsp/sync/GET_SERVER_INFORMATION'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && isset($request['signature'])
                && $request['packet']['packetType'] === 'GET_SERVER_INFORMATION'
                && isset($request->header('requestTraceId')[0], $request->header('timestamp')[0]);
        });
    }

    public function test_enabled_client_still_refuses_transmission_without_protocol_approval(): void
    {
        Http::fake();

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => false,
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
        ]);

        $this->expectException(RuntimeException::class);

        try {
            $this->client($this->provider())->sendSynchronous(
                'GET_SERVER_INFORMATION',
                null,
                'kms:tax-key',
                'key-id',
            );
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_v11_adapter_refuses_an_unverified_or_different_protocol_version_before_network_access(): void
    {
        Http::fake();

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.protocol_version' => 'unverified-v2-candidate',
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/requestsmanager/api/v2',
        ]);

        $this->expectException(RuntimeException::class);

        try {
            $this->client($this->provider())->sendSynchronous(
                'GET_SERVER_INFORMATION',
                null,
                'kms:tax-key',
                'key-id',
            );
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_production_transmission_requires_a_separate_explicit_approval(): void
    {
        Http::fake();

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.production_approved' => false,
            'tax.self_tsp.environment' => 'production',
            'tax.self_tsp.production_base_url' => 'https://tp.tax.gov.ir/req',
        ]);

        $this->expectException(RuntimeException::class);

        try {
            $this->client($this->provider())->sendSynchronous(
                'GET_SERVER_INFORMATION',
                null,
                'kms:tax-key',
                'key-id',
            );
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_invalid_environment_is_rejected_before_network_access(): void
    {
        Http::fake();

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.environment' => 'live-ish',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
        ]);

        $this->expectException(\InvalidArgumentException::class);

        try {
            $this->client($this->provider())->sendSynchronous('GET_SERVER_INFORMATION', null, 'kms:tax-key', 'key-id');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_async_enqueue_uses_the_pre_persisted_request_trace_id(): void
    {
        Http::fake([
            'tp.tax.gov.ir/*' => Http::response(['result' => ['packetType' => 'ASYNC_RESPONSE', 'data' => []]], 200),
        ]);

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.protocol_approved' => true,
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
            'tax.self_tsp.client_type' => 'self-tsp',
            'tax.self_tsp.timeout' => 20,
        ]);

        $traceId = 'c0c0c0c0-c0c0-40c0-80c0-c0c0c0c0c0c0';
        $packet = [
            'uid' => 'd1d1d1d1-d1d1-41d1-81d1-d1d1d1d1d1d1',
            'packetType' => 'INVOICE.V01',
            'retry' => false,
            'data' => 'encrypted-payload',
            'encryptionKeyId' => 'e1e1e1e1-e1e1-41e1-81e1-e1e1e1e1e1e1',
            'symmetricKey' => 'symmetric-key',
            'iv' => 'initialization-vector',
            'fiscalId' => 'fiscal-memory-id',
            'dataSignature' => 'signature',
        ];

        $this->client($this->provider())->enqueueInvoices(
            [$packet],
            'kms:tax-key',
            'signing-key-id',
            'test-token',
            false,
            $traceId,
        );

        Http::assertSent(fn ($request): bool => $request->header('requestTraceId')[0] === $traceId
            && $request['packets'][0]['uid'] === $packet['uid']
        );
    }

    private function provider(): TestTaxCredentialKeyProvider
    {
        return new TestTaxCredentialKeyProvider;
    }

    public function test_uid_inquiry_requires_a_fiscal_id_for_every_invoice(): void
    {
        Http::fake();

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
            'tax.self_tsp.client_type' => 'self-tsp',
        ]);

        $this->expectException(\InvalidArgumentException::class);

        try {
            $this->client($this->provider())->inquireByUid(
                [['uid' => '11111111-1111-4111-8111-111111111111', 'fiscalId' => '']],
                'kms:tax-key',
                'key-id',
                'test-token',
            );
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_time_range_inquiry_rejects_reversed_jalali_dates_before_network_access(): void
    {
        Http::fake();

        config([
            'tax.self_tsp.enabled' => true,
            'tax.self_tsp.environment' => 'sandbox',
            'tax.self_tsp.sandbox_base_url' => 'https://tp.tax.gov.ir/req',
        ]);

        $this->expectException(\InvalidArgumentException::class);

        try {
            $this->client($this->provider())->inquireByTimeRange(
                '14020102',
                '14020101',
                'kms:tax-key',
                'key-id',
                'test-token',
            );
        } finally {
            Http::assertNothingSent();
        }
    }

    private function client(TaxCredentialKeyProvider $provider): TaxMoadianV11Client
    {
        return new TaxMoadianV11Client(
            new TaxMoadianV11EndpointRegistry,
            new TaxMoadianV11RequestSigner($provider, new TaxMoadianV11Canonicalizer),
            $provider,
        );
    }
}

final class TestTaxCredentialKeyProvider implements TaxCredentialKeyProvider
{
    public string $message = '';

    public function driverName(): string
    {
        return 'test-key-provider';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function assertKeyMatchesCertificate(string $keyReference, string $certificatePem): void {}

    public function sign(string $keyReference, string $algorithm, string $message): string
    {
        $this->message = $message;

        return base64_encode(hash('sha256', $message, true));
    }
}
