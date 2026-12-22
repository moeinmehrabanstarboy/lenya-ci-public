<?php

namespace App\Services\Integrations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class HttpSmsProvider implements SmsProvider
{
    public function send(string $recipient, string $sender, string $message, string $idempotencyKey): array
    {
        $url = (string) config('services.sms.api_url');
        $apiKey = (string) config('services.sms.api_key');

        if (! config('services.sms.enabled') || $url === '' || $apiKey === '') {
            throw new SmsProviderException('سرویس‌دهنده پیامک در Environment پیکربندی نشده است.', false, 'provider_configuration_missing');
        }

        $parts = parse_url($url);
        $host = is_array($parts) && is_string($parts['host'] ?? null)
            ? strtolower(rtrim($parts['host'], '.'))
            : '';
        $allowedHosts = config('services.sms.allowed_hosts', []);
        $allowedHosts = is_array($allowedHosts)
            ? array_map(static fn ($value): string => strtolower(rtrim(trim((string) $value), '.')), $allowedHosts)
            : [];

        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || ! in_array($host, $allowedHosts, true)) {
            throw new SmsProviderException('نشانی سرویس‌دهنده پیامک باید HTTPS و روی میزبان دقیقاً مجازشده در SMS_ALLOWED_HOSTS باشد.', false, 'provider_endpoint_not_allowed');
        }

        $records = dns_get_record($host, DNS_A);
        $addresses = [];
        foreach (is_array($records) ? $records : [] as $record) {
            if (isset($record['ip']) && is_string($record['ip'])) {
                $addresses[] = $record['ip'];
            }
        }

        if ($addresses === []) {
            $fallback = gethostbynamel($host);
            $addresses = is_array($fallback) ? $fallback : [];
        }

        $publicAddresses = array_values(array_unique(array_filter(
            $addresses,
            static fn (string $ip): bool => filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            ) !== false,
        )));

        if ($publicAddresses === [] || ! extension_loaded('curl') || ! defined('CURLOPT_RESOLVE')) {
            throw new SmsProviderException('میزبان Provider پیامک باید به IPv4 عمومی resolve شود و cURL DNS pinning در سرور فعال باشد.', false, 'provider_dns_pinning_unavailable');
        }

        try {
            $response = Http::withOptions([
                'allow_redirects' => false,
                'proxy' => '',
                'curl' => [
                    CURLOPT_RESOLVE => [$host.':443:'.$publicAddresses[0]],
                ],
            ])
                ->acceptJson()
                ->asJson()
                ->withToken($apiKey)
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->timeout((int) config('services.sms.timeout', 10))
                ->post($url, [
                    'to' => $recipient,
                    'from' => $sender,
                    'text' => $message,
                    'idempotency_key' => $idempotencyKey,
                ]);
        } catch (ConnectionException $exception) {
            throw new SmsProviderException(
                'ارتباط شبکه با سرویس‌دهنده پیامک موقتاً برقرار نشد.',
                true,
                'provider_connection_failed',
                null,
                $exception,
                outcomeUnknown: true,
            );
        }

        if (! $response->successful()) {
            $status = $response->status();
            $retryable = in_array($status, [408, 425, 429], true) || $status >= 500;
            // A timeout or server error can happen after the provider accepted
            // the message. HTTP 429 is treated as an explicit rate-limit refusal.
            $outcomeUnknown = in_array($status, [408, 425], true) || $status >= 500;

            throw new SmsProviderException(
                'سرویس‌دهنده پیامک درخواست را با HTTP '.$status.' نپذیرفت.',
                $retryable,
                'provider_http_error',
                $status,
                outcomeUnknown: $outcomeUnknown,
            );
        }

        $payload = $response->json();
        $providerId = is_array($payload)
            ? ($payload['message_id'] ?? $payload['id'] ?? null)
            : null;

        $normalizedProviderId = is_string($providerId) || is_int($providerId)
            ? trim((string) $providerId)
            : '';

        return [
            'provider_message_id' => $normalizedProviderId !== '' ? substr($normalizedProviderId, 0, 120) : null,
            'status_code' => $response->status(),
        ];
    }
}
