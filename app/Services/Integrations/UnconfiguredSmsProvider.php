<?php

namespace App\Services\Integrations;

final class UnconfiguredSmsProvider implements SmsProvider
{
    public function __construct(private readonly string $driver)
    {
    }

    public function send(string $recipient, string $sender, string $message, string $idempotencyKey): array
    {
        throw new SmsProviderException(
            'Adapter سرویس‌دهنده پیامک ['.$this->driver.'] ثبت نشده است؛ ارسال انجام نشد.',
            false,
            'provider_adapter_missing',
        );
    }
}
