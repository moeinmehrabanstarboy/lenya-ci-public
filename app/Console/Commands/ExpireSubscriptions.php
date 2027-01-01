<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Payments\VandarSubscriptionBillingService;
use App\Services\Subscriptions\ApplySubscriptionProviderTransition;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire {--chunk=100 : Number of subscriptions to process per batch}';

    protected $description = 'Expire ended subscriptions and apply scheduled period-end cancellations';

    public function handle(
        ApplySubscriptionProviderTransition $transitions,
        RecordAuditEvent $auditEvents,
        VandarSubscriptionBillingService $vandarBilling,
    ): int {
        $chunkSize = max(1, min(1000, (int) $this->option('chunk')));
        $processed = 0;
        $now = now();

        DB::table('subscriptions')
            ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_PAST_DUE])
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById($chunkSize, function ($subscriptions) use (&$processed, $auditEvents, $transitions): void {
                foreach ($subscriptions as $candidate) {
                    $changed = DB::transaction(function () use ($candidate, $auditEvents, $transitions): bool {
                        $subscription = Subscription::withoutGlobalScopes()
                            ->whereKey($candidate->id)
                            ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_PAST_DUE])
                            ->whereNotNull('ends_at')
                            ->where('ends_at', '<=', now())
                            ->lockForUpdate()
                            ->first();

                        if (! $subscription) {
                            return false;
                        }

                        $fromStatus = (string) $subscription->status;
                        $scheduledCancellation = (bool) $subscription->cancel_at_period_end;
                        $targetStatus = $scheduledCancellation
                            ? Subscription::STATUS_CANCELED
                            : Subscription::STATUS_EXPIRED;
                        $effectiveAt = $subscription->ends_at->toIso8601String();

                        $transitioned = $transitions->execute(
                            $subscription,
                            [
                                'status' => $targetStatus,
                                'canceled_at' => $scheduledCancellation ? $subscription->ends_at : null,
                            ],
                            $targetStatus,
                            [
                                'source' => 'subscriptions:expire',
                                'effective_at' => $effectiveAt,
                                'scheduled_cancellation' => $scheduledCancellation,
                            ],
                        );

                        if (! $transitioned) {
                            return false;
                        }

                        $tenant = Tenant::query()->findOrFail($subscription->tenant_id);
                        $personalWorkspace = Workspace::withoutGlobalScopes()
                            ->where('tenant_id', $subscription->tenant_id)
                            ->where('type', 'personal')
                            ->firstOrFail();

                        $auditEvents->execute(
                            $tenant,
                            $personalWorkspace,
                            null,
                            $scheduledCancellation ? 'subscription.canceled' : 'subscription.expired',
                            (int) $subscription->getKey(),
                            [
                                'from_status' => $fromStatus,
                                'to_status' => $targetStatus,
                                'effective_at' => $effectiveAt,
                            ],
                        );

                        return true;
                    });

                    if ($changed) {
                        $processed++;
                    }
                }
            });

        $revokedMandates = $vandarBilling->revokeExpiredMandates($chunkSize);

        $this->info("Processed {$processed} ended subscription(s) and revoked {$revokedMandates} Vandar mandate(s).");

        return self::SUCCESS;
    }
}
