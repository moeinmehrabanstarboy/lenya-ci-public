<?php

namespace Tests\Feature\Ai;

use App\Ai\Knowledge\Models\AiKnowledgeChunk;
use App\Ai\Knowledge\Models\AiKnowledgeSource;
use App\Ai\Memory\Models\AiPrivateMemory;
use App\Ai\Memory\Models\AiWorkspaceMemory;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PruneExpiredAiKnowledgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_memory_and_knowledge_content_is_physically_pruned_idempotently(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        Storage::fake('local');

        $expiredPrivate = AiPrivateMemory::query()->create([
            'user_id' => $owner->getKey(),
            'title' => 'Expired private memory',
            'content' => 'This private memory must be physically removed.',
            'consent_granted_at' => now()->subDays(100),
            'expires_at' => now()->subSecond(),
        ]);
        $activePrivate = AiPrivateMemory::query()->create([
            'user_id' => $owner->getKey(),
            'title' => 'Active private memory',
            'content' => 'This private memory must be retained.',
            'consent_granted_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        $expiredWorkspace = AiWorkspaceMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Expired Workspace memory',
            'content' => 'This Workspace memory must be physically removed.',
            'consent_granted_at' => now()->subDays(190),
            'expires_at' => now()->subSecond(),
        ]);
        $activeWorkspace = AiWorkspaceMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Active Workspace memory',
            'content' => 'This Workspace memory must be retained.',
            'consent_granted_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        $expiredPath = 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/expired.txt.enc';
        $activePath = 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/active.txt.enc';
        Storage::disk('local')->put($expiredPath, 'encrypted expired document');
        Storage::disk('local')->put($activePath, 'encrypted active document');

        $expiredSource = AiKnowledgeSource::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Expired knowledge source',
            'original_filename' => 'expired.txt',
            'mime_type' => 'text/plain',
            'file_size' => 28,
            'checksum' => hash('sha256', 'expired document'),
            'storage_path' => $expiredPath,
            'status' => 'ready',
            'retention_until' => now()->subSecond(),
            'metadata' => [],
        ]);
        $activeSource = AiKnowledgeSource::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Active knowledge source',
            'original_filename' => 'active.txt',
            'mime_type' => 'text/plain',
            'file_size' => 26,
            'checksum' => hash('sha256', 'active document'),
            'storage_path' => $activePath,
            'status' => 'ready',
            'retention_until' => now()->addDay(),
            'metadata' => [],
        ]);

        foreach ([$expiredSource, $activeSource] as $source) {
            AiKnowledgeChunk::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'source_id' => $source->getKey(),
                'chunk_index' => 0,
                'content' => 'Encrypted chunk content for '.$source->title,
                'search_terms' => ['hashed-search-term'],
                'token_count' => 2,
                'content_hash' => hash('sha256', (string) $source->title),
                'metadata' => ['trust_boundary' => 'untrusted_source_data'],
            ]);
        }

        $exitCode = Artisan::call('ai:knowledge-prune-expired');

        $this->assertSame(0, $exitCode);
        $this->assertDatabaseMissing('ai_private_memories', ['id' => $expiredPrivate->getKey()]);
        $this->assertDatabaseMissing('ai_workspace_memories', ['id' => $expiredWorkspace->getKey()]);
        $this->assertDatabaseHas('ai_private_memories', ['id' => $activePrivate->getKey()]);
        $this->assertDatabaseHas('ai_workspace_memories', ['id' => $activeWorkspace->getKey()]);

        $this->assertDatabaseHas('ai_knowledge_sources', [
            'id' => $expiredSource->getKey(),
            'status' => 'deleted',
            'deleted_at' => $expiredSource->fresh()->deleted_at,
            'storage_path' => '',
        ]);
        $this->assertDatabaseHas('ai_knowledge_sources', [
            'id' => $activeSource->getKey(),
            'status' => 'ready',
            'storage_path' => $activePath,
        ]);
        $this->assertDatabaseMissing('ai_knowledge_chunks', ['source_id' => $expiredSource->getKey()]);
        $this->assertDatabaseHas('ai_knowledge_chunks', ['source_id' => $activeSource->getKey()]);
        Storage::disk('local')->assertMissing($expiredPath);
        Storage::disk('local')->assertExists($activePath);

        $secondRun = Artisan::call('ai:knowledge-prune-expired');
        $this->assertSame(0, $secondRun);
        $this->assertDatabaseHas('ai_knowledge_sources', [
            'id' => $expiredSource->getKey(),
            'status' => 'deleted',
        ]);
    }

    public function test_dry_run_reports_expired_ai_records_without_deleting_anything_and_flags_unsafe_paths(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspaceContext();
        Storage::fake('local');

        $private = AiPrivateMemory::query()->create([
            'user_id' => $owner->getKey(),
            'title' => 'Preview private memory',
            'content' => 'Must remain after preview.',
            'consent_granted_at' => now()->subDays(100),
            'expires_at' => now()->subSecond(),
        ]);
        $workspaceMemory = AiWorkspaceMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Preview Workspace memory',
            'content' => 'Must remain after preview.',
            'consent_granted_at' => now()->subDays(100),
            'expires_at' => now()->subSecond(),
        ]);

        $safePath = 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/safe.txt.enc';
        $unsafePath = 'ai-knowledge/'.$tenant->getKey().'/'.($workspace->getKey() + 1).'/outside.txt.enc';
        Storage::disk('local')->put($safePath, 'safe encrypted payload');
        Storage::disk('local')->put($unsafePath, 'unsafe encrypted payload');

        $safeSource = AiKnowledgeSource::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Safe expired source',
            'original_filename' => 'safe.txt',
            'mime_type' => 'text/plain',
            'file_size' => 22,
            'checksum' => hash('sha256', 'safe document'),
            'storage_path' => $safePath,
            'status' => 'ready',
            'retention_until' => now()->subSecond(),
            'metadata' => [],
        ]);
        $unsafeSource = AiKnowledgeSource::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'title' => 'Unsafe expired source',
            'original_filename' => 'outside.txt',
            'mime_type' => 'text/plain',
            'file_size' => 24,
            'checksum' => hash('sha256', 'outside document'),
            'storage_path' => $unsafePath,
            'status' => 'ready',
            'retention_until' => now()->subSecond(),
            'metadata' => [],
        ]);

        foreach ([$safeSource, $unsafeSource] as $source) {
            AiKnowledgeChunk::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'source_id' => $source->getKey(),
                'chunk_index' => 0,
                'content' => 'Preview chunk for '.$source->title,
                'search_terms' => ['preview-search-term'],
                'token_count' => 2,
                'content_hash' => hash('sha256', (string) $source->title),
                'metadata' => ['trust_boundary' => 'untrusted_source_data'],
            ]);
        }

        $this->artisan('ai:knowledge-prune-expired --dry-run')
            ->expectsOutput('Dry run: inspected 1 expired private memory record(s), 1 expired Workspace memory record(s) and 2 expired knowledge source record(s); 1 source path(s) are safe, 1 are unsafe. No files or records were changed.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('ai_private_memories', ['id' => $private->getKey()]);
        $this->assertDatabaseHas('ai_workspace_memories', ['id' => $workspaceMemory->getKey()]);
        $this->assertDatabaseHas('ai_knowledge_sources', ['id' => $safeSource->getKey(), 'status' => 'ready']);
        $this->assertDatabaseHas('ai_knowledge_sources', ['id' => $unsafeSource->getKey(), 'status' => 'ready']);
        $this->assertDatabaseHas('ai_knowledge_chunks', ['source_id' => $safeSource->getKey()]);
        $this->assertDatabaseHas('ai_knowledge_chunks', ['source_id' => $unsafeSource->getKey()]);
        Storage::disk('local')->assertExists($safePath);
        Storage::disk('local')->assertExists($unsafePath);
    }

    public function test_expired_ai_memory_and_knowledge_cleanup_is_scheduled_daily(): void
    {
        $events = app(Schedule::class)->events();

        $cleanupEvents = array_values(array_filter(
            $events,
            static fn ($event): bool => is_string($event->command ?? null)
                && str_contains($event->command, 'ai:knowledge-prune-expired'),
        ));

        $this->assertCount(1, $cleanupEvents);
        $this->assertSame('45 5 * * *', $cleanupEvents[0]->expression);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function createWorkspaceContext(): array
    {
        $owner = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'AI expiration tenant',
            'created_by' => $owner->getKey(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = Workspace::query()->create([
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'AI expiration workspace',
            'slug' => 'ai-expiration-workspace',
            'personal_tenant_id' => null,
        ]);

        app(CurrentTenant::class)->set(null);

        return [$owner, $tenant, $workspace];
    }
}
