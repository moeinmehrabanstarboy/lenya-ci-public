<?php

namespace App\Services\Integrations;

interface SmsProvider
{
    /**
     * @return array{provider_message_id:?string,status_code:int}
     */
    public function send(string $recipient, string $sender, string $message, string $idempotencyKey): array;
}
