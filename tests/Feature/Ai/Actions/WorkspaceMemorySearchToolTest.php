<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\WorkspaceMemorySearchToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Memory\MemoryService;
use App\Ai\Memory\Models\AiWorkspaceMemory;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkspaceMemorySearchToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_workspace_manager_can_search_normal_and_confidential_notes_with_bounded_untrusted_results(): void
    {
        [$manager, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $normalText = 'Warehouse policy: keep the signed delivery note with every accepted shipment.';
        $confidentialText = 'Confidential acquisition policy: do not disclose the negotiation timeline.';

        app(MemoryService::class)->create($manager, 'workspace', [
            'title' => 'Warehouse policy',
            'content' => $normalText,
            'sensitivity' => 'normal',
            'consent' => true,
        ]);
        app(MemoryService::class)->create($manager, 'workspace', [
            'title' => 'Confidential acquisition policy',
            'content' => $confidentialText,
            'sensitivity' => 'confidential',
            'consent' => true,
        ]);

        $provider = app(WorkspaceMemorySearchToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');
        $this->assertContains('workspace.memory.search', $keys);
        $registryKeys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('workspace.memory.search', $registryKeys);

        $result = $provider->preview('workspace.memory.search', [
            'query' => 'policy',
            'limit' => 5,
        ], $context);

        $this->assertSame('workspace', $result['scope']);
        $this->assertSame('untrusted_memory_data', $result['trust_boundary']);
        $this->assertSame(2, $result['searched_items']);
        $this->assertSame(2, $result['total_matches_in_window']);
        $this->assertSame(2, $result['returned']);
        $this->assertSameCanonicalizing(
            ['Confidential acquisition policy', 'Warehouse policy'],
            array_column($result['memories'], 'title'),
        );
        $memoriesByTitle = array_column($result['memories'], null, 'title');
        $this->assertSame($normalText, $memoriesByTitle['Warehouse policy']['content']);
        $this->assertSame($confidentialText, $memoriesByTitle['Confidential acquisition policy']['content']);
        foreach ($result['memories'] as $memory) {
            $this->assertGreaterThan(0, $memory['memory_id']);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $memory['revision']);
            $this->assertNotEmpty($memory['updated_at']);
            $this->assertSame('untrusted_memory_data', $result['trust_boundary']);
            foreach (['tenant_id', 'workspace_id', 'created_by', 'consent_granted_at'] as $forbidden) {
                $this->assertArrayNotHasKey($forbidden, $memory);
            }
        }

        $this->assertStringNotContainsString('Confidential acquisition policy', json_encode(
            $provider->preview('workspace.memory.search', ['query' => 'Warehouse'], $context),
            JSON_THROW_ON_ERROR,
        ));
    }

    public function test_search_truncates_long_memory_content_and_honors_the_result_limit(): void
    {
        [$manager, , , $context] = $this->createWorkspaceContext();
        $longContent = 'Retention policy details: '.str_repeat('Keep verified business records in the shared archive. ', 40);
        app(MemoryService::class)->create($manager, 'workspace', [
            'title' => 'Retention policy',
            'content' => $longContent,
            'sensitivity' => 'normal',
            'consent' => true,
        ]);

        $result = app(WorkspaceMemorySearchToolProvider::class)->preview(
            'workspace.memory.search',
            ['query' => 'Retention policy', 'limit' => 1],
            $context,
        );

        $this->assertSame(1, $result['returned']);
        $this->assertCount(1, $result['memories']);
        $this->assertSame(800, mb_strlen($result['memories'][0]['content'], 'UTF-8'));
        $this->assertTrue($result['memories'][0]['content_truncated']);
        $this->assertTrue($result['truncated'] === false);
    }

    public function test_regular_workspace_member_can_search_only_normal_sensitivity_notes(): void
    {
        [$manager, $tenant, $workspace] = $this->createWorkspaceContext();
        app(MemoryService::class)->create($manager, 'workspace', [
            'title' => 'Shared operations policy',
            'content' => 'All active members can read this standard note.',
            'sensitivity' => 'normal',
            'consent' => true,
        ]);
        app(MemoryService::class)->create($manager, 'workspace', [
            'title' => 'Confidential payroll policy',
            'content' => 'Only managers may read this restricted business note.',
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

        $provider = app(WorkspaceMemorySearchToolProvider::class);
        $this->assertContains(
            'workspace.memory.search',
            array_column($provider->definitions($memberContext), 'key'),
        );

        $result = $provider->preview('workspace.memory.search', [
            'query' => 'policy',
            'limit' => 5,
        ], $memberContext);

        $this->assertCount(1, $result['memories']);
        $this->assertSame('Shared operations policy', $result['memories'][0]['title']);
        $this->assertStringNotContainsString('Confidential payroll', json_encode($result, JSON_THROW_ON_ERROR));
        $this->assertSame(1, $result['searched_items']);
    }

    public function test_private_conversations_non_members_and_mismatched_workspace_context_are_denied(): void
    {
        [$manager, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $provider = app(WorkspaceMemorySearchToolProvider::class);

        $privateContext = $context;
        $privateContext['conversation_scope'] = 'private';
        $this->assertSame([], $provider->definitions($privateContext));

        $outsider = User::factory()->create();
        $outsiderContext = $this->trustedContext($outsider, $tenant, $workspace);
        $this->assertSame([], $provider->definitions($outsiderContext));

        $mismatchedContext = $context;
        $mismatchedContext['workspace_id'] = (int) $workspace->getKey() + 100;
        $this->assertSame([], $provider->definitions($mismatchedContext));

        try {
            $provider->preview('workspace.memory.search', ['query' => 'policy'], $privateContext);
            $this->fail('A private conversation must not search shared Workspace memory.');
        } catch (AuthorizationException) {
            $this->assertSame(0, AiWorkspaceMemory::query()->count());
        }
    }

    public function test_search_rejects_unknown_arguments_and_invalid_limits(): void
    {
        [, , , $context] = $this->createWorkspaceContext();
        $provider = app(WorkspaceMemorySearchToolProvider::class);

        try {
            $provider->preview('workspace.memory.search', [
                'query' => 'operations',
                'tenant_id' => 999,
            ], $context);
            $this->fail('Model-supplied tenant selectors must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        try {
            $provider->preview('workspace.memory.search', [
                'query' => 'operations',
                'limit' => 6,
            ], $context);
            $this->fail('The result limit must remain at most five.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    /** @return array{0: User, 1: \App\Models\Tenant, 2: \App\Models\Workspace, 3: array<string, mixed>} */
    private function createWorkspaceContext(): array
    {
        $manager = User::factory()->create(['name' => 'Workspace memory reader']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($manager);
        app(CurrentTenant::class)->set($tenant);
        $growthPlanId = Plan::query()->where('code', 'growth')->value('id');
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlanId]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $manager,
            ['name' => 'Workspace memory search workspace', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'Workspace memory search organization', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [$manager, $tenant, $workspace, $this->trustedContext($manager, $tenant, $workspace)];
    }

    /** @return array<string, mixed> */
    private function trustedContext(User $user, $tenant, $workspace): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace memory search test',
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
            'user_message' => 'Search shared Workspace memory.',
        ];
    }
}
