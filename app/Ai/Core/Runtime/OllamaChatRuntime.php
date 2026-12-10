<?php

namespace App\Ai\Core\Runtime;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OllamaChatRuntime implements LocalModelRuntime
{
    public function __construct(
        private readonly RuntimeEndpointPolicy $endpointPolicy,
        private readonly ?string $configuredBaseUrl = null,
        private readonly ?string $configuredModel = null,
    ) {}

    public function stream(array $messages, array $options = []): iterable
    {
        $model = $this->model();

        if ($model === '') {
            throw new RuntimeUnavailableException('runtime_not_configured');
        }

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'stream' => true,
            'think' => (bool) config('ai.runtime.think', false),
            'options' => [
                'temperature' => (float) ($options['temperature'] ?? config('ai.runtime.temperature', 0.2)),
                'num_predict' => max(1, (int) ($options['max_tokens'] ?? config('ai.runtime.max_tokens', 1024))),
                'num_ctx' => max(512, (int) config('ai.runtime.context_tokens', 8192)),
            ],
        ];

        $toolNameMap = [];

        if (is_array($options['tools'] ?? null) && $options['tools'] !== []) {
            $payload['tools'] = array_values(array_map(
                function (array $tool) use (&$toolNameMap): array {
                    $functionName = data_get($tool, 'function.name');

                    if (is_string($functionName)
                        && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $functionName) !== 1) {
                        $safeName = 'lenya_'
                            .trim((string) preg_replace('/[^A-Za-z0-9_]+/', '_', $functionName), '_')
                            .'_'
                            .substr(hash('sha256', $functionName), 0, 8);

                        $tool['function']['name'] = $safeName;
                        $toolNameMap[$safeName] = $functionName;
                    }

                    return $tool;
                },
                $options['tools'],
            ));
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout((int) config('ai.runtime.connect_timeout', 3))
                ->timeout((int) config('ai.runtime.timeout', 60))
                ->withOptions(['stream' => true, 'allow_redirects' => false])
                ->post($this->baseUrl().'/api/chat', $payload);
        } catch (ConnectionException) {
            throw new RuntimeUnavailableException('runtime_unavailable');
        }

        if (! $response->successful()) {
            throw new RuntimeUnavailableException(
                $response->status() === 404 ? 'runtime_model_unavailable' : 'runtime_unavailable',
            );
        }

        $body = $response->toPsrResponse()->getBody();
        $buffer = '';

        try {
            while (! $body->eof()) {
                $chunk = $body->read(4096);

                if ($chunk === '') {
                    continue;
                }

                $buffer .= $chunk;

                while (($newline = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $newline));
                    $buffer = substr($buffer, $newline + 1);

                    if ($line === '') {
                        continue;
                    }

                    $decoded = json_decode($line, true);

                    if (! is_array($decoded)) {
                        throw new RuntimeUnavailableException('runtime_invalid_stream');
                    }

                    foreach ($this->parsePayload($decoded, $toolNameMap) as $runtimeChunk) {
                        yield $runtimeChunk;
                    }

                    if (($decoded['done'] ?? false) === true) {
                        return;
                    }
                }
            }
        } catch (ConnectionException) {
            throw new RuntimeUnavailableException('runtime_stream_interrupted');
        }

        $lastLine = trim($buffer);

        if ($lastLine !== '') {
            $decoded = json_decode($lastLine, true);

            if (! is_array($decoded)) {
                throw new RuntimeUnavailableException('runtime_invalid_stream');
            }

            foreach ($this->parsePayload($decoded, $toolNameMap) as $runtimeChunk) {
                yield $runtimeChunk;
            }

            if (($decoded['done'] ?? false) === true) {
                return;
            }
        }

        // Ollama must send its terminal done marker. EOF alone is not success.
        throw new RuntimeUnavailableException('runtime_stream_interrupted');
    }

    /** @return iterable<RuntimeChunk> */
    private function parsePayload(array $payload, array $toolNameMap = []): iterable
    {
        if (isset($payload['error'])) {
            throw new RuntimeUnavailableException('runtime_generation_failed');
        }

        $content = data_get($payload, 'message.content');

        if (is_string($content) && $content !== '') {
            yield RuntimeChunk::text($content);
        }

        $toolCalls = data_get($payload, 'message.tool_calls', []);

        if (is_array($toolCalls) && $toolCalls !== []) {
            if (count($toolCalls) !== 1) {
                throw new RuntimeUnavailableException('multiple_tool_calls_not_supported');
            }

            $toolCall = $toolCalls[0];
            $toolKey = data_get($toolCall, 'function.name');
            $toolKey = is_string($toolKey) ? ($toolNameMap[$toolKey] ?? $toolKey) : $toolKey;
            $arguments = data_get($toolCall, 'function.arguments', []);

            if (is_string($arguments)) {
                $arguments = json_decode($arguments, true);
            }

            if (! is_string($toolKey)
                || trim($toolKey) === ''
                || ! is_array($arguments)) {
                throw new RuntimeUnavailableException('runtime_invalid_tool_call');
            }

            yield RuntimeChunk::toolCall($toolKey, $arguments);
        }
    }

    public function health(): array
    {
        $model = $this->model();

        if ($model === '') {
            return ['status' => 'unconfigured', 'driver' => 'ollama'];
        }

        try {
            $baseUrl = $this->baseUrl();
        } catch (RuntimeUnavailableException $exception) {
            return [
                'status' => 'blocked',
                'driver' => 'ollama',
                'reason' => $exception->stableCode(),
            ];
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout((int) config('ai.runtime.health_timeout', 2))
                ->timeout((int) config('ai.runtime.health_timeout', 2))
                ->withOptions(['allow_redirects' => false])
                ->get($baseUrl.'/api/tags');

            if ($response->failed()) {
                return ['status' => 'unavailable', 'driver' => 'ollama'];
            }

            $models = $response->json('models', []);
            $available = collect(is_array($models) ? $models : [])
                ->contains(fn ($candidate): bool => is_array($candidate) && ($candidate['name'] ?? null) === $model);

            return [
                'status' => $available ? 'ready' : 'model_unavailable',
                'driver' => 'ollama',
                'model' => $model,
            ];
        } catch (ConnectionException) {
            return ['status' => 'unavailable', 'driver' => 'ollama'];
        }
    }

    private function baseUrl(): string
    {
        $baseUrl = $this->configuredBaseUrl
            ?? (string) config('ai.runtime.base_url', 'http://127.0.0.1:11434');
        $this->endpointPolicy->assertLocal($baseUrl);

        return rtrim($baseUrl, '/');
    }

    private function model(): string
    {
        return trim($this->configuredModel ?? (string) config('ai.runtime.model', ''));
    }
}
