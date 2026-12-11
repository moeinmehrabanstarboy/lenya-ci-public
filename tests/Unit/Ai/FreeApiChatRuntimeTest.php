<?php

namespace Tests\Unit\Ai;

use App\Ai\Core\Runtime\FreeApiChatRuntime;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FreeApiChatRuntimeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.api.data_processing_approved' => true,
            'ai.api.provider_order' => ['openrouter', 'gemini'],
            'ai.api.connect_timeout' => 1,
            'ai.api.timeout' => 5,
            'ai.api.providers' => [
                'openrouter' => [
                    'base_url' => 'https://openrouter.ai/api/v1',
                    'model' => 'openrouter/free',
                    'api_key' => 'openrouter-test-key',
                    'free_tier_confirmed' => true,
                ],
                'gemini' => [
                    'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
                    'model' => 'gemini-3.8-flash',
                    'api_key' => 'gemini-test-key',
                    'free_tier_confirmed' => true,
                ],
            ],
        ]);
    }

    public function test_runtime_fails_over_to_next_free_provider_after_rate_limit_before_output(): void
    {
        $success = 'data: '.json_encode([
            'choices' => [['delta' => ['content' => 'پاسخ از ارائه‌دهنده دوم'], 'finish_reason' => null]],
        ], JSON_UNESCAPED_UNICODE)."\n\n";
        $success .= 'data: '.json_encode([
            'choices' => [['delta' => new \stdClass, 'finish_reason' => 'stop']],
        ])."\n\n";
        $success .= "data: [DONE]\n\n";

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit exceeded'],
            ], 429),
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => fn (Request $request) => Http::response($success, 200),
        ]);

        $chunks = iterator_to_array(app(FreeApiChatRuntime::class)->stream([
            ['role' => 'user', 'content' => 'سلام'],
        ]), false);

        $this->assertCount(1, $chunks);
        $this->assertSame('پاسخ از ارائه‌دهنده دوم', $chunks[0]->text);
        Http::assertSentCount(2);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://openrouter.ai/api/v1/chat/completions');
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions');
    }

    public function test_runtime_does_not_retry_after_user_visible_output_has_started(): void
    {
        $partial = 'data: '.json_encode([
            'choices' => [['delta' => ['content' => 'پاسخ ناقص'], 'finish_reason' => null]],
        ], JSON_UNESCAPED_UNICODE)."\n\n";

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response($partial, 200),
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response('', 200),
        ]);

        try {
            iterator_to_array(app(FreeApiChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'سلام'],
            ]), false);
            $this->fail('A failed stream must not restart after emitting visible content.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('api_provider_stream_interrupted', $exception->stableCode());
        }

        Http::assertSentCount(1);
    }

    public function test_runtime_collects_streamed_tool_call_fragments_and_accepts_missing_index(): void
    {
        $frames = [
            ['choices' => [['delta' => ['tool_calls' => [[
                'function' => ['name' => 'workspace.', 'arguments' => '{"period":'],
            ]]], 'finish_reason' => null]]],
            ['choices' => [['delta' => ['tool_calls' => [[
                'function' => ['name' => 'create_report', 'arguments' => '"month"}'],
            ]]], 'finish_reason' => 'tool_calls']]],
        ];
        $body = implode("\n\n", array_map(
            static fn (array $frame): string => 'data: '.json_encode($frame, JSON_UNESCAPED_UNICODE),
            $frames,
        ))."\n\n";

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response($body, 200),
        ]);

        $chunks = iterator_to_array(app(FreeApiChatRuntime::class)->stream([
            ['role' => 'user', 'content' => 'گزارش'],
        ], [
            'tools' => [[
                'type' => 'function',
                'function' => ['name' => 'workspace.create_report', 'parameters' => ['type' => 'object']],
            ]],
        ]), false);

        $this->assertCount(1, $chunks);
        $this->assertSame('tool_call', $chunks[0]->type);
        $this->assertSame('workspace.create_report', $chunks[0]->toolKey);
        $this->assertSame(['period' => 'month'], $chunks[0]->arguments);
    }

    public function test_runtime_rejects_multiple_tool_calls(): void
    {
        $body = 'data: '.json_encode([
            'choices' => [['delta' => ['tool_calls' => [
                ['index' => 0, 'function' => ['name' => 'tool.one', 'arguments' => '{}']],
                ['index' => 1, 'function' => ['name' => 'tool.two', 'arguments' => '{}']],
            ]], 'finish_reason' => 'tool_calls']],
        ])."\n\n";

        config(['ai.api.provider_order' => ['openrouter']]);
        Http::fake(fn (Request $request) => Http::response($body, 200));

        try {
            iterator_to_array(app(FreeApiChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'execute'],
            ], [
                'tools' => [[
                    'type' => 'function',
                    'function' => [
                        'name' => 'tool.one',
                        'parameters' => ['type' => 'object'],
                    ],
                ]],
            ]), false);
            $this->fail('Multiple tool calls must fail closed.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('multiple_tool_calls_not_supported', $exception->stableCode());
        }

        Http::assertSentCount(1);
    }

    public function test_runtime_never_routes_to_non_free_models_or_unapproved_providers(): void
    {
        config([
            'ai.api.provider_order' => ['openrouter', 'gemini'],
            'ai.api.providers.openrouter.model' => 'meta/paid-model',
            'ai.api.providers.gemini.free_tier_confirmed' => false,
        ]);

        $health = app(FreeApiChatRuntime::class)->health();

        $this->assertSame('unconfigured', $health['status']);
        $this->assertSame([], $health['configured_providers']);
        Http::assertNothingSent();
    }

    public function test_third_party_processing_must_be_explicitly_approved(): void
    {
        config(['ai.api.data_processing_approved' => false]);

        $runtime = app(FreeApiChatRuntime::class);
        $health = $runtime->health();

        $this->assertSame('unconfigured', $health['status']);
        $this->assertFalse($health['data_processing_approved']);

        try {
            iterator_to_array($runtime->stream([
                ['role' => 'user', 'content' => 'این پیام نباید به بیرون ارسال شود.'],
            ]), false);
            $this->fail('Unapproved third-party processing must fail closed.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('runtime_not_configured', $exception->stableCode());
        }

        Http::assertNothingSent();
    }

    public function test_health_lists_only_configured_free_providers_without_disclosing_secrets(): void
    {
        $health = app(FreeApiChatRuntime::class)->health();

        $this->assertSame('ready', $health['status']);
        $this->assertSame(['openrouter', 'gemini'], $health['configured_providers']);
        $this->assertArrayNotHasKey('api_key', $health);
    }

    public function test_rate_limited_provider_is_skipped_during_its_shared_cooldown_window(): void
    {
        config(['ai.concurrency.cache_store' => 'array']);
        Cache::store('array')->flush();

        $success = 'data: '.json_encode([
            'choices' => [['delta' => ['content' => 'پاسخ جایگزین'], 'finish_reason' => null]],
        ], JSON_UNESCAPED_UNICODE)."\n\n";
        $success .= 'data: '.json_encode([
            'choices' => [['delta' => new \stdClass, 'finish_reason' => 'stop']],
        ])."\n\n";
        $success .= "data: [DONE]\n\n";

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit exceeded'],
            ], 429),
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => fn (Request $request) => Http::response($success, 200),
        ]);

        $runtime = app(FreeApiChatRuntime::class);
        $message = [['role' => 'user', 'content' => 'سلام']];

        $first = iterator_to_array($runtime->stream($message), false);
        $second = iterator_to_array($runtime->stream($message), false);

        $this->assertSame('پاسخ جایگزین', $first[0]->text);
        $this->assertSame('پاسخ جایگزین', $second[0]->text);
        Http::assertSentCount(3);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://openrouter.ai/api/v1/chat/completions');

        $health = $runtime->health();
        $this->assertSame('ready', $health['status']);
        $this->assertSame(['openrouter', 'gemini'], $health['configured_providers']);
        $this->assertSame(['gemini'], $health['available_providers']);
    }

    public function test_only_currently_documented_free_cloudflare_function_model_is_allowed(): void
    {
        config([
            'ai.api.provider_order' => ['cloudflare'],
            'ai.api.providers' => [
                'cloudflare' => [
                    'base_url' => 'https://api.cloudflare.com/client/v4/accounts/test-account/ai/v1',
                    'model' => '@cf/zai-org/glm-4.7-flash',
                    'api_key' => 'cloudflare-test-token',
                    'free_tier_confirmed' => true,
                ],
            ],
        ]);

        $health = app(FreeApiChatRuntime::class)->health();

        $this->assertSame('ready', $health['status']);
        $this->assertSame(['cloudflare'], $health['configured_providers']);

        config(['ai.api.providers.cloudflare.model' => '@hf/nousresearch/hermes-2-pro-mistral-7b']);
        $this->assertSame('unconfigured', app(FreeApiChatRuntime::class)->health()['status']);
    }

    public function test_current_groq_and_cloudflare_free_tool_models_are_allowlisted(): void
    {
        $providers = [
            'groq_qwen' => [
                'base_url' => 'https://api.groq.com/openai/v1',
                'model' => 'qwen/qwen3.8-27b',
                'api_key' => 'groq-test-key',
                'free_tier_confirmed' => true,
            ],
            'groq_oss120b' => [
                'base_url' => 'https://api.groq.com/openai/v1',
                'model' => 'openai/gpt-oss-120b',
                'api_key' => 'groq-test-key',
                'free_tier_confirmed' => true,
            ],
            'cloudflare_gemma' => [
                'base_url' => 'https://api.cloudflare.com/client/v4/accounts/test-account/ai/v1',
                'model' => '@cf/google/gemma-4-26b-a4b-it',
                'api_key' => 'cloudflare-test-token',
                'free_tier_confirmed' => true,
            ],
        ];

        foreach ($providers as $providerId => $provider) {
            config([
                'ai.api.provider_order' => [$providerId],
                'ai.api.providers' => [$providerId => $provider],
            ]);

            $this->assertSame(
                'ready',
                app(FreeApiChatRuntime::class)->health()['status'],
                'Expected current free model to be allowlisted: '.$providerId,
            );
        }

        config([
            'ai.api.provider_order' => ['groq_qwen'],
            'ai.api.providers' => [
                'groq_qwen' => [
                    'base_url' => 'https://api.groq.com/openai/v1',
                    'model' => 'qwen/qwen3-legacy-paid',
                    'api_key' => 'groq-test-key',
                    'free_tier_confirmed' => true,
                ],
            ],
        ]);

        $this->assertSame('unconfigured', app(FreeApiChatRuntime::class)->health()['status']);
        Http::assertNothingSent();
    }
}
