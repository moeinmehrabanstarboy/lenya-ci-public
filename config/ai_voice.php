<?php

return [
    'allowed_hosts' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('AI_VOICE_ALLOWED_HOSTS', 'localhost,127.0.0.1')),
    ))),
    'allowed_origins' => (static function (): array {
        $configured = trim((string) env('AI_VOICE_ALLOWED_ORIGINS', ''));

        if ($configured !== '') {
            return array_values(array_unique(array_filter(array_map(
                static fn (string $origin): string => rtrim(trim($origin), '/'),
                explode(',', $configured),
            ))));
        }

        // Match the exact public origin of the installed Laravel app by default.
        // This supports WAMP VirtualHosts and subdirectory installs without
        // weakening the Origin allowlist to arbitrary localhost ports/hosts.
        $parts = parse_url((string) env('APP_URL', 'http://localhost'));

        if (! is_array($parts)
            || ! is_string($parts['scheme'] ?? null)
            || ! is_string($parts['host'] ?? null)) {
            return [];
        }

        $origin = strtolower($parts['scheme']).'://'.strtolower($parts['host']);

        if (isset($parts['port']) && is_int($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return [$origin];
    })(),
    'asr_endpoint' => env('AI_VOICE_ASR_URL'),
    'tts_endpoint' => env('AI_VOICE_TTS_URL'),
    'websocket_url' => env('AI_VOICE_WS_URL', 'ws://127.0.0.1:8090/live'),
    'stream_secret' => env('AI_VOICE_STREAM_SECRET'),
    'stream_ticket_ttl' => (int) env('AI_VOICE_STREAM_TICKET_TTL', 45),
    'max_session_seconds' => (int) env('AI_VOICE_MAX_SESSION_SECONDS', 900),
    'max_connections' => (int) env('AI_VOICE_MAX_CONNECTIONS', 2),
    'timeout' => (int) env('AI_VOICE_TIMEOUT', 60),
    'connect_timeout' => (int) env('AI_VOICE_CONNECT_TIMEOUT', 5),
    'asr_language' => 'fa',
    'tts_format' => 'wav',
    'tts_mime_type' => 'audio/wav',
    'max_audio_kilobytes' => 20480,
    'max_text_characters' => 6000,
    'max_tts_chunk_characters' => 1200,
    'max_tts_session_characters' => 12000,
];
