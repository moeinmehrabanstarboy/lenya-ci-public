<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneExpiredApiIdempotencyKeys extends Command
{
    protected $signature = 'api:prune-expired-idempotency-keys {--batch=1000} {--dry-run : Count expired API idempotency keys without deleting them}';

    protected $description = 'Delete expired public API idempotency records after their replay window closes';

    public function handle(): int
    {
        $batchSize = min(5000, max(100, (int) $this->option('batch')));
        if ($this->option('dry-run')) {
            $count = DB::table('api_idempotency_keys')
                ->where('expires_at', '<=', now())
                ->count();
            $this->info("Dry run: {$count} expired API idempotency record(s) would be pruned; no records were changed.");

            return self::SUCCESS;
        }

        $deleted = 0;

        do {
            $ids = DB::table('api_idempotency_keys')
                ->where('expires_at', '<=', now())
                ->orderBy('id')
                ->limit($batchSize)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += DB::table('api_idempotency_keys')
                ->whereIn('id', $ids)
                ->where('expires_at', '<=', now())
                ->delete();
        } while ($ids->count() === $batchSize);

        $this->info("Pruned {$deleted} expired API idempotency record(s).");

        return self::SUCCESS;
    }
}
