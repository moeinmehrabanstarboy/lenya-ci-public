<?php

namespace App\Console\Commands;

use App\Ai\Knowledge\Models\AiKnowledgeChunk;
use App\Ai\Knowledge\Models\AiKnowledgeSource;
use App\Ai\Memory\Models\AiPrivateMemory;
use App\Ai\Memory\Models\AiWorkspaceMemory;
use App\Services\Storage\TenantStorageQuotaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneExpiredAiKnowledge extends Command
{
    protected $signature = 'ai:knowledge-prune-expired {--dry-run : Inspect expired AI memories and knowledge sources without deleting them}';

    protected $description = 'Delete expired AI memories and knowledge source content.';

    public function handle(): int
    {
        $now = now();

        if ($this->option('dry-run')) {
            $privateCount = AiPrivateMemory::query()->where('expires_at', '<=', $now)->count();
            $workspaceCount = AiWorkspaceMemory::query()->where('expires_at', '<=', $now)->count();
            $sources = AiKnowledgeSource::query()
                ->where('retention_until', '<=', $now)
                ->whereNull('deleted_at')
                ->get(['tenant_id', 'workspace_id', 'storage_path']);

            $eligible = 0;
            $unsafe = 0;
            foreach ($sources as $source) {
                if ($this->hasSafeSourcePath($source)) {
                    $eligible++;
                } else {
                    $unsafe++;
                }
            }

            $this->info(sprintf(
                'Dry run: inspected %d expired private memory record(s), %d expired Workspace memory record(s) and %d expired knowledge source record(s); %d source path(s) are safe, %d are unsafe. No files or records were changed.',
                $privateCount,
                $workspaceCount,
                $sources->count(),
                $eligible,
                $unsafe,
            ));

            return self::SUCCESS;
        }

        $privateCount = AiPrivateMemory::query()->where('expires_at', '<=', $now)->delete();
        $workspaceCount = AiWorkspaceMemory::query()->where('expires_at', '<=', $now)->delete();
        $sourceCount = 0;
        $failedCount = 0;

        AiKnowledgeSource::query()
            ->where('retention_until', '<=', $now)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->chunkById(100, function ($sources) use (&$sourceCount, &$failedCount): void {
                foreach ($sources as $source) {
                    if (! $this->hasSafeSourcePath($source)) {
                        $failedCount++;

                        continue;
                    }

                    $source->forceFill(['status' => 'deleting'])->save();

                    AiKnowledgeChunk::query()
                        ->where('tenant_id', $source->tenant_id)
                        ->where('workspace_id', $source->workspace_id)
                        ->where('source_id', $source->getKey())
                        ->delete();

                    $disk = Storage::disk('local');
                    $path = (string) $source->storage_path;

                    if ($path !== '' && $disk->exists($path) && ! $disk->delete($path)) {
                        $failedCount++;

                        continue;
                    }

                    $source->forceFill([
                        'status' => 'deleted',
                        'deleted_at' => now(),
                        'storage_path' => '',
                    ])->save();

                    app(TenantStorageQuotaService::class)->releaseStoredFile(
                        (int) $source->tenant_id,
                        'ai_knowledge_source',
                        (int) $source->getKey(),
                    );

                    $sourceCount++;
                }
            });

        $this->info(sprintf(
            'Pruned %d private memories, %d Workspace memories and %d knowledge sources; %d sources need another cleanup attempt.',
            $privateCount,
            $workspaceCount,
            $sourceCount,
            $failedCount,
        ));

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function hasSafeSourcePath(AiKnowledgeSource $source): bool
    {
        $path = (string) $source->storage_path;
        if ($path === '') {
            return true;
        }

        $prefix = 'ai-knowledge/'.(int) $source->tenant_id.'/'.(int) $source->workspace_id.'/';
        if (! str_starts_with($path, $prefix)) {
            return false;
        }

        $filename = substr($path, strlen($prefix));

        return $filename !== ''
            && ! str_contains($filename, '..')
            && ! str_contains($filename, '/');
    }
}
