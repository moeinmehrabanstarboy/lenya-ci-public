<?php

namespace App\Console\Commands;

use App\Services\Payments\VandarSubscriptionBillingService;
use Illuminate\Console\Command;

class ReconcileVandarWithdrawals extends Command
{
    protected $signature = 'payments:vandar-reconcile {--chunk=100 : Number of pending withdrawals to inspect per batch}';

    protected $description = 'Reconcile pending Vandar direct-debit withdrawals with the provider API';

    public function handle(VandarSubscriptionBillingService $billing): int
    {
        $processed = $billing->reconcilePendingWithdrawals(
            max(1, min(500, (int) $this->option('chunk'))),
        );

        $this->info("Reconciled {$processed} Vandar withdrawal(s).");

        return self::SUCCESS;
    }
}
