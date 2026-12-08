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
        ?string $requestTraceId = null,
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
            $requestTraceId,
        );
    }

    public function getServerInformation(string $signingKeyReference, string $signatureKeyId): array
    {
        return $this->sendSynchronous('GET_SERVER_INFORMATION', null, $signingKeyReference, $signatureKeyId);
    }

    public function getFiscalInformation(
        string $fiscalId,
        string $signingKeyReference,
        string $signatureKeyId,
        string $bearerToken,
    ): array {
        if (trim($fiscalId) === '') {
            throw new InvalidArgumentException('A fiscal-memory identifier is required.');
        }

        return $this->sendSynchronous(
            'GET_FISCAL_INFORMATION',
            null,
            $signingKeyReference,
            $signatureKeyId,
            $fiscalId,
            $bearerToken,
        );
    }

    /**
     * @param  array<int, array{uid: string, fiscalId: string}>  $items
     */
    public function inquireByUid(
        array $items,
        string $signingKeyReference,
        string $signatureKeyId,
        string $bearerToken,
    ): array {
        if ($items === [] || count($items) > 100 || ! array_is_list($items)) {
            throw new InvalidArgumentException('A list of 1 to 100 invoice UID/fiscal ID pairs is required.');
        }

        foreach ($items as $item) {
            if (! is_array($item)
                || ! is_string($item['uid'] ?? null)
                || ! Str::isUuid($item['uid'])
                || ! is_string($item['fiscalId'] ?? null)
                || trim($item['fiscalId']) === '') {
                throw new InvalidArgumentException('Each inquiry item must contain a UUID and its fiscal-memory identifier.');
            }
        }

        return $this->sendSynchronous(
            'INQUIRY_BY_UID',
            array_values($items),
            $signingKeyReference,
            $signatureKeyId,
            null,
            $bearerToken,
        );
    }

    /**
     * @param  array<int, string>  $referenceNumbers
     */
    public function inquireByReferenceNumbers(
        array $referenceNumbers,
        string $fiscalId,
        string $signingKeyReference,
        string $signatureKeyId,
        string $bearerToken,
    ): array {
        if ($referenceNumbers === [] || count($referenceNumbers) > 100 || ! array_is_list($referenceNumbers)) {
            throw new InvalidArgumentException('A list of 1 to 100 receipt reference numbers is required.');
        }

        foreach ($referenceNumbers as $referenceNumber) {
            if (! is_string($referenceNumber) || ! Str::isUuid($referenceNumber)) {
                throw new InvalidArgumentException('Every receipt reference number must be a UUID.');
            }
        }

        if (trim($fiscalId) === '') {
            throw new InvalidArgumentException('A fiscal-memory identifier is required.');
        }

        return $this->sendSynchronous(
            'INQUIRY_BY_REFERENCE_NUMBER',
            ['referenceNumber' => array_values($referenceNumbers)],
            $signingKeyReference,
            $signatureKeyId,
            $fiscalId,
            $bearerToken,
        );
    }

    public function inquireByTime(
        string $jalaliDate,
        string $signingKeyReference,
        string $signatureKeyId,
        string $bearerToken,
    ): array {
        $this->assertJalaliDate($jalaliDate);

        return $this->sendSynchronous(
            'INQUIRY_BY_TIME',
            ['time' => (int) $jalaliDate],
            $signingKeyReference,
            $signatureKeyId,
            null,
            $bearerToken,
        );
    }

    public function inquireByTimeRange(
        string $startDate,
        string $endDate,
        string $signingKeyReference,
        string $signatureKeyId,
        string $bearerToken,
    ): array {
        $this->assertJalaliDate($startDate);
        $this->assertJalaliDate($endDate);

        if ((int) $startDate > (int) $endDate) {
            throw new InvalidArgumentException('The inquiry start date must not be after its end date.');
        }

        return $this->sendSynchronous(
            'INQUIRY_BY_TIME_RANGE',
            ['startDate' => (int) $startDate, 'endDate' => (int) $endDate],
            $signingKeyReference,
            $signatureKeyId,
            null,
            $bearerToken,
        );
    }

    /**
     * @param  array<int, array<string, scalar|null>>  $filters
     * @param  array<int, array<string, scalar|null>>  $orderBy
     */
    public function getServiceStuffList(
        int $page,
        int $size,
        array $filters,
        array $orderBy,
        string $signingKeyReference,
        string $signatureKeyId,
    ): array {
        if ($page < 1 || $size < 1 || $size > 500 || ! array_is_list($filters) || ! array_is_list($orderBy)) {
            throw new InvalidArgumentException('The product/service lookup pagination or filter structure is invalid.');
        }

        return $this->sendSynchronous(
            'GET_SERVICE_STUFF_LIST',
            [
                'filters' => array_values($filters),
                'orderBy' => array_values($orderBy),
                'page' => $page,
                'size' => $size,
            ],
            $signingKeyReference,
            $signatureKeyId,
        );
    }

    public function getEconomicCodeInformation(
        string $economicCode,
        string $signingKeyReference,
        string $signatureKeyId,
    ): array {
        $economicCode = trim($economicCode);

        if ($economicCode === '' || strlen($economicCode) > 32) {
            throw new InvalidArgumentException('A valid economic code is required.');
        }

        return $this->sendSynchronous(
            'GET_ECONOMIC_CODE_INFORMATION',
            ['economicCode' => $economicCode],
            $signingKeyReference,
            $signatureKeyId,
        );
    }

    private function assertJalaliDate(string $date): void
    {
        if (preg_match('/^[0-9]{8}$/', $date) !== 1) {
            throw new InvalidArgumentException('The historical v1.1 inquiry date must use YYYYMMDD Jalali notation.');
        }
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
     * @param  array<string, mixed>  $body
     */
    private function post(
        string $operation,
        array $body,
        string $signingKeyReference,
        ?string $bearerToken,
        ?string $requestTraceId = null,
    ): array {
        if (! (bool) config('tax.self_tsp.enabled', false)) {
            throw new RuntimeException('Direct Moadian transmission is disabled by configuration.');
        }

        if (config('tax.self_tsp.protocol_version', 'RC_TICS.IS_V1.1') !== 'RC_TICS.IS_V1.1') {
            throw new RuntimeException('The V1.1 adapter cannot be used with an unverified or different protocol version.');
        }

        if (! (bool) config('tax.self_tsp.protocol_approved', false)) {
            throw new RuntimeException('The current official Self-TSP protocol has not been approved for transmission.');
        }

        if (config('tax.self_tsp.environment', 'sandbox') === 'production'
            && ! (bool) config('tax.self_tsp.production_approved', false)) {
            throw new RuntimeException('Production Self-TSP transmission requires separate explicit approval.');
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
        if ($requestTraceId !== null && ! Str::isUuid($requestTraceId)) {
            throw new InvalidArgumentException('A supplied request trace identifier must be a UUID.');
        }

        $requestTraceId = $requestTraceId !== null
            ? $requestTraceId
            : (string) Str::uuid();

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
