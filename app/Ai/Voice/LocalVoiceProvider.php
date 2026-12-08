<?php

namespace App\Ai\Voice;

use App\Ai\Contracts\AiVoiceProvider;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class LocalVoiceProvider implements AiVoiceProvider
{
    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function transcribe(string $audioPath, array $options = []): array
    {
        $endpoint = $this->localEndpoint('asr_endpoint');

        if (! is_file($audioPath) || ! is_readable($audioPath)) {
            throw new RuntimeException('The local voice input is unavailable.');
        }

        $mimeType = strtolower(trim((string) ($options['mime_type'] ?? 'audio/webm')));
        $mimeType = explode(';', $mimeType, 2)[0];
        $extensions = [
            'audio/webm' => 'webm',
            'video/webm' => 'webm',
            'audio/wav' => 'wav',
            'audio/x-wav' => 'wav',
            'audio/mpeg' => 'mp3',
            'audio/mp3' => 'mp3',
            'audio/mp4' => 'm4a',
            'video/mp4' => 'mp4',
            'audio/ogg' => 'ogg',
            'application/ogg' => 'ogg',
            'audio/x-m4a' => 'm4a',
        ];
        $extension = $extensions[$mimeType] ?? null;

        if ($extension === null) {
            throw new RuntimeException('The local ASR input media type is unsupported.');
        }

        $stream = fopen($audioPath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('The local voice input could not be opened.');
        }

        try {
            $response = Http::timeout((int) config('ai_voice.timeout', 60))
                ->connectTimeout((int) config('ai_voice.connect_timeout', 5))
                ->withOptions(['allow_redirects' => false])
                ->acceptJson()
                ->attach('file', $stream, 'voice-input.'.$extension, [
                    'Content-Type' => $mimeType,
                ])
                ->post($endpoint, [
                    'language' => 'fa',
                    'response_format' => 'json',
                ]);
        } finally {
            fclose($stream);
        }

        $this->ensureSuccessful($response, 'ASR');

        $payload = $response->json();
        $text = is_array($payload)
            ? trim((string) ($payload['text'] ?? $payload['transcript'] ?? ''))
            : '';

        if ($text === '') {
            throw new RuntimeException('The local ASR service returned no transcript.');
        }

        return [
            'text' => $text,
            'language' => 'fa',
            'provider' => 'local',
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return iterable<string>|string
     */
    public function synthesize(string $text, array $options = []): iterable|string
    {
        $endpoint = $this->localEndpoint('tts_endpoint');

        if (trim($text) === '') {
            throw new RuntimeException('The local TTS input is empty.');
        }

        $response = Http::timeout((int) config('ai_voice.timeout', 60))
            ->connectTimeout((int) config('ai_voice.connect_timeout', 5))
            ->withOptions(['allow_redirects' => false])
            ->accept('audio/wav')
            ->post($endpoint, [
                'input' => $text,
                'language' => 'fa',
                'format' => 'wav',
            ]);

        $this->ensureSuccessful($response, 'TTS');

        $contentType = strtolower((string) $response->header('Content-Type'));

        if (
            ! str_starts_with($contentType, 'audio/wav')
            && ! str_starts_with($contentType, 'audio/x-wav')
        ) {
            throw new RuntimeException('The local TTS service must return WAV audio.');
        }

        $audio = $response->body();

        if ($audio === '') {
            throw new RuntimeException('The local TTS service returned an empty audio file.');
        }

        return $audio;
    }

    private function localEndpoint(string $key): string
    {
        $endpoint = trim((string) config('ai_voice.'.$key, ''));

        if ($endpoint === '') {
            throw new RuntimeException('The local voice endpoint is not configured.');
        }

        $parts = parse_url($endpoint);

        if (
            ! is_array($parts)
            || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || ! $this->isLocalHost(strtolower(trim((string) $parts['host'], '[]')))
        ) {
            throw new RuntimeException('Only a private local voice endpoint is allowed.');
        }

        return $endpoint;
    }

    private function isLocalHost(string $host): bool
    {
        $allowedHosts = config('ai_voice.allowed_hosts', ['localhost']);
        $allowedHosts = is_array($allowedHosts) ? $allowedHosts : [];
        $allowedHosts = array_values(array_filter(array_map(
            static fn (mixed $allowedHost): string => is_string($allowedHost)
                ? strtolower(trim($allowedHost))
                : '',
            $allowedHosts,
        )));

        if (in_array($host, $allowedHosts, true)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip = ip2long($host);

            if ($ip === false) {
                return false;
            }

            $ranges = [
                ['127.0.0.0', '255.0.0.0'],
                ['10.0.0.0', '255.0.0.0'],
                ['172.16.0.0', '255.240.0.0'],
                ['192.168.0.0', '255.255.0.0'],
            ];

            foreach ($ranges as [$network, $mask]) {
                if (($ip & ip2long($mask)) === (ip2long($network) & ip2long($mask))) {
                    return true;
                }
            }

            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($host);

            return $packed !== false
                && (
                    $packed === inet_pton('::1')
                    || (ord($packed[0]) & 0xFE) === 0xFC
                );
        }

        return false;
    }

    private function ensureSuccessful(Response $response, string $service): void
    {
        if (! $response->successful()) {
            throw new RuntimeException('The configured local '.$service.' service is unavailable.');
        }
    }
}
