<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Actions\Providers\PersonalMemoryActionToolProvider;
use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Memory\MemoryService;
use App\Ai\Memory\Models\AiPrivateMemory;
use App\Models\AiConversation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PersonalMemoryActionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_private_owner_can_create_update_and_delete_memory_only_after_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createPrivateOwnerContext();
        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($context);
        $keys = array_column($definitions, 'key');

        $this->assertContains('personal.memory.create', $keys);
        $this->assertContains('personal.memory.update', $keys);
        $this->assertContains('personal.memory.delete', $keys);
        $this->assertSame(
            [],
            app(PersonalMemoryActionToolProvider::class)->definitions(
                $this->workspaceContext($owner, $tenant, $workspace),
            ),
        );

        $actions = app(ActionLifecycleService::class);
        $secretLikeContent = 'Remember that the project review is scheduled for Friday.';
        $create = $actions->createForChat('personal.memory.create', [
            'title' => 'Project review',
            'content' => $secretLikeContent,
            'source_type' => 'manual',
            'sensitivity' => 'normal',
            'expires_in_days' => 60,
            'consent' => true,
        ], $context);

        $this->assertSame('pending_approval', $create['status']);
        $this->assertSame(0, AiPrivateMemory::query()->count());

        $run = AiActionRun::query()->where('public_id', $create['id'])->firstOrFail();
        $this->assertSame($secretLikeContent, $run->arguments['content']);
        $this->assertStringNotContainsString(
            $secretLikeContent,
            (string) DB::table('ai_action_runs')->where('id', $run->getKey())->value('arguments'),
        );

        $approval = $this->ownerActionContext($owner, $create['id']);
        try {
            $actions->execute($create['id'], $create['snapshot_hash'], $approval);
            $this->fail('A private memory must not be stored before approval.');
        } catch (ValidationException) {
            $this->assertSame('pending_approval', $actions->find($create['id'], $approval)->status);
            $this->assertSame(0, AiPrivateMemory::query()->count());
        }

        $actions->approve($create['id'], $create['snapshot_hash'], $approval);
        $created = $actions->execute($create['id'], $create['snapshot_hash'], $approval);

        $this->assertSame('completed', $created->status);
        $this->assertSame('created', $created->result['status']);
        $this->assertSame('private', $created->result['scope']);
        $memoryId = (int) $created->result['id'];
        $this->assertDatabaseHas('ai_private_memories', [
            'id' => $memoryId,
            'user_id' => $owner->getKey(),
            'title' => 'Project review',
        ]);

        $memory = app(MemoryService::class)->find($owner, $memoryId, 'private');
        $this->assertSame($secretLikeContent, $memory['content']);
        $this->assertStringNotContainsString(
            $secretLikeContent,
            (string) DB::table('ai_private_memories')->where('id', $memoryId)->value('content'),
        );

        $update = $actions->createForChat('personal.memory.update', [
            'memory_id' => $memoryId,
            'expected_updated_at' => $memory['updated_at'],
            'expected_revision' => $memory['revision'],
            'title' => 'Project review schedule',
            'content' => 'The project review is scheduled for Monday.',
            'consent' => true,
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $update['status']);
        $this->assertSame('Project review', app(MemoryService::class)->find($owner, $memoryId, 'private')['title']);

        $updateApproval = $this->ownerActionContext($owner, $update['id']);
        $actions->approve($update['id'], $update['snapshot_hash'], $updateApproval);
        $updated = $actions->execute($update['id'], $update['snapshot_hash'], $updateApproval);

        $this->assertSame('completed', $updated->status);
        $this->assertSame('Project review schedule', $updated->result['title']);
        $current = app(MemoryService::class)->find($owner, $memoryId, 'private');
        $this->assertSame('The project review is scheduled for Monday.', $current['content']);

        $delete = $actions->createForChat('personal.memory.delete', [
            'memory_id' => $memoryId,
            'expected_updated_at' => $current['updated_at'],
            'expected_revision' => $current['revision'],
            'confirm_delete' => true,
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $delete['status']);
        $this->assertDatabaseHas('ai_private_memories', ['id' => $memoryId]);

        $deleteApproval = $this->ownerActionContext($owner, $delete['id']);
        $actions->approve($delete['id'], $delete['snapshot_hash'], $deleteApproval);
        $deleted = $actions->execute($delete['id'], $delete['snapshot_hash'], $deleteApproval);

        $this->assertSame('completed', $deleted->status);
        $this->assertSame('deleted', $deleted->result['status']);
        $this->assertDatabaseMissing('ai_private_memories', ['id' => $memoryId]);
    }

    public function test_private_memory_update_and_delete_reject_stale_revisions_and_missing_consent(): void
    {
        [$owner, , , $context] = $this->createPrivateOwnerContext();
        $memory = app(MemoryService::class)->create($owner, 'private', [
            'title' => 'Original note',
            'content' => 'Original content.',
            'consent' => true,
        ]);
        $actions = app(ActionLifecycleService::class);

        try {
            $actions->createForChat('personal.memory.update', [
                'memory_id' => (int) $memory['id'],
                'expected_updated_at' => $memory['updated_at'],
                'expected_revision' => $memory['revision'],
                'content' => 'Unconsented update.',
                'consent' => false,
            ], $context);
            $this->fail('Memory updates must require explicit consent.');
        } catch (ValidationException) {
            $this->assertSame('Original content.', app(MemoryService::class)->find($owner, (int) $memory['id'], 'private')['content']);
        }

        try {
            $actions->createForChat('personal.memory.delete', [
                'memory_id' => (int) $memory['id'],
                'expected_updated_at' => $memory['updated_at'],
                'expected_revision' => $memory['revision'],
                'confirm_delete' => false,
            ], [...$context, 'request_id' => (string) Str::uuid()]);
            $this->fail('Memory deletion must require an explicit confirmation flag.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('ai_private_memories', ['id' => $memory['id']]);
        }

        app(MemoryService::class)->update($owner, (int) $memory['id'], 'private', [
            'content' => 'Changed by another authorized request.',
            'consent' => true,
        ]);

        try {
            $actions->createForChat('personal.memory.update', [
                'memory_id' => (int) $memory['id'],
                'expected_updated_at' => $memory['updated_at'],
                'expected_revision' => $memory['revision'],
                'content' => 'Stale content.',
                'consent' => true,
            ], [...$context, 'request_id' => (string) Str::uuid()]);
            $this->fail('A stale memory revision must not create an update preview.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('expected_updated_at', $exception->errors());
        }

        $current = app(MemoryService::class)->find($owner, (int) $memory['id'], 'private');
        $pending = $actions->createForChat('personal.memory.delete', [
            'memory_id' => (int) $memory['id'],
            'expected_updated_at' => $current['updated_at'],
            'expected_revision' => $current['revision'],
            'confirm_delete' => true,
        ], [...$context, 'request_id' => (string) Str::uuid()]);
        $approval = $this->ownerActionContext($owner, $pending['id']);
        $actions->approve($pending['id'], $pending['snapshot_hash'], $approval);

        app(MemoryService::class)->update($owner, (int) $memory['id'], 'private', [
            'content' => 'Changed after preview and approval.',
            'consent' => true,
        ]);

        try {
            $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);
            $this->fail('The deletion must be rejected when the memory revision changes after approval.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('ai_private_memories', ['id' => $memory['id']]);
        }
    }

    public function test_another_user_cannot_discover_or_approve_a_private_memory_action(): void
    {
        [$owner, , , $context] = $this->createPrivateOwnerContext();
        $created = app(ActionLifecycleService::class)->createForChat('personal.memory.create', [
            'title' => 'Owner note',
            'content' => 'Only the owner may store this note.',
            'consent' => true,
        ], $context);

        $otherUser = User::factory()->create();
        $request = Request::create('/api/ai/v1/actions/'.$created['id']);
        $request->setUserResolver(fn (): User => $otherUser);
        $request->attributes->set('ai_request_id', (string) Str::uuid());

        try {
            app(ActionsContextFactory::class)->fromRequest($request, $created['id']);
            $this->fail('Another account must not resolve this private memory action.');
        } catch (AuthorizationException) {
            $this->assertSame('pending_approval', AiActionRun::query()
                ->where('public_id', $created['id'])
                ->value('status'));
            $this->assertSame(0, AiPrivateMemory::query()->count());
        }
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    private function createPrivateOwnerContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'scope' => 'private',
            'title' => 'Private memory action lifecycle test',
        ]);

        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'conversation_tenant_id' => null,
            'conversation_workspace_id' => null,
            'conversation_id' => (string) $conversation->getKey(),
            'conversation_scope' => 'private',
            'user' => $owner,
            'tenant' => null,
            'workspace' => null,
            'user_message' => 'Save a note to my private memory.',
        ];

        return [$owner, $tenant, $workspace, $context];
    }

    /** @return array<string, mixed> */
    private function workspaceContext(User $user, $tenant, $workspace): array
    {
        return [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $user->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => 'workspace-context-test',
            'conversation_scope' => 'workspace',
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => 'Check a private memory request.',
        ];
    }

    /** @return array<string, mixed> */
    private function ownerActionContext(User $owner, string $publicId): array
    {
        $request = Request::create('/api/ai/v1/actions/'.$publicId);
        $request->setUserResolver(fn (): User => $owner);
        $request->attributes->set('ai_request_id', (string) Str::uuid());

        return app(ActionsContextFactory::class)->fromRequest($request, $publicId);
    }


    public function test_private_memory_service_rejects_create_with_a_stale_disabled_user_model(): void
    {
        $owner = User::factory()->create();
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(MemoryService::class)->create($staleOwner, 'private', [
            'title' => 'Must not be stored',
            'content' => 'Disabled accounts cannot create private memories.',
            'source_type' => 'manual',
            'sensitivity' => 'normal',
            'consent' => true,
        ]);
    }

    public function test_private_memory_service_rejects_update_after_account_disable(): void
    {
        $owner = User::factory()->create();
        $memory = app(MemoryService::class)->create($owner, 'private', [
            'title' => 'Existing private memory',
            'content' => 'Original content.',
            'source_type' => 'manual',
            'sensitivity' => 'normal',
            'consent' => true,
        ]);
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(MemoryService::class)->update($staleOwner, (int) $memory['id'], 'private', [
            'title' => 'Changed',
            'content' => 'Must not be changed.',
            'consent' => true,
        ]);
    }

    public function test_private_memory_provider_rechecks_persisted_account_state_before_direct_tool_actions(): void
    {
        [$owner, $tenant, $workspace] = $this->createPrivateOwnerContext();
        $provider = app(PersonalMemoryActionToolProvider::class);
        $context = [
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'personal_memory_private_action' => true,
        ];

        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        $provider->preview('personal.memory.create', [
            'title' => 'Private note',
            'content' => 'Must not be created after disable.',
            'consent' => true,
        ], $context);
    }


}
