<?php

namespace App\Console\Commands;

use App\Ai\Knowledge\Models\AiKnowledgeSource;
use App\Jobs\ProcessAiKnowledgeSourceJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecoverStaleAiKnowledge extends Command
{
    protected $signature = 'ai:knowledge-recover-stale {--limit=100} {--age=15}';

    protected $description = 'Recover stale local document-processing jobs without reprocessing deleted sources.';

    public function handle(): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $age = max(10, min(60, (int) $this->option('age')));
        $cutoff = now()->subMinutes($age);
        $requeued = 0;
        $failed = 0;

        AiKnowledgeSource::query()
            ->where('status', 'processing')
            ->whereNotNull('processing_started_at')
            ->where('processing_started_at', '<=', $cutoff)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->each(function ($sourceId) use (&$requeued, &$failed, $cutoff): void {
                $dispatch = DB::transaction(function () use ($sourceId, $cutoff): ?array {
                    $source = AiKnowledgeSource::query()
                        ->whereKey($sourceId)
                        ->where('status', 'processing')
                        ->whereNull('deleted_at')
                        ->where('processing_started_at', '<=', $cutoff)
                        ->lockForUpdate()
                        ->first();

                    if (! $source) {
                        return null;
                    }

                    if ((int) $source->processing_attempts >= 3) {
                        $source->forceFill([
                            'status' => 'failed',
                            'processing_started_at' => null,
                            'processing_error_code' => 'stale_worker_attempt_limit',
                        ])->save();

                        return ['failed' => true];
                    }

                    $source->forceFill([
                        'status' => 'pending',
                        'processing_started_at' => null,
                        'processing_error_code' => 'stale_worker_recovered',
                    ])->save();

                    return [
                        'tenant_id' => (int) $source->tenant_id,
                        'workspace_id' => (int) $source->workspace_id,
                        'source_id' => (int) $source->getKey(),
                    ];
                }, 3);

                if ($dispatch === null) {
                    return;
                }

                if (($dispatch['failed'] ?? false) === true) {
                    $failed++;

                    return;
                }

                ProcessAiKnowledgeSourceJob::dispatch(
                    $dispatch['tenant_id'],
                    $dispatch['workspace_id'],
                    $dispatch['source_id'],
                )->onQueue('ai-documents');

                $requeued++;
            });

        $this->info("Recovered {$requeued} stale knowledge document job(s); {$failed} marked failed after exhausting attempts.");

        return self::SUCCESS;
    }
}
