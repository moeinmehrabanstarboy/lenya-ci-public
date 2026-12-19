<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Knowledge\AiTextSearch;
use App\Ai\Knowledge\KnowledgeRetrievalService;
use App\Ai\Knowledge\KnowledgeSourceManager;
use App\Ai\Knowledge\Models\AiKnowledgeChunk;
use App\Ai\Knowledge\Models\AiKnowledgeSource;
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
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkspaceKnowledgeVersionToolTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
        Storage::fake('local');
        Queue::fake();
    }

    public function test_manager_can_promote_ready_pdf_version_only_after_approval_and_keep_previous_source_searchable_history(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $manager = app(KnowledgeSourceManager::class);

        $current = $this->createReadyDocument(
            $manager,
            $owner,
            'warehouse-policy-v1.pdf',
            'Warehouse policy',
            'Legacy warehouse receiving instruction requires the blue signed delivery docket.',
            'pdf',
        );
        $candidate = $this->createReadyDocument(
            $manager,
            $owner,
            'warehouse-policy-v2.pdf',
            'Uploaded replacement proposal',
            'Updated warehouse receiving instruction requires a digitally verified delivery docket.',
            'pdf',
        );

        $currentStorage = (string) $current->storage_path;
        $candidateStorage = (string) $candidate->storage_path;
        $currentChunkCount = AiKnowledgeChunk::query()->where('source_id', $current->getKey())->count();
        $candidateChunkCount = AiKnowledgeChunk::query()->where('source_id', $candidate->getKey())->count();
        $this->assertGreaterThan(0, $currentChunkCount);
        $this->assertGreaterThan(0, $candidateChunkCount);

        $registry = app(ToolRegistry::class);
        $available = array_column($registry->availableTo($context), 'key');
        $this->assertContains('workspace.knowledge.sources.manage.read', $available);
        $this->assertContains('workspace.knowledge.source.promote_version', $available);

        $catalog = $registry->preview(
            'workspace.knowledge.sources.manage.read',
            ['status' => 'all', 'limit' => 20],
            $context,
        );
        $currentItem = collect($catalog['sources'])->firstWhere('source_id', (int) $current->getKey());
        $candidateItem = collect($catalog['sources'])->firstWhere('source_id', (int) $candidate->getKey());
        $this->assertSame(1, $currentItem['version_number']);
        $this->assertTrue($currentItem['is_current_version']);
        $this->assertSame(1, $candidateItem['version_number']);
        $this->assertTrue($candidateItem['is_current_version']);
        $catalogJson = json_encode($catalog, JSON_THROW_ON_ERROR);
        foreach (['warehouse-policy-v1.pdf', 'warehouse-policy-v2.pdf', (string) $current->checksum, 'storage_path'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $catalogJson);
        }

        $arguments = [
            'source_id' => (int) $current->getKey(),
            'expected_updated_at' => $currentItem['updated_at'],
            'expected_revision' => $currentItem['revision'],
            'candidate_source_id' => (int) $candidate->getKey(),
            'candidate_expected_updated_at' => $candidateItem['updated_at'],
            'candidate_expected_revision' => $candidateItem['revision'],
            'confirm_promote' => true,
        ];

        $actions = app(ActionLifecycleService::class);
        $pending = $actions->createPreview(
            'workspace.knowledge.source.promote_version',
            $arguments,
            'knowledge-version-promotion-0001',
            $context,
        );
        $this->assertSame('pending_approval', $pending->status);
        $this->assertStringContainsString('version 2', mb_strtolower($pending->preview['summary']));
        $this->assertSame('ready', $current->fresh()->status);
        $this->assertSame('ready', $candidate->fresh()->status);
        $this->assertArrayNotHasKey('version_group_id', $current->fresh()->metadata ?? []);

        $oldResultsBefore = app(KnowledgeRetrievalService::class)->query($owner, 'blue signed delivery docket');
        $newResultsBefore = app(KnowledgeRetrievalService::class)->query($owner, 'digitally verified delivery docket');
        $this->assertSame((int) $current->getKey(), $oldResultsBefore[0]['source_id']);
        $this->assertSame((int) $candidate->getKey(), $newResultsBefore[0]['source_id']);

        $actions->approve($pending->public_id, $pending->snapshot_hash, $context);
        $completed = $actions->execute($pending->public_id, $pending->snapshot_hash, $context);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('promoted', $completed->result['status']);
        $this->assertSame((int) $current->getKey(), $completed->result['previous_source_id']);
        $this->assertSame((int) $candidate->getKey(), $completed->result['source_id']);
        $this->assertSame(2, $completed->result['version_number']);

        $previous = $current->fresh();
        $active = $candidate->fresh();
        $this->assertSame('superseded', $previous->status);
        $this->assertSame('ready', $active->status);
        $this->assertSame('Warehouse policy', $active->title);
        $this->assertSame(1, $previous->metadata['version_number']);
        $this->assertFalse($previous->metadata['is_current_version']);
        $this->assertSame((int) $candidate->getKey(), $previous->metadata['superseded_by_source_id']);
        $this->assertSame(2, $active->metadata['version_number']);
        $this->assertTrue($active->metadata['is_current_version']);
        $this->assertSame((int) $current->getKey(), $active->metadata['previous_source_id']);
        $this->assertSame($previous->metadata['version_group_id'], $active->metadata['version_group_id']);

        Storage::disk('local')->assertExists($currentStorage);
        Storage::disk('local')->assertExists($candidateStorage);
        $this->assertSame($currentChunkCount, AiKnowledgeChunk::query()->where('source_id', $current->getKey())->count());
        $this->assertSame($candidateChunkCount, AiKnowledgeChunk::query()->where('source_id', $candidate->getKey())->count());

        $oldResultsAfter = app(KnowledgeRetrievalService::class)->query($owner, 'blue signed delivery docket');
        $newResultsAfter = app(KnowledgeRetrievalService::class)->query($owner, 'digitally verified delivery docket');
        $this->assertSame([], $oldResultsAfter);
        $this->assertSame((int) $candidate->getKey(), $newResultsAfter[0]['source_id']);

        $supersededCatalog = $registry->preview(
            'workspace.knowledge.sources.manage.read',
            ['status' => 'superseded', 'limit' => 10],
            $context,
        );
        $this->assertSame(1, $supersededCatalog['returned']);
        $this->assertSame(1, $supersededCatalog['sources'][0]['version_number']);
        $this->assertFalse($supersededCatalog['sources'][0]['is_current_version']);
    }

    public function test_version_promotion_rejects_missing_confirmation_stale_revision_and_cross_family_candidate(): void
    {
        [$owner, , , $context] = $this->createBusinessContext();
        $manager = app(KnowledgeSourceManager::class);
        $current = $this->createReadyDocument(
            $manager,
            $owner,
            'current-policy.pdf',
            'Current PDF',
            'Current document has signed warehouse receiving instructions.',
            'pdf',
        );
        $candidate = $this->createReadyDocument(
            $manager,
            $owner,
            'candidate-policy.pdf',
            'Candidate PDF',
            'Candidate document has approved digitally verified receiving instructions.',
            'pdf',
        );

        $registry = app(ToolRegistry::class);
        $currentSnapshot = $manager->findForManagement($owner, (int) $current->getKey());
        $candidateSnapshot = $manager->findForManagement($owner, (int) $candidate->getKey());
        $baseArguments = [
            'source_id' => (int) $current->getKey(),
            'expected_updated_at' => $currentSnapshot->updated_at->toISOString(),
            'expected_revision' => $manager->managementRevision($currentSnapshot),
            'candidate_source_id' => (int) $candidate->getKey(),
            'candidate_expected_updated_at' => $candidateSnapshot->updated_at->toISOString(),
            'candidate_expected_revision' => $manager->managementRevision($candidateSnapshot),
        ];

        try {
            $registry->preview('workspace.knowledge.source.promote_version', [
                ...$baseArguments,
                'confirm_promote' => false,
            ], $context);
            $this->fail('Version promotion must require explicit confirmation.');
        } catch (ValidationException) {
            $this->assertSame('ready', $current->fresh()->status);
            $this->assertSame('ready', $candidate->fresh()->status);
        }

        $candidate->forceFill(['title' => 'Changed after preview'])->save();
        try {
            $registry->preview('workspace.knowledge.source.promote_version', [
                ...$baseArguments,
                'confirm_promote' => true,
            ], $context);
            $this->fail('A candidate with a stale revision must not be approved.');
        } catch (ValidationException) {
            $this->assertSame('ready', $current->fresh()->status);
            $this->assertSame('ready', $candidate->fresh()->status);
        }

        $image = $this->createReadyDocument(
            $manager,
            $owner,
            'candidate-image.png',
            'Image candidate',
            'Image OCR data for comparison.',
            'image',
        );
        $imageSnapshot = $manager->findForManagement($owner, (int) $image->getKey());
        $currentSnapshot = $manager->findForManagement($owner, (int) $current->getKey());
        try {
            $registry->preview('workspace.knowledge.source.promote_version', [
                'source_id' => (int) $current->getKey(),
                'expected_updated_at' => $currentSnapshot->updated_at->toISOString(),
                'expected_revision' => $manager->managementRevision($currentSnapshot),
                'candidate_source_id' => (int) $image->getKey(),
                'candidate_expected_updated_at' => $imageSnapshot->updated_at->toISOString(),
                'candidate_expected_revision' => $manager->managementRevision($imageSnapshot),
                'confirm_promote' => true,
            ], $context);
            $this->fail('A PDF cannot be replaced by an image candidate.');
        } catch (ValidationException) {
            $this->assertSame('ready', $current->fresh()->status);
            $this->assertSame('ready', $image->fresh()->status);
        }
    }

    public function test_non_managers_cannot_discover_or_preview_knowledge_version_tools(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $memberContext = $ownerContext;
        $memberContext['user'] = $member;

        $available = array_column(app(ToolRegistry::class)->availableTo($memberContext), 'key');
        $this->assertNotContains('workspace.knowledge.sources.manage.read', $available);
        $this->assertNotContains('workspace.knowledge.source.promote_version', $available);

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('workspace.knowledge.sources.manage.read', [], $memberContext);
    }

    private function createReadyDocument(
        KnowledgeSourceManager $manager,
        User $owner,
        string $filename,
        string $title,
        string $chunkContent,
        string $kind,
    ): AiKnowledgeSource {
        if ($kind === 'pdf') {
            $raw = "%PDF-1.7\n".$chunkContent."\n%%EOF";
            $file = UploadedFile::fake()->createWithContent($filename, $raw);
        } else {
            $file = UploadedFile::fake()->image($filename, 2, 2);
        }

        $source = $manager->ingest($owner, $file, $title, true);
        $metadata = is_array($source->metadata) ? $source->metadata : [];
        $source->forceFill([
            'status' => 'ready',
            'processed_at' => now(),
            'processing_error_code' => null,
            'metadata' => array_merge($metadata, [
                'character_count' => mb_strlen($chunkContent, 'UTF-8'),
                'chunk_count' => 1,
                'page_count' => 1,
                'ocr_pages' => $kind === 'image' ? 1 : 0,
                'table_count' => 0,
                'extraction_method' => $kind === 'image' ? 'image_ocr' : 'pdf_text',
            ]),
        ])->save();

        $search = app(AiTextSearch::class);
        $tokens = $search->tokens($chunkContent, 500);
        AiKnowledgeChunk::query()->create([
            'tenant_id' => (int) $source->tenant_id,
            'workspace_id' => (int) $source->workspace_id,
            'source_id' => (int) $source->getKey(),
            'chunk_index' => 0,
            'page_number' => 1,
            'content' => $chunkContent,
            'search_terms' => $search->hashes($tokens, (int) $source->tenant_id, (int) $source->workspace_id),
            'token_count' => count($tokens),
            'content_hash' => hash('sha256', $chunkContent),
            'metadata' => [
                'trust_boundary' => 'untrusted_source_data',
                'extraction_method' => $kind === 'image' ? 'image_ocr' : 'pdf_text',
                'table_count' => 0,
            ],
        ]);

        return $source->fresh();
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Knowledge version workspace'],
            ['name' => 'Knowledge version organization', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Knowledge version action test',
        ]);

        return [$owner, $tenant, $workspace, [
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'conversation_scope' => 'workspace',
            'conversation_id' => (string) $conversation->getKey(),
            'request_id' => (string) Str::uuid(),
        ]];
    }
}
