<?php

namespace App\Services\Tax\Protocol;

use InvalidArgumentException;

/**
 * Endpoint registry extracted from RC_TICS.IS_V1.1 (Mehr 1401).
 *
 * The only authority documented in that guide is tp.tax.gov.ir. This allowlist
 * deliberately rejects arbitrary hosts, ports, schemes, redirects and paths.
 */
final class TaxMoadianV11EndpointRegistry
{
    private const SYNC_METHODS = [
        'GET_TOKEN',
        'GET_FISCAL_INFORMATION',
        'INQUIRY_BY_UID',
        'INQUIRY_BY_REFERENCE_NUMBER',
        'INQUIRY_BY_TIME',
        'INQUIRY_BY_TIME_RANGE',
        'GET_SERVER_INFORMATION',
        'GET_SERVICE_STUFF_LIST',
        'GET_ECONOMIC_CODE_INFORMATION',
    ];

    public function resolve(string $clientType, string $operation, string $baseUrl): string
    {
        if (! in_array($clientType, ['self-tsp', 'tsp'], true)) {
            throw new InvalidArgumentException('Unsupported Moadian client type.');
        }

        $base = $this->validatedBaseUrl($baseUrl);

        if (in_array($operation, ['normal-enqueue', 'fast-enqueue'], true)) {
            return $base.'/api/'.$clientType.'/async/'.$operation;
        }

        if (! in_array($operation, self::SYNC_METHODS, true)) {
            throw new InvalidArgumentException('Unsupported RC_TICS.IS_V1.1 synchronous operation.');
        }

        return $base.'/api/'.$clientType.'/sync/'.$operation;
    }

    private function validatedBaseUrl(string $baseUrl): string
    {
        $parts = parse_url(trim($baseUrl));

        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== 'tp.tax.gov.ir'
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || isset($parts['query'])
            || isset($parts['fragment'])
            || ! in_array(rtrim((string) ($parts['path'] ?? ''), '/'), ['', '/req'], true)) {
            throw new InvalidArgumentException('Moadian API base URL must match the documented HTTPS authority https://tp.tax.gov.ir/req.');
        }

        return 'https://tp.tax.gov.ir/req';
    }
}
