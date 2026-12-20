<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\WorkspaceKnowledgeSourceManagementToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Knowledge\AiTextSearch;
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
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkspaceKnowledgeSourceManagementToolTest extends TestCase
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

    public function test_workspace_manager_can_delete_a_knowledge_source_only_after_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $source = app(KnowledgeSourceManager::class)->ingest(
            $owner,
            UploadedFile::fake()->createWithContent(
                'private-internal-filename.txt',
                'The warehouse must retain a signed delivery note for every accepted shipment.',
            ),
            'Delivery note policy',
            true,
        );

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');
        $this->assertContains('workspace.knowledge.sources.manage.read', $keys);
        $this->assertContains('workspace.knowledge.source.delete', $keys);

        $catalog = $registry->preview(
            'workspace.knowledge.sources.manage.read',
            ['status' => 'ready', 'limit' => 10],
            $context,
        );
        $this->assertSame((string) $workspace->name, $catalog['workspace_name']);
        $this->assertSame(1, $catalog['returned']);
        $this->assertSame((int) $source->getKey(), $catalog['sources'][0]['source_id']);
        $this->assertSame('Delivery note policy', $catalog['sources'][0]['title']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $catalog['sources'][0]['revision']);

        $singleVersionHistory = $registry->preview(
            'workspace.knowledge.source.history.read',
            ['source_id' => (int) $source->getKey(), 'limit' => 10],
            $context,
        );
        $this->assertSame((int) $source->getKey(), $singleVersionHistory['source_id']);
        $this->assertSame(1, $singleVersionHistory['total_versions']);
        $this->assertSame(1, $singleVersionHistory['returned']);
        $this->assertSame((int) $source->getKey(), $singleVersionHistory['versions'][0]['source_id']);
        $this->assertTrue($singleVersionHistory['versions'][0]['is_current_version']);
        $singleHistoryJson = json_encode($singleVersionHistory, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('private-internal-filename.txt', $singleHistoryJson);
        $this->assertStringNotContainsString((string) $source->checksum, $singleHistoryJson);
        $this->assertStringNotContainsString((string) $source->storage_path, $singleHistoryJson);


        $encodedCatalog = json_encode($catalog, JSON_THROW_ON_ERROR);
        foreach ([
            'private-internal-filename.txt',
            'checksum',
            'storage_path',
            (string) $source->checksum,
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encodedCatalog);
        }

        $storagePath = (string) $source->storage_path;
        Storage::disk('local')->assertExists($storagePath);
        $chunkCount = AiKnowledgeChunk::query()->where('source_id', $source->getKey())->count();
        $this->assertGreaterThan(0, $chunkCount);

        $deleteArguments = [
            'source_id' => (int) $source->getKey(),
            'expected_updated_at' => $catalog['sources'][0]['updated_at'],
            'expected_revision' => $catalog['sources'][0]['revision'],
            'confirm_delete' => true,
        ];
        $actions = app(ActionLifecycleService::class);
        $pending = $actions->createForChat(
            'workspace.knowledge.source.delete',
            $deleteArguments,
            $context,
        );

        $this->assertSame('pending_approval', $pending['status']);
        $this->assertSame('ready', $source->fresh()->status);
        Storage::disk('local')->assertExists($storagePath);
        $this->assertSame($chunkCount, AiKnowledgeChunk::query()->where('source_id', $source->getKey())->count());

        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $pending['id']);
        try {
            $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);
            $this->fail('A knowledge source must not be deleted before approval.');
        } catch (ValidationException) {
            $this->assertSame('ready', $source->fresh()->status);
            Storage::disk('local')->assertExists($storagePath);
        }

        $actions->approve($pending['id'], $pending['snapshot_hash'], $approval);
        $completed = $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('deleted', $completed->result['status']);
        $this->assertSame('Delivery note policy', $completed->result['source_title']);
        $this->assertDatabaseHas('ai_knowledge_sources', [
            'id' => $source->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'deleted',
        ]);
        $this->assertDatabaseMissing('ai_knowledge_chunks', ['source_id' => $source->getKey()]);
        Storage::disk('local')->assertMissing($storagePath);
        $this->assertSame('', $source->fresh()->storage_path);
    }

    public function test_manager_can_add_supplied_plain_text_to_knowledge_only_after_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $content = "Warehouse receiving policy: verify each delivery note against the approved purchase order before shelving goods.";

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');
        $this->assertContains('workspace.knowledge.source.create_text', $keys);

        $arguments = [
            'title' => 'Warehouse receiving policy',
            'content' => $content,
            'confirm_ingest' => true,
        ];
        $actions = app(ActionLifecycleService::class);
        $pending = $actions->createForChat('workspace.knowledge.source.create_text', $arguments, $context);

        $this->assertSame('pending_approval', $pending['status']);
        $this->assertSame(0, AiKnowledgeSource::query()->count());
        $pendingJson = json_encode($pending, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($content, $pendingJson);
        $this->assertStringContainsString('Warehouse receiving policy', $pending['summary']);

        $actionRun = AiActionRun::query()->where('public_id', $pending['id'])->firstOrFail();
        $preview = $actionRun->preview;
        $this->assertIsArray($preview);
        $previewJson = json_encode($preview, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($content, $previewJson);
        $this->assertSame('Warehouse receiving policy', $preview['source_title']);
        $this->assertSame((string) $workspace->name, $preview['workspace_name']);
        $this->assertSame(mb_strlen($content, 'UTF-8'), $preview['character_count']);
        $this->assertSame(strlen($content), $preview['byte_count']);

        $rawArguments = (string) $actionRun->getRawOriginal('arguments');
        $this->assertStringNotContainsString($content, $rawArguments);
        $this->assertSame($content, $actionRun->arguments['content']);

        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $pending['id']);
        $actions->approve($pending['id'], $pending['snapshot_hash'], $approval);
        $completed = $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('ready', $completed->result['status']);
        $this->assertSame('workspace', $completed->result['scope']);
        $this->assertSame('Warehouse receiving policy', $completed->result['source_title']);
        $this->assertSame('text/plain', $completed->result['mime_type']);

        $source = AiKnowledgeSource::query()->findOrFail($completed->result['source_id']);
        $storagePath = (string) $source->storage_path;
        Storage::disk('local')->assertExists($storagePath);
        $encryptedSource = Storage::disk('local')->get($storagePath);
        $this->assertIsString($encryptedSource);
        $this->assertStringNotContainsString($content, $encryptedSource);
        $this->assertSame($content, Crypt::decryptString($encryptedSource));

        $chunks = AiKnowledgeChunk::query()->where('source_id', $source->getKey())->get();
        $this->assertGreaterThan(0, $chunks->count());
        $this->assertStringContainsString($content, $chunks->pluck('content')->implode("\n"));
        $chunk = $chunks->firstOrFail();
        $this->assertStringNotContainsString($content, (string) $chunk->getRawOriginal('content'));
        $this->assertSame($content, $chunk->content);
        $this->assertDatabaseHas('ai_knowledge_sources', [
            'id' => $source->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'ready',
        ]);
    }

    public function test_plain_text_knowledge_ingest_rejects_missing_confirmation_and_oversized_content(): void
    {
        [, , , $context] = $this->createWorkspaceContext();
        $provider = app(WorkspaceKnowledgeSourceManagementToolProvider::class);

        try {
            $provider->preview('workspace.knowledge.source.create_text', [
                'title' => 'Unconfirmed',
                'content' => 'This text must not be stored.',
                'confirm_ingest' => false,
            ], $context);
            $this->fail('Text ingestion must require explicit confirmation.');
        } catch (ValidationException) {
            $this->assertSame(0, AiKnowledgeSource::query()->count());
        }

        try {
            $provider->preview('workspace.knowledge.source.create_text', [
                'title' => 'Oversized',
                'content' => str_repeat('x', 2_401),
                'confirm_ingest' => true,
            ], $context);
            $this->fail('Text ingestion must reject content beyond the documented character bound.');
        } catch (ValidationException) {
            $this->assertSame(0, AiKnowledgeSource::query()->count());
        }
    }

    public function test_manager_can_replace_existing_text_source_only_after_exact_revision_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $oldContent = 'Old receiving instruction: keep the original purchase order with the delivery.';
        $newContent = 'New receiving instruction: match every delivered item to the approved purchase order before storage.';

        $manager = app(KnowledgeSourceManager::class);
        $source = $manager->ingest(
            $owner,
            UploadedFile::fake()->createWithContent('receiving-policy.txt', $oldContent),
            'Receiving policy',
            true,
        );
        $sourceId = (int) $source->getKey();
        $oldStoragePath = (string) $source->storage_path;
        $oldChecksum = (string) $source->checksum;
        $oldChunkIds = AiKnowledgeChunk::query()->where('source_id', $sourceId)->pluck('id')->all();
        $this->assertNotEmpty($oldChunkIds);

        $revisionSource = $manager->findForManagement($owner, $sourceId);
        $arguments = [
            'source_id' => $sourceId,
            'expected_updated_at' => $revisionSource->updated_at->toISOString(),
            'expected_revision' => $manager->managementRevision($revisionSource),
            'content' => $newContent,
            'confirm_replace' => true,
        ];

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');
        $this->assertContains('workspace.knowledge.source.replace_text', $keys);

        $actions = app(ActionLifecycleService::class);
        $pending = $actions->createForChat('workspace.knowledge.source.replace_text', $arguments, $context);
        $this->assertSame('pending_approval', $pending['status']);
        $this->assertStringContainsString('Receiving policy', $pending['summary']);
        $this->assertStringNotContainsString($newContent, json_encode($pending, JSON_THROW_ON_ERROR));

        $actionRun = AiActionRun::query()->where('public_id', $pending['id'])->firstOrFail();
        $preview = $actionRun->preview;
        $this->assertIsArray($preview);
        $previewJson = json_encode($preview, JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('Receiving policy', $previewJson);
        $this->assertStringNotContainsString($newContent, $previewJson);
        $this->assertSame($sourceId, $preview['source_id']);
        $this->assertSame(mb_strlen($newContent, 'UTF-8'), $preview['character_count']);
        $this->assertSame(strlen($newContent), $preview['byte_count']);
        $this->assertStringNotContainsString($newContent, (string) $actionRun->getRawOriginal('arguments'));
        $this->assertSame($newContent, $actionRun->arguments['content']);

        // A pending preview cannot alter the current searchable version.
        $this->assertSame($oldChecksum, $source->fresh()->checksum);
        Storage::disk('local')->assertExists($oldStoragePath);
        $this->assertSame($oldChunkIds, AiKnowledgeChunk::query()->where('source_id', $sourceId)->pluck('id')->all());

        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $pending['id']);
        $actions->approve($pending['id'], $pending['snapshot_hash'], $approval);
        $completed = $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('updated', $completed->result['status']);
        $this->assertSame($sourceId, $completed->result['source_id']);
        $this->assertSame('Receiving policy', $completed->result['source_title']);
        $this->assertFalse($completed->result['cleanup_pending']);

        $replaced = $source->fresh();
        $this->assertSame($sourceId, (int) $replaced->getKey());
        $this->assertSame('Receiving policy', $replaced->title);
        $this->assertSame('ready', $replaced->status);
        $this->assertNotSame($oldChecksum, $replaced->checksum);
        $this->assertSame(hash('sha256', $newContent), $replaced->checksum);
        $this->assertNotSame($oldStoragePath, $replaced->storage_path);
        Storage::disk('local')->assertMissing($oldStoragePath);

        $newCiphertext = Storage::disk('local')->get((string) $replaced->storage_path);
        $this->assertIsString($newCiphertext);
        $this->assertStringNotContainsString($newContent, $newCiphertext);
        $this->assertSame($newContent, Crypt::decryptString($newCiphertext));

        $chunks = AiKnowledgeChunk::query()->where('source_id', $sourceId)->orderBy('chunk_index')->get();
        $this->assertGreaterThan(0, $chunks->count());
        $chunkText = $chunks->pluck('content')->implode("\n");
        $this->assertStringContainsString($newContent, $chunkText);
        $this->assertStringNotContainsString($oldContent, $chunkText);
        $this->assertStringNotContainsString($newContent, (string) $chunks->firstOrFail()->getRawOriginal('content'));
        $this->assertSame($newContent, $chunks->first()->content);
        $this->assertDatabaseCount('ai_knowledge_sources', 1);
    }

    public function test_text_replacement_requires_explicit_confirmation_current_revision_and_ready_text_source(): void
    {
        [$owner, , , $context] = $this->createWorkspaceContext();
        $manager = app(KnowledgeSourceManager::class);
        $source = $manager->ingest(
            $owner,
            UploadedFile::fake()->createWithContent('replaceable.txt', 'The original approved text.'),
            'Replaceable policy',
            true,
        );
        $revision = $manager->findForManagement($owner, (int) $source->getKey());
        $baseArguments = [
            'source_id' => (int) $source->getKey(),
            'expected_updated_at' => $revision->updated_at->toISOString(),
            'expected_revision' => $manager->managementRevision($revision),
            'content' => 'The proposed replacement text.',
        ];
        $provider = app(WorkspaceKnowledgeSourceManagementToolProvider::class);

        try {
            $provider->preview('workspace.knowledge.source.replace_text', [
                ...$baseArguments,
                'confirm_replace' => false,
            ], $context);
            $this->fail('Text replacement must require explicit confirmation.');
        } catch (ValidationException) {
            $this->assertSame(hash('sha256', 'The original approved text.'), $source->fresh()->checksum);
        }

        $manager->updateTitleIfRevision(
            $owner,
            (int) $source->getKey(),
            $revision->updated_at->toISOString(),
            $manager->managementRevision($revision),
            'Changed title',
        );
        try {
            $provider->preview('workspace.knowledge.source.replace_text', [
                ...$baseArguments,
                'confirm_replace' => true,
            ], $context);
            $this->fail('A stale source revision must not be approved for replacement.');
        } catch (ValidationException) {
            $this->assertSame(hash('sha256', 'The original approved text.'), $source->fresh()->checksum);
        }

        try {
            $provider->preview('workspace.knowledge.source.replace_text', [
                ...$baseArguments,
                'content' => str_repeat('x', 2_401),
                'confirm_replace' => true,
            ], $context);
            $this->fail('Replacement content above the tool bound must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(hash('sha256', 'The original approved text.'), $source->fresh()->checksum);
        }
    }


    public function test_manager_can_promote_and_restore_pdf_versions_only_after_approval_and_preserve_history(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        Queue::fake();
        $manager = app(KnowledgeSourceManager::class);

        $current = $this->createReadyVersionDocument(
            $manager,
            $owner,
            'warehouse-policy-v1.pdf',
            'Warehouse policy',
            'Legacy warehouse receiving instruction requires the blue signed delivery docket.',
            'pdf',
        );
        $candidate = $this->createReadyVersionDocument(
            $manager,
            $owner,
            'warehouse-policy-v2.pdf',
            'Uploaded replacement proposal',
            'Updated warehouse receiving instruction requires a digitally verified delivery docket.',
            'pdf',
        );

        $currentStorage = (string) $current->storage_path;
        $candidateStorage = (string) $candidate->storage_path;
        $currentChunks = AiKnowledgeChunk::query()->where('source_id', $current->getKey())->count();
        $candidateChunks = AiKnowledgeChunk::query()->where('source_id', $candidate->getKey())->count();
        $this->assertGreaterThan(0, $currentChunks);
        $this->assertGreaterThan(0, $candidateChunks);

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

        $arguments = [
            'source_id' => (int) $current->getKey(),
            'expected_updated_at' => $currentItem['updated_at'],
            'expected_revision' => $currentItem['revision'],
            'candidate_source_id' => (int) $candidate->getKey(),
            'candidate_expected_updated_at' => $candidateItem['updated_at'],
            'candidate_expected_revision' => $candidateItem['revision'],
            'confirm_promote' => true,
        ];

        $promotionDefinition = $registry->definition('workspace.knowledge.source.promote_version');
        $allowedPromotionFields = array_keys($promotionDefinition['input_schema']['properties']);
        $unknownPromotionFields = array_values(array_diff(array_keys($arguments), $allowedPromotionFields));
        $this->assertSame([], $unknownPromotionFields, 'Promotion arguments must match the registered tool input schema.');

        try {
            $directPromotionPreview = $registry->preview(
                'workspace.knowledge.source.promote_version',
                $arguments,
                $context,
                false,
            );
        } catch (ValidationException $exception) {
            $this->fail('Promotion preview rejected arguments: '.json_encode($exception->errors(), JSON_THROW_ON_ERROR));
        }
        $this->assertSame('document.version.promote', $directPromotionPreview['operation']);

        $actions = app(ActionLifecycleService::class);
        $pending = $actions->createForChat(
            'workspace.knowledge.source.promote_version',
            $arguments,
            $context,
        );

        $this->assertSame('pending_approval', $pending['status']);
        $promotionRun = AiActionRun::query()->where('public_id', $pending['id'])->firstOrFail();
        $promotionPreview = $promotionRun->preview;
        $this->assertIsArray($promotionPreview);
        $this->assertSame(2, $promotionPreview['next_version']);
        $this->assertSame('ready', $current->fresh()->status);
        $this->assertSame('ready', $candidate->fresh()->status);

        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $pending['id']);
        $actions->approve($pending['id'], $pending['snapshot_hash'], $approval);
        $completed = $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);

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
        $this->assertSame($currentChunks, AiKnowledgeChunk::query()->where('source_id', $current->getKey())->count());
        $this->assertSame($candidateChunks, AiKnowledgeChunk::query()->where('source_id', $candidate->getKey())->count());

        $supersededCatalog = $registry->preview(
            'workspace.knowledge.sources.manage.read',
            ['status' => 'superseded', 'limit' => 10],
            $context,
        );
        $this->assertSame(1, $supersededCatalog['returned']);
        $this->assertSame(1, $supersededCatalog['sources'][0]['version_number']);

        $this->assertFalse($supersededCatalog['sources'][0]['is_current_version']);

        $activeSnapshot = $manager->findForManagement($owner, (int) $candidate->getKey());
        $historicalSnapshot = $manager->findForManagement($owner, (int) $current->getKey());
        $restoreArguments = [
            'source_id' => (int) $candidate->getKey(),
            'expected_updated_at' => $activeSnapshot->updated_at->toISOString(),
            'expected_revision' => $manager->managementRevision($activeSnapshot),
            'historical_source_id' => (int) $current->getKey(),
            'historical_expected_updated_at' => $historicalSnapshot->updated_at->toISOString(),
            'historical_expected_revision' => $manager->managementRevision($historicalSnapshot),
            'confirm_restore' => true,
        ];
        $restorePending = $actions->createForChat(
            'workspace.knowledge.source.restore_version',
            $restoreArguments,
            $context,
        );

        $this->assertSame('pending_approval', $restorePending['status']);
        $restoreRun = AiActionRun::query()->where('public_id', $restorePending['id'])->firstOrFail();
        $restorePreview = $restoreRun->preview;
        $this->assertIsArray($restorePreview);
        $this->assertSame(1, $restorePreview['historical_version']);
        $this->assertSame(3, $restorePreview['next_version']);
        $this->assertSame('ready', $candidate->fresh()->status);
        $this->assertSame('superseded', $current->fresh()->status);

        $restoreApproval = $this->ownerActionContext($owner, $tenant, $workspace, $restorePending['id']);
        $actions->approve($restorePending['id'], $restorePending['snapshot_hash'], $restoreApproval);
        $restored = $actions->execute($restorePending['id'], $restorePending['snapshot_hash'], $restoreApproval);

        $this->assertSame('completed', $restored->status);
        $this->assertSame('restored', $restored->result['status']);
        $this->assertSame((int) $candidate->getKey(), $restored->result['previous_source_id']);
        $this->assertSame((int) $current->getKey(), $restored->result['source_id']);
        $this->assertSame(3, $restored->result['version_number']);
        $this->assertSame(1, $restored->result['restored_from_version_number']);

        $restoredDocument = $current->fresh();
        $formerActive = $candidate->fresh();
        $this->assertSame('ready', $restoredDocument->status);
        $this->assertSame('Warehouse policy', $restoredDocument->title);
        $this->assertSame(3, $restoredDocument->metadata['version_number']);
        $this->assertTrue($restoredDocument->metadata['is_current_version']);
        $this->assertSame(1, $restoredDocument->metadata['restored_from_version_number']);
        $this->assertSame('superseded', $formerActive->status);
        $this->assertSame(2, $formerActive->metadata['version_number']);
        $this->assertFalse($formerActive->metadata['is_current_version']);
        $this->assertSame((int) $current->getKey(), $formerActive->metadata['superseded_by_source_id']);

        Storage::disk('local')->assertExists($currentStorage);
        Storage::disk('local')->assertExists($candidateStorage);
        $this->assertSame($currentChunks, AiKnowledgeChunk::query()->where('source_id', $current->getKey())->count());
        $this->assertSame($candidateChunks, AiKnowledgeChunk::query()->where('source_id', $candidate->getKey())->count());

        $versionHistory = $registry->preview(
            'workspace.knowledge.source.history.read',
            ['source_id' => (int) $current->getKey(), 'limit' => 20],
            $context,
        );
        $this->assertSame(2, $versionHistory['total_versions']);
        $this->assertSame(2, $versionHistory['returned']);
        $restoredHistoryItem = collect($versionHistory['versions'])->firstWhere('source_id', (int) $current->getKey());
        $formerHistoryItem = collect($versionHistory['versions'])->firstWhere('source_id', (int) $candidate->getKey());
        $this->assertSame(3, $restoredHistoryItem['version_number']);
        $this->assertTrue($restoredHistoryItem['is_current_version']);
        $this->assertSame(2, $formerHistoryItem['version_number']);
        $this->assertFalse($formerHistoryItem['is_current_version']);
        $historyJson = json_encode($versionHistory, JSON_THROW_ON_ERROR);
        foreach ([
            'warehouse-policy-v1.pdf',
            'warehouse-policy-v2.pdf',
            'storage_path',
            (string) $current->checksum,
            (string) $candidate->checksum,
            $currentStorage,
            $candidateStorage,
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $historyJson);
        }

    }

    public function test_version_promotion_rejects_missing_confirmation_stale_revision_and_unsupported_candidate(): void
    {
        [$owner, , , $context] = $this->createWorkspaceContext();
        Queue::fake();
        $manager = app(KnowledgeSourceManager::class);
        $current = $this->createReadyVersionDocument(
            $manager,
            $owner,
            'current-policy.pdf',
            'Current PDF',
            'Current document has signed warehouse receiving instructions.',
            'pdf',
        );
        $candidate = $this->createReadyVersionDocument(
            $manager,
            $owner,
            'candidate-policy.pdf',
            'Candidate PDF',
            'Candidate document has approved digitally verified receiving instructions.',
            'pdf',
        );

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
        $registry = app(ToolRegistry::class);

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

        $textCandidate = $this->createReadyVersionDocument(
            $manager,
            $owner,
            'candidate-policy.txt',
            'Text candidate',
            'A text source cannot replace a PDF document version.',
            'text',
        );
        $currentSnapshot = $manager->findForManagement($owner, (int) $current->getKey());
        $textSnapshot = $manager->findForManagement($owner, (int) $textCandidate->getKey());

        try {
            $registry->preview('workspace.knowledge.source.promote_version', [
                'source_id' => (int) $current->getKey(),
                'expected_updated_at' => $currentSnapshot->updated_at->toISOString(),
                'expected_revision' => $manager->managementRevision($currentSnapshot),
                'candidate_source_id' => (int) $textCandidate->getKey(),
                'candidate_expected_updated_at' => $textSnapshot->updated_at->toISOString(),
                'candidate_expected_revision' => $manager->managementRevision($textSnapshot),
                'confirm_promote' => true,
            ], $context);
            $this->fail('A PDF cannot be replaced by a text source.');
        } catch (ValidationException) {
            $this->assertSame('ready', $current->fresh()->status);
            $this->assertSame('ready', $textCandidate->fresh()->status);
        }
    }



    public function test_version_restore_requires_confirmation_and_a_matching_version_history(): void
    {
        [$owner, , , $context] = $this->createWorkspaceContext();
        Queue::fake();
        $manager = app(KnowledgeSourceManager::class);
        $current = $this->createReadyVersionDocument(
            $manager,
            $owner,
            'current-v3.pdf',
            'Current PDF',
            'Current approved policy version.',
            'pdf',
        );
        $historical = $this->createReadyVersionDocument(
            $manager,
            $owner,
            'unrelated-v1.pdf',
            'Unrelated PDF',
            'Unrelated previous policy version.',
            'pdf',
        );

        $current->forceFill([
            'metadata' => array_merge($current->metadata ?? [], [
                'version_group_id' => (string) Str::uuid(),
                'version_number' => 3,
                'is_current_version' => true,
            ]),
        ])->save();
        $historical->forceFill([
            'status' => 'superseded',
            'metadata' => array_merge($historical->metadata ?? [], [
                'version_group_id' => (string) Str::uuid(),
                'version_number' => 1,
                'is_current_version' => false,
                'superseded_by_source_id' => (int) $current->getKey(),
            ]),
        ])->save();

        $currentSnapshot = $manager->findForManagement($owner, (int) $current->getKey());
        $historicalSnapshot = $manager->findForManagement($owner, (int) $historical->getKey());
        $arguments = [
            'source_id' => (int) $current->getKey(),
            'expected_updated_at' => $currentSnapshot->updated_at->toISOString(),
            'expected_revision' => $manager->managementRevision($currentSnapshot),
            'historical_source_id' => (int) $historical->getKey(),
            'historical_expected_updated_at' => $historicalSnapshot->updated_at->toISOString(),
            'historical_expected_revision' => $manager->managementRevision($historicalSnapshot),
        ];
        $registry = app(ToolRegistry::class);

        try {
            $registry->preview('workspace.knowledge.source.restore_version', [
                ...$arguments,
                'confirm_restore' => false,
            ], $context);
            $this->fail('Restoration must require explicit confirmation.');
        } catch (ValidationException) {
            $this->assertSame('ready', $current->fresh()->status);
            $this->assertSame('superseded', $historical->fresh()->status);
        }

        try {
            $registry->preview('workspace.knowledge.source.restore_version', [
                ...$arguments,
                'confirm_restore' => true,
            ], $context);
            $this->fail('A document from a different version group must not be restored.');
        } catch (ValidationException) {
            $this->assertSame('ready', $current->fresh()->status);
            $this->assertSame('superseded', $historical->fresh()->status);
        }
    }


    public function test_only_workspace_managers_can_discover_management_catalog_or_source_deletion(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createWorkspaceContext();
        app(KnowledgeSourceManager::class)->ingest(
            $owner,
            UploadedFile::fake()->createWithContent('private.txt', 'Manager-only document.'),
            'Manager-only source',
            true,
        );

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
        $provider = app(WorkspaceKnowledgeSourceManagementToolProvider::class);
        $this->assertSame([], $provider->definitions($memberContext));

        $memberKeys = array_column(app(ToolRegistry::class)->availableTo($memberContext), 'key');
        $this->assertNotContains('workspace.knowledge.sources.manage.read', $memberKeys);
        $this->assertNotContains('workspace.knowledge.source.create_text', $memberKeys);
        $this->assertNotContains('workspace.knowledge.source.replace_text', $memberKeys);
        $this->assertNotContains('workspace.knowledge.source.delete', $memberKeys);
        $this->assertNotContains('workspace.knowledge.source.promote_version', $memberKeys);
        $this->assertNotContains('workspace.knowledge.source.history.read', $memberKeys);
        $this->assertNotContains('workspace.knowledge.source.restore_version', $memberKeys);

        try {
            $provider->preview('workspace.knowledge.sources.manage.read', [], $memberContext);
            $this->fail('A regular Workspace member must not see the management catalog.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $privateContext = $ownerContext;
        $privateContext['conversation_scope'] = 'private';
        $this->assertSame([], $provider->definitions($privateContext));
    }

    public function test_manager_can_reprocess_a_failed_document_only_after_revision_checked_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        Queue::fake();

        $raw = "%PDF-1.4\n% local retry fixture";
        $storagePath = 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/retry-fixture.pdf.enc';
        Storage::disk('local')->put($storagePath, Crypt::encryptString($raw));

        $source = AiKnowledgeSource::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Failed local PDF',
            'original_filename' => 'retry-fixture.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => strlen($raw),
            'checksum' => hash('sha256', $raw),
            'storage_path' => $storagePath,
            'status' => 'failed',
            'retention_until' => now()->addDays(90),
            'metadata' => [
                'chunk_count' => 0,
                'page_count' => null,
                'extraction_method' => 'failed',
                'processor' => 'local-document-worker',
            ],
        ]);
        $source->forceFill([
            'processing_attempts' => 3,
            'processing_started_at' => null,
            'processing_error_code' => 'processing_failed',
        ])->save();

        $manager = app(KnowledgeSourceManager::class);
        $revisionSource = $manager->findForManagement($owner, (int) $source->getKey());
        $arguments = [
            'source_id' => (int) $source->getKey(),
            'expected_updated_at' => $revisionSource->updated_at->toISOString(),
            'expected_revision' => $manager->managementRevision($revisionSource),
            'confirm_reprocess' => true,
        ];

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('workspace.knowledge.source.reprocess', $keys);

        $actions = app(ActionLifecycleService::class);
        $pending = $actions->createForChat(
            'workspace.knowledge.source.reprocess',
            $arguments,
            $context,
        );
        $this->assertSame('pending_approval', $pending['status']);
        $this->assertSame('failed', $source->fresh()->status);
        Storage::disk('local')->assertExists($storagePath);

        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $pending['id']);
        $actions->approve($pending['id'], $pending['snapshot_hash'], $approval);
        $completed = $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('queued', $completed->result['status']);
        $this->assertSame((int) $source->getKey(), $completed->result['source_id']);
        $this->assertSame('pending', $source->fresh()->status);
        $this->assertSame(0, $source->fresh()->processing_attempts);
        $this->assertNull($source->fresh()->processing_error_code);
        Storage::disk('local')->assertExists($storagePath);

    }

    public function test_reprocess_rejects_pending_sources_and_missing_confirmation(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();

        $raw = "%PDF-1.4\n% local pending fixture";
        $storagePath = 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/pending-fixture.pdf.enc';
        Storage::disk('local')->put($storagePath, Crypt::encryptString($raw));

        $source = AiKnowledgeSource::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Pending local PDF',
            'original_filename' => 'pending-fixture.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => strlen($raw),
            'checksum' => hash('sha256', $raw),
            'storage_path' => $storagePath,
            'status' => 'pending',
            'retention_until' => now()->addDays(90),
            'metadata' => ['chunk_count' => 0],
        ]);
        $source->forceFill(['processing_attempts' => 0])->save();

        $manager = app(KnowledgeSourceManager::class);
        $snapshot = $manager->findForManagement($owner, (int) $source->getKey());
        $provider = app(WorkspaceKnowledgeSourceManagementToolProvider::class);
        $arguments = [
            'source_id' => (int) $source->getKey(),
            'expected_updated_at' => $snapshot->updated_at->toISOString(),
            'expected_revision' => $manager->managementRevision($snapshot),
            'confirm_reprocess' => true,
        ];

        try {
            $provider->preview('workspace.knowledge.source.reprocess', $arguments, $context);
            $this->fail('A pending document must not be reprocessed.');
        } catch (ValidationException) {
            $this->assertSame('pending', $source->fresh()->status);
        }

        $arguments['confirm_reprocess'] = false;
        try {
            $provider->preview('workspace.knowledge.source.reprocess', $arguments, $context);
            $this->fail('Reprocessing requires an explicit confirmation flag.');
        } catch (ValidationException) {
            $this->assertSame('pending', $source->fresh()->status);
        }
    }

    public function test_manager_can_update_a_source_title_after_approval_without_touching_document_bytes(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $source = app(KnowledgeSourceManager::class)->ingest(
            $owner,
            UploadedFile::fake()->createWithContent('delivery-policy.txt', 'The original document content must remain unchanged.'),
            'Original source title',
            true,
        );

        $manager = app(KnowledgeSourceManager::class);
        $snapshot = $manager->findForManagement($owner, (int) $source->getKey());
        $originalChecksum = (string) $snapshot->checksum;
        $originalStoragePath = (string) $snapshot->storage_path;
        $originalChunkCount = AiKnowledgeChunk::query()->where('source_id', $source->getKey())->count();

        $arguments = [
            'source_id' => (int) $source->getKey(),
            'expected_updated_at' => $snapshot->updated_at->toISOString(),
            'expected_revision' => $manager->managementRevision($snapshot),
            'title' => 'Updated delivery policy',
        ];

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('workspace.knowledge.source.title.update', $keys);

        $actions = app(ActionLifecycleService::class);
        $pending = $actions->createForChat(
            'workspace.knowledge.source.title.update',
            $arguments,
            $context,
        );
        $this->assertSame('pending_approval', $pending['status']);
        $this->assertSame('Original source title', $source->fresh()->title);

        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $pending['id']);
        $actions->approve($pending['id'], $pending['snapshot_hash'], $approval);
        $completed = $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('updated', $completed->result['status']);
        $this->assertSame('Updated delivery policy', $completed->result['source_title']);
        $this->assertSame('Updated delivery policy', $source->fresh()->title);
        $this->assertSame($originalChecksum, $source->fresh()->checksum);
        $this->assertSame($originalStoragePath, $source->fresh()->storage_path);
        $this->assertSame(
            $originalChunkCount,
            AiKnowledgeChunk::query()->where('source_id', $source->getKey())->count(),
        );
        Storage::disk('local')->assertExists($originalStoragePath);
    }

    public function test_title_update_preview_is_invalidated_by_a_changed_source_revision(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $source = app(KnowledgeSourceManager::class)->ingest(
            $owner,
            UploadedFile::fake()->createWithContent('immutable-source.txt', 'The original searchable text.'),
            'Initial title',
            true,
        );

        $manager = app(KnowledgeSourceManager::class);
        $snapshot = $manager->findForManagement($owner, (int) $source->getKey());
        $pending = app(ActionLifecycleService::class)->createForChat(
            'workspace.knowledge.source.title.update',
            [
                'source_id' => (int) $source->getKey(),
                'expected_updated_at' => $snapshot->updated_at->toISOString(),
                'expected_revision' => $manager->managementRevision($snapshot),
                'title' => 'Stale title update',
            ],
            $context,
        );

        $actions = app(ActionLifecycleService::class);
        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $pending['id']);
        $actions->approve($pending['id'], $pending['snapshot_hash'], $approval);

        $source->forceFill(['title' => 'Changed by another authorized manager'])->save();

        try {
            $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);
            $this->fail('A stale approved title update must not overwrite newer metadata.');
        } catch (ValidationException) {
            $this->assertSame('Changed by another authorized manager', $source->fresh()->title);
        }
    }

    public function test_delete_preview_is_invalidated_by_a_changed_source_revision(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createWorkspaceContext();
        $source = app(KnowledgeSourceManager::class)->ingest(
            $owner,
            UploadedFile::fake()->createWithContent('revision.txt', 'Initial source text.'),
            'Revision-controlled source',
            true,
        );
        $snapshot = app(KnowledgeSourceManager::class)->findForManagement($owner, (int) $source->getKey());
        $arguments = [
            'source_id' => (int) $source->getKey(),
            'expected_updated_at' => $snapshot->updated_at->toISOString(),
            'expected_revision' => app(KnowledgeSourceManager::class)->managementRevision($snapshot),
            'confirm_delete' => true,
        ];

        $actions = app(ActionLifecycleService::class);
        $pending = $actions->createForChat('workspace.knowledge.source.delete', $arguments, $context);
        $approval = $this->ownerActionContext($owner, $tenant, $workspace, $pending['id']);
        $actions->approve($pending['id'], $pending['snapshot_hash'], $approval);

        $source->forceFill(['title' => 'Changed after preview'])->save();

        try {
            $actions->execute($pending['id'], $pending['snapshot_hash'], $approval);
            $this->fail('A source changed after preview must not be deleted with a stale approval.');
        } catch (ValidationException) {
            $this->assertSame('Changed after preview', $source->fresh()->title);
            $this->assertSame('ready', $source->fresh()->status);
            $this->assertNotNull($source->fresh()->storage_path);
            $this->assertGreaterThan(0, AiKnowledgeChunk::query()->where('source_id', $source->getKey())->count());
        }
    }


    private function createReadyVersionDocument(
        KnowledgeSourceManager $manager,
        User $owner,
        string $filename,
        string $title,
        string $chunkContent,
        string $kind,
    ): AiKnowledgeSource {
        $raw = $kind === 'pdf'
            ? "%PDF-1.7\n".$chunkContent."\n%%EOF"
            : $chunkContent;
        $file = UploadedFile::fake()->createWithContent($filename, $raw);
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
                'ocr_pages' => 0,
                'table_count' => 0,
                'extraction_method' => $kind === 'pdf' ? 'pdf_text' : 'plain_text',
            ]),
        ])->save();

        AiKnowledgeChunk::query()->where('source_id', $source->getKey())->delete();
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
                'extraction_method' => $kind === 'pdf' ? 'pdf_text' : 'plain_text',
                'table_count' => 0,
            ],
        ]);

        return $source->fresh();
    }


    private function createWorkspaceContext(): array
    {
        $owner = User::factory()->create(['name' => 'Knowledge source manager']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $growthPlanId = Plan::query()->where('code', 'growth')->value('id');
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlanId]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Knowledge source management workspace', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'Knowledge source management organization', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [$owner, $tenant, $workspace, $this->trustedContext($owner, $tenant, $workspace)];
    }

    private function trustedContext(User $user, $tenant, $workspace): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Knowledge source management test',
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
            'user_message' => 'Manage the Workspace knowledge sources.',
        ];
    }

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
