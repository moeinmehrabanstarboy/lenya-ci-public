<?php

namespace App\Ai\Core\Runtime;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OllamaChatRuntime implements LocalModelRuntime
{
    public function __construct(private readonly RuntimeEndpointPolicy $endpointPolicy) {}

    public function stream(array $messages, array $options = []): iterable
    {
        $model = trim((string) config('ai.runtime.model', ''));

        if ($model === '') {
            throw new RuntimeUnavailableException('runtime_not_configured');
        }

        $baseUrl = $this->baseUrl();

        try {
            $response = Http::acceptJson()
                ->connectTimeout((int) config('ai.runtime.connect_timeout', 3))
                ->timeout((int) config('ai.runtime.timeout', 60))
                ->withOptions(['stream' => true])
                ->post($baseUrl.'/api/chat', [
                    'model' => $model,
                    'messages' => $messages,
                    'stream' => true,
                    'options' => [
                        'temperature' => (float) ($options['temperature'] ?? config('ai.runtime.temperature', 0.2)),
                        'num_predict' => (int) ($options['max_tokens'] ?? config('ai.runtime.max_tokens', 1024)),
                    ],
                ]);
        } catch (ConnectionException) {
            throw new RuntimeUnavailableException('runtime_unavailable');
        }

        if ($response->failed()) {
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

                    $payload = json_decode($line, true);

                    if (! is_array($payload)) {
                        continue;
                    }

                    if (isset($payload['error'])) {
                        throw new RuntimeUnavailableException('runtime_generation_failed');
                    }

                    $content = data_get($payload, 'message.content');

                    if (is_string($content) && $content !== '') {
                        yield $content;
                    }

                    if (($payload['done'] ?? false) === true) {
                        return;
                    }
                }
            }
        } catch (ConnectionException) {
            throw new RuntimeUnavailableException('runtime_stream_interrupted');
        }

        $lastLine = trim($buffer);

        if ($lastLine !== '') {
            $payload = json_decode($lastLine, true);

            if (is_array($payload)) {
                if (isset($payload['error'])) {
                    throw new RuntimeUnavailableException('runtime_generation_failed');
                }

                $content = data_get($payload, 'message.content');

                if (is_string($content) && $content !== '') {
                    yield $content;
                }
            }
        }
    }

    public function health(): array
    {
        $model = trim((string) config('ai.runtime.model', ''));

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
                ->get($baseUrl.'/api/tags');

            if ($response->failed()) {
                return ['status' => 'unavailable', 'driver' => 'ollama'];
            }

            $models = $response->json('models', []);
            $available = collect(is_array($models) ? $models : [])
                ->contains(fn (array $candidate): bool => ($candidate['name'] ?? null) === $model);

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
        $baseUrl = (string) config('ai.runtime.base_url', 'http://127.0.0.1:11434');
        $this->endpointPolicy->assertLocal($baseUrl);

        return rtrim($baseUrl, '/');
    }
}
