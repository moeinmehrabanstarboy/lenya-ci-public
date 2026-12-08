<?php

namespace App\Console\Commands;

use App\Services\Payments\VandarCheckoutService;
use App\Services\Payments\VandarSubscriptionBillingService;
use Illuminate\Console\Command;

class ReconcileVandarWithdrawals extends Command
{
    protected $signature = 'payments:vandar-reconcile {--chunk=100 : Number of pending Vandar payments to inspect per batch}';

    protected $description = 'Reconcile pending Vandar direct-debit withdrawals and IPG payments with the provider API';

    public function handle(
        VandarSubscriptionBillingService $billing,
        VandarCheckoutService $checkout,
    ): int {
        $chunk = max(1, min(500, (int) $this->option('chunk')));
        $withdrawals = $billing->reconcilePendingWithdrawals($chunk);
        $ipg = $checkout->reconcilePendingPayments($chunk);

        $this->info(
            "Reconciled {$withdrawals} Vandar direct-debit withdrawal(s); "
                ."checked {$ipg['checked']} IPG payment(s), confirmed {$ipg['paid']} as paid.",
        );

        return self::SUCCESS;
    }
}
