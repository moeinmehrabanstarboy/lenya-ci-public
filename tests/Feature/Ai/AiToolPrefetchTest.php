<?php

namespace Tests\Feature\Ai;

use App\Ai\Contracts\AiToolProvider;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Models\AiConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiToolPrefetchTest extends TestCase
{
    use RefreshDatabase;

    public function test_prefetch_is_silent_and_does_not_create_an_empty_conversation(): void
    {
        $provider = new class implements AiToolProvider {
            public int $definitionCalls = 0;

            public function definitions(array $trustedContext): array
            {
                $this->definitionCalls++;

                return [[
                    'key' => 'finance.prefetch_test.read',
                    'description' => 'Read a test finance report.',
                    'operation' => 'read',
                    'requires_approval' => false,
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [],
                        'required' => [],
                    ],
                ]];
            }

            public function preview(string $toolKey, array $arguments, array $trustedContext): array
            {
                return [];
            }
        };

        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/ai/v1/prefetch', [
            'content' => 'گزارش مالی ماه جاری را نشان بده',
            'scope' => 'private',
        ]);

        $response->assertOk();
        $this->assertIsString($response->json('data.prefetch_id'));
        $this->assertSame(1, $provider->definitionCalls);
        $this->assertDatabaseCount('ai_conversations', 0);
    }

    public function test_exact_matching_prefetch_is_reused_by_the_next_message(): void
    {
        $provider = new class implements AiToolProvider {
            public int $definitionCalls = 0;

            public function definitions(array $trustedContext): array
            {
                $this->definitionCalls++;

                return [[
                    'key' => 'finance.prefetch_test.read',
                    'description' => 'Read a test finance report.',
                    'operation' => 'read',
                    'requires_approval' => false,
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [],
                        'required' => [],
                    ],
                ]];
            }

            public function preview(string $toolKey, array $arguments, array $trustedContext): array
            {
                return [];
            }
        };

        $runtime = new class implements LocalModelRuntime {
            /** @var list<string> */
            public array $toolNames = [];

            public function stream(array $messages, array $options = []): iterable
            {
                $this->toolNames = array_values(array_filter(array_map(
                    static fn (array $tool): mixed => $tool['function']['name'] ?? null,
                    $options['tools'] ?? [],
                ), 'is_string'));

                yield RuntimeChunk::text('پاسخ آزمایشی');
            }

            public function health(): array
            {
                return ['status' => 'ready'];
            }
        };

        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');
        $this->app->instance(LocalModelRuntime::class, $runtime);

        $user = User::factory()->create();
        $this->actingAs($user);
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'scope' => 'private',
        ]);
        $content = 'گزارش مالی ماه جاری را نشان بده';

        $prefetch = $this->postJson('/api/ai/v1/prefetch', [
            'content' => $content,
            'scope' => 'private',
            'conversation_id' => $conversation->getKey(),
        ])->assertOk();

        $token = $prefetch->json('data.prefetch_id');
        $this->assertIsString($token);
        $this->assertSame(1, $provider->definitionCalls);

        $response = $this->post(
            '/api/ai/v1/conversations/'.$conversation->getKey().'/messages',
            [
                'content' => $content,
                'client_request_id' => (string) Str::uuid(),
                'prefetch_id' => $token,
            ],
            ['Accept' => 'text/event-stream'],
        );

        $response->assertOk();
        $this->assertStringContainsString('event: message.completed', $response->streamedContent());
        $this->assertContains('finance.prefetch_test.read', $runtime->toolNames);
        $this->assertSame(2, $provider->definitionCalls); // Revalidated; not fully rediscovered.
    }

    public function test_prefetch_token_is_not_reused_when_the_message_text_changes(): void
    {
        $provider = new class implements AiToolProvider {
            public int $definitionCalls = 0;

            public function definitions(array $trustedContext): array
            {
                $this->definitionCalls++;

                return [[
                    'key' => 'finance.prefetch_test.read',
                    'description' => 'Read a test finance report.',
                    'operation' => 'read',
                    'requires_approval' => false,
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [],
                        'required' => [],
                    ],
                ]];
            }

            public function preview(string $toolKey, array $arguments, array $trustedContext): array
            {
                return [];
            }
        };

        $runtime = new class implements LocalModelRuntime {
            public function stream(array $messages, array $options = []): iterable
            {
                yield RuntimeChunk::text('پاسخ آزمایشی');
            }

            public function health(): array
            {
                return ['status' => 'ready'];
            }
        };

        $this->app->instance($provider::class, $provider);
        $this->app->tag($provider::class, 'lenya.ai.tool-providers');
        $this->app->instance(LocalModelRuntime::class, $runtime);

        $user = User::factory()->create();
        $this->actingAs($user);
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'scope' => 'private',
        ]);

        $token = $this->postJson('/api/ai/v1/prefetch', [
            'content' => 'گزارش مالی ماه جاری را نشان بده',
            'scope' => 'private',
            'conversation_id' => $conversation->getKey(),
        ])->assertOk()->json('data.prefetch_id');

        $this->assertIsString($token);
        $response = $this->post(
            '/api/ai/v1/conversations/'.$conversation->getKey().'/messages',
            [
                'content' => 'گزارش مالی ماه جاری را مقایسه کن',
                'client_request_id' => (string) Str::uuid(),
                'prefetch_id' => $token,
            ],
            ['Accept' => 'text/event-stream'],
        );

        $response->assertOk();
        $this->assertSame(2, $provider->definitionCalls); // prefetch + fallback discovery; mismatched snapshot is discarded.
    }
}
