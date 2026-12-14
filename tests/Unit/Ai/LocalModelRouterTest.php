<?php

namespace Tests\Unit\Ai;

use App\Ai\Core\Runtime\LocalModelRouter;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocalModelRouterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.runtime.model' => null,
            'ai.runtime.base_url' => 'http://127.0.0.1:11434',
            'ai.runtime.allowed_hosts' => ['ollama-primary', 'ollama-secondary'],
            'ai.runtime.nodes' => [],
            'ai.runtime.max_nodes' => 8,
            'ai.concurrency.cache_store' => 'array',
            'ai.runtime.connect_timeout' => 1,
            'ai.runtime.timeout' => 5,
            'ai.runtime.health_timeout' => 1,
        ]);

        Cache::store('array')->flush();
    }

    public function test_router_fails_over_before_emitting_output_when_a_local_replica_is_unavailable(): void
    {
        config([
            'ai.runtime.nodes' => [
                [
                    'name' => 'primary',
                    'base_url' => 'http://ollama-primary:11434',
                    'model' => 'test-model',
                ],
                [
                    'name' => 'secondary',
                    'base_url' => 'http://ollama-secondary:11434',
                    'model' => 'test-model',
                ],
            ],
        ]);

        $completeResponse = json_encode([
            'message' => ['content' => 'پاسخ از Replica دوم'],
            'done' => true,
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            'http://ollama-primary:11434/api/chat' => Http::response('', 503),
            'http://ollama-secondary:11434/api/chat' => Http::response($completeResponse, 200),
        ]);

        $chunks = iterator_to_array(
            app(LocalModelRouter::class)->stream([
                ['role' => 'user', 'content' => 'سلام'],
            ]),
            false,
        );

        $this->assertCount(1, $chunks);
        $this->assertSame('پاسخ از Replica دوم', $chunks[0]->text);
        Http::assertSentCount(2);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'http://ollama-primary:11434/api/chat'
        );
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'http://ollama-secondary:11434/api/chat'
        );
    }

    public function test_router_does_not_restart_on_another_replica_after_partial_output(): void
    {
        config([
            'ai.runtime.nodes' => [
                [
                    'name' => 'primary',
                    'base_url' => 'http://ollama-primary:11434',
                    'model' => 'test-model',
                ],
                [
                    'name' => 'secondary',
                    'base_url' => 'http://ollama-secondary:11434',
                    'model' => 'test-model',
                ],
            ],
        ]);

        $partialResponse = json_encode([
            'message' => ['content' => 'بخش ناقص پاسخ'],
            'done' => false,
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            'http://ollama-primary:11434/api/chat' => Http::response($partialResponse, 200),
            'http://ollama-secondary:11434/api/chat' => Http::response(json_encode([
                'message' => ['content' => 'پاسخ تکراری'],
                'done' => true,
            ], JSON_UNESCAPED_UNICODE), 200),
        ]);

        try {
            iterator_to_array(
                app(LocalModelRouter::class)->stream([
                    ['role' => 'user', 'content' => 'سلام'],
                ]),
                false,
            );
            $this->fail('A partial response must not be restarted on another replica.');
        } catch (RuntimeUnavailableException $exception) {
            $this->assertSame('runtime_stream_interrupted', $exception->stableCode());
        }

        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'http://ollama-primary:11434/api/chat'
        );
    }

    public function test_router_distributes_new_streams_across_local_replicas(): void
    {
        config([
            'ai.runtime.nodes' => [
                [
                    'name' => 'primary',
                    'base_url' => 'http://ollama-primary:11434',
                    'model' => 'test-model',
                ],
                [
                    'name' => 'secondary',
                    'base_url' => 'http://ollama-secondary:11434',
                    'model' => 'test-model',
                ],
            ],
        ]);

        $primaryResponse = json_encode([
            'message' => ['content' => 'پاسخ Replica اول'],
            'done' => true,
        ], JSON_UNESCAPED_UNICODE);
        $secondaryResponse = json_encode([
            'message' => ['content' => 'پاسخ Replica دوم'],
            'done' => true,
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            'http://ollama-primary:11434/api/chat' => Http::response($primaryResponse, 200),
            'http://ollama-secondary:11434/api/chat' => Http::response($secondaryResponse, 200),
        ]);

        $router = app(LocalModelRouter::class);
        $first = iterator_to_array($router->stream([
            ['role' => 'user', 'content' => 'پیام اول'],
        ]), false);
        $second = iterator_to_array($router->stream([
            ['role' => 'user', 'content' => 'پیام دوم'],
        ]), false);

        $this->assertSame('پاسخ Replica اول', $first[0]->text);
        $this->assertSame('پاسخ Replica دوم', $second[0]->text);
        Http::assertSentCount(2);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'http://ollama-primary:11434/api/chat'
        );
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'http://ollama-secondary:11434/api/chat'
        );
    }

    public function test_router_health_is_ready_when_at_least_one_local_replica_is_ready(): void
    {
        config([
            'ai.runtime.nodes' => [
                [
                    'name' => 'primary',
                    'base_url' => 'http://ollama-primary:11434',
                    'model' => 'test-model',
                ],
                [
                    'name' => 'secondary',
                    'base_url' => 'http://ollama-secondary:11434',
                    'model' => 'test-model',
                ],
            ],
        ]);

        Http::fake([
            'http://ollama-primary:11434/api/tags' => Http::response([
                'models' => [['name' => 'test-model']],
            ], 200),
            'http://ollama-secondary:11434/api/tags' => Http::response('', 503),
            'http://ollama-primary:11434/api/show' => Http::response([
                'capabilities' => ['completion', 'tools', 'thinking'],
                'thinking' => ['values' => [false, true]],
                'model_info' => ['qwen35.context_length' => 131072],
            ], 200),
            'http://ollama-primary:11434/api/ps' => Http::response([
                'models' => [[
                    'name' => 'test-model',
                    'size' => 100,
                    'size_vram' => 80,
                    'context_length' => 8192,
                ]],
            ], 200),
        ]);

        $health = app(LocalModelRouter::class)->health();

        $this->assertSame('ready', $health['status']);
        $this->assertSame(1, $health['available_nodes']);
        $this->assertSame(2, $health['configured_nodes']);
        $this->assertTrue($health['selected_models'][0]['supports_tools']);
        $this->assertTrue($health['selected_models'][0]['supports_thinking']);
        $this->assertSame(131072, $health['selected_models'][0]['context_length']);
        $this->assertCount(1, $health['running_models']);
        Http::assertSentCount(4);
    }

    public function test_router_health_rejects_public_runtime_nodes_without_network_requests(): void
    {
        config([
            'ai.runtime.nodes' => [[
                'name' => 'untrusted',
                'base_url' => 'https://example.com',
                'model' => 'test-model',
            ]],
        ]);

        $health = app(LocalModelRouter::class)->health();

        $this->assertSame('blocked', $health['status']);
        $this->assertSame(0, $health['available_nodes']);
        $this->assertSame(1, $health['configured_nodes']);
        Http::assertNothingSent();
    }

    public function test_router_falls_back_to_the_single_local_endpoint_configuration(): void
    {
        config([
            'ai.runtime.nodes' => [],
            'ai.runtime.model' => 'test-model',
            'ai.runtime.base_url' => 'http://127.0.0.1:11434',
        ]);

        $body = json_encode([
            'message' => ['content' => 'پاسخ محلی'],
            'done' => true,
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response($body, 200),
        ]);

        $chunks = iterator_to_array(
            app(LocalModelRouter::class)->stream([
                ['role' => 'user', 'content' => 'سلام'],
            ]),
            false,
        );

        $this->assertCount(1, $chunks);
        $this->assertSame('پاسخ محلی', $chunks[0]->text);
        Http::assertSentCount(1);
    }

    public function test_router_discovers_preferred_local_model_when_model_is_unset(): void
    {
        $body = json_encode([
            'message' => ['content' => 'پاسخ محلی از کوئن'],
            'done' => true,
        ], JSON_UNESCAPED_UNICODE)."\n";

        Http::fake([
            'http://127.0.0.1:11434/api/tags' => Http::response([
                'models' => [
                    [
                        'name' => 'kimi-k2.6:cloud',
                        'size' => 100,
                        'details' => ['family' => 'kimi'],
                    ],
                    [
                        'name' => 'qwen3.5:4b',
                        'size' => 3100000000,
                        'details' => [
                            'family' => 'qwen35',
                            'parameter_size' => '4.2B',
                            'quantization_level' => 'Q4_K_M',
                        ],
                    ],
                ],
            ], 200),
            'http://127.0.0.1:11434/api/chat' => Http::response($body, 200),
        ]);

        $chunks = iterator_to_array(
            app(LocalModelRouter::class)->stream([
                ['role' => 'user', 'content' => 'سلام'],
            ]),
            false,
        );

        $this->assertCount(1, $chunks);
        $this->assertSame('پاسخ محلی از کوئن', $chunks[0]->text);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'http://127.0.0.1:11434/api/chat'
            && data_get($request->data(), 'model') === 'qwen3.5:4b');
    }

    public function test_router_does_not_select_cloud_only_models_during_discovery(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/tags' => Http::response([
                'models' => [
                    ['name' => 'kimi-k2.6:cloud', 'details' => ['family' => 'kimi']],
                ],
            ], 200),
        ]);

        $health = app(LocalModelRouter::class)->health();

        $this->assertSame('model_unavailable', $health['status']);
        $this->assertSame('automatic', $health['model_selection']);
        $this->assertSame([], $health['available_models']);
        $this->assertSame([], $health['selected_models']);
        Http::assertSentCount(1);
    }

    public function test_router_rejects_an_explicit_cloud_model_without_network_access(): void
    {
        config(['ai.runtime.model' => 'kimi-k2.6:cloud']);

        $health = app(LocalModelRouter::class)->health();

        $this->assertSame('model_unavailable', $health['status']);
        Http::assertNothingSent();
    }

    public function test_router_reports_unavailable_when_ollama_model_discovery_cannot_reach_the_endpoint(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/tags' => Http::response('', 503),
        ]);

        $health = app(LocalModelRouter::class)->health();

        $this->assertSame('unavailable', $health['status']);
        Http::assertSentCount(1);
    }

} 
