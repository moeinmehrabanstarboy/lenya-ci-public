<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Actions\Providers\WorkspaceKnowledgeSourcesReadToolProvider;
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
use Tests\TestCase;

final class WorkspaceKnowledgeSourcesReadToolTest extends TestCase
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

    public function test_workspace_owner_can_read_a_bounded_metadata_only_knowledge_catalog(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $source = app(KnowledgeSourceManager::class)->ingest(
            $owner,
            UploadedFile::fake()->createWithContent('private-internal-name.txt', 'The receiving process requires a signed delivery note.'),
            'Receiving procedure',
            true,
        );

        $context = $this->trustedContext($owner, $tenant, $workspace);
        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertContains('workspace.knowledge.sources.read', $keys);

        $result = $registry->preview('workspace.knowledge.sources.read', ['limit' => 5], $context);

        $this->assertSame((string) $workspace->name, $result['workspace_name']);
        $this->assertSame(1, $result['total_in_window']);
        $this->assertSame(1, $result['returned']);
        $this->assertFalse($result['truncated']);
        $this->assertSame('Receiving procedure', $result['sources'][0]['title']);
        $this->assertSame('ready', $result['sources'][0]['status']);
        $this->assertSame('untrusted_source_metadata', $result['trust_boundary']);
        $this->assertSame(1, $result['sources'][0]['chunk_count']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        foreach ([
            'private-internal-name.txt',
            'signed delivery note',
            'storage_path',
            'checksum',
            'source_id',
            'tenant_id',
            'workspace_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
        foreach (['id', 'original_filename', 'checksum', 'storage_path', 'metadata', 'content'] as $forbiddenKey) {
            $this->assertArrayNotHasKey($forbiddenKey, $result['sources'][0]);
        }

        $this->assertSame('ready', $source->fresh()->status);
    }

    public function test_knowledge_catalog_is_prioritized_with_a_small_model_tool_budget(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);
        $this->actingAs($owner);

        config([
            'ai.max_tool_definitions' => 2,
            'ai.max_tool_definitions_bytes' => 20_000,
        ]);

        $keys = array_column(
            app(AiExtensionRegistry::class)->toolDefinitions($context),
            'key',
        );

        $this->assertLessThanOrEqual(2, count($keys));
        $this->assertContains('workspace.knowledge.sources.read', $keys);
    }

    public function test_catalog_rejects_non_workspace_or_mismatched_active_context(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $registry = app(ToolRegistry::class);
        $context = $this->trustedContext($owner, $tenant, $workspace);
        $context['conversation_scope'] = 'private';

        $this->assertNotContains(
            'workspace.knowledge.sources.read',
            array_column($registry->availableTo($context), 'key'),
        );

        try {
            $registry->preview('workspace.knowledge.sources.read', [], $context);
            $this->fail('Private conversations must not access the Workspace knowledge catalog.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $outsider = User::factory()->create();
        $outsiderContext = $this->trustedContext($outsider, $tenant, $workspace);

        $provider = app(WorkspaceKnowledgeSourcesReadToolProvider::class);
        $this->assertSame([], $provider->definitions($outsiderContext));

        $this->assertNotContains(
            'workspace.knowledge.sources.read',
            array_column($registry->availableTo($outsiderContext), 'key'),
        );

        try {
            $registry->preview('workspace.knowledge.sources.read', [], $outsiderContext);
            $this->fail('A user without active Workspace membership must not read the catalog.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $context['conversation_scope'] = 'workspace';
        app(CurrentWorkspace::class)->set(null);

        $this->assertNotContains(
            'workspace.knowledge.sources.read',
            array_column($registry->availableTo($context), 'key'),
        );
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create(['name' => 'Knowledge catalog owner']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $growthPlanId = Plan::query()->where('code', 'growth')->value('id');
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlanId]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Knowledge catalog workspace', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'Knowledge catalog organization', 'business_type' => 'retail'],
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
            'title' => 'Knowledge source catalog test',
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
            'user_message' => 'List the current Workspace knowledge sources.',
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ];
    }
}
