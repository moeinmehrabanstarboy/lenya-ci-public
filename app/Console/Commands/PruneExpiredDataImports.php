<?php

namespace App\Console\Commands;

use App\Services\DataExchange\DataImportService;
use Illuminate\Console\Command;

final class PruneExpiredDataImports extends Command
{
    protected $signature = 'data-exchange:prune-expired-imports {--days=90} {--batch=100} {--dry-run : Inspect expired imports without deleting files or records}';

    protected $description = 'Delete private import source files and row payloads after their retention period';

    public function handle(DataImportService $imports): int
    {
        $days = max(30, min(3650, (int) $this->option('days')));
        $batch = max(1, min(500, (int) $this->option('batch')));
        if ($this->option('dry-run')) {
            $preview = $imports->previewExpired($days, $batch);
            $this->info(sprintf(
                'Dry run: inspected %d expired import record(s) in this batch; %d have safe private-storage paths, %d have unsafe storage metadata. No files or records were changed.',
                $preview['selected'],
                $preview['eligible'],
                $preview['unsafe'],
            ));

            return self::SUCCESS;
        }

        $count = $imports->pruneExpired($days, $batch);
        $this->info("Pruned {$count} expired import source file(s) using a {$days}-day retention window.");

        return self::SUCCESS;
    }
}
