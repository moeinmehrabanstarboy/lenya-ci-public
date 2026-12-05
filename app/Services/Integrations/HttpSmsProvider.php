<?php

namespace App\Services\Integrations;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class HttpSmsProvider implements SmsProvider
{
    public function send(string $recipient, string $sender, string $message, string $idempotencyKey): array
    {
        $url = (string) config('services.sms.api_url');
        $apiKey = (string) config('services.sms.api_key');

        if (! config('services.sms.enabled') || $url === '' || $apiKey === '') {
            throw new RuntimeException('سرویس‌دهنده پیامک در Environment پیکربندی نشده است.');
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
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || ! in_array($host, $allowedHosts, true)) {
            throw new RuntimeException('نشانی سرویس‌دهنده پیامک باید HTTPS و روی میزبان دقیقاً مجازشده در SMS_ALLOWED_HOSTS باشد.');
        }

        $response = Http::withOptions(['allow_redirects' => false])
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

        if (! $response->successful()) {
            throw new RuntimeException('درخواست ارسال پیامک توسط سرویس‌دهنده پذیرفته نشد: HTTP '.$response->status());
        }

        $payload = $response->json();
        $providerId = is_array($payload)
            ? ($payload['message_id'] ?? $payload['id'] ?? null)
            : null;

        return [
            'provider_message_id' => is_string($providerId) ? substr($providerId, 0, 120) : null,
            'status_code' => $response->status(),
        ];
    }
}
