<?php

namespace App\Ai\Core\Runtime;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class OllamaModelDiscovery
{
    public function __construct(
        private readonly RuntimeEndpointPolicy $endpointPolicy,
    ) {}

    /**
     * Return installed local models. Null means the endpoint could not be queried;
     * an empty array means it answered but no usable local model was found.
     *
     * @return array<int, array{name: string, family: ?string, parameter_size: ?string, quantization_level: ?string, size: ?int}>|null
     */
    public function installedModels(string $baseUrl, bool $refresh = false): ?array
    {
        $baseUrl = rtrim(trim($baseUrl), '/');
        $this->endpointPolicy->assertLocal($baseUrl);

        $cacheSeconds = max(0, (int) config('ai.runtime.discovery_cache_seconds', 30));
        $cacheKey = 'lenya-ai:ollama-model-discovery:'.hash('sha256', $baseUrl);
        $cache = $this->cacheStore();

        if (! $refresh && $cacheSeconds > 0) {
            try {
                $cached = $cache->get($cacheKey);

                if (is_array($cached)) {
                    return $cached;
                }
            } catch (Throwable) {
                // Model discovery must remain usable when the optional cache is unavailable.
            }
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(max(1, (int) config('ai.runtime.connect_timeout', 3)))
                ->timeout(max(2, (int) config('ai.runtime.health_timeout', 2)))
                ->withOptions(['allow_redirects' => false])
                ->get($baseUrl.'/api/tags');
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $payload = $response->json();

        if (! is_array($payload) || ! is_array($payload['models'] ?? null)) {
            return null;
        }

        $models = [];

        foreach ($payload['models'] as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            $name = $candidate['name'] ?? $candidate['model'] ?? null;

            if (! is_string($name) || ! self::isLocalModelName($name)) {
                continue;
            }

            $details = is_array($candidate['details'] ?? null) ? $candidate['details'] : [];
            $family = $details['family'] ?? null;
            $parameterSize = $details['parameter_size'] ?? null;
            $quantization = $details['quantization_level'] ?? null;
            $size = $candidate['size'] ?? null;

            $models[] = [
                'name' => trim($name),
                'family' => is_string($family) ? $family : null,
                'parameter_size' => is_string($parameterSize) ? $parameterSize : null,
                'quantization_level' => is_string($quantization) ? $quantization : null,
                'size' => is_numeric($size) ? (int) $size : null,
            ];
        }

        usort(
            $models,
            static fn (array $left, array $right): int => strcasecmp($left['name'], $right['name']),
        );

        if ($cacheSeconds > 0) {
            try {
                $cache->put($cacheKey, $models, $cacheSeconds);
            } catch (Throwable) {
                // A cache outage must not prevent use of a healthy local Ollama endpoint.
            }
        }

        return $models;
    }

    /**
     * @param  array<int, array{name: string, family?: ?string}>  $models
     * @param  array<int, string>  $preferredModels
     * @return array{name: string, family: ?string, parameter_size: ?string, quantization_level: ?string, size: ?int}|null
     */
    public function selectModel(array $models, array $preferredModels = []): ?array
    {
        if ($models === []) {
            return null;
        }

        $modelsByName = [];

        foreach ($models as $model) {
            if (is_string($model['name'] ?? null)) {
                $modelsByName[strtolower($model['name'])] = $model;
            }
        }

        foreach ($preferredModels as $preferredModel) {
            if (! is_string($preferredModel)) {
                continue;
            }

            $match = $modelsByName[strtolower(trim($preferredModel))] ?? null;

            if (is_array($match)) {
                return $match;
            }
        }

        usort($models, static function (array $left, array $right): int {
            $leftIsQwen = str_contains(strtolower((string) ($left['family'] ?? '')), 'qwen')
                || str_starts_with(strtolower((string) ($left['name'] ?? '')), 'qwen');
            $rightIsQwen = str_contains(strtolower((string) ($right['family'] ?? '')), 'qwen')
                || str_starts_with(strtolower((string) ($right['name'] ?? '')), 'qwen');

            if ($leftIsQwen !== $rightIsQwen) {
                return $leftIsQwen ? -1 : 1;
            }

            return strcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
        });

        return $models[0] ?? null;
    }


    /**
     * Inspect model capabilities without returning license text or raw model metadata.
     *
     * @return array{capabilities: array<int, string>, supports_tools: bool, supports_thinking: bool, supports_vision: bool, context_length: ?int}|null
     */
    public function describeModel(string $baseUrl, string $model, bool $refresh = false): ?array
    {
        if (! self::isLocalModelName($model)) {
            return null;
        }

        $payload = $this->requestJson(
            $baseUrl,
            'POST',
            '/api/show',
            ['model' => trim($model), 'verbose' => false],
            max(30, (int) config('ai.runtime.model_details_cache_seconds', 300)),
            $refresh,
        );

        if ($payload === null) {
            return null;
        }

        $capabilities = is_array($payload['capabilities'] ?? null)
            ? array_values(array_unique(array_filter(
                $payload['capabilities'],
                static fn (mixed $capability): bool => is_string($capability) && trim($capability) !== '',
            )))
            : [];

        $thinking = is_array($payload['thinking'] ?? null) ? $payload['thinking'] : [];
        $thinkingValues = is_array($thinking['values'] ?? null) ? $thinking['values'] : [];
        $modelInfo = is_array($payload['model_info'] ?? null) ? $payload['model_info'] : [];
        $contextLength = null;

        foreach ($modelInfo as $key => $value) {
            if (
                is_string($key)
                && str_ends_with($key, '.context_length')
                && is_numeric($value)
            ) {
                $contextLength = (int) $value;
                break;
            }
        }

        if ($contextLength === null && is_numeric($payload['context_length'] ?? null)) {
            $contextLength = (int) $payload['context_length'];
        }

        return [
            'capabilities' => $capabilities,
            'supports_tools' => in_array('tools', $capabilities, true),
            'supports_thinking' => in_array('thinking', $capabilities, true) || $thinkingValues !== [],
            'supports_vision' => in_array('vision', $capabilities, true),
            'context_length' => $contextLength,
        ];
    }

    /**
     * Return resource details for currently loaded local models.
     *
     * @return array<int, array{name: string, size_bytes: ?int, size_vram_bytes: ?int, context_length: ?int, expires_at: ?string}>|null
     */
    public function runningModels(string $baseUrl, bool $refresh = false): ?array
    {
        $payload = $this->requestJson(
            $baseUrl,
            'GET',
            '/api/ps',
            [],
            max(1, (int) config('ai.runtime.running_models_cache_seconds', 3)),
            $refresh,
        );

        if ($payload === null || ! is_array($payload['models'] ?? null)) {
            return null;
        }

        $models = [];

        foreach ($payload['models'] as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            $name = $candidate['name'] ?? $candidate['model'] ?? null;

            if (! is_string($name) || ! self::isLocalModelName($name)) {
                continue;
            }

            $models[] = [
                'name' => trim($name),
                'size_bytes' => is_numeric($candidate['size'] ?? null) ? (int) $candidate['size'] : null,
                'size_vram_bytes' => is_numeric($candidate['size_vram'] ?? null) ? (int) $candidate['size_vram'] : null,
                'context_length' => is_numeric($candidate['context_length'] ?? null) ? (int) $candidate['context_length'] : null,
                'expires_at' => is_string($candidate['expires_at'] ?? null) ? $candidate['expires_at'] : null,
            ];
        }

        return $models;
    }

    public static function isLocalModelName(string $name): bool
    {
        $name = trim($name);

        if ($name === '') {
            return false;
        }

        // Ollama cloud references are not local inference artifacts.
        return preg_match('/:cloud(?:$|[-_])/i', $name) !== 1;
    }


    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function requestJson(
        string $baseUrl,
        string $method,
        string $path,
        array $data = [],
        int $cacheSeconds = 0,
        bool $refresh = false,
    ): ?array {
        $baseUrl = rtrim(trim($baseUrl), '/');
        $this->endpointPolicy->assertLocal($baseUrl);

        $cacheKey = 'lenya-ai:ollama-inspection:'.hash(
            'sha256',
            $baseUrl.'|'.$method.'|'.$path.'|'.json_encode($data),
        );
        $cache = $this->cacheStore();

        if (! $refresh && $cacheSeconds > 0) {
            try {
                $cached = $cache->get($cacheKey);

                if (is_array($cached)) {
                    return $cached;
                }
            } catch (Throwable) {
                // Optional diagnostics cache failures must not break model inference.
            }
        }

        try {
            $request = Http::acceptJson()
                ->connectTimeout(max(1, (int) config('ai.runtime.connect_timeout', 3)))
                ->timeout(max(2, (int) config('ai.runtime.health_timeout', 2)))
                ->withOptions(['allow_redirects' => false]);

            $response = match (strtoupper($method)) {
                'POST' => $request->post($baseUrl.$path, $data),
                'GET' => $request->get($baseUrl.$path),
                default => null,
            };
        } catch (ConnectionException) {
            return null;
        }

        if ($response === null || ! $response->successful()) {
            return null;
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            return null;
        }

        if ($cacheSeconds > 0) {
            try {
                $cache->put($cacheKey, $payload, $cacheSeconds);
            } catch (Throwable) {
                // A failed cache write must not affect a healthy local runtime.
            }
        }

        return $payload;
    }

    private function cacheStore(): mixed
    {
        $storeName = config('ai.concurrency.cache_store');

        return Cache::store(is_string($storeName) && $storeName !== '' ? $storeName : null);
    }
} 
