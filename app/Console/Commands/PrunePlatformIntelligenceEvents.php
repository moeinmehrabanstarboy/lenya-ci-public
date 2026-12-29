<?php

namespace App\\Console\\Commands;

use App\\Services\\PlatformAdmin\\RecordRetentionRunStatus;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;
use Throwable;

final class PrunePlatformIntelligenceEvents extends Command
{
    protected $signature = 'intelligence:prune-events {--days=} {--batch=1000} {--dry-run : Count eligible events without deleting them}';

    protected $description = 'Delete platform intelligence events past the configured retention window';

    public function handle(RecordRetentionRunStatus $runStatus): int
    {
        $configuredDays = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) config('intelligence.retention_days', 180);
        $days = min(730, max(30, $configuredDays));
        $batchSize = min(5000, max(100, (int) $this->option('batch')));
        $cutoff = now()->subDays($days);
        $dryRun = (bool) $this->option('dry-run');
        $runToken = $runStatus->start('platform_intelligence_events', $dryRun, $days, $batchSize);

        $selected = 0;
        $deleted = 0;

        try {
            DB::table('platform_intelligence_events')
                ->select('id')
                ->where('occurred_at', '<', $cutoff)
                ->orderBy('id')
                ->chunkById($batchSize, function ($rows) use (&$selected, $runStatus, $runToken): void {
                    $selected += $rows->count();
                    $runStatus->heartbeat($runToken);
                });

            if ($dryRun) {
                $runStatus->complete($runToken, $selected, $selected, 0);
                $this->info("Dry run: {$selected} platform intelligence event(s) older than {$days} days would be pruned; no events were deleted.");

                return self::SUCCESS;
            }

            do {
                $runStatus->heartbeat($runToken);

                $ids = DB::table('platform_intelligence_events')
                    ->where('occurred_at', '<', $cutoff)
                    ->orderBy('id')
                    ->limit($batchSize)
                    ->pluck('id');

                if ($ids->isEmpty()) {
                    break;
                }

                $deleted += DB::transaction(function () use ($ids, $cutoff, $runStatus, $runToken): int {
                    // Keep the run lease fenced while this deletion batch commits.
                    $runStatus->heartbeat($runToken);

                    return DB::table('platform_intelligence_events')
                        ->whereIn('id', $ids)
                        ->where('occurred_at', '<', $cutoff)
                        ->delete();
                }, attempts: 1);
            } while ($ids->count() === $batchSize);

            $runStatus->complete($runToken, $selected, $selected, $deleted);
            $this->info("Pruned {$deleted} platform intelligence event(s) older than {$days} days.");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $runStatus->fail($runToken, $exception, $selected, $selected, $deleted);

            throw $exception;
        }
    }
}
