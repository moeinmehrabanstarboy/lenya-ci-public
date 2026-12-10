<?php

namespace App\Ai\Core\Runtime;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FreeApiChatRuntime implements LocalModelRuntime
{
    /** @var array<string, array{base_url: string, model: string, api_key: string, free_tier_confirmed: bool}> */
    private const FREE_PROVIDER_MODELS = [
        'openrouter' => [],
        'gemini' => ['gemini-3.8-flash'],
        'groq' => ['openai/gpt-oss-20b'],
        'groq_oss120b' => ['openai/gpt-oss-120b'],
        'groq_qwen' => ['qwen/qwen3.8-27b'],
        'cloudflare' => ['@cf/zai-org/glm-4.7-flash'],
        'cloudflare_gemma' => ['@cf/google/gemma-4-26b-a4b-it'],
    ];

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options
     * @return iterable<RuntimeChunk>
     */
    public function stream(array $messages, array $options = []): iterable
    {
        $providers = $this->configuredProviders();

        if ($providers === []) {
            throw new RuntimeUnavailableException('runtime_not_configured');
        }

        $lastFailure = null;

        foreach ($providers as $providerId => $provider) {
            $emitted = false;
            Log::debug('ai.api_provider.attempt', [
                'provider' => $providerId,
                'model' => $provider['model'],
            ]);

            try {
                foreach ($this->streamFromProvider($providerId, $provider, $messages, $options) as $chunk) {
                    $emitted = true;
                    yield $chunk;
                }

                if ($emitted) {
                    return;
                }

                $lastFailure = new RuntimeUnavailableException('empty_response');
            } catch (RuntimeUnavailableException $exception) {
                $this->cooldownAfterFailure($providerId, $provider['model'], $exception);

                // Restarting on another provider after visible output would duplicate user-visible text/actions.
                if ($emitted) {
                    throw $exception;
                }

                $lastFailure = $exception;
                Log::notice('ai.api_provider.fallback', [
                    'provider' => $providerId,
                    'failure_code' => $exception->stableCode(),
                ]);
            }
        }

        throw $lastFailure ?? new RuntimeUnavailableException('runtime_unavailable');
    }

    /** @return array<string, mixed> */
    public function health(): array
    {
        $configured = $this->configuredProviders(false);
        $available = array_filter(
            $configured,
            fn (array $provider, string $providerId): bool => ! $this->isCoolingDown($providerId, $provider['model']),
            ARRAY_FILTER_USE_BOTH,
        );

        return [
            'status' => $configured === []
                ? 'unconfigured'
                : ($available === [] ? 'cooldown' : 'ready'),
            'driver' => 'free-api-failover',
            'configured_providers' => array_keys($configured),
            'available_providers' => array_keys($available),
            'provider_count' => count($available),
            'data_processing_approved' => (bool) config('ai.api.data_processing_approved', false),
        ];
    }

    /**
     * @return array<string, array{base_url: string, model: string, api_key: string, free_tier_confirmed: bool}>
     */
    private function configuredProviders(bool $skipCoolingDown = true): array
    {
        if (! config('ai.api.data_processing_approved', false)) {
            return [];
        }

        $configured = config('ai.api.providers', []);
        $order = config('ai.api.provider_order', []);
        $providers = [];

        if (! is_array($configured) || ! is_array($order)) {
            return [];
        }

        foreach ($order as $providerId) {
            if (! is_string($providerId) || ! isset(self::FREE_PROVIDER_MODELS[$providerId])) {
                continue;
            }

            $provider = $configured[$providerId] ?? null;

            if (! is_array($provider)) {
                continue;
            }

            $baseUrl = $provider['base_url'] ?? null;
            $model = $provider['model'] ?? null;
            $apiKey = $provider['api_key'] ?? null;

            if (! is_string($baseUrl)
                || ! $this->isTrustedProviderUrl($providerId, $baseUrl)
                || ! is_string($model)
                || ! $this->isAllowedFreeModel($providerId, $model)
                || ! is_string($apiKey)
                || trim($apiKey) === ''
                || ! (bool) ($provider['free_tier_confirmed'] ?? false)) {
                continue;
            }

            if ($skipCoolingDown && $this->isCoolingDown($providerId, trim($model))) {
                continue;
            }

            $providers[$providerId] = [
                'base_url' => rtrim($baseUrl, '/'),
                'model' => trim($model),
                'api_key' => trim($apiKey),
                'free_tier_confirmed' => true,
            ];
        }

        return $providers;
    }

    private function isTrustedProviderUrl(string $providerId, string $url): bool
    {
        $expectedHosts = [
            'openrouter' => 'openrouter.ai',
            'gemini' => 'generativelanguage.googleapis.com',
            'groq' => 'api.groq.com',
            'groq_oss120b' => 'api.groq.com',
            'groq_qwen' => 'api.groq.com',
            'cloudflare' => 'api.cloudflare.com',
            'cloudflare_gemma' => 'api.cloudflare.com',
        ];

        $parts = parse_url($url);

        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && strtolower((string) ($parts['host'] ?? '')) === ($expectedHosts[$providerId] ?? null)
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['query'])
            && ! isset($parts['fragment']);
    }

    private function isAllowedFreeModel(string $providerId, string $model): bool
    {
        if ($providerId === 'openrouter') {
            return $model === 'openrouter/free' || str_ends_with($model, ':free');
        }

        return in_array($model, self::FREE_PROVIDER_MODELS[$providerId] ?? [], true);
    }

    /**
     * @param  array{base_url: string, model: string, api_key: string, free_tier_confirmed: bool}  $provider
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options
     * @return iterable<RuntimeChunk>
     */
    private function streamFromProvider(
        string $providerId,
        array $provider,
        array $messages,
        array $options,
    ): iterable {
        $payload = [
            'model' => $provider['model'],
            'messages' => $messages,
            'stream' => true,
            'temperature' => (float) ($options['temperature'] ?? config('ai.runtime.temperature', 0.2)),
            'max_tokens' => max(1, (int) ($options['max_tokens'] ?? config('ai.runtime.max_tokens', 1024))),
        ];

        if (is_array($options['tools'] ?? null) && $options['tools'] !== []) {
            $payload['tools'] = $options['tools'];
            $payload['tool_choice'] = 'auto';
        }

        $headers = [
            'Authorization' => 'Bearer '.$provider['api_key'],
            'Accept' => 'text/event-stream',
            'Content-Type' => 'application/json',
        ];

        if ($providerId === 'openrouter') {
            $headers['HTTP-Referer'] = (string) config('app.url', 'https://lenya.app');
            $headers['X-Title'] = (string) config('app.name', 'Lenya');
        }

        try {
            $response = Http::withHeaders($headers)
                ->connectTimeout(max(1, (int) config('ai.api.connect_timeout', 5)))
                ->timeout(max(5, (int) config('ai.api.timeout', 90)))
                ->withOptions(['stream' => true, 'allow_redirects' => false])
                ->post($provider['base_url'].'/chat/completions', $payload);
        } catch (ConnectionException) {
            $this->cooldownProvider($providerId, $provider['model'], 60);
            throw new RuntimeUnavailableException('api_provider_connection_failed');
        }

        if (! $response->successful()) {
            $status = $response->status();
            $this->cooldownProvider(
                $providerId,
                $provider['model'],
                $this->retryAfterSeconds($response->header('Retry-After'), $status),
            );
            throw $this->exceptionForStatus($status);
        }

        $body = $response->toPsrResponse()->getBody();
        $buffer = '';
        $sawTerminalMarker = false;
        $sawFinishReason = false;
        $emittedText = false;
        $toolCalls = [];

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

                    if ($line === '' || str_starts_with($line, ':') || ! str_starts_with($line, 'data:')) {
                        continue;
                    }

                    $data = trim(substr($line, 5));

                    if ($data === '[DONE]') {
                        $sawTerminalMarker = true;
                        break 2;
                    }

                    $decoded = json_decode($data, true);

                    if (! is_array($decoded)) {
                        throw new RuntimeUnavailableException('api_provider_invalid_stream');
                    }

                    if (isset($decoded['error'])) {
                        throw new RuntimeUnavailableException('api_provider_generation_failed');
                    }

                    $choice = $decoded['choices'][0] ?? null;
                    if (! is_array($choice)) {
                        continue;
                    }

                    $delta = $choice['delta'] ?? [];
                    if (is_array($delta)) {
                        $content = $delta['content'] ?? null;

                        if (is_string($content) && $content !== '') {
                            if ($toolCalls !== []) {
                                throw new RuntimeUnavailableException('api_provider_invalid_tool_response');
                            }

                            $emittedText = true;
                            yield RuntimeChunk::text($content);
                        }

                        $fragments = $delta['tool_calls'] ?? [];
                        if (is_array($fragments)) {
                            if ($emittedText && $fragments !== []) {
                                throw new RuntimeUnavailableException('api_provider_invalid_tool_response');
                            }

                            foreach ($fragments as $fragment) {
                                if (! is_array($fragment)) {
                                    continue;
                                }

                                // Some OpenAI-compatible endpoints omit the index for their single tool call.
                                $index = is_numeric($fragment['index'] ?? null)
                                    ? (int) $fragment['index']
                                    : 0;
                                $toolCalls[$index] ??= [
                                    'id' => '',
                                    'name' => '',
                                    'arguments' => '',
                                ];

                                if (is_string($fragment['id'] ?? null)) {
                                    $toolCalls[$index]['id'] = $fragment['id'];
                                }

                                $function = $fragment['function'] ?? [];
                                if (is_array($function)) {
                                    if (is_string($function['name'] ?? null)) {
                                        $toolCalls[$index]['name'] .= $function['name'];
                                    }

                                    if (is_string($function['arguments'] ?? null)) {
                                        $toolCalls[$index]['arguments'] .= $function['arguments'];
                                    }
                                }
                            }
                        }
                    }

                    if (($choice['finish_reason'] ?? null) !== null) {
                        $sawFinishReason = true;
                    }
                }
            }
        } catch (ConnectionException) {
            $this->cooldownProvider($providerId, $provider['model'], 60);
            throw new RuntimeUnavailableException(
                $emittedText || $toolCalls !== []
                    ? 'api_provider_stream_interrupted'
                    : 'api_provider_connection_failed',
            );
        }

        $lastLine = trim($buffer);

        if ($lastLine !== '' && str_starts_with($lastLine, 'data:')) {
            $data = trim(substr($lastLine, 5));

            if ($data === '[DONE]') {
                $sawTerminalMarker = true;
            } elseif ($data !== '') {
                $decoded = json_decode($data, true);

                if (! is_array($decoded)) {
                    throw new RuntimeUnavailableException('api_provider_invalid_stream');
                }

                if (isset($decoded['error'])) {
                    throw new RuntimeUnavailableException('api_provider_generation_failed');
                }

                $choice = $decoded['choices'][0] ?? [];
                $delta = is_array($choice) ? ($choice['delta'] ?? []) : [];
                $content = is_array($delta) ? ($delta['content'] ?? null) : null;

                if (is_string($content) && $content !== '') {
                    if ($toolCalls !== []) {
                        throw new RuntimeUnavailableException('api_provider_invalid_tool_response');
                    }

                    $emittedText = true;
                    yield RuntimeChunk::text($content);
                }

                $fragments = is_array($delta) ? ($delta['tool_calls'] ?? []) : [];
                if (is_array($fragments)) {
                    if ($emittedText && $fragments !== []) {
                        throw new RuntimeUnavailableException('api_provider_invalid_tool_response');
                    }

                    foreach ($fragments as $fragment) {
                        if (! is_array($fragment)) {
                            continue;
                        }

                        $index = is_numeric($fragment['index'] ?? null) ? (int) $fragment['index'] : 0;
                        $toolCalls[$index] ??= ['id' => '', 'name' => '', 'arguments' => ''];
                        if (is_string($fragment['id'] ?? null)) {
                            $toolCalls[$index]['id'] = $fragment['id'];
                        }

                        $function = $fragment['function'] ?? [];
                        if (is_array($function)) {
                            if (is_string($function['name'] ?? null)) {
                                $toolCalls[$index]['name'] .= $function['name'];
                            }
                            if (is_string($function['arguments'] ?? null)) {
                                $toolCalls[$index]['arguments'] .= $function['arguments'];
                            }
                        }
                    }
                }

                if (is_array($choice) && ($choice['finish_reason'] ?? null) !== null) {
                    $sawFinishReason = true;
                }
            }
        }

        if (! $sawTerminalMarker && ! $sawFinishReason) {
            throw new RuntimeUnavailableException(
                $emittedText || $toolCalls !== []
                    ? 'api_provider_stream_interrupted'
                    : 'api_provider_empty_response',
            );
        }

        if ($toolCalls !== []) {
            if (count($toolCalls) !== 1) {
                throw new RuntimeUnavailableException('multiple_tool_calls_not_supported');
            }

            $call = reset($toolCalls);
            $arguments = json_decode($call['arguments'], true);

            if (! is_string($call['name'])
                || trim($call['name']) === ''
                || ! is_array($arguments)) {
                throw new RuntimeUnavailableException('api_provider_invalid_tool_call');
            }

            yield RuntimeChunk::toolCall($call['name'], $arguments);
        } elseif (! $emittedText) {
            throw new RuntimeUnavailableException('api_provider_empty_response');
        }
    }

    private function cooldownKey(string $providerId, string $model): string
    {
        $providerFamily = str_starts_with($providerId, 'cloudflare_') ? 'cloudflare' : $providerId;

        return 'lenya-ai:api-provider-cooldown:'.$providerFamily.':'.hash('sha256', $model);
    }

    private function isCoolingDown(string $providerId, string $model): bool
    {
        try {
            return Cache::store($this->cacheStoreName())->has($this->cooldownKey($providerId, $model));
        } catch (Throwable) {
            // Provider routing remains available if an optional cache backend is temporarily unavailable.
            return false;
        }
    }

    private function cooldownProvider(string $providerId, string $model, int $seconds): void
    {
        if ($seconds < 1) {
            return;
        }

        try {
            Cache::store($this->cacheStoreName())->add(
                $this->cooldownKey($providerId, $model),
                true,
                now()->addSeconds(min(86400, $seconds)),
            );
        } catch (Throwable) {
            // Failure to cache a circuit state must not hide a provider response or break failover.
        }
    }

    private function cooldownAfterFailure(
        string $providerId,
        string $model,
        RuntimeUnavailableException $exception,
    ): void {
        $seconds = match ($exception->stableCode()) {
            'api_provider_auth_failed', 'api_provider_model_unavailable' => 3600,
            'api_provider_unavailable' => 300,
            'api_provider_connection_failed', 'api_provider_stream_interrupted' => 60,
            default => 0,
        };

        $this->cooldownProvider($providerId, $model, $seconds);
    }

    private function cacheStoreName(): ?string
    {
        $store = config('ai.concurrency.cache_store');

        return is_string($store) && trim($store) !== '' ? $store : null;
    }

    private function retryAfterSeconds(?string $retryAfter, int $status): int
    {
        if (is_string($retryAfter) && trim($retryAfter) !== '') {
            $value = trim($retryAfter);

            if (ctype_digit($value)) {
                return min(86400, max(5, (int) $value));
            }

            $timestamp = strtotime($value);

            if ($timestamp !== false) {
                return min(86400, max(5, $timestamp - time()));
            }
        }

        return match (true) {
            $status === 401, $status === 403, $status === 404 => 3600,
            in_array($status, [402, 408, 409, 425, 429], true), $status >= 500 => 300,
            default => 0,
        };
    }

    private function exceptionForStatus(int $status): RuntimeUnavailableException
    {
        return match (true) {
            $status === 401, $status === 403 => new RuntimeUnavailableException('api_provider_auth_failed'),
            $status === 404 => new RuntimeUnavailableException('api_provider_model_unavailable'),
            $status === 400, $status === 422 => new RuntimeUnavailableException('api_provider_rejected_request'),
            in_array($status, [402, 408, 409, 425, 429], true), $status >= 500 => new RuntimeUnavailableException('api_provider_unavailable'),
            default => new RuntimeUnavailableException('api_provider_failed'),
        };
    }
}
