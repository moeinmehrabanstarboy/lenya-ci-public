<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Actions\Providers\WorkspaceMemoryActionToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Memory\MemoryService;
use App\Ai\Memory\Models\AiWorkspaceMemory;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkspaceMemoryActionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_workspace_manager_can_create_update_and_delete_shared_memory_only_after_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertContains('workspace.memory.create', $keys);
        $this->assertContains('workspace.memory.update', $keys);
        $this->assertContains('workspace.memory.delete', $keys);

        $actions = app(ActionLifecycleService::class);
        $plainText = 'Shared receiving process: verify the signed delivery note before accepting a shipment.';
        $create = $actions->createForChat('workspace.memory.create', [
            'title' => 'Receiving process',
            'content' => $plainText,
            'source_type' => 'manual',
            'sensitivity' => 'normal',
            'expires_in_days' => 180,
            'consent' => true,
        ], $context);

        $this->assertSame('pending_approval', $create['status']);
        $this->assertSame(0, AiWorkspaceMemory::query()->count());

        $run = AiActionRun::query()->where('public_id', $create['id'])->firstOrFail();
        $this->assertSame($plainText, $run->arguments['content']);
        $this->assertStringNotContainsString(
            $plainText,
            (string) DB::table('ai_action_runs')->where('id', $run->getKey())->value('arguments'),
        );

        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $create['id']);
        try {
            $actions->execute($create['id'], $create['snapshot_hash'], $approval);
            $this->fail('A shared Workspace memory must not be stored before approval.');
        } catch (ValidationException) {
            $this->assertSame('pending_approval', $actions->find($create['id'], $approval)->status);
            $this->assertSame(0, AiWorkspaceMemory::query()->count());
        }

        $actions->approve($create['id'], $create['snapshot_hash'], $approval);
        $created = $actions->execute($create['id'], $create['snapshot_hash'], $approval);

        $this->assertSame('completed', $created->status);
        $this->assertSame('created', $created->result['status']);
        $this->assertSame('workspace', $created->result['scope']);
        $memoryId = (int) $created->result['id'];
        $this->assertDatabaseHas('ai_workspace_memories', [
            'id' => $memoryId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Receiving process',
        ]);
        $this->assertStringNotContainsString(
            $plainText,
            (string) DB::table('ai_workspace_memories')->where('id', $memoryId)->value('content'),
        );

        $memory = app(MemoryService::class)->find($owner, $memoryId, 'workspace');
        $this->assertSame($plainText, $memory['content']);

        $update = $actions->createForChat('workspace.memory.update', [
            'memory_id' => $memoryId,
            'expected_updated_at' => $memory['updated_at'],
            'expected_revision' => $memory['revision'],
            'title' => 'Receiving and inspection process',
            'content' => 'Inspect the shipment and retain the signed delivery note.',
            'consent' => true,
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $update['status']);
        $this->assertSame(
            'Receiving process',
            app(MemoryService::class)->find($owner, $memoryId, 'workspace')['title'],
        );

        $updateApproval = $this->ownerActionContext($owner, $tenant, $workspace, $update['id']);
        $actions->approve($update['id'], $update['snapshot_hash'], $updateApproval);
        $updated = $actions->execute($update['id'], $update['snapshot_hash'], $updateApproval);

        $this->assertSame('completed', $updated->status);
        $this->assertSame('Receiving and inspection process', $updated->result['title']);
        $current = app(MemoryService::class)->find($owner, $memoryId, 'workspace');
        $this->assertSame('Inspect the shipment and retain the signed delivery note.', $current['content']);

        $delete = $actions->createForChat('workspace.memory.delete', [
            'memory_id' => $memoryId,
            'expected_updated_at' => $current['updated_at'],
            'expected_revision' => $current['revision'],
            'confirm_delete' => true,
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $delete['status']);
        $this->assertDatabaseHas('ai_workspace_memories', ['id' => $memoryId]);

        $deleteApproval = $this->ownerActionContext($owner, $tenant, $workspace, $delete['id']);
        $actions->approve($delete['id'], $delete['snapshot_hash'], $deleteApproval);
        $deleted = $actions->execute($delete['id'], $delete['snapshot_hash'], $deleteApproval);

        $this->assertSame('completed', $deleted->status);
        $this->assertSame('deleted', $deleted->result['status']);
        $this->assertDatabaseMissing('ai_workspace_memories', ['id' => $memoryId]);
    }

    public function test_only_workspace_managers_can_discover_or_read_workspace_memory_and_confidential_notes_stay_hidden(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $memories = app(MemoryService::class);
        $normal = $memories->create($owner, 'workspace', [
            'title' => 'Shared note',
            'content' => 'Visible to authorized Workspace readers.',
            'sensitivity' => 'normal',
            'consent' => true,
        ]);
        $confidential = $memories->create($owner, 'workspace', [
            'title' => 'Manager-only note',
            'content' => 'Restricted to Workspace managers.',
            'sensitivity' => 'confidential',
            'consent' => true,
        ]);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);

        $memberContext = $this->trustedContext($member, $tenant, $workspace);
        $provider = app(WorkspaceMemoryActionToolProvider::class);
        $this->assertSame([], $provider->definitions($memberContext));

        $memberToolKeys = array_column(
            app(ToolRegistry::class)->availableTo($memberContext),
            'key',
        );
        foreach ([
            'workspace.memory.create',
            'workspace.memory.update',
            'workspace.memory.delete',
        ] as $key) {
            $this->assertNotContains($key, $memberToolKeys);
        }

        try {
            $provider->preview('workspace.memory.create', [
                'title' => 'Member must not create this',
                'content' => 'No manager permission.',
                'consent' => true,
            ], $memberContext);
            $this->fail('A regular member must not preview Workspace memory mutations.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $visible = $memories->list($member, 'workspace')['items'];
        $this->assertCount(1, $visible);
        $this->assertSame('Shared note', $visible[0]['title']);
        $this->assertNotContains('Manager-only note', array_column($visible, 'title'));

        try {
            $memories->find($member, (int) $confidential['id'], 'workspace');
            $this->fail('A regular member must not retrieve confidential Workspace memory.');
        } catch (ModelNotFoundException) {
            $this->assertTrue(true);
        }

        $privateContext = $context;
        $privateContext['conversation_scope'] = 'private';
        $this->assertSame([], $provider->definitions($privateContext));
    }

    public function test_workspace_memory_update_and_delete_require_current_revision_and_owner_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $memories = app(MemoryService::class);
        $memory = $memories->create($owner, 'workspace', [
            'title' => 'Original shared note',
            'content' => 'Original shared content.',
            'consent' => true,
        ]);
        $actions = app(ActionLifecycleService::class);

        $pendingUpdate = $actions->createForChat('workspace.memory.update', [
            'memory_id' => (int) $memory['id'],
            'expected_updated_at' => $memory['updated_at'],
            'expected_revision' => $memory['revision'],
            'content' => 'An update requiring a current revision.',
            'consent' => true,
        ], $context);

        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $pendingUpdate['id']);
        $actions->approve($pendingUpdate['id'], $pendingUpdate['snapshot_hash'], $approval);

        $memories->update($owner, (int) $memory['id'], 'workspace', [
            'content' => 'Changed by another authorized Workspace manager.',
            'consent' => true,
        ]);

        try {
            $actions->execute($pendingUpdate['id'], $pendingUpdate['snapshot_hash'], $approval);
            $this->fail('A changed Workspace memory must not be overwritten by an old approved snapshot.');
        } catch (ValidationException) {
            $this->assertSame(
                'Changed by another authorized Workspace manager.',
                $memories->find($owner, (int) $memory['id'], 'workspace')['content'],
            );
        }

        $current = $memories->find($owner, (int) $memory['id'], 'workspace');
        $pendingDelete = $actions->createForChat('workspace.memory.delete', [
            'memory_id' => (int) $memory['id'],
            'expected_updated_at' => $current['updated_at'],
            'expected_revision' => $current['revision'],
            'confirm_delete' => true,
        ], [...$context, 'request_id' => (string) Str::uuid()]);
        $deleteApproval = $this->ownerActionContext($owner, $tenant, $workspace, $pendingDelete['id']);
        $actions->approve($pendingDelete['id'], $pendingDelete['snapshot_hash'], $deleteApproval);

        $memories->update($owner, (int) $memory['id'], 'workspace', [
            'content' => 'Changed after delete approval.',
            'consent' => true,
        ]);

        try {
            $actions->execute($pendingDelete['id'], $pendingDelete['snapshot_hash'], $deleteApproval);
            $this->fail('A memory changed after approval must not be deleted.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('ai_workspace_memories', ['id' => $memory['id']]);
        }
    }

    public function test_workspace_memory_is_not_available_from_private_conversations(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $privateContext = $context;
        $privateContext['conversation_scope'] = 'private';

        $provider = app(WorkspaceMemoryActionToolProvider::class);
        $this->assertSame([], $provider->definitions($privateContext));

        try {
            $provider->preview('workspace.memory.create', [
                'title' => 'Should not be visible',
                'content' => 'Private scope cannot write Workspace memory.',
                'consent' => true,
            ], $privateContext);
            $this->fail('Private conversations must not create Workspace memory actions.');
        } catch (AuthorizationException) {
            $this->assertSame(0, AiWorkspaceMemory::query()->count());
        }
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    private function createWorkspaceContext(): array
    {
        $owner = User::factory()->create(['name' => 'Workspace memory owner']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $growthPlanId = Plan::query()->where('code', 'growth')->value('id');
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlanId]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Memory lifecycle workspace', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'Memory lifecycle organization', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [$owner, $tenant, $workspace, $this->trustedContext($owner, $tenant, $workspace)];
    }

    /** @return array<string, mixed> */
    private function trustedContext(User $user, $tenant, $workspace): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace memory action test',
        ]);

        return [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $user->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (string) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => 'Manage shared Workspace memory.',
        ];
    }

    /** @return array<string, mixed> */
    private function ownerActionContext(User $owner, $tenant, $workspace, string $publicId): array
    {
        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);

        $request = Request::create('/api/ai/v1/actions/'.$publicId);
        $request->setUserResolver(fn (): User => $owner);
        $request->attributes->set('ai_request_id', (string) Str::uuid());

        return app(ActionsContextFactory::class)->fromRequest($request, $publicId);
    }
}
