<?php

namespace App\Services\Tax\Protocol;

use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Exceptions\TaxMoadianApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * HTTP client for the historical RC_TICS.IS_V1.1 contract.
 *
 * Direct sending remains disabled unless explicitly enabled. Never use this
 * adapter for another protocol version without a separate verified contract.
 */
final class TaxMoadianV11Client
{
    public function __construct(
        private readonly TaxMoadianV11EndpointRegistry $endpoints,
        private readonly TaxMoadianV11RequestSigner $signer,
        private readonly TaxCredentialKeyProvider $keyProvider,
    ) {}

    public function sendSynchronous(
        string $packetType,
        mixed $data,
        string $signingKeyReference,
        string $signatureKeyId,
        ?string $fiscalId = null,
        ?string $bearerToken = null,
    ): array {
        if (preg_match('/^[A-Z_]{3,64}$/', $packetType) !== 1) {
            throw new InvalidArgumentException('Unsupported synchronous Moadian packet type.');
        }

        $packet = [
            'uid' => null,
            'packetType' => $packetType,
            'retry' => false,
            'data' => $data,
            'encryptionKeyId' => '',
            'symmetricKey' => '',
            'iv' => '',
            'fiscalId' => $fiscalId ?? '',
            'dataSignature' => '',
        ];

        return $this->post(
            $packetType,
            [
                'time' => 1,
                'packet' => $packet,
                'signatureKeyId' => $signatureKeyId !== '' ? $signatureKeyId : null,
            ],
            $signingKeyReference,
            $bearerToken,
        );
    }

    public function enqueueInvoices(
        array $packets,
        string $signingKeyReference,
        string $signatureKeyId,
        string $bearerToken,
        bool $highPriority = false,
    ): array {
        if ($packets === [] || count($packets) > 100) {
            throw new InvalidArgumentException('At least one invoice packet is required; the local safety cap is 100 packets.');
        }

        if (trim($bearerToken) === '') {
            throw new InvalidArgumentException('A bearer token is required for asynchronous invoice submission.');
        }

        foreach ($packets as $packet) {
            if (! is_array($packet)
                || ($packet['packetType'] ?? null) !== 'INVOICE.V01'
                || ! is_string($packet['uid'] ?? null)
                || ! Str::isUuid($packet['uid'])) {
                throw new InvalidArgumentException('Every asynchronous packet must be a valid INVOICE.V01 packet with a UUID.');
            }
        }

        return $this->post(
            $highPriority ? 'fast-enqueue' : 'normal-enqueue',
            [
                'packets' => array_values($packets),
                'signatureKeyId' => $signatureKeyId !== '' ? $signatureKeyId : null,
            ],
            $signingKeyReference,
            $bearerToken,
        );
    }

    public function requestToken(
        string $username,
        string $signingKeyReference,
        string $signatureKeyId,
    ): array {
        if (trim($username) === '') {
            throw new InvalidArgumentException('A Self-TSP username is required to request a token.');
        }

        return $this->sendSynchronous(
            'GET_TOKEN',
            ['username' => $username],
            $signingKeyReference,
            $signatureKeyId,
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(
        string $operation,
        array $body,
        string $signingKeyReference,
        ?string $bearerToken,
    ): array {
        if (! (bool) config('tax.self_tsp.enabled', false)) {
            throw new RuntimeException('Direct Moadian transmission is disabled by configuration.');
        }

        if (! $this->keyProvider->isAvailable()) {
            throw new RuntimeException('The external tax signing-key provider is unavailable; transmission was stopped.');
        }

        $environment = (string) config('tax.self_tsp.environment', 'sandbox');

        if (! in_array($environment, ['sandbox', 'production'], true)) {
            throw new InvalidArgumentException('Unsupported Moadian environment.');
        }

        $baseUrl = $environment === 'production'
            ? (string) config('tax.self_tsp.production_base_url', '')
            : (string) config('tax.self_tsp.sandbox_base_url', '');

        if ($baseUrl === '') {
            throw new RuntimeException('The selected Moadian API base URL is not configured.');
        }

        $clientType = (string) config('tax.self_tsp.client_type', 'self-tsp');
        $url = $this->endpoints->resolve($clientType, $operation, $baseUrl);
        $requestTraceId = (string) Str::uuid();

        // Only protocol header fields are signed. asJson() supplies the
        // Content-Type transport header after the signature is calculated.
        $headers = [
            'requestTraceId' => $requestTraceId,
            'timestamp' => (string) (int) floor(microtime(true) * 1000),
        ];

        if ($bearerToken !== null && trim($bearerToken) !== '') {
            $headers['Authorization'] = 'Bearer '.trim($bearerToken);
        }

        $body['signature'] = $this->signer->signRequest(
            $headers,
            $body,
            $signingKeyReference,
        );

        $timeout = max(5, min(60, (int) config('tax.self_tsp.timeout', 30)));

        try {
            $response = Http::withHeaders($headers)
                ->acceptJson()
                ->asJson()
                ->withOptions([
                    'allow_redirects' => false,
                    'verify' => true,
                ])
                ->connectTimeout(min(10, $timeout))
                ->timeout($timeout)
                ->post($url, $body);
        } catch (ConnectionException) {
            throw new TaxMoadianApiException(
                0,
                $requestTraceId,
                'ارتباط امن با درگاه سامانه مؤدیان برقرار نشد؛ شناسه پیگیری درخواست: '.$requestTraceId,
            );
        } catch (Throwable) {
            throw new TaxMoadianApiException(
                0,
                $requestTraceId,
                'ارسال درخواست سامانه مؤدیان با خطای داخلی متوقف شد؛ شناسه پیگیری درخواست: '.$requestTraceId,
            );
        }

        if (! $response->successful()) {
            throw new TaxMoadianApiException(
                $response->status(),
                $requestTraceId,
                'سامانه مؤدیان پاسخ موفقی برنگرداند؛ کد HTTP: '.$response->status().'؛ شناسه پیگیری: '.$requestTraceId,
            );
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new TaxMoadianApiException(
                $response->status(),
                $requestTraceId,
                'پاسخ سامانه مؤدیان ساختار JSON معتبر ندارد؛ شناسه پیگیری: '.$requestTraceId,
            );
        }

        return $payload;
    }
}
