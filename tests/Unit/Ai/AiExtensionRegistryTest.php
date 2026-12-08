<?php

namespace Tests\Unit\Ai;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Core\Extensions\AiExtensionRegistry;
use Tests\TestCase;

class AiExtensionRegistryTest extends TestCase
{
    public function test_missing_optional_extensions_are_handled_without_errors(): void
    {
        $registry = new AiExtensionRegistry;

        $this->assertSame([], $registry->context(['user_id' => 7]));
        $this->assertSame([], $registry->toolDefinitions(['user_id' => 7]));
        $this->assertSame([], $registry->voiceProviders());
        $this->assertSame([
            'context' => 0,
            'tools' => 0,
            'voice' => 0,
        ], $registry->counts());
    }

    public function test_context_provider_output_is_namespaced(): void
    {
        $provider = new class implements AiContextProvider
        {
            public function buildContext(array $trustedContext): array
            {
                return [
                    'user_id' => 999,
                    'reference' => 'safe-to-treat-as-untrusted-data',
                ];
            }
        };

        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.context-providers');

        $context = app(AiExtensionRegistry::class)->context(['user_id' => 7]);

        $this->assertArrayNotHasKey('user_id', $context);
        $this->assertSame(999, $context[$provider::class]['user_id']);
    }
}
