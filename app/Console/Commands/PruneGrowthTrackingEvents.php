<?php

namespace App\Console\Commands;

use App\Services\PlatformAdmin\RecordRetentionRunStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class PruneGrowthTrackingEvents extends Command
{
    protected $signature = 'growth:tracking-prune-events {--days=} {--batch=1000} {--dry-run : Count eligible events without deleting them}';

    protected $description = 'Delete pseudonymous public Growth tracking events after the configured retention window';

    public function handle(RecordRetentionRunStatus $runStatus): int
    {
        $configuredDays = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) config('growth.tracking.retention_days', 365);
        $days = min(730, max(30, $configuredDays));
        $batchSize = min(5000, max(100, (int) $this->option('batch')));
        $cutoff = now()->subDays($days);
        $dryRun = (bool) $this->option('dry-run');
        $runToken = $runStatus->start('growth_tracking_events', $dryRun, $days, $batchSize);

        $selected = 0;
        $deleted = 0;

        try {
            DB::table('growth_tracking_events')
                ->select('id')
                ->where('occurred_at', '<', $cutoff)
                ->orderBy('id')
                ->chunkById($batchSize, function ($rows) use (&$selected, $runStatus, $runToken): void {
                    $selected += $rows->count();
                    $runStatus->heartbeat($runToken);
                });

            if ($dryRun) {
                $runStatus->complete($runToken, $selected, $selected, 0);
                $this->info("Dry run: {$selected} pseudonymous Growth tracking event(s) older than {$days} days would be pruned; no events were deleted.");

                return self::SUCCESS;
            }

            do {
                $runStatus->heartbeat($runToken);

                $ids = DB::table('growth_tracking_events')
                    ->where('occurred_at', '<', $cutoff)
                    ->orderBy('id')
                    ->limit($batchSize)
                    ->pluck('id');

                if ($ids->isEmpty()) {
                    break;
                }

                $deleted += DB::transaction(function () use ($ids, $cutoff, $runStatus, $runToken): int {
                    // Hold the status-row write lock across the batch delete.
                    // A stale-run reclaim cannot replace this token mid-batch.
                    $runStatus->heartbeat($runToken);

                    return DB::table('growth_tracking_events')
                        ->whereIn('id', $ids)
                        ->where('occurred_at', '<', $cutoff)
                        ->delete();
                }, attempts: 1);
            } while ($ids->count() === $batchSize);

            $runStatus->complete($runToken, $selected, $selected, $deleted);
            $this->info("Pruned {$deleted} pseudonymous Growth tracking event(s) older than {$days} days.");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $runStatus->fail($runToken, $exception, $selected, $selected, $deleted);

            throw $exception;
        }
    }
}
