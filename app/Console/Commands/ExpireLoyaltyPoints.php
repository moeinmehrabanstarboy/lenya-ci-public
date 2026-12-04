<?php

namespace App\Console\Commands;

use App\Services\Loyalty\LoyaltyService;
use Illuminate\Console\Command;

final class ExpireLoyaltyPoints extends Command
{
    protected $signature = 'loyalty:expire-points';

    protected $description = 'Expire available loyalty points whose earning lots reached their expiration date';

    public function handle(LoyaltyService $loyalty): int
    {
        $count = $loyalty->expireDuePoints();

        $this->info("Expired {$count} loyalty point lot(s).");

        return self::SUCCESS;
    }
}
