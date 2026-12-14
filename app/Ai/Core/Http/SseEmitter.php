<?php

namespace App\Ai\Core\Http;

class SseEmitter
{
    /** @param array<string, mixed> $payload */
    public static function emit(string $event, array $payload): void
    {
        $encoded = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        echo 'event: '.$event."\n";
        echo 'data: '.($encoded === false ? '{}' : $encoded)."\n\n";

        if (ob_get_level() > 0) {
            @ob_flush();
        }

        flush();
    }
}
