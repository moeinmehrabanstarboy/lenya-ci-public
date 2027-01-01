<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneSmsDeliveryReports extends Command
{
    protected $signature = 'sms:prune-delivery-reports {--days=90} {--dry-run : Count expired reports without deleting them}';

    protected $description = 'Delete old SMS provider delivery callbacks after the retention period';

    public function handle(): int
    {
        $days = min(365, max(30, (int) $this->option('days')));
        $eligible = DB::table('sms_delivery_reports')
            ->where('received_at', '<', now()->subDays($days));

        if ($this->option('dry-run')) {
            $count = (clone $eligible)->count();
            $this->info("Dry run: {$count} SMS delivery report(s) older than {$days} days would be removed; no records were changed.");

            return self::SUCCESS;
        }

        $deleted = $eligible->delete();
        $this->info("Pruned {$deleted} SMS delivery report(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
