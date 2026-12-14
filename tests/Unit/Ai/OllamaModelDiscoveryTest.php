<?php

namespace Tests\Unit\Ai;

use App\Ai\Core\Runtime\OllamaModelDiscovery;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OllamaModelDiscoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.runtime.base_url' => 'http://127.0.0.1:11434',
            'ai.runtime.allowed_hosts' => [],
            'ai.runtime.connect_timeout' => 1,
            'ai.runtime.health_timeout' => 1,
            'ai.runtime.model_details_cache_seconds' => 300,
            'ai.runtime.running_models_cache_seconds' => 3,
            'ai.concurrency.cache_store' => 'array',
        ]);

        Cache::store('array')->flush();
    }

    public function test_model_details_expose_capabilities_and_context_without_raw_model_info(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/show' => Http::response([
                'capabilities' => ['completion', 'tools', 'thinking', 'vision'],
                'thinking' => ['values' => [false, true]],
                'model_info' => [
                    'qwen35.context_length' => 131072,
                    'qwen35.embedding_length' => 2560,
                ],
                'license' => 'This text must never be exposed in health.',
            ], 200),
        ]);

        $details = app(OllamaModelDiscovery::class)->describeModel(
            'http://127.0.0.1:11434',
            'qwen3.5:4b',
        );

        $this->assertSame(['completion', 'tools', 'thinking', 'vision'], $details['capabilities']);
        $this->assertTrue($details['supports_tools']);
        $this->assertTrue($details['supports_thinking']);
        $this->assertTrue($details['supports_vision']);
        $this->assertSame(131072, $details['context_length']);
        $this->assertArrayNotHasKey('license', $details);

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'http://127.0.0.1:11434/api/show'
            && data_get($request->data(), 'model') === 'qwen3.5:4b'
            && data_get($request->data(), 'verbose') === false);
    }

    public function test_running_model_inventory_excludes_cloud_models_and_reports_vram_usage(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/ps' => Http::response([
                'models' => [
                    [
                        'name' => 'qwen3.5:4b',
                        'size' => 3100000000,
                        'size_vram' => 1800000000,
                        'context_length' => 8192,
                        'expires_at' => '2026-12-10T12:00:00Z',
                    ],
                    [
                        'name' => 'kimi-k2.6:cloud',
                        'size' => 0,
                        'size_vram' => 0,
                    ],
                ],
            ], 200),
        ]);

        $models = app(OllamaModelDiscovery::class)->runningModels('http://127.0.0.1:11434');

        $this->assertCount(1, $models);
        $this->assertSame('qwen3.5:4b', $models[0]['name']);
        $this->assertSame(1800000000, $models[0]['size_vram_bytes']);
        $this->assertSame(8192, $models[0]['context_length']);
        Http::assertSentCount(1);
    }
}
