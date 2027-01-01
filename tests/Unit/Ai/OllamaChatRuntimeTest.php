<?php

namespace Tests\Unit\Ai;

use App\Ai\Core\Runtime\OllamaChatRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class OllamaChatRuntimeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.runtime.model' => 'lenya-test-model',
            'ai.runtime.base_url' => 'http://127.0.0.1:11434',
            'ai.runtime.allowed_hosts' => [],
            'ai.runtime.connect_timeout' => 1,
            'ai.runtime.timeout' => 5,
            'ai.runtime.health_timeout' => 1,
            'ai.runtime.think' => null,
            'ai.runtime.keep_alive' => '10m',
        ]);
    }

    public function test_local_ndjson_response_is_emitted_as_multiple_typed_text_chunks(): void
    {
        $body = implode("\n", [
            json_encode(['message' => ['content' => 'سلام '], 'done' => false]),
            json_encode(['message' => ['content' => 'لنیا'], 'done' => false]),
            json_encode(['message' => ['content' => ''], 'done' => true]),
        ])."\n";

        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response($body, 200),
        ]);

        $chunks = iterator_to_array(
            app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'سلام'],
            ]),
            false,
        );

        $this->assertSame(['text', 'text'], array_map(
            static fn (RuntimeChunk $chunk): string => $chunk->type,
            $chunks,
        ));
        $this->assertSame(['سلام ', 'لنیا'], array_map(
            static fn (RuntimeChunk $chunk): string => $chunk->text,
            $chunks,
        ));

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'http://127.0.0.1:11434/api/chat'
            && data_get($request->data(), 'model') === 'lenya-test-model'
            && data_get($request->data(), 'stream') === true
            && data_get($request->data(), 'options.num_ctx') === 8192
            && data_get($request->data(), 'keep_alive') === '10m');
    }


    public function test_terminal_ollama_usage_metrics_are_logged_without_response_content(): void
    {
        Log::spy();

        $body = implode("\n", [
            json_encode([
                'message' => ['content' => 'پاسخ محرمانه'],
                'done' => false,
            ], JSON_UNESCAPED_UNICODE),
            json_encode([
                'message' => ['content' => ''],
                'done' => true,
                'total_duration' => 1_800_000_000,
                'load_duration' => 200_000_000,
                'prompt_eval_count' => 120,
                'prompt_eval_duration' => 400_000_000,
                'eval_count' => 30,
                'eval_duration' => 900_000_000,
            ], JSON_UNESCAPED_UNICODE),
        ])."\n";

        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response($body, 200),
        ]);

        $chunks = iterator_to_array(
            app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'ورودی خصوصی'],
            ], [
                'tools' => [[
                    'type' => 'function',
                    'function' => ['name' => 'store.inventory.read', 'parameters' => ['type' => 'object']],
                ]],
            ]),
            false,
        );

        $this->assertCount(1, $chunks);
        Log::shouldHaveReceived('debug')
            ->once()
            ->with('ai.runtime.ollama.metrics', Mockery::on(
                static fn (array $metrics): bool => ($metrics['model'] ?? null) === 'lenya-test-model'
                    && ($metrics['message_count'] ?? null) === 1
                    && ($metrics['tool_count'] ?? null) === 1
                    && ($metrics['total_duration_ms'] ?? null) === 1800.0
                    && ($metrics['load_duration_ms'] ?? null) === 200.0
                    && ($metrics['prompt_eval_count'] ?? null) === 120.0
                    && ($metrics['prompt_eval_duration_ms'] ?? null) === 400.0
                    && ($metrics['prompt_eval_tokens_per_second'] ?? null) === 300.0
                    && ($metrics['eval_count'] ?? null) === 30.0
                    && ($metrics['eval_duration_ms'] ?? null) === 900.0
                    && ($metrics['eval_tokens_per_second'] ?? null) === 33.33
                    && ! array_key_exists('prompt', $metrics)
                    && ! array_key_exists('response', $metrics),
            ));
    }

    public function test_streamed_body_read_timeout_tracks_the_effective_request_timeout(): void
    {
        $requestOptions = [];

        Http::fake(function ($request, array $options) use (&$requestOptions) {
            $requestOptions = $options;

            return Http::response(json_encode([
                'message' => ['content' => 'پاسخ کامل'],
                'done' => true,
            ], JSON_UNESCAPED_UNICODE)."\n", 200);
        });

        $chunks = iterator_to_array(
            app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'سلام'],
            ], [
                'request_timeout_seconds' => 135,
            ]),
            false,
        );

        $this->assertCount(1, $chunks);
        $this->assertSame('پاسخ کامل', $chunks[0]->text);
        $this->assertTrue($requestOptions['stream'] ?? false);
        $this->assertSame(135, $requestOptions['timeout'] ?? null);
        $this->assertSame(
            135,
            $requestOptions['read_timeout'] ?? null,
            "A streamed response must not silently fall back to PHP's 60-second socket read timeout.",
        );
    }

    public function test_ollama_tool_call_is_parsed_as_data_and_not_executed(): void
    {
        $body = json_encode([
            'message' => [
                'tool_calls' => [[
                    'function' => [
                        'name' => 'workspace.create_report',
                        'arguments' => ['period' => 'month'],
                    ],
                ]],
            ],
            'done' => true,
        ])."\n";

        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response($body, 200),
        ]);

        $chunks = iterator_to_array(
            app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'گزارش'],
            ], [
                'think' => true,
                'tools' => [[
                    'type' => 'function',
                    'function' => [
                        'name' => 'workspace.create_report',
                        'parameters' => ['type' => 'object', 'properties' => []],
                    ],
                ]],
            ]),
            false,
        );

        $this->assertCount(1, $chunks);
        $this->assertSame('tool_call', $chunks[0]->type);
        $this->assertSame('workspace.create_report', $chunks[0]->toolKey);
        $this->assertSame(['period' => 'month'], $chunks[0]->arguments);

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
            && data_get($request->data(), 'think') === true);
    }

    public function test_multiple_tool_calls_in_a_single_turn_fail_closed(): void
    {
        $body = json_encode([
            'message' => [
                'tool_calls' => [
                    ['function' => ['name' => 'tool.one', 'arguments' => []]],
                    ['function' => ['name' => 'tool.two', 'arguments' => []]],
                ],
            ],
            'done' => true,
        ])."\n";

        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response($body, 200),
        ]);

        try {
            iterator_to_array(app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'execute'],
            ]));
            $this->fail('Multiple tool calls must not be forwarded.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('multiple_tool_calls_not_supported', $exception->stableCode());
        }
    }

    public function test_invalid_ndjson_fails_with_a_stable_runtime_code(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response("{not-json}\n", 200),
        ]);

        try {
            iterator_to_array(app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'hello'],
            ]));
            $this->fail('Invalid runtime stream must be rejected.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('runtime_invalid_stream', $exception->stableCode());
        }
    }

    public function test_http_request_rejection_has_a_distinct_failure_code(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response([
                'error' => 'invalid tool definition',
            ], 400),
        ]);

        try {
            iterator_to_array(app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'سلام'],
            ], [
                'tools' => [[
                    'type' => 'function',
                    'function' => [
                        'name' => 'workspace.read',
                        'parameters' => ['type' => 'object', 'properties' => []],
                    ],
                ]],
            ]), false);
            $this->fail('An HTTP 400 response must be identified as a rejected request.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('runtime_request_rejected', $exception->stableCode());
        }

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
            && data_get($request->data(), 'tools.0.function.name') === 'workspace.read');
    }

    public function test_runtime_redirect_response_is_not_followed(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response('', 302, [
                'Location' => 'https://example.com/redirected',
            ]),
        ]);

        try {
            iterator_to_array(app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'hello'],
            ]));
            $this->fail('A redirect must not be followed or accepted as a runtime response.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('runtime_unavailable', $exception->stableCode());
        }

        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'http://127.0.0.1:11434/api/chat');
    }

    public function test_stream_without_terminal_done_marker_is_rejected_after_eof(): void
    {
        $body = json_encode([
            'message' => ['content' => 'پاسخ ناقص'],
            'done' => false,
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response($body, 200),
        ]);

        try {
            iterator_to_array(app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'سلام'],
            ]));
            $this->fail('An Ollama stream without a terminal done marker must fail.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('runtime_stream_interrupted', $exception->stableCode());
        }
    }

    public function test_terminal_done_marker_without_trailing_newline_is_accepted(): void
    {
        $body = json_encode([
            'message' => ['content' => 'پاسخ کامل'],
            'done' => true,
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response($body, 200),
        ]);

        $chunks = iterator_to_array(
            app(OllamaChatRuntime::class)->stream([
                ['role' => 'user', 'content' => 'سلام'],
            ]),
            false,
        );

        $this->assertCount(1, $chunks);
        $this->assertSame('پاسخ کامل', $chunks[0]->text);
    }

    public function test_health_is_ready_only_when_configured_model_is_installed(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/tags' => Http::response([
                'models' => [
                    ['name' => 'another-model'],
                    ['name' => 'lenya-test-model'],
                ],
            ], 200),
        ]);

        $this->assertSame(
            'ready',
            app(OllamaChatRuntime::class)->health()['status'],
        );
    }

    public function test_health_reports_model_unavailable_when_not_installed(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/tags' => Http::response([
                'models' => [['name' => 'another-model']],
            ], 200),
        ]);

        $this->assertSame(
            'model_unavailable',
            app(OllamaChatRuntime::class)->health()['status'],
        );
    }

    public function test_runtime_leaves_thinking_mode_to_the_model_when_not_configured(): void
    {
        $body = json_encode([
            'message' => ['content' => 'پاسخ مدل'],
            'done' => true,
        ], JSON_UNESCAPED_UNICODE)."\n";

        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response($body, 200),
        ]);

        iterator_to_array(app(OllamaChatRuntime::class)->stream([
            ['role' => 'user', 'content' => 'سلام'],
        ]), false);

        Http::assertSent(static fn (Request $request): bool => $request->url() === 'http://127.0.0.1:11434/api/chat'
            && ! array_key_exists('think', $request->data()));
    }
}
