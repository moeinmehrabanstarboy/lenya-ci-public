<?php

namespace Tests\Integration\Ai;

use App\Ai\Core\Runtime\OllamaChatRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use Tests\TestCase;

class LiveOllamaRuntimeTest extends TestCase
{
    public function test_installed_qwen3_model_answers_a_persian_prompt_through_real_ollama_streaming(): void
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
                'content' => 'You are a concise Persian assistant. Do not reveal hidden reasoning. Return only the exact Persian sentence requested by the user, with no preface or extra explanation.',
            ],
            [
                'role' => 'user',
                'content' => 'Return exactly this Persian sentence and nothing else: «پاسخ واقعی مدل آماده است».',
            ],
        ], [
            'temperature' => 0.0,
            'max_tokens' => 48,
        ]), false);
        $elapsedMs = (hrtime(true) - $startedAt) / 1_000_000;

        $answer = collect($chunks)
            ->filter(fn (RuntimeChunk $chunk): bool => $chunk->type === 'text')
            ->pluck('text')
            ->implode('');

        $this->assertNotSame('', trim($answer), 'The actual Ollama model returned no text.');
        $this->assertStringContainsString('پاسخ واقعی مدل آماده است', $answer);
        $this->assertLessThanOrEqual(140, mb_strlen(trim($answer), 'UTF-8'), 'The Persian answer should stay concise.');
        $this->assertLessThan(180_000, $elapsedMs, 'The live Persian response exceeded the CI latency ceiling.');

        fwrite(STDOUT, sprintf(
            "\nLIVE_OLLAMA model=%s elapsed_ms=%.0f output_chars=%d answer=%s\n",
            (string) config('ai.runtime.model'),
            $elapsedMs,
            mb_strlen($answer, 'UTF-8'),
            trim($answer),
        ));
    }

    public function test_qwen3_returns_a_real_structured_tool_call_without_executing_the_tool(): void
    {
        $runtime = app(OllamaChatRuntime::class);
        $health = $runtime->health();
        $this->assertSame('ready', $health['status'] ?? null);

        $chunks = iterator_to_array($runtime->stream([
            [
                'role' => 'system',
                'content' => 'You are a tool-calling assistant. When the user requests an operation that matches an available function, you MUST call that function instead of replying with prose. Call exactly one function. Do not say that the operation was completed. Use only the exact argument values supplied by the user.',
            ],
            [
                'role' => 'user',
                'content' => 'Call the available function workspace.branch.create exactly once. Set name to the exact string "Ollama QA Branch" and code to the exact string "OLLAMA-LIVE-001". Do not create anything yourself and do not answer in prose.',
            ],
        ], [
            'temperature' => 0.0,
            'max_tokens' => 128,
            'tools' => [[
                'type' => 'function',
                'function' => [
                    'name' => 'workspace.branch.create',
                    'description' => 'Create a branch in the active workspace. The application will validate and preview the request; this function call does not execute the change.',
                    'parameters' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['name', 'code'],
                        'properties' => [
                            'name' => ['type' => 'string', 'description' => 'The exact branch display name.'],
                            'code' => ['type' => 'string', 'description' => 'The exact unique branch code.'],
                        ],
                    ],
                ],
            ]],
        ]), false);

        $toolCalls = array_values(array_filter(
            $chunks,
            static fn (RuntimeChunk $chunk): bool => $chunk->type === 'tool_call',
        ));

        if ($toolCalls === []) {
            $textChunks = array_values(array_filter(
                $chunks,
                static fn (RuntimeChunk $chunk): bool => $chunk->type === 'text',
            ));

            fwrite(STDOUT, sprintf(
                "\\nQWEN_TOOL_CALL_DIAGNOSTIC model=%s text_chunks=%d text_chars=%d chunk_types=%s\\n",
                (string) config('ai.runtime.model'),
                count($textChunks),
                array_sum(array_map(static fn (RuntimeChunk $chunk): int => mb_strlen($chunk->text, 'UTF-8'), $textChunks)),
                implode(',', array_map(static fn (RuntimeChunk $chunk): string => $chunk->type, $chunks)),
            ));
        }

        $this->assertCount(1, $toolCalls, 'Qwen3 did not emit exactly one structured tool call.');
        $this->assertSame('workspace.branch.create', $toolCalls[0]->toolKey);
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
