<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Payments\VandarSubscriptionBillingService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire {--chunk=100 : Number of subscriptions to process per batch}';

    protected $description = 'Expire ended subscriptions and apply scheduled period-end cancellations';

    public function handle(
        RecordAuditEvent $auditEvents,
        VandarSubscriptionBillingService $vandarBilling,
    ): int {
        $chunkSize = max(1, min(1000, (int) $this->option('chunk')));
        $processed = 0;
        $now = now();

        DB::table('subscriptions')
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById($chunkSize, function ($subscriptions) use (&$processed, $auditEvents): void {
                foreach ($subscriptions as $candidate) {
                    $changed = DB::transaction(function () use ($candidate, $auditEvents): bool {
                        $subscription = DB::table('subscriptions')
                            ->where('id', $candidate->id)
                            ->where('status', 'active')
                            ->whereNotNull('ends_at')
                            ->where('ends_at', '<=', now())
                            ->lockForUpdate()
                            ->first();

                        if (! $subscription) {
                            return false;
                        }

                        $scheduledCancellation = (bool) $subscription->cancel_at_period_end;
                        $targetStatus = $scheduledCancellation ? 'canceled' : 'expired';
                        $effectiveAt = Carbon::parse($subscription->ends_at)->toIso8601String();
                        $occurredAt = now();

                        DB::table('subscriptions')
                            ->where('id', $subscription->id)
                            ->where('status', 'active')
                            ->update([
                                'status' => $targetStatus,
                                'canceled_at' => $scheduledCancellation ? $subscription->ends_at : null,
                                'updated_at' => $occurredAt,
                            ]);

                        DB::table('subscription_events')->insert([
                            'tenant_id' => $subscription->tenant_id,
                            'subscription_id' => $subscription->id,
                            'event_type' => $targetStatus,
                            'from_plan_id' => $subscription->plan_id,
                            'to_plan_id' => null,
                            'actor_user_id' => null,
                            'metadata' => json_encode([
                                'from_status' => 'active',
                                'to_status' => $targetStatus,
                                'effective_at' => $effectiveAt,
                                'scheduled_cancellation' => $scheduledCancellation,
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            'occurred_at' => $occurredAt,
                            'created_at' => $occurredAt,
                            'updated_at' => $occurredAt,
                        ]);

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
                            (int) $subscription->id,
                            [
                                'from_status' => 'active',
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
