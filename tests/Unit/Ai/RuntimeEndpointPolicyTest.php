<?php

namespace Tests\Unit\Ai;

use App\Ai\Core\Runtime\OllamaChatRuntime;
use App\Ai\Core\Runtime\RuntimeEndpointPolicy;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use Tests\TestCase;

class RuntimeEndpointPolicyTest extends TestCase
{
    public function test_loopback_private_and_internal_runtime_hosts_are_allowed(): void
    {
        $policy = new RuntimeEndpointPolicy;

        config(['ai.runtime.allowed_hosts' => ['ollama', 'inference.internal']]);

        $accepted = [];

        foreach ([
            'http://127.0.0.1:11434',
            'http://10.12.0.9:11434',
            'http://ollama:11434',
            'https://inference.internal',
            'http://[::1]:11434',
            'http://[fd00::10]:11434',
        ] as $url) {
            $policy->assertLocal($url);
            $accepted[] = $url;
        }

        $this->assertCount(6, $accepted);

    }

    public function test_public_runtime_hosts_are_rejected(): void
    {
        $policy = new RuntimeEndpointPolicy;

        foreach (['https://example.com', 'http://8.8.8.8:11434', 'https://1.1.1.1', 'http://google:11434', 'http://169.254.169.254/latest/meta-data/', 'http://[fe80::1]:11434', 'http://127.0.0.1:11434?target=example.com', 'http://127.0.0.1:11434/#fragment'] as $url) {
            try {
                $policy->assertLocal($url);
                $this->fail('A public runtime endpoint was accepted: '.$url);
            } catch (RuntimeUnavailableException $exception) {
                $this->assertSame('runtime_endpoint_rejected', $exception->stableCode());
            }
        }
    }

    public function test_invalid_url_and_unlisted_runtime_hostnames_are_rejected(): void
    {
        $policy = new RuntimeEndpointPolicy;

        foreach (['not-a-url', 'ftp://localhost:11434', 'http://ollama:11434', 'https://unlisted.internal:11434'] as $url) {
            try {
                $policy->assertLocal($url);
                $this->fail('An untrusted runtime endpoint was accepted: '.$url);
            } catch (RuntimeUnavailableException $exception) {
                $this->assertSame('runtime_endpoint_rejected', $exception->stableCode());
            }
        }
    }

    public function test_ollama_health_does_not_probe_a_public_endpoint(): void
    {
        config([
            'ai.runtime.model' => 'sample-model',
            'ai.runtime.base_url' => 'https://example.com',
        ]);

        $health = app(OllamaChatRuntime::class)->health();

        $this->assertSame('blocked', $health['status']);
        $this->assertSame('runtime_endpoint_rejected', $health['reason']);
    }
}
