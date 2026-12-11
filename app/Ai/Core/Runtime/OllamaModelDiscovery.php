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

    public static function isLocalModelName(string $name): bool
    {
        $name = trim($name);

        if ($name === '') {
            return false;
        }

        // Ollama cloud references are not local inference artifacts.
        return preg_match('/:cloud(?:$|[-_])/i', $name) !== 1;
    }

    private function cacheStore(): mixed
    {
        $storeName = config('ai.concurrency.cache_store');

        return Cache::store(is_string($storeName) && $storeName !== '' ? $storeName : null);
    }
}
