<?php

namespace Tests\Feature\Ai;

use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Memory\MemoryContextProvider;
use App\Ai\Memory\MemoryService;
use App\Models\AiConversation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MemoryIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_admin_cannot_read_another_members_private_memory(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        $admin = User::factory()->create();
        $this->addMember($tenant, $workspace, $admin, 'admin');

        $memories = app(MemoryService::class);
        $memories->create($owner, 'private', $this->memoryInput('owner private note'));

        $this->assertCount(1, $memories->list($owner, 'private')['items']);
        $this->assertCount(0, $memories->list($admin, 'private')['items']);
    }

    public function test_workspace_memory_is_shared_only_to_members_with_workspace_view(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        $member = User::factory()->create();
        $this->addMember($tenant, $workspace, $member, 'member');

        $memories = app(MemoryService::class);
        $memories->create($owner, 'workspace', $this->memoryInput('shared operating note'));

        $this->assertCount(1, $memories->list($member, 'workspace')['items']);

        $this->expectException(AuthorizationException::class);
        $memories->create($member, 'workspace', $this->memoryInput('unauthorized note'));
    }

    public function test_confidential_workspace_memory_is_hidden_from_regular_members(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        $member = User::factory()->create();
        $this->addMember($tenant, $workspace, $member, 'member');

        $memories = app(MemoryService::class);
        $memories->create($owner, 'workspace', $this->memoryInput('confidential shared note', 'confidential'));

        $this->assertCount(0, $memories->list($member, 'workspace')['items']);
        $this->assertCount(1, $memories->list($owner, 'workspace')['items']);
    }

    public function test_workspace_memory_does_not_cross_workspace_for_member_of_both_workspaces(): void
    {
        $this->registerKnowledgeApiRoutes();
        [$owner, $tenant, $sourceWorkspace] = $this->createWorkspaceContext();
        $memories = app(MemoryService::class);
        $memories->create($owner, 'workspace', $this->memoryInput('source workspace only'));

        app(CurrentTenant::class)->set($tenant);
        $otherWorkspace = Workspace::query()->create([
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'AI second isolation workspace',
            'slug' => 'ai-second-isolation-workspace',
            'personal_tenant_id' => null,
        ]);
        $this->addMember($tenant, $otherWorkspace, $owner, 'owner');
        app(CurrentWorkspace::class)->set($otherWorkspace);

        // A user who belongs to both Workspaces must still see only the
        // memory associated with the currently selected Workspace.
        $this->assertSame(
            [],
            $memories->list($owner, 'workspace')['items'],
        );

        $this->actingAs($owner)->withSession([
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $otherWorkspace->getKey(),
        ])->getJson('/api/ai/v1/memory?scope=workspace')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        // Web middleware clears request-local tenancy context after handling
        // the response. Restore the trusted context before testing injection.
        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($otherWorkspace);

        $context = app(MemoryContextProvider::class)->buildContext([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $otherWorkspace->getKey(),
            'conversation_scope' => 'workspace',
            'conversation_id' => 'opaque-other-workspace-memory',
        ]);

        $this->assertSame([], $context['memory_context']['workspace']['items']);

        app(CurrentWorkspace::class)->set($sourceWorkspace);

        $this->assertCount(1, $memories->list($owner, 'workspace')['items']);
        $this->assertSame(
            'source workspace only',
            $memories->list($owner, 'workspace')['items'][0]['content'],
        );

        $this->actingAs($owner)->withSession([
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $sourceWorkspace->getKey(),
        ])->getJson('/api/ai/v1/memory?scope=workspace')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.content', 'source workspace only');
    }

    public function test_unknown_scope_is_rejected_by_the_service_boundary(): void
    {
        [$owner] = $this->createWorkspaceContext();

        $this->expectException(ValidationException::class);
        app(MemoryService::class)->list($owner, 'tenant');
    }

    public function test_memory_write_requires_explicit_consent(): void
    {
        [$owner] = $this->createWorkspaceContext();

        $this->expectException(ValidationException::class);
        app(MemoryService::class)->create($owner, 'private', [
            'title' => 'No consent',
            'content' => 'This must not be persisted.',
            'consent' => false,
        ]);
    }

    public function test_confidential_workspace_memory_is_not_injected_for_regular_members(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        $member = User::factory()->create();
        $this->addMember($tenant, $workspace, $member, 'member');
        app(MemoryService::class)->create(
            $owner,
            'workspace',
            $this->memoryInput('sensitive workspace note', 'confidential'),
        );

        $context = app(MemoryContextProvider::class)->buildContext([
            'user_id' => $member->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ]);

        $this->assertSame([], $context['memory_context']['workspace']['items']);
    }

    public function test_private_memory_is_not_injected_into_workspace_conversation_context(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        app(MemoryService::class)->create($owner, 'private', $this->memoryInput('private only context'));

        app(MemoryService::class)->create($owner, 'workspace', $this->memoryInput('workspace-only context'));

        $context = app(MemoryContextProvider::class)->buildContext([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'conversation_scope' => 'workspace',
            'conversation_id' => 'opaque-conversation-01',
        ]);

        $this->assertSame([], $context['memory_context']['private']['items']);
        $this->assertCount(1, $context['memory_context']['workspace']['items']);
        $this->assertSame('untrusted_memory_data', $context['memory_context']['trust_boundary']);
    }

    public function test_private_memory_is_injected_only_for_explicit_private_scope(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        app(MemoryService::class)->create($owner, 'private', $this->memoryInput('private context'));

        app(MemoryService::class)->create($owner, 'workspace', $this->memoryInput('workspace-only context'));

        $context = app(MemoryContextProvider::class)->buildContext([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'conversation_scope' => 'private',
            'conversation_id' => 'opaque-conversation-02',
        ]);

        $this->assertCount(1, $context['memory_context']['private']['items']);
        $this->assertSame([], $context['memory_context']['workspace']['items']);
    }

    public function test_private_memory_can_be_managed_without_tenant_or_workspace_context(): void
    {
        $owner = User::factory()->create();
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $memories = app(MemoryService::class);
        $created = $memories->create($owner, 'private', $this->memoryInput('private note'));
        $this->assertSame('private note', $created['content']);

        $updated = $memories->update($owner, $created['id'], 'private', [
            'content' => 'updated private note',
            'consent' => true,
        ]);
        $this->assertSame('updated private note', $updated['content']);

        $memories->delete($owner, $created['id'], 'private');
        $this->assertCount(0, $memories->list($owner, 'private')['items']);
    }

    public function test_private_context_is_injected_for_owner_without_active_tenant_or_workspace(): void
    {
        $owner = User::factory()->create();
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        app(MemoryService::class)->create($owner, 'private', $this->memoryInput('personal context'));

        $context = app(MemoryContextProvider::class)->buildContext([
            'user_id' => $owner->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'conversation_scope' => 'private',
        ]);

        $this->assertCount(1, $context['memory_context']['private']['items']);
        $this->assertSame([], $context['memory_context']['workspace']['items']);
        $this->assertSame('untrusted_memory_data', $context['memory_context']['trust_boundary']);
    }

    public function test_private_memory_http_crud_works_without_active_tenant_or_workspace(): void
    {
        $this->registerKnowledgeApiRoutes();
        $user = User::factory()->create();

        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $created = $this->actingAs($user)->postJson('/api/ai/v1/memory', [
            'scope' => 'private',
            'title' => 'Private API note',
            'content' => 'This belongs to one account only.',
            'consent' => true,
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.scope', 'private')
            ->assertJsonPath('data.content', 'This belongs to one account only.');

        $memoryId = (int) $created->json('data.id');

        $this->assertDatabaseHas('ai_private_memories', [
            'id' => $memoryId,
            'user_id' => $user->getKey(),
            'title' => 'Private API note',
        ]);

        $this->getJson('/api/ai/v1/memory?scope=private')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $memoryId);

        $this->patchJson('/api/ai/v1/memory/'.$memoryId, [
            'scope' => 'private',
            'content' => 'Updated private API note.',
            'consent' => true,
        ])->assertOk()
            ->assertJsonPath('data.content', 'Updated private API note.');

        $this->deleteJson('/api/ai/v1/memory/'.$memoryId, [
            'scope' => 'private',
        ])->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertDatabaseMissing('ai_private_memories', ['id' => $memoryId]);
    }

    public function test_private_memory_http_api_never_exposes_another_users_records(): void
    {
        $this->registerKnowledgeApiRoutes();
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $created = $this->actingAs($owner)->postJson('/api/ai/v1/memory', [
            'scope' => 'private',
            'title' => 'Owner-only note',
            'content' => 'Not visible to other users.',
            'consent' => true,
        ])->assertCreated();

        $memoryId = (int) $created->json('data.id');

        $this->actingAs($otherUser)
            ->getJson('/api/ai/v1/memory?scope=private')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->patchJson('/api/ai/v1/memory/'.$memoryId, [
            'scope' => 'private',
            'content' => 'Unauthorized update.',
            'consent' => true,
        ])->assertNotFound();

        $this->deleteJson('/api/ai/v1/memory/'.$memoryId, [
            'scope' => 'private',
        ])->assertNotFound();

        $ownerItems = app(MemoryService::class)->list($owner, 'private')['items'];
        $this->assertCount(1, $ownerItems);
        $this->assertSame('Not visible to other users.', $ownerItems[0]['content']);
    }

    public function test_private_memory_http_api_requires_authentication(): void
    {
        $this->registerKnowledgeApiRoutes();

        $this->getJson('/api/ai/v1/memory?scope=private')
            ->assertUnauthorized();
    }

    public function test_expired_private_memory_is_not_returned(): void
    {
        [$owner] = $this->createWorkspaceContext();

        DB::table('ai_private_memories')->insert([
            'user_id' => $owner->getKey(),
            'title' => 'Expired',
            'content' => encrypt('old memory'),
            'source_type' => 'manual',
            'sensitivity' => 'normal',
            'consent_granted_at' => now()->subDays(30),
            'expires_at' => now()->subDay(),
            'created_at' => now()->subDays(30),
            'updated_at' => now()->subDays(30),
        ]);

        $this->assertCount(0, app(MemoryService::class)->list($owner, 'private')['items']);
    }


    public function test_disabled_account_cannot_read_or_write_private_ai_memory_or_conversations(): void
    {
        $owner = User::factory()->create();
        $memories = app(MemoryService::class);
        $memories->create($owner, 'private', $this->memoryInput('private memory before disable'));

        AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'scope' => 'private',
            'title' => 'Private AI conversation',
        ]);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        try {
            $memories->list($owner, 'private');
            $this->fail('Disabled account must not read private AI memory through a direct service call.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('ai_private_memories', 1);
        }

        try {
            $memories->create($owner, 'private', $this->memoryInput('must not be written'));
            $this->fail('Disabled account must not create private AI memory.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('ai_private_memories', 1);
        }

        $this->assertFalse(app(ConversationAccess::class)->queryFor($owner)->exists());
    }

    public function test_suspended_tenant_member_cannot_read_workspace_ai_memory_with_an_active_workspace_pivot(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        $member = User::factory()->create();
        $this->addMember($tenant, $workspace, $member, 'admin');
        $memories = app(MemoryService::class);
        $memories->create($member, 'workspace', $this->memoryInput('workspace memory'));

        AiConversation::query()->create([
            'user_id' => $member->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace conversation',
        ]);
        AiConversation::query()->create([
            'user_id' => $member->getKey(),
            'scope' => 'private',
            'title' => 'Personal conversation',
        ]);

        app(\App\Services\Tenancy\ManageTenantMembers::class)->updateStatus($owner, $member, 'inactive');

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'active',
        ]);

        try {
            $memories->list($member, 'workspace');
            $this->fail('A suspended Tenant membership must not access Workspace AI memory.');
        } catch (AuthorizationException) {
            $this->assertSame(['private'], app(ConversationAccess::class)
                ->queryFor($member)
                ->orderBy('id')
                ->pluck('scope')
                ->all());
        }
    }

    private function registerKnowledgeApiRoutes(): void
    {
        Route::middleware(['web', 'auth'])
            ->prefix('api/ai/v1')
            ->group(function (): void {
                require base_path('routes/ai/knowledge.php');
            });
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function createWorkspaceContext(): array
    {
        $owner = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'AI isolation tenant',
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
            'name' => 'AI isolation workspace',
            'slug' => 'ai-isolation-workspace',
            'personal_tenant_id' => null,
        ]);

        $this->addMember($tenant, $workspace, $owner, 'owner');
        app(CurrentWorkspace::class)->set($workspace);

        return [$owner, $tenant, $workspace];
    }

    private function addMember(Tenant $tenant, Workspace $workspace, User $user, string $role): void
    {
        if (! DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
            ->exists()) {
            DB::table('tenant_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $user->getKey(),
                'role' => 'member',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => $role,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function memoryInput(string $content, string $sensitivity = 'normal'): array
    {
        return [
            'title' => 'AI memory test',
            'content' => $content,
            'source_type' => 'manual',
            'sensitivity' => $sensitivity,
            'consent' => true,
        ];
    }
}
