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

        $response = Http::acceptJson()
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
