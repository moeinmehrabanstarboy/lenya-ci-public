<?php

namespace Tests\Unit\Ai;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use Tests\Support\FakeAiToolProvider;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use Tests\Support\FakeAiToolProvider;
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

    public function test_registered_tool_definitions_are_normalized_for_runtime_consumption(): void
    {
        $provider = new FakeAiToolProvider;
        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');

        $definitions = app(AiExtensionRegistry::class)->toolDefinitions(['user_id' => 7]);

        $this->assertCount(1, $definitions);
        $this->assertSame('workspace.create_report', $definitions[0]['key']);
        $this->assertSame('object', $definitions[0]['parameters']['type']);
        $this->assertTrue($definitions[0]['requires_approval']);
        $this->assertFalse($definitions[0]['parameters']['additionalProperties']);
    }

    public function test_tool_preview_uses_registered_provider_and_keeps_server_context(): void
    {
        $provider = new FakeAiToolProvider;
        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');

        $preview = app(AiExtensionRegistry::class)->preview(
            'workspace.create_report',
            ['period' => 'month'],
            ['user_id' => 7, 'workspace_id' => 42],
        );

        $this->assertSame(1, $provider->previewCalls);
        $this->assertSame(42, data_get($preview, 'result.snapshot.workspace_id'));
        $this->assertFalse(data_get($preview, 'result.executed'));
        $this->assertTrue($preview['requires_approval']);
    }

    public function test_unknown_tool_preview_is_rejected(): void
    {
        $registry = app(AiExtensionRegistry::class);

        try {
            $registry->preview('system.run_shell', ['command' => 'x'], ['user_id' => 7]);
            $this->fail('An unregistered tool was previewed.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('unknown_tool', $exception->stableCode());
        }
    }

    public function test_duplicate_tool_keys_are_not_exposed_or_previewed(): void
    {
        $first = new FakeAiToolProvider;
        $second = new FakeAiToolProvider;
        $this->app->instance('test.ai.tool-provider.first', $first);
        $this->app->instance('test.ai.tool-provider.second', $second);
        $this->app->tag([
            'test.ai.tool-provider.first',
            'test.ai.tool-provider.second',
        ], 'lenya.ai.tool-providers');

        $registry = app(AiExtensionRegistry::class);

        $this->assertSame([], $registry->toolDefinitions(['user_id' => 7]));

        try {
            $registry->preview('workspace.create_report', ['period' => 'month'], ['user_id' => 7]);
            $this->fail('An ambiguous tool was previewed.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('ambiguous_tool', $exception->stableCode());
        }
    }

    public function test_registered_tool_definitions_are_normalized_for_runtime_consumption(): void
    {
        $provider = new FakeAiToolProvider;
        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');

        $definitions = app(AiExtensionRegistry::class)->toolDefinitions(['user_id' => 7]);

        $this->assertCount(1, $definitions);
        $this->assertSame('workspace.create_report', $definitions[0]['key']);
        $this->assertSame('object', $definitions[0]['parameters']['type']);
        $this->assertTrue($definitions[0]['requires_approval']);
        $this->assertFalse($definitions[0]['parameters']['additionalProperties']);
    }

    public function test_tool_preview_uses_registered_provider_and_keeps_server_context(): void
    {
        $provider = new FakeAiToolProvider;
        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');

        $preview = app(AiExtensionRegistry::class)->preview(
            'workspace.create_report',
            ['period' => 'month'],
            ['user_id' => 7, 'workspace_id' => 42],
        );

        $this->assertSame(1, $provider->previewCalls);
        $this->assertSame(42, data_get($preview, 'result.snapshot.workspace_id'));
        $this->assertFalse(data_get($preview, 'result.executed'));
        $this->assertTrue($preview['requires_approval']);
    }

    public function test_unknown_tool_preview_is_rejected(): void
    {
        try {
            app(AiExtensionRegistry::class)->preview(
                'system.run_shell',
                ['command' => 'x'],
                ['user_id' => 7],
            );
            $this->fail('An unregistered tool was previewed.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('unknown_tool', $exception->stableCode());
        }
    }

    public function test_duplicate_tool_keys_are_not_exposed_or_previewed(): void
    {
        $first = new FakeAiToolProvider;
        $second = new FakeAiToolProvider;
        $this->app->instance('test.ai.tool-provider.first', $first);
        $this->app->instance('test.ai.tool-provider.second', $second);
        $this->app->tag([
            'test.ai.tool-provider.first',
            'test.ai.tool-provider.second',
        ], 'lenya.ai.tool-providers');

        $registry = app(AiExtensionRegistry::class);

        $this->assertSame([], $registry->toolDefinitions(['user_id' => 7]));

        try {
            $registry->preview(
                'workspace.create_report',
                ['period' => 'month'],
                ['user_id' => 7],
            );
            $this->fail('An ambiguous tool was previewed.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('ambiguous_tool', $exception->stableCode());
        }
    }

    public function test_model_tool_arguments_are_size_limited_before_provider_preview(): void
    {
        config(['ai.max_tool_arguments_chars' => 256]);

        $provider = new FakeAiToolProvider;
        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');

        try {
            app(AiExtensionRegistry::class)->preview(
                'workspace.create_report',
                ['period' => str_repeat('x', 300)],
                ['user_id' => 7],
            );
            $this->fail('Oversized tool arguments were passed to a provider.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('tool_arguments_too_large', $exception->stableCode());
        }

        $this->assertSame(0, $provider->previewCalls);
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
