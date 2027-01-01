<?php

namespace App\Console\Commands;

use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Console\Command;

final class ExpirePlatformPoints extends Command
{
    protected $signature = 'platform-missions:expire-points {--limit=500}';

    protected $description = 'Expire available points lots owned by global Lenya users';

    public function handle(PointsLedgerService $points): int
    {
        $count = $points->expireDuePoints((int) $this->option('limit'));
        $this->info("Expired {$count} platform points lot(s).");

        return self::SUCCESS;
    }
}
