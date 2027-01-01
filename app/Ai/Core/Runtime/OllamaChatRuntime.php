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
            'keep_alive' => (string) config('ai.runtime.keep_alive', '10m'),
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

        $streamStartedAt = hrtime(true);
        $requestTimeout = max(
            1,
            min(300, (int) ($options['request_timeout_seconds'] ?? config('ai.runtime.timeout', 60))),
        );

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
                ->post($this->baseUrl().'/api/chat', $payload);
        } catch (ConnectionException) {
            Log::notice('ai.runtime.connection_failed', [
                'model' => $model,
                'message_count' => count($messages),
                'tool_count' => count($payload['tools'] ?? []),
            ]);

            throw new RuntimeUnavailableException('runtime_unavailable');
        }

        if (! $response->successful()) {
            $status = $response->status();
            $encodedPayload = json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
            );

            Log::notice('ai.runtime.http_failed', [
                'http_status' => $status,
                'model' => $model,
                'message_count' => count($messages),
                'tool_count' => count($payload['tools'] ?? []),
                'payload_bytes' => is_string($encodedPayload) ? strlen($encodedPayload) : null,
            ]);

            if (in_array($status, [400, 413, 422], true)) {
                Log::notice('ai.runtime.request_rejected', [
                    'http_status' => $status,
                    'model' => $model,
                    'message_count' => count($messages),
                    'tool_count' => count($payload['tools'] ?? []),
                    'payload_bytes' => is_string($encodedPayload) ? strlen($encodedPayload) : null,
                ]);

                throw new RuntimeUnavailableException('runtime_request_rejected');
            }

            throw new RuntimeUnavailableException(
                $status === 404
                    ? 'runtime_model_unavailable'
                    : (in_array($status, [401, 403], true)
                        ? 'runtime_authentication_failed'
                        : 'runtime_unavailable'),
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

                    foreach ($this->parsePayload($decoded) as $runtimeChunk) {
                        yield $runtimeChunk;
                    }

                    if (($decoded['done'] ?? false) === true) {
                        $this->logTerminalMetrics($decoded, $model, count($messages), count($payload['tools'] ?? []), $streamStartedAt);

                        return;
                    }
                }
            }
        } catch (ConnectionException|TimeoutException) {
            throw new RuntimeUnavailableException('runtime_stream_interrupted');
        }

        $lastLine = trim($buffer);

        if ($lastLine !== '') {
            $decoded = json_decode($lastLine, true);

            if (! is_array($decoded)) {
                throw new RuntimeUnavailableException('runtime_invalid_stream');
            }

            foreach ($this->parsePayload($decoded) as $runtimeChunk) {
                yield $runtimeChunk;
            }

            if (($decoded['done'] ?? false) === true) {
                $this->logTerminalMetrics($decoded, $model, count($messages), count($payload['tools'] ?? []), $streamStartedAt);

                return;
            }
        }

        // Ollama must send its terminal done marker. EOF alone is not success.
        throw new RuntimeUnavailableException('runtime_stream_interrupted');
    }

    /** @return iterable<RuntimeChunk> */
    private function parsePayload(array $payload): iterable
    {
        if (isset($payload['error'])) {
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


    /**
     * Log only numeric Ollama timing/token metadata. Message text, prompts,
     * tool arguments and model output are deliberately excluded.
     *
     * @param  array<string, mixed>  $payload
     */
    private function logTerminalMetrics(
        array $payload,
        string $model,
        int $messageCount,
        int $toolCount,
        int $streamStartedAt,
    ): void {
        $number = static function (string $key) use ($payload): ?float {
            $value = $payload[$key] ?? null;

            return (is_int($value) || is_float($value))
                && is_finite((float) $value)
                && $value >= 0
                    ? (float) $value
                    : null;
        };
        $milliseconds = static fn (?float $nanoseconds): ?float => $nanoseconds === null
            ? null
            : round($nanoseconds / 1_000_000, 2);
        $tokensPerSecond = static function (?float $tokens, ?float $durationNs): ?float {
            if ($tokens === null || $durationNs === null || $durationNs <= 0) {
                return null;
            }

            return round($tokens / ($durationNs / 1_000_000_000), 2);
        };

        $promptTokens = $number('prompt_eval_count');
        $promptDuration = $number('prompt_eval_duration');
        $generatedTokens = $number('eval_count');
        $generationDuration = $number('eval_duration');

        Log::debug('ai.runtime.ollama.metrics', [
            'model' => $model,
            'message_count' => $messageCount,
            'tool_count' => $toolCount,
            'client_elapsed_ms' => round((hrtime(true) - $streamStartedAt) / 1_000_000, 2),
            'total_duration_ms' => $milliseconds($number('total_duration')),
            'load_duration_ms' => $milliseconds($number('load_duration')),
            'prompt_eval_count' => $promptTokens,
            'prompt_eval_duration_ms' => $milliseconds($promptDuration),
            'prompt_eval_tokens_per_second' => $tokensPerSecond($promptTokens, $promptDuration),
            'eval_count' => $generatedTokens,
            'eval_duration_ms' => $milliseconds($generationDuration),
            'eval_tokens_per_second' => $tokensPerSecond($generatedTokens, $generationDuration),
        ]);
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
