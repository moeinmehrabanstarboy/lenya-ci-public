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
    protected $signature = 'ai:knowledge-prune-expired';

    protected $description = 'Delete expired AI memories and knowledge source content.';

    public function handle(): int
    {
        $now = now();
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
}
