<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneSmsDeliveryReports extends Command
{
    protected $signature = 'sms:prune-delivery-reports {--days=90}';

    protected $description = 'Delete old SMS provider delivery callbacks after the retention period';

    public function handle(): int
    {
        $days = min(365, max(30, (int) $this->option('days')));
        $deleted = DB::table('sms_delivery_reports')
            ->where('received_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Pruned {$deleted} SMS delivery report(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
