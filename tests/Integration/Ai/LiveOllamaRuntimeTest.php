<?php

namespace Tests\Integration\Ai;

use App\Ai\Core\Runtime\OllamaChatRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use Tests\TestCase;

class LiveOllamaRuntimeTest extends TestCase
{
    public function test_installed_qwen3_5_model_answers_a_persian_prompt_through_real_ollama_streaming(): void
    {
        $runtime = app(OllamaChatRuntime::class);
        $health = $runtime->health();

        $this->assertSame(
            'ready',
            $health['status'] ?? null,
            'Ollama must be running and the exact configured model must be installed. Health: '.json_encode($health),
        );

        $startedAt = hrtime(true);
        $chunks = iterator_to_array($runtime->stream([
            [
                'role' => 'system',
                'content' => 'به زبان فارسی پاسخ بده. پاسخ را کوتاه و مستقیم بنویس. هیچ توضیح پنهان یا زنجیره استدلالی را نمایش نده.',
            ],
            [
                'role' => 'user',
                'content' => 'فقط همین جمله را با همین معنا به فارسی پاسخ بده: «پاسخ واقعی مدل آماده است».',
            ],
        ], [
            'temperature' => 0.0,
            'max_tokens' => 96,
        ]), false);
        $elapsedMs = (hrtime(true) - $startedAt) / 1_000_000;

        $answer = collect($chunks)
            ->filter(fn (RuntimeChunk $chunk): bool => $chunk->type === 'text')
            ->pluck('text')
            ->implode('');

        $this->assertNotSame('', trim($answer), 'The actual Ollama model returned no text.');
        $this->assertStringContainsString('پاسخ', $answer);
        $this->assertLessThan(180_000, $elapsedMs, 'The live Persian response exceeded the CI latency ceiling.');

        fwrite(STDOUT, sprintf(
            "\nLIVE_OLLAMA model=%s elapsed_ms=%.0f output_chars=%d\n",
            (string) config('ai.runtime.model'),
            $elapsedMs,
            mb_strlen($answer, 'UTF-8'),
        ));
    }

    public function test_qwen3_5_returns_a_real_structured_tool_call_without_executing_the_tool(): void
    {
        $runtime = app(OllamaChatRuntime::class);
        $health = $runtime->health();
        $this->assertSame('ready', $health['status'] ?? null);

        $chunks = iterator_to_array($runtime->stream([
            [
                'role' => 'system',
                'content' => 'You are a function-calling assistant. You must invoke exactly one provided function. Do not answer in prose.',
            ],
            [
                'role' => 'user',
                'content' => 'Call create_branch exactly once with name "Ollama QA Branch" and code "OLLAMA-LIVE-001". Invoke the function now.',
            ],
        ], [
            'temperature' => 0.0,
            'max_tokens' => 512,
            'think' => true,
            'tools' => [[
                'type' => 'function',
                'function' => [
                    'name' => 'create_branch',
                    'description' => 'Prepare a branch creation request. The application will validate and preview it; this model call never executes the operation.',
                    'parameters' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['name', 'code'],
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'code' => ['type' => 'string'],
                        ],
                    ],
                ],
            ]],
        ]), false);

        $toolCalls = array_values(array_filter(
            $chunks,
            static fn (RuntimeChunk $chunk): bool => $chunk->type === 'tool_call',
        ));

        $this->assertCount(1, $toolCalls, 'Qwen3.5 did not emit exactly one structured tool call.');
        $this->assertSame('create_branch', $toolCalls[0]->toolKey);
        $this->assertSame('Ollama QA Branch', $toolCalls[0]->arguments['name'] ?? null);
        $this->assertSame('OLLAMA-LIVE-001', $toolCalls[0]->arguments['code'] ?? null);
    }

    public function test_runtime_is_not_reported_ready_when_model_is_unconfigured(): void
    {
        config(['ai.runtime.model' => '']);

        $health = app(OllamaChatRuntime::class)->health();

        $this->assertSame('unconfigured', $health['status'] ?? null);
    }
}
