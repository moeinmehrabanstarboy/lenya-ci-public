<?php

namespace App\Console\Commands;

use App\Services\DataExchange\DataExportService;
use Illuminate\Console\Command;

final class PruneExpiredDataExports extends Command
{
    protected $signature = 'data-exchange:prune-expired-exports';

    protected $description = 'Delete private export files after their 24-hour download window expires';

    public function handle(DataExportService $exports): int
    {
        $count = $exports->pruneExpired();

        $this->info("Expired {$count} export file(s).");

        return self::SUCCESS;
    }
}
