<?php

namespace Tests\Feature\Ai;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\PersonalMemorySearchToolProvider;
use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Memory\MemoryService;
use App\Models\AiConversation;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PersonalMemorySearchToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_private_search_returns_only_the_owners_matching_memory_and_bounds_content(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $longContent = 'Personal phrase: this is a private preference. '.str_repeat('Additional context for the owner. ', 60);

        app(MemoryService::class)->create($owner, 'private', [
            'title' => 'Personal preference',
            'content' => $longContent,
            'source_type' => 'manual',
            'sensitivity' => 'normal',
            'consent' => true,
        ]);
        app(MemoryService::class)->create($outsider, 'private', [
            'title' => 'Other user private note',
            'content' => 'Personal phrase: this belongs to another account.',
            'source_type' => 'manual',
            'sensitivity' => 'normal',
            'consent' => true,
        ]);

        $context = $this->privateContext($owner);
        $this->actingAs($owner);

        $keys = array_column(
            app(AiExtensionRegistry::class)->toolDefinitions($context),
            'key',
        );
        $this->assertContains('personal.memory.search', $keys);

        $response = app(AiExtensionRegistry::class)->preview(
            'personal.memory.search',
            ['query' => 'Personal phrase', 'limit' => 5],
            $context,
        );
        $result = $response['result'];

        $this->assertSame('private', $result['scope']);
        $this->assertSame('untrusted_memory_data', $result['trust_boundary']);
        $this->assertSame(1, $result['searched_items']);
        $this->assertSame(1, $result['total_matches_in_window']);
        $this->assertSame(1, $result['returned']);
        $this->assertCount(1, $result['memories']);
        $this->assertSame('Personal preference', $result['memories'][0]['title']);
        $this->assertGreaterThan(0, $result['memories'][0]['memory_id']);
        $this->assertNotEmpty($result['memories'][0]['updated_at']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['memories'][0]['revision']);
        $this->assertTrue($result['memories'][0]['content_truncated']);
        $this->assertSame(1000, mb_strlen($result['memories'][0]['content'], 'UTF-8'));

        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Other user private note', $encoded);
        $this->assertStringNotContainsString('belongs to another account', $encoded);
        foreach (['id', 'user_id', 'tenant_id', 'workspace_id', 'consent_granted_at'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $result['memories'][0]);
        }
    }

    public function test_private_memory_search_is_not_available_in_workspace_or_for_a_mismatched_actor(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $provider = app(PersonalMemorySearchToolProvider::class);
        $context = $this->privateContext($owner);

        $workspaceContext = $context;
        $workspaceContext['conversation_scope'] = 'workspace';
        $this->assertSame([], $provider->definitions($workspaceContext));

        $mismatchedContext = $context;
        $mismatchedContext['user_id'] = (int) $outsider->getKey();
        $this->assertSame([], $provider->definitions($mismatchedContext));

        try {
            $provider->preview('personal.memory.search', ['query' => 'private note'], $workspaceContext);
            $this->fail('Workspace conversations must not search private memory.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_search_requires_a_bounded_query_and_rejects_unknown_arguments(): void
    {
        $owner = User::factory()->create();
        $provider = app(PersonalMemorySearchToolProvider::class);
        $context = $this->privateContext($owner);

        try {
            $provider->preview('personal.memory.search', ['query' => ' '], $context);
            $this->fail('An empty query must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        try {
            $provider->preview('personal.memory.search', [
                'query' => 'remember this',
                'user_id' => (int) $owner->getKey(),
            ], $context);
            $this->fail('Model-supplied user selectors must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    /** @return array<string, mixed> */
    private function privateContext(User $user): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'scope' => 'private',
            'title' => 'Private memory search test',
        ]);

        return [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $user->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'conversation_tenant_id' => null,
            'conversation_workspace_id' => null,
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'private',
            'user' => $user,
            'tenant' => null,
            'workspace' => null,
            'user_message' => 'Find the private memory that matches my query.',
        ];
    }

    public function test_private_memory_search_rejects_a_disabled_account_with_a_stale_user_context(): void
    {
        $owner = User::factory()->create();
        $staleOwner = User::query()->findOrFail($owner->getKey());
        app(MemoryService::class)->create($owner, 'private', [
            'title' => 'Sensitive private note',
            'content' => 'A private memory that must not be returned after account disable.',
            'source_type' => 'manual',
            'sensitivity' => 'normal',
            'consent' => true,
        ]);

        $context = $this->privateContext($staleOwner);
        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $provider = app(PersonalMemorySearchToolProvider::class);
        $this->assertSame([], $provider->definitions($context));

        $this->expectException(AuthorizationException::class);
        $provider->preview('personal.memory.search', ['query' => 'private memory'], $context);
    }


}
