<?php

namespace Tests\Integration\Ai;

use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\OllamaChatRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Ai\Knowledge\KnowledgeSourceManager;
use App\Models\AiConversation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class LiveOllamaRuntimeTest extends TestCase
{
    use RefreshDatabase;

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
            'think' => false,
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

    public function test_live_qwen_uses_real_workspace_rag_and_persists_citations_through_history_and_replay(): void
    {
        config([
            'ai.runtime.timeout' => 180,
            'ai.runtime.max_tokens' => 96,
            'ai.runtime.temperature' => 0,
            'ai.runtime.think' => false,
        ]);

        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent(
            'receiving.txt',
            'Warehouse receiving policy: the exact verification code is KAVIR7319. Every shipment requires a signed delivery note and a verified quantity count.',
        );
        $source = app(KnowledgeSourceManager::class)->ingest(
            $owner,
            $file,
            'Receiving procedure',
            true,
        );

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Live Qwen RAG integration',
        ]);

        $runtime = app(LocalModelRuntime::class);
        $health = $runtime->health();
        $this->assertSame(
            'ready',
            $health['status'] ?? null,
            'The configured local model must be ready before the live RAG integration test.',
        );

        // This scenario validates live Qwen + real RAG, not tool execution. Strip
        // tool definitions so the model cannot choose an unrelated write tool.
        $recordingRuntime = new class($runtime) implements LocalModelRuntime
        {
            /** @var array<int, array{role: string, content: string}> */
            public array $capturedMessages = [];

            public function __construct(private readonly LocalModelRuntime $runtime) {}

            public function stream(array $messages, array $options = []): iterable
            {
                $this->capturedMessages = $messages;
                unset($options['tools']);
                $options['request_timeout_seconds'] = 180;

                yield from $this->runtime->stream($messages, $options);
            }

            public function health(): array
            {
                return $this->runtime->health();
            }
        };
        $this->app->instance(LocalModelRuntime::class, $recordingRuntime);

        // The request middleware must restore the verified Workspace context.
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $this->actingAs($owner)->withSession([
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $workspace->getKey(),
        ]);

        $requestId = (string) Str::uuid();
        $question = 'According to the warehouse receiving policy, what is the exact verification code? Reply with only the code.';
        $response = $this->post(
            '/api/ai/v1/conversations/'.$conversation->getKey().'/messages',
            [
                'content' => $question,
                'client_request_id' => $requestId,
            ],
            ['Accept' => 'text/event-stream'],
        );

        $response->assertOk();
        $stream = $response->streamedContent();

        $this->assertStringContainsString('event: citation', $stream);
        $this->assertStringContainsString('"title":"Receiving procedure"', $stream);
        $this->assertStringContainsString('"sourceFilename":"receiving.txt"', $stream);
        $this->assertStringContainsString('"sourceType":"knowledge"', $stream);
        $this->assertStringContainsString('"trustBoundary":"untrusted_source_data"', $stream);

        $capturedPrompt = json_encode(
            $recordingRuntime->capturedMessages,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        $this->assertIsString($capturedPrompt);
        $this->assertStringContainsString('signed delivery note', $capturedPrompt);
        $this->assertStringContainsString('KAVIR7319', $capturedPrompt);
        $this->assertStringNotContainsString('"source_id":', $stream);
        $this->assertStringNotContainsString('"chunk_id":', $stream);

        $assistantMessage = $conversation->messages()->where('role', 'assistant')->firstOrFail();
        $this->assertNotSame('', trim((string) $assistantMessage->content));
        $this->assertStringContainsString(
            'KAVIR7319',
            strtoupper((string) $assistantMessage->content),
            'The live model should answer with the exact unique fact from the retrieved Workspace source.',
        );
        $this->assertSame(
            (int) $source->getKey(),
            data_get($assistantMessage->metadata, 'citation_provenance.0.source_id'),
        );

        $history = $this->getJson('/api/ai/v1/conversations/'.$conversation->getKey());
        $history->assertOk()
            ->assertJsonPath('data.messages.items.1.citations.0.title', 'Receiving procedure')
            ->assertJsonPath('data.messages.items.1.citations.0.sourceType', 'knowledge')
            ->assertJsonPath('data.messages.items.1.citations.0.sourceFilename', 'receiving.txt');

        $replay = $this->post(
            '/api/ai/v1/conversations/'.$conversation->getKey().'/messages',
            [
                'content' => $question,
                'client_request_id' => $requestId,
            ],
            ['Accept' => 'text/event-stream'],
        );
        $replay->assertOk();
        $replayedStream = $replay->streamedContent();
        $this->assertStringContainsString('event: citation', $replayedStream);
        $this->assertStringContainsString('"replayed":true', $replayedStream);
        $this->assertSame(1, $conversation->messages()->where('role', 'assistant')->count());

        fwrite(STDOUT, sprintf(
            "\nLIVE_OLLAMA_RAG model=%s citation_count=%d answer_chars=%d\n",
            (string) config('ai.runtime.model'),
            count(data_get($assistantMessage->metadata, 'citations', [])),
            mb_strlen((string) $assistantMessage->content, 'UTF-8'),
        ));
    }

    public function test_runtime_is_not_reported_ready_when_model_is_unconfigured(): void
    {
        config(['ai.runtime.model' => '']);

        $health = app(OllamaChatRuntime::class)->health();

        $this->assertSame('unconfigured', $health['status'] ?? null);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createWorkspaceContext(): array
    {
        $owner = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Live AI RAG tenant',
            'created_by' => $owner->getKey(),
        ]);

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = Workspace::query()->create([
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'Live AI RAG workspace',
            'slug' => 'live-ai-rag-workspace',
            'personal_tenant_id' => null,
        ]);

        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentWorkspace::class)->set($workspace);

        return [$owner, $tenant, $workspace];
    }
}
