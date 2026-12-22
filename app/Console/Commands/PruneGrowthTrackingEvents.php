<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneGrowthTrackingEvents extends Command
{
    protected $signature = 'growth:tracking-prune-events {--days=} {--batch=1000} {--dry-run : Count eligible events without deleting them}';

    protected $description = 'Delete pseudonymous public Growth tracking events after the configured retention window';

    public function handle(): int
    {
        $configuredDays = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) config('growth.tracking.retention_days', 365);
        $days = min(730, max(30, $configuredDays));
        $batchSize = min(5000, max(100, (int) $this->option('batch')));
        $cutoff = now()->subDays($days);

        if ($this->option('dry-run')) {
            $eligible = DB::table('growth_tracking_events')
                ->where('occurred_at', '<', $cutoff)
                ->count();

            $this->info("Dry run: {$eligible} pseudonymous Growth tracking event(s) older than {$days} days would be pruned; no events were deleted.");

            return self::SUCCESS;
        }

        $deleted = 0;

        do {
            $ids = DB::table('growth_tracking_events')
                ->where('occurred_at', '<', $cutoff)
                ->orderBy('id')
                ->limit($batchSize)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += DB::table('growth_tracking_events')
                ->whereIn('id', $ids)
                ->where('occurred_at', '<', $cutoff)
                ->delete();
        } while ($ids->count() === $batchSize);

        $this->info("Pruned {$deleted} pseudonymous Growth tracking event(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
