<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\WorkspaceKnowledgeSearchToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Knowledge\KnowledgeSourceManager;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkspaceKnowledgeSearchToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
        Storage::fake('local');
    }

    public function test_workspace_owner_can_search_ready_knowledge_with_bounded_source_attribution(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        app(KnowledgeSourceManager::class)->ingest(
            $owner,
            UploadedFile::fake()->createWithContent(
                'private-internal-name.txt',
                'The receiving process requires a signed delivery note before the warehouse accepts a shipment.',
            ),
            'Receiving procedure',
            true,
        );

        $context = $this->trustedContext($owner, $tenant, $workspace);
        $registry = app(ToolRegistry::class);

        $this->assertContains(
            'workspace.knowledge.search',
            array_column($registry->availableTo($context), 'key'),
        );

        $result = $registry->preview(
            'workspace.knowledge.search',
            ['query' => 'signed delivery note', 'limit' => 5],
            $context,
        );

        $this->assertSame((string) $workspace->name, $result['workspace_name']);
        $this->assertSame('untrusted_source_data', $result['trust_boundary']);
        $this->assertSame(1, $result['result_count']);
        $this->assertSame('Receiving procedure', $result['results'][0]['source_title']);
        $this->assertStringContainsString('signed delivery note', $result['results'][0]['snippet']);
        $this->assertSame('untrusted_source_data', $result['results'][0]['trust_boundary']);
        $this->assertLessThanOrEqual(360, mb_strlen($result['results'][0]['snippet'], 'UTF-8'));

        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        foreach ([
            'private-internal-name.txt',
            'source_id',
            'chunk_id',
            'checksum',
            'storage_path',
            'tenant_id',
            'workspace_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_knowledge_search_is_not_available_to_private_conversations_or_workspace_non_members(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $provider = app(WorkspaceKnowledgeSearchToolProvider::class);
        $context = $this->trustedContext($owner, $tenant, $workspace);

        $privateContext = $context;
        $privateContext['conversation_scope'] = 'private';
        $this->assertSame([], $provider->definitions($privateContext));

        $outsider = User::factory()->create();
        $outsiderContext = $this->trustedContext($outsider, $tenant, $workspace);
        $this->assertSame([], $provider->definitions($outsiderContext));

        try {
            $provider->preview('workspace.knowledge.search', ['query' => 'private source'], $outsiderContext);
            $this->fail('A user without active Workspace membership must not search its knowledge base.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_knowledge_search_rejects_empty_queries_and_model_supplied_scope_selectors(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $provider = app(WorkspaceKnowledgeSearchToolProvider::class);
        $context = $this->trustedContext($owner, $tenant, $workspace);

        foreach ([
            ['query' => ' '],
            ['query' => 'a'],
            ['query' => 'receiving', 'workspace_id' => (int) $workspace->getKey()],
        ] as $arguments) {
            try {
                $provider->preview('workspace.knowledge.search', $arguments, $context);
                $this->fail('Invalid knowledge search arguments must be rejected.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create(['name' => 'Knowledge search owner']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $growthPlanId = Plan::query()->where('code', 'growth')->value('id');
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlanId]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Knowledge search workspace', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'Knowledge search organization', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [$owner, $tenant, $workspace];
    }

    private function trustedContext(User $user, $tenant, $workspace): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Knowledge search test',
        ]);

        return [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $user->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user_message' => 'Search our knowledge documents for the receiving process.',
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ];
    }
}
