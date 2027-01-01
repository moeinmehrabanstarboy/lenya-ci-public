<?php

namespace App\Console\Commands;

use App\Services\DataExchange\DataExportService;
use Illuminate\Console\Command;

final class PruneExpiredDataExports extends Command
{
    protected $signature = 'data-exchange:prune-expired-exports {--dry-run : Inspect expired exports without deleting files or changing records}';

    protected $description = 'Delete private export files after their 24-hour download window expires';

    public function handle(DataExportService $exports): int
    {
        if ($this->option('dry-run')) {
            $preview = $exports->previewExpired();
            $this->info(sprintf(
                'Dry run: inspected %d expired export record(s); %d have safe private-storage paths, %d have unsafe storage metadata. No files or records were changed.',
                $preview['selected'],
                $preview['eligible'],
                $preview['unsafe'],
            ));

            return self::SUCCESS;
        }

        $count = $exports->pruneExpired();
        $this->info("Expired {$count} export file(s).");

        return self::SUCCESS;
    }
}
