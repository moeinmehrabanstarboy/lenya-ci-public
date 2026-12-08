<?php

namespace App\Ai\Core\Runtime;

use Illuminate\Support\Facades\Cache;
use Throwable;

class LocalModelRouter implements LocalModelRuntime
{
    private const ROUTER_CURSOR_KEY = 'lenya-ai:runtime-router:cursor';

    public function __construct(
        private readonly RuntimeEndpointPolicy $endpointPolicy,
    ) {
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options
     * @return iterable<RuntimeChunk>
     */
    public function stream(array $messages, array $options = []): iterable
    {
        $nodes = $this->configuredNodes();

        if ($nodes === []) {
            throw new RuntimeUnavailableException('runtime_not_configured');
        }

        $lastFailure = null;

        foreach ($this->orderedNodes($nodes) as $node) {
            $emitted = false;

            try {
                foreach ($this->runtimeFor($node)->stream($messages, $options) as $chunk) {
                    $emitted = true;

                    yield $chunk;
                }

                if ($emitted) {
                    return;
                }

                $lastFailure = new RuntimeUnavailableException('empty_response');
            } catch (RuntimeUnavailableException $exception) {
                // Never restart on another replica after sending partial output to the client.
                if ($emitted) {
                    throw $exception;
                }

                $lastFailure = $exception;
            }
        }

        throw $lastFailure ?? new RuntimeUnavailableException('runtime_unavailable');
    }

    /**
     * Health is ready when at least one configured local replica has the selected model.
     *
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $nodes = $this->configuredNodes();

        if ($nodes === []) {
            return [
                'status' => 'unconfigured',
                'driver' => 'ollama-router',
                'available_nodes' => 0,
                'configured_nodes' => 0,
            ];
        }

        $available = 0;
        $firstFailureStatus = 'unavailable';

        foreach ($nodes as $node) {
            $health = $this->runtimeFor($node)->health();
            $status = (string) ($health['status'] ?? 'unavailable');

            if ($status === 'ready') {
                $available++;

                continue;
            }

            if ($firstFailureStatus === 'unavailable') {
                $firstFailureStatus = $status;
            }
        }

        return [
            'status' => $available > 0 ? 'ready' : $firstFailureStatus,
            'driver' => 'ollama-router',
            'available_nodes' => $available,
            'configured_nodes' => count($nodes),
        ];
    }

    /**
     * @return array<int, array{name: string, base_url: string, model: string}>
     */
    private function configuredNodes(): array
    {
        $configured = config('ai.runtime.nodes', []);

        if (! is_array($configured) || $configured === []) {
            $configured = [[
                'name' => 'default',
                'base_url' => config('ai.runtime.base_url', 'http://127.0.0.1:11434'),
                'model' => config('ai.runtime.model'),
            ]];
        }

        $maximum = max(1, min(16, (int) config('ai.runtime.max_nodes', 8)));
        $nodes = [];

        foreach (array_slice($configured, 0, $maximum) as $index => $node) {
            if (! is_array($node)) {
                continue;
            }

            $baseUrl = $node['base_url'] ?? null;
            $model = $node['model'] ?? config('ai.runtime.model');
            $name = $node['name'] ?? 'node-'.($index + 1);

            if (! is_string($baseUrl)
                || trim($baseUrl) === ''
                || ! is_string($model)
                || trim($model) === '') {
                continue;
            }

            $nodes[] = [
                'name' => is_string($name) && trim($name) !== ''
                    ? mb_substr(trim($name), 0, 64, 'UTF-8')
                    : 'node-'.($index + 1),
                'base_url' => trim($baseUrl),
                'model' => trim($model),
            ];
        }

        return $nodes;
    }

    /**
     * Rotate the first candidate across the shared cache so replicas receive traffic.
     *
     * @param  array<int, array{name: string, base_url: string, model: string}>  $nodes
     * @return array<int, array{name: string, base_url: string, model: string}>
     */
    private function orderedNodes(array $nodes): array
    {
        if (count($nodes) < 2) {
            return $nodes;
        }

        $storeName = config('ai.concurrency.cache_store');
        $store = Cache::store(is_string($storeName) && $storeName !== '' ? $storeName : null);

        try {
            $store->add(self::ROUTER_CURSOR_KEY, 0, now()->addDay());
            $incremented = $store->increment(self::ROUTER_CURSOR_KEY);

            if (! is_int($incremented) || $incremented < 1) {
                throw new RuntimeUnavailableException('runtime_router_unavailable');
            }

            $cursor = $incremented;
        } catch (Throwable) {
            throw new RuntimeUnavailableException('runtime_router_unavailable');
        }

        $start = ($cursor - 1) % count($nodes);

        return array_merge(
            array_slice($nodes, $start),
            array_slice($nodes, 0, $start),
        );
    }

    /**
     * @param  array{name: string, base_url: string, model: string}  $node
     */
    private function runtimeFor(array $node): OllamaChatRuntime
    {
        return new OllamaChatRuntime(
            $this->endpointPolicy,
            $node['base_url'],
            $node['model'],
        );
    }
}
