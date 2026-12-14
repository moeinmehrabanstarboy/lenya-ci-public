<?php

namespace App\Ai\Core\Runtime;

use Illuminate\Support\Facades\Cache;
use Throwable;

class LocalModelRouter implements LocalModelRuntime
{
    private const ROUTER_CURSOR_KEY = 'lenya-ai:runtime-router:cursor';

    /** @var array<int, array<string, mixed>> */
    private array $availableModels = [];

    /** @var array<int, array{node: string, model: string}> */
    private array $selectedModels = [];

    private ?string $discoveryStatus = null;

    private string $modelSelection = 'configured';

    public function __construct(
        private readonly RuntimeEndpointPolicy $endpointPolicy,
        private readonly OllamaModelDiscovery $modelDiscovery,
    ) {}

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options
     * @return iterable<RuntimeChunk>
     */
    public function stream(array $messages, array $options = []): iterable
    {
        $nodes = $this->configuredNodes();

        if ($nodes === []) {
            throw new RuntimeUnavailableException($this->failureCodeWhenNoNodes());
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
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $nodes = $this->configuredNodes();

        if ($nodes === []) {
            return [
                'status' => $this->discoveryStatus ?? 'unconfigured',
                'driver' => 'ollama-router',
                'available_nodes' => 0,
                'configured_nodes' => 0,
                'model_selection' => $this->modelSelection,
                'selected_models' => [],
                'available_models' => $this->availableModels,
                'running_models' => [],
            ];
        }

        $available = 0;
        $firstFailureStatus = 'unavailable';
        $selectedModelDiagnostics = [];
        $runningModels = [];
        $inspectedEndpoints = [];

        foreach ($nodes as $node) {
            $health = $this->runtimeFor($node)->health();
            $status = (string) ($health['status'] ?? 'unavailable');

            if ($status === 'ready') {
                $available++;

                try {
                    $details = $this->modelDiscovery->describeModel($node['base_url'], $node['model']);
                } catch (Throwable) {
                    $details = null;
                }

                $selectedModelDiagnostics[] = [
                    'node' => $node['name'],
                    'model' => $node['model'],
                    'capabilities' => $details['capabilities'] ?? [],
                    'supports_tools' => $details['supports_tools'] ?? null,
                    'supports_thinking' => $details['supports_thinking'] ?? null,
                    'supports_vision' => $details['supports_vision'] ?? null,
                    'context_length' => $details['context_length'] ?? null,
                ];

                if (! isset($inspectedEndpoints[$node['base_url']])) {
                    $inspectedEndpoints[$node['base_url']] = true;

                    try {
                        $running = $this->modelDiscovery->runningModels($node['base_url']);
                    } catch (Throwable) {
                        $running = null;
                    }

                    if (is_array($running)) {
                        foreach ($running as $runningModel) {
                            $runningModels[$node['name'].':'.$runningModel['name']] = [
                                'node' => $node['name'],
                                ...$runningModel,
                            ];
                        }
                    }
                }

                continue;
            }

            if ($firstFailureStatus === 'unavailable') {
                $firstFailureStatus = $status;
            }
        }

        $this->selectedModels = $selectedModelDiagnostics;

        return [
            'status' => $available > 0 ? 'ready' : $firstFailureStatus,
            'driver' => 'ollama-router',
            'available_nodes' => $available,
            'configured_nodes' => count($nodes),
            'model_selection' => $this->modelSelection,
            'selected_models' => $this->selectedModels,
            'available_models' => $this->availableModels,
            'running_models' => array_values($runningModels),
        ];
    }

    /**
     * @return array<int, array{name: string, base_url: string, model: string}>
     */
    private function configuredNodes(): array
    {
        $this->availableModels = [];
        $this->selectedModels = [];
        $this->discoveryStatus = null;
        $this->modelSelection = 'configured';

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

            if (! is_string($baseUrl) || trim($baseUrl) === '') {
                continue;
            }

            $baseUrl = trim($baseUrl);
            $model = is_string($model) ? trim($model) : '';

            if ($model === '') {
                if (! (bool) config('ai.runtime.model_discovery', true)) {
                    $this->discoveryStatus ??= 'unconfigured';

                    continue;
                }

                $this->modelSelection = 'automatic';

                try {
                    $installedModels = $this->modelDiscovery->installedModels($baseUrl);
                } catch (RuntimeUnavailableException $exception) {
                    $this->discoveryStatus = $exception->stableCode() === 'runtime_endpoint_rejected'
                        ? 'blocked'
                        : 'unavailable';

                    continue;
                }

                if ($installedModels === null) {
                    $this->discoveryStatus = 'unavailable';

                    continue;
                }

                foreach ($installedModels as $installedModel) {
                    $this->availableModels[$installedModel['name']] = $installedModel;
                }

                $preferredModels = config('ai.runtime.preferred_models', []);
                $selected = $this->modelDiscovery->selectModel(
                    $installedModels,
                    is_array($preferredModels) ? $preferredModels : [],
                );

                if ($selected === null) {
                    $this->discoveryStatus = 'model_unavailable';

                    continue;
                }

                $model = $selected['name'];
            }

            if (! OllamaModelDiscovery::isLocalModelName($model)) {
                $this->discoveryStatus = 'model_unavailable';

                continue;
            }

            $nodeName = is_string($name) && trim($name) !== ''
                ? mb_substr(trim($name), 0, 64, 'UTF-8')
                : 'node-'.($index + 1);

            $nodes[] = [
                'name' => $nodeName,
                'base_url' => $baseUrl,
                'model' => $model,
            ];
            $this->selectedModels[] = [
                'node' => $nodeName,
                'model' => $model,
            ];
        }

        $this->availableModels = array_values($this->availableModels);

        return $nodes;
    }

    private function failureCodeWhenNoNodes(): string
    {
        return match ($this->discoveryStatus) {
            'blocked' => 'runtime_endpoint_rejected',
            'unavailable' => 'runtime_unavailable',
            'model_unavailable' => 'runtime_model_unavailable',
            default => 'runtime_not_configured',
        };
    }

    /**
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
