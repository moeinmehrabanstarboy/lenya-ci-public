<?php

namespace App\Ai\Core\Extensions;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Contracts\AiToolProvider;
use App\Ai\Contracts\AiVoiceProvider;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiExtensionRegistry
{
    /** @param array<string, mixed> $trustedContext
     * @return array<string, array<string, mixed>>
     */
    public function context(array $trustedContext): array
    {
        $contexts = [];
        $contextChars = 0;
        $maxContextChars = max(1024, (int) config('ai.max_context_chars', 16000));

        foreach ($this->tagged('lenya.ai.context-providers') as $provider) {
            if (! $provider instanceof AiContextProvider) {
                continue;
            }

            try {
                $provided = $provider->buildContext($trustedContext);

                if (! is_array($provided) || $provided === []) {
                    continue;
                }

                $encoded = json_encode(
                    $provided,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
                );

                if (! is_string($encoded)) {
                    continue;
                }

                $size = mb_strlen($encoded, 'UTF-8');

                if ($size > max(512, (int) config('ai.max_context_provider_chars', 8000))
                    || $contextChars + $size > $maxContextChars) {
                    Log::notice('ai.context_provider.output_limited', [
                        'provider' => $provider::class,
                        'request_id' => $trustedContext['request_id'] ?? null,
                    ]);

                    continue;
                }

                $contexts[$provider::class] = $provided;
                $contextChars += $size;
            } catch (Throwable) {
                Log::notice('ai.context_provider.failed', [
                    'provider' => $provider::class,
                    'request_id' => $trustedContext['request_id'] ?? null,
                ]);
            }
        }

        return $contexts;
    }

    /**
     * The returned shape is the stable cross-assistant tool definition contract.
     *
     * @param  array<string, mixed>  $trustedContext
     * @return array<int, array{key: string, description: string, parameters: array<string, mixed>, requires_approval: bool}>
     */
    public function toolDefinitions(array $trustedContext): array
    {
        $definitions = [];
        $ambiguousKeys = [];
        $definitionBytes = 0;
        $maximumDefinitions = max(1, (int) config('ai.max_tool_definitions', 32));
        $maximumDefinitionBytes = max(1024, (int) config('ai.max_tool_definitions_bytes', 24000));

        foreach ($this->tagged('lenya.ai.tool-providers') as $provider) {
            if (! $provider instanceof AiToolProvider) {
                continue;
            }

            try {
                foreach ($provider->definitions($trustedContext) as $rawDefinition) {
                    $definition = $this->normalizeToolDefinition($rawDefinition);

                    if ($definition === null) {
                        continue;
                    }

                    $key = $definition['key'];
                    $encodedDefinition = json_encode(
                        $definition,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
                    );

                    if (isset($ambiguousKeys[$key])) {
                        continue;
                    }

                    if (isset($definitions[$key])) {
                        unset($definitions[$key]);
                        $ambiguousKeys[$key] = true;

                        Log::warning('ai.tool_definition.ambiguous', [
                            'tool_key' => $key,
                            'request_id' => $trustedContext['request_id'] ?? null,
                        ]);

                        continue;
                    }

                    if (count($definitions) >= $maximumDefinitions
                        || ! is_string($encodedDefinition)
                        || $definitionBytes + strlen($encodedDefinition) > $maximumDefinitionBytes) {
                        continue;
                    }

                    $definitions[$key] = $definition;
                    $definitionBytes += strlen($encodedDefinition);
                }
            } catch (Throwable $exception) {
                Log::notice('ai.tool_provider.failed', [
                    'provider' => $provider::class,
                    'request_id' => $trustedContext['request_id'] ?? null,
                    'exception' => $exception::class,
                ]);
            }
        }

        return array_values($definitions);
    }

    /**
     * Invokes exactly one registered provider's read-only preview method.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        $matches = [];

        foreach ($this->tagged('lenya.ai.tool-providers') as $provider) {
            if (! $provider instanceof AiToolProvider) {
                continue;
            }

            try {
                foreach ($provider->definitions($trustedContext) as $rawDefinition) {
                    $definition = $this->normalizeToolDefinition($rawDefinition);

                    if ($definition !== null && $definition['key'] === $toolKey) {
                        $matches[] = [$provider, $definition];
                    }
                }
            } catch (Throwable $exception) {
                Log::notice('ai.tool_provider.failed', [
                    'provider' => $provider::class,
                    'request_id' => $trustedContext['request_id'] ?? null,
                    'exception' => $exception::class,
                ]);
            }
        }

        if (count($matches) !== 1) {
            throw new RuntimeUnavailableException(
                count($matches) === 0 ? 'unknown_tool' : 'ambiguous_tool',
            );
        }

        [$provider, $definition] = $matches[0];

        $argumentsJson = json_encode(
            $arguments,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        if (! is_string($argumentsJson)
            || strlen($argumentsJson) > max(256, (int) config('ai.max_tool_arguments_bytes', 12000))) {
            throw new RuntimeUnavailableException('tool_arguments_too_large');
        }

        try {
            $preview = $provider->preview($toolKey, $arguments, $trustedContext);

            if (! is_array($preview)) {
                throw new RuntimeUnavailableException('tool_preview_invalid');
            }

            $encoded = json_encode(
                $preview,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
            );

            if (! is_string($encoded)) {
                throw new RuntimeUnavailableException('tool_preview_invalid');
            }

            if (strlen($encoded) > max(256, (int) config('ai.max_tool_preview_bytes', 20000))) {
                throw new RuntimeUnavailableException('tool_preview_too_large');
            }

            return [
                'tool_key' => $toolKey,
                'requires_approval' => $definition['requires_approval'],
                'result' => $preview,
            ];
        } catch (RuntimeUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('ai.tool_preview.failed', [
                'provider' => $provider::class,
                'tool_key' => $toolKey,
                'request_id' => $trustedContext['request_id'] ?? null,
                'exception' => $exception::class,
            ]);

            throw new RuntimeUnavailableException('tool_preview_failed');
        }
    }

    /** @return array<int, AiVoiceProvider> */
    public function voiceProviders(): array
    {
        return array_values(array_filter(
            $this->tagged('lenya.ai.voice-providers'),
            fn ($provider): bool => $provider instanceof AiVoiceProvider,
        ));
    }

    /** @return array{context: int, tools: int, voice: int} */
    public function counts(): array
    {
        return [
            'context' => count($this->tagged('lenya.ai.context-providers')),
            'tools' => count($this->tagged('lenya.ai.tool-providers')),
            'voice' => count($this->voiceProviders()),
        ];
    }

    /**
     * @return array{key: string, description: string, parameters: array<string, mixed>, requires_approval: bool}|null
     */
    private function normalizeToolDefinition(mixed $definition): ?array
    {
        if (! is_array($definition)) {
            return null;
        }

        $key = $definition['key'] ?? $definition['name'] ?? null;
        $description = $definition['description'] ?? null;
        $parameters = $definition['parameters'] ?? $definition['input_schema'] ?? null;

        if (! is_string($key)
            || preg_match('/^[A-Za-z][A-Za-z0-9._-]{0,127}$/D', $key) !== 1
            || ! is_string($description)
            || trim($description) === ''
            || ! is_array($parameters)
            || ($parameters['type'] ?? null) !== 'object'
            || ! is_array($parameters['properties'] ?? null)) {
            return null;
        }

        $required = $parameters['required'] ?? [];

        if (! is_array($required)
            || array_filter($required, fn ($field): bool => ! is_string($field)) !== []) {
            return null;
        }

        $parameters['required'] = array_values(array_unique($required));
        $parameters['additionalProperties'] = false;

        return [
            'key' => $key,
            'description' => mb_substr(trim($description), 0, 500, 'UTF-8'),
            'parameters' => $parameters,
            'requires_approval' => (bool) ($definition['requires_approval'] ?? true),
        ];
    }

    /** @return array<int, mixed> */
    private function tagged(string $tag): array
    {
        try {
            $services = app()->tagged($tag);

            if (is_array($services)) {
                return array_values($services);
            }

            if ($services instanceof \Traversable) {
                return iterator_to_array($services, false);
            }

            return [];
        } catch (Throwable) {
            return [];
        }
    }
}
