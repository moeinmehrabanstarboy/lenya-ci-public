<?php

namespace App\Ai\Core\Extensions;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Contracts\AiToolProvider;
use App\Ai\Contracts\AiVoiceProvider;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiExtensionRegistry
{
    /** @param array<string, mixed> $trustedContext
     *  @return array<string, array<string, mixed>>
     */
    public function context(array $trustedContext): array
    {
        $contexts = [];

        foreach ($this->tagged('lenya.ai.context-providers') as $provider) {
            if (! $provider instanceof AiContextProvider) {
                continue;
            }

            try {
                $provided = $provider->buildContext($trustedContext);

                if (is_array($provided) && $provided !== []) {
                    $contexts[$provider::class] = $provided;
                }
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
     * Tool definitions are metadata only. Core never executes a tool preview or a write.
     *
     * @param array<string, mixed> $trustedContext
     * @return array<int, array<string, mixed>>
     */
    public function toolDefinitions(array $trustedContext): array
    {
        $definitions = [];
        $seenKeys = [];

        foreach ($this->tagged('lenya.ai.tool-providers') as $provider) {
            if (! $provider instanceof AiToolProvider) {
                continue;
            }

            try {
                foreach ($provider->definitions($trustedContext) as $definition) {
                    if (! is_array($definition)) {
                        continue;
                    }

                    $key = $definition['key'] ?? $definition['name'] ?? null;

                    if (! is_string($key) || trim($key) === '' || isset($seenKeys[$key])) {
                        continue;
                    }

                    $seenKeys[$key] = true;
                    $definitions[] = $definition;
                }
            } catch (Throwable) {
                Log::notice('ai.tool_provider.failed', [
                    'provider' => $provider::class,
                    'request_id' => $trustedContext['request_id'] ?? null,
                ]);
            }
        }

        return $definitions;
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

    /** @return array<int, mixed> */
    private function tagged(string $tag): array
    {
        try {
            return app()->tagged($tag);
        } catch (Throwable) {
            return [];
        }
    }
}
