<?php

namespace App\Ai\Core\Runtime;

use GuzzleHttp\Psr7\Exception\TimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OllamaChatRuntime implements LocalModelRuntime
{
    public function __construct(
        private readonly RuntimeEndpointPolicy $endpointPolicy,
        private readonly ?string $configuredBaseUrl = null,
        private readonly ?string $configuredModel = null,
    ) {}

    public function stream(array $messages, array $options = []): iterable
    {
        $model = $this->model();

        if ($model === '') {
            throw new RuntimeUnavailableException('runtime_not_configured');
        }

        $thinkingMode = $options['think'] ?? config('ai.runtime.think');

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'stream' => true,
            'options' => [
                'temperature' => (float) ($options['temperature'] ?? config('ai.runtime.temperature', 0.2)),
                'num_predict' => max(1, (int) ($options['max_tokens'] ?? config('ai.runtime.max_tokens', 1024))),
                'num_ctx' => max(512, (int) config('ai.runtime.context_tokens', 8192)),
            ],
        ];

        if (is_bool($thinkingMode)) {
            $payload['think'] = $thinkingMode;
        }

        if (is_array($options['tools'] ?? null) && $options['tools'] !== []) {
            $payload['tools'] = $options['tools'];
        }

        $requestTimeout = max(
            1,
            min(300, (int) ($options['request_timeout_seconds'] ?? config('ai.runtime.timeout', 60))),
        );
        $baseUrl = $this->baseUrl();
        $requestStartedAt = hrtime(true);
        $encodedPayload = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        // Keep diagnostics useful without ever logging prompts, tool schemas, or user content.
        $diagnostics = [
            'request_id' => is_string($options['request_id'] ?? null) ? $options['request_id'] : null,
            'model' => $model,
            'endpoint_host' => parse_url($baseUrl, PHP_URL_HOST) ?: null,
            'message_count' => count($messages),
            'tool_count' => count($payload['tools'] ?? []),
            'payload_bytes' => is_string($encodedPayload) ? strlen($encodedPayload) : null,
        ];

        try {
            $response = Http::acceptJson()
                ->connectTimeout((int) config('ai.runtime.connect_timeout', 3))
                ->timeout($requestTimeout)
                ->withOptions([
                    'stream' => true,
                    'allow_redirects' => false,
                    // Guzzle's streamed-body idle timeout defaults to 60 seconds.
                    // Align it with the request deadline so slow local model prompt evaluation can finish.
                    'read_timeout' => $requestTimeout,
                ])
                ->post($baseUrl.'/api/chat', $payload);
        } catch (ConnectionException $exception) {
            Log::warning('ai.runtime.connection_failed', $diagnostics + [
                'exception' => $exception::class,
                'duration_ms' => (int) round((hrtime(true) - $requestStartedAt) / 1_000_000),
            ]);

            throw new RuntimeUnavailableException('runtime_unavailable');
        }

        if (! $response->successful()) {
            $remoteError = $response->json('error');
            $remoteError = is_string($remoteError)
                ? mb_substr(trim((string) preg_replace('/[\\x00-\\x1F\\x7F]/u', ' ', $remoteError)), 0, 500, 'UTF-8')
                : null;

            Log::warning('ai.runtime.http_error', $diagnostics + [
                'http_status' => $response->status(),
                'remote_error' => $remoteError,
                'response_bytes' => strlen($response->body()),
                'duration_ms' => (int) round((hrtime(true) - $requestStartedAt) / 1_000_000),
            ]);

            throw new RuntimeUnavailableException(
                $response->status() === 404 ? 'runtime_model_unavailable' : 'runtime_unavailable',
            );
        }

        $body = $response->toPsrResponse()->getBody();
        $buffer = '';

        try {
            while (! $body->eof()) {
                $chunk = $body->read(4096);

                if ($chunk === '') {
                    continue;
                }

                $buffer .= $chunk;

                while (($newline = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $newline));
                    $buffer = substr($buffer, $newline + 1);

                    if ($line === '') {
                        continue;
                    }

                    $decoded = json_decode($line, true);

                    if (! is_array($decoded)) {
                        throw new RuntimeUnavailableException('runtime_invalid_stream');
                    }

                    foreach ($this->parsePayload($decoded, $diagnostics) as $runtimeChunk) {
                        yield $runtimeChunk;
                    }

                    if (($decoded['done'] ?? false) === true) {
                        return;
                    }
                }
            }
        } catch (ConnectionException|TimeoutException $exception) {
            Log::warning('ai.runtime.stream_interrupted', $diagnostics + [
                'exception' => $exception::class,
                'duration_ms' => (int) round((hrtime(true) - $requestStartedAt) / 1_000_000),
            ]);

            throw new RuntimeUnavailableException('runtime_stream_interrupted');
        }

        $lastLine = trim($buffer);

        if ($lastLine !== '') {
            $decoded = json_decode($lastLine, true);

            if (! is_array($decoded)) {
                throw new RuntimeUnavailableException('runtime_invalid_stream');
            }

            foreach ($this->parsePayload($decoded, $diagnostics) as $runtimeChunk) {
                yield $runtimeChunk;
            }

            if (($decoded['done'] ?? false) === true) {
                return;
            }
        }

        // Ollama must send its terminal done marker. EOF alone is not success.
        throw new RuntimeUnavailableException('runtime_stream_interrupted');
    }

    /** @return iterable<RuntimeChunk> */
    private function parsePayload(array $payload, array $diagnostics = []): iterable
    {
        if (isset($payload['error'])) {
            $remoteError = $payload['error'];
            $remoteError = is_string($remoteError)
                ? mb_substr(trim((string) preg_replace('/[\\x00-\\x1F\\x7F]/u', ' ', $remoteError)), 0, 500, 'UTF-8')
                : null;

            Log::warning('ai.runtime.generation_error', $diagnostics + [
                'remote_error' => $remoteError,
            ]);

            throw new RuntimeUnavailableException('runtime_generation_failed');
        }

        $content = data_get($payload, 'message.content');

        if (is_string($content) && $content !== '') {
            yield RuntimeChunk::text($content);
        }

        $toolCalls = data_get($payload, 'message.tool_calls', []);

        if (is_array($toolCalls) && $toolCalls !== []) {
            if (count($toolCalls) !== 1) {
                throw new RuntimeUnavailableException('multiple_tool_calls_not_supported');
            }

            $toolCall = $toolCalls[0];
            $toolKey = data_get($toolCall, 'function.name');
            $arguments = data_get($toolCall, 'function.arguments', []);

            if (is_string($arguments)) {
                $arguments = json_decode($arguments, true);
            }

            if (! is_string($toolKey)
                || trim($toolKey) === ''
                || ! is_array($arguments)) {
                throw new RuntimeUnavailableException('runtime_invalid_tool_call');
            }

            yield RuntimeChunk::toolCall($toolKey, $arguments);
        }
    }

    public function health(): array
    {
        $model = $this->model();

        if ($model === '') {
            return ['status' => 'unconfigured', 'driver' => 'ollama'];
        }

        try {
            $baseUrl = $this->baseUrl();
        } catch (RuntimeUnavailableException $exception) {
            return [
                'status' => 'blocked',
                'driver' => 'ollama',
                'reason' => $exception->stableCode(),
            ];
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout((int) config('ai.runtime.health_timeout', 2))
                ->timeout((int) config('ai.runtime.health_timeout', 2))
                ->withOptions(['allow_redirects' => false])
                ->get($baseUrl.'/api/tags');

            if ($response->failed()) {
                return ['status' => 'unavailable', 'driver' => 'ollama'];
            }

            $models = $response->json('models', []);
            $available = collect(is_array($models) ? $models : [])
                ->contains(fn ($candidate): bool => is_array($candidate) && ($candidate['name'] ?? null) === $model);

            return [
                'status' => $available ? 'ready' : 'model_unavailable',
                'driver' => 'ollama',
                'model' => $model,
            ];
        } catch (ConnectionException) {
            return ['status' => 'unavailable', 'driver' => 'ollama'];
        }
    }

    private function baseUrl(): string
    {
        $baseUrl = $this->configuredBaseUrl
            ?? (string) config('ai.runtime.base_url', 'http://127.0.0.1:11434');
        $this->endpointPolicy->assertLocal($baseUrl);

        return rtrim($baseUrl, '/');
    }

    private function model(): string
    {
        return trim($this->configuredModel ?? (string) config('ai.runtime.model', ''));
    }
}
