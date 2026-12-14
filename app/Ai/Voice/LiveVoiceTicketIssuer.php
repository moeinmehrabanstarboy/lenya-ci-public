<?php

namespace App\Ai\Voice;

use App\Ai\Core\Gateway\ConversationAccess;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use RuntimeException;

final class LiveVoiceTicketIssuer
{
    public function __construct(
        private readonly ConversationAccess $conversationAccess,
    ) {}

    /**
     * @return array{session_id: string, websocket_url: string, ticket: string, expires_at: int, max_session_seconds: int, audio: array{encoding: string, sample_rate: int, channels: int, frame_samples: int}}
     */
    public function issue(User $user, string $origin): array
    {
        $origin = rtrim(trim($origin), '/');
        $allowedOrigins = array_values(array_filter(array_map(
            static fn (mixed $value): string => is_string($value) ? rtrim(trim($value), '/') : '',
            (array) config('ai_voice.allowed_origins', []),
        )));

        if ($origin === '' || ! in_array($origin, $allowedOrigins, true)) {
            throw new AuthorizationException('The browser origin is not approved for local voice access.');
        }

        $secret = (string) config('ai_voice.stream_secret', '');
        if (strlen($secret) < 32) {
            throw new RuntimeException('The local voice streaming secret is not configured securely.');
        }

        $websocketUrl = trim((string) config('ai_voice.websocket_url', ''));
        $parts = parse_url($websocketUrl);
        $allowedHosts = array_values(array_filter(array_map(
            static fn (mixed $host): string => is_string($host) ? strtolower(trim($host)) : '',
            (array) config('ai_voice.allowed_hosts', []),
        )));

        if (
            ! is_array($parts)
            || ! isset($parts['scheme'], $parts['host'], $parts['port'])
            || ! in_array(strtolower((string) $parts['scheme']), ['ws', 'wss'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || ($parts['path'] ?? '') !== '/live'
            || ! in_array(strtolower((string) $parts['host']), $allowedHosts, true)
        ) {
            throw new RuntimeException('The local voice WebSocket URL is not an approved private endpoint.');
        }

        $appScheme = strtolower((string) parse_url((string) config('app.url'), PHP_URL_SCHEME));
        if ($appScheme === 'https' && strtolower((string) $parts['scheme']) !== 'wss') {
            throw new RuntimeException('An HTTPS application requires a secure WSS voice endpoint.');
        }

        $tenantId = $this->conversationAccess->currentTenantId();
        $workspace = $this->conversationAccess->currentWorkspaceFor($user);
        if ($workspace && (int) $workspace->tenant_id !== $tenantId) {
            throw new AuthorizationException('The active workspace does not belong to the authenticated tenant.');
        }

        $now = now()->timestamp;
        $ttl = max(15, min(60, (int) config('ai_voice.stream_ticket_ttl', 45)));
        $sessionId = (string) Str::uuid();
        $claims = [
            'iss' => 'lenya-app',
            'aud' => 'lenya-local-voice',
            'ver' => 1,
            'jti' => bin2hex(random_bytes(16)),
            'sid' => $sessionId,
            'sub' => (string) $user->getKey(),
            'tenant_id' => $tenantId,
            'workspace_id' => $workspace ? (int) $workspace->getKey() : null,
            'origin' => $origin,
            'iat' => $now,
            'exp' => $now + $ttl,
        ];

        $payload = $this->base64UrlEncode(json_encode(
            $claims,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));
        $signature = $this->base64UrlEncode(hash_hmac('sha256', $payload, $secret, true));

        return [
            'session_id' => $sessionId,
            'websocket_url' => $websocketUrl,
            'ticket' => $payload.'.'.$signature,
            'expires_at' => $now + $ttl,
            'max_session_seconds' => max(60, min(1800, (int) config('ai_voice.max_session_seconds', 900))),
            'audio' => [
                'encoding' => 'pcm_s16le',
                'sample_rate' => 16000,
                'channels' => 1,
                'frame_samples' => 320,
            ],
        ];
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
