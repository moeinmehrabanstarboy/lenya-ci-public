<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PrunePlatformIntelligenceEvents extends Command
{
    protected $signature = 'intelligence:prune-events';

    protected $description = 'Delete platform intelligence events past the configured retention window.';

    public function handle(): int
    {
        $retentionDays = min(3650, max(1, (int) config('intelligence.retention_days', 180)));
        $cutoff = now()->subDays($retentionDays);
        $deleted = 0;

        do {
            $ids = DB::table('platform_intelligence_events')
                ->where('occurred_at', '<', $cutoff)
                ->orderBy('id')
                ->limit(1000)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += DB::table('platform_intelligence_events')
                ->whereIn('id', $ids)
                ->delete();
        } while ($ids->count() === 1000);

        $this->info('Pruned '.$deleted.' platform intelligence events.');

        return self::SUCCESS;
    }
}
