<?php

namespace App\Services\PlatformAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class PlatformAdminCapacityMetrics
{
    private const DEFAULT_STORAGE_QUOTAS = [
        'personal' => 209715200,
        'start' => 314572800,
        'growth_3' => 524288000,
        'professional' => 1073741824,
        'business' => 314572800,
        'growth' => 524288000,
        'enterprise' => null,
    ];

    /**
     * Return platform-wide capacity signals from persisted entitlement and
     * storage records. This service is intended only for the platform-admin
     * control plane and never returns tenant names, paths, or file contents.
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $now = now();

        $subscriptionQuery = [
            'active' => 0,
            'cancel_at_period_end' => 0,
            'past_due' => 0,
            'suspended' => 0,
            'canceled' => 0,
            'expired' => 0,
        ];

        if (Schema::hasTable('subscriptions')) {
            $subscriptionRows = DB::table('subscriptions')
                ->select('status')
                ->selectRaw('COUNT(*) AS total')
                ->selectRaw(
                    'SUM(CASE WHEN status = ? AND starts_at <= ? AND (ends_at IS NULL OR ends_at > ?) THEN 1 ELSE 0 END) AS effective_active',
                    ['active', $now, $now],
                )
                ->selectRaw(
                    'SUM(CASE WHEN status = ? AND cancel_at_period_end = 1 AND starts_at <= ? AND (ends_at IS NULL OR ends_at > ?) THEN 1 ELSE 0 END) AS scheduled_cancellation',
                    ['active', $now, $now],
                )
                ->groupBy('status')
                ->get();

            foreach ($subscriptionRows as $row) {
                $status = (string) $row->status;
                if (array_key_exists($status, $subscriptionQuery)) {
                    $subscriptionQuery[$status] = (int) $row->total;
                }
                if ($status === 'active') {
                    $subscriptionQuery['active'] = (int) $row->effective_active;
                    $subscriptionQuery['cancel_at_period_end'] = (int) $row->scheduled_cancellation;
                }
            }
        }

        $activeMemberships = Schema::hasTable('workspace_user')
            ? (int) DB::table('workspace_user')->where('status', 'active')->count()
            : 0;

        return [
            'subscriptions' => $subscriptionQuery,
            'payments' => $this->paymentOverview($now),
            'queue' => $this->queueOverview($now),
            'workspace_memberships' => $activeMemberships,
            'workspace_capacity' => $this->workspaceCapacityOverview($now),
            'storage' => $this->storageOverview($now),
            'growth_retention' => $this->growthRetentionOverview($now),
            'retention_runs' => $this->retentionRunOverview(),
        ];
    }


    /**
     * Aggregate database-backed queue state without reading or returning job
     * payloads, exception bodies, UUIDs, or tenant-specific job metadata.
     *
     * External queue drivers are deliberately reported as unavailable instead
     * of presenting the empty local jobs table as a healthy/empty queue.
     *
     * @return array<string, bool|int|string|null>
     */
    private function queueOverview(mixed $now): array
    {
        $driver = (string) config('queue.default', 'database');
        $databaseConnections = config('database.connections', []);
        $databaseConnections = is_array($databaseConnections) ? $databaseConnections : [];

        $queueConnection = config("queue.connections.{$driver}.connection");
        $queueConnection = is_string($queueConnection) && $queueConnection !== ''
            ? $queueConnection
            : null;
        $resolvedQueueConnection = $queueConnection ?? config('database.default');
        $queueConnectionConfigured = is_string($resolvedQueueConnection)
            && isset($databaseConnections[$resolvedQueueConnection])
            && is_array($databaseConnections[$resolvedQueueConnection]);

        $queueTable = config("queue.connections.{$driver}.table", 'jobs');
        $queueTable = is_string($queueTable) ? $queueTable : '';
        $queueTableIsSafe = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $queueTable) === 1;

        $databaseQueueAvailable = false;
        $pendingJobs = null;
        $pendingOlderThan15Minutes = null;
        $reservedJobs = null;
        $delayedJobs = null;

        if ($driver === 'database' && $queueTableIsSafe && $queueConnectionConfigured) {
            try {
                $queueSchema = Schema::connection($queueConnection);
                $queueDatabase = DB::connection($queueConnection);
                $databaseQueueAvailable = $queueSchema->hasTable($queueTable)
                    && $queueSchema->hasColumns($queueTable, ['reserved_at', 'available_at', 'created_at']);

                if ($databaseQueueAvailable) {
                    $nowTimestamp = $now->getTimestamp();
                    $readyJobs = $queueDatabase->table($queueTable)
                        ->whereNull('reserved_at')
                        ->where('available_at', '<=', $nowTimestamp);

                    $pendingJobs = (int) (clone $readyJobs)->count();
                    $pendingOlderThan15Minutes = (int) (clone $readyJobs)
                        ->where('available_at', '<=', $nowTimestamp - 900)
                        ->count();
                    $reservedJobs = (int) $queueDatabase->table($queueTable)
                        ->whereNotNull('reserved_at')
                        ->count();
                    $delayedJobs = (int) $queueDatabase->table($queueTable)
                        ->whereNull('reserved_at')
                        ->where('available_at', '>', $nowTimestamp)
                        ->count();
                }
            } catch (Throwable) {
                $databaseQueueAvailable = false;
                $pendingJobs = null;
                $pendingOlderThan15Minutes = null;
                $reservedJobs = null;
                $delayedJobs = null;
            }
        }

        $failedDriver = (string) config('queue.failed.driver', 'database-uuids');
        $failedConnection = config('queue.failed.database');
        $failedConnection = is_string($failedConnection) && $failedConnection !== ''
            ? $failedConnection
            : null;
        $resolvedFailedConnection = $failedConnection ?? config('database.default');
        $failedConnectionConfigured = is_string($resolvedFailedConnection)
            && isset($databaseConnections[$resolvedFailedConnection])
            && is_array($databaseConnections[$resolvedFailedConnection]);

        $failedTable = config('queue.failed.table', 'failed_jobs');
        $failedTable = is_string($failedTable) ? $failedTable : '';
        $failedTableIsSafe = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $failedTable) === 1;

        $failedJobsAvailable = false;
        $failedJobsTotal = null;
        $failedJobsLast24Hours = null;
        $lastFailedAt = null;

        if ($failedDriver === 'database-uuids' && $failedTableIsSafe && $failedConnectionConfigured) {
            try {
                $failedSchema = Schema::connection($failedConnection);
                $failedDatabase = DB::connection($failedConnection);
                $failedJobsAvailable = $failedSchema->hasTable($failedTable)
                    && $failedSchema->hasColumns($failedTable, ['failed_at']);

                if ($failedJobsAvailable) {
                    $failedJobsTotal = (int) $failedDatabase->table($failedTable)->count();
                    $failedJobsLast24Hours = (int) $failedDatabase->table($failedTable)
                        ->where('failed_at', '>=', $now->copy()->subDay())
                        ->count();
                    $lastFailedAt = $failedDatabase->table($failedTable)->max('failed_at');
                }
            } catch (Throwable) {
                $failedJobsAvailable = false;
                $failedJobsTotal = null;
                $failedJobsLast24Hours = null;
                $lastFailedAt = null;
            }
        }

        return [
            'driver' => $driver,
            'database_queue_available' => $databaseQueueAvailable,
            'pending_jobs' => $pendingJobs,
            'pending_older_than_15m' => $pendingOlderThan15Minutes,
            'reserved_jobs' => $reservedJobs,
            'delayed_jobs' => $delayedJobs,
            'failed_jobs_available' => $failedJobsAvailable,
            'failed_jobs_total' => $failedJobsTotal,
            'failed_last_24h' => $failedJobsLast24Hours,
            'last_failed_at' => $lastFailedAt,
        ];
    }

    /**
     * Return only global payment aggregates for subscription operations.
     * Amounts remain grouped by their original currency; no conversion or
     * tenant/provider identifiers beyond the provider name are exposed.
     *
     * @return array<string, mixed>
     */
    private function paymentOverview(mixed $now): array
    {
        $empty = [
            'pending_older_than_30m' => 0,
            'gateway_unknown_older_than_30m' => 0,
            'vandar_withdrawals_awaiting_reconciliation' => 0,
            'failed_last_30d' => 0,
            'refund_review' => 0,
            'last_paid_at' => null,
            'by_provider_currency_status' => [],
            'unprocessed_webhook_events_older_than_15m' => 0,
            'unprocessed_webhook_events_by_provider' => [],
        ];

        if (! Schema::hasTable('payments')
            || ! Schema::hasColumns('payments', [
                'provider',
                'status',
                'amount',
                'currency',
                'tax_amount',
                'paid_at',
                'created_at',
                'updated_at',
            ])) {
            return $empty;
        }

        $groups = DB::table('payments')
            ->select(['provider', 'currency', 'status'])
            ->selectRaw('COUNT(*) AS payment_count')
            ->selectRaw('COALESCE(SUM(amount), 0) AS total_amount_minor')
            ->selectRaw('COALESCE(SUM(tax_amount), 0) AS total_tax_minor')
            ->selectRaw('MAX(paid_at) AS latest_paid_at')
            ->selectRaw('MAX(created_at) AS latest_created_at')
            ->groupBy('provider', 'currency', 'status')
            ->orderBy('provider')
            ->orderBy('currency')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'provider' => (string) $row->provider,
                'currency' => strtoupper((string) $row->currency),
                'status' => (string) $row->status,
                'payment_count' => (int) $row->payment_count,
                'total_amount_minor' => (string) $row->total_amount_minor,
                'total_tax_minor' => (string) $row->total_tax_minor,
                'latest_paid_at' => $row->latest_paid_at,
                'latest_created_at' => $row->latest_created_at,
            ])
            ->values()
            ->all();

        return [
            'pending_older_than_30m' => (int) DB::table('payments')
                ->where('status', 'pending')
                ->where('created_at', '<=', $now->copy()->subMinutes(30))
                ->count(),
            // A gateway_unknown payment records an ambiguous provider outcome;
            // it is not equivalent to a failed payment or a normal pending checkout.
            'gateway_unknown_older_than_30m' => (int) DB::table('payments')
                ->where('status', 'gateway_unknown')
                ->where('updated_at', '<=', $now->copy()->subMinutes(30))
                ->count(),
            // Vandar callbacks are reconciled from the durable Payment record,
            // not payment_webhook_events. Count only known withdrawal IDs.
            'vandar_withdrawals_awaiting_reconciliation' => Schema::hasColumn('payments', 'provider_withdrawal_id')
                ? (int) DB::table('payments')
                    ->where('provider', 'vandar')
                    ->where(function ($query): void {
                        $query->where(function ($knownWithdrawal): void {
                            $knownWithdrawal->whereNotNull('provider_withdrawal_id')
                                ->whereIn('status', ['pending', 'gateway_unknown']);
                        })->orWhere(function ($pendingCancellation): void {
                            $pendingCancellation->whereIn('status', ['pending', 'gateway_unknown', 'canceled'])
                                ->whereJsonContains('tax_snapshot->vandar_cancel_requested', true);
                        });
                    })
                    ->count()
                : 0,
            'failed_last_30d' => (int) DB::table('payments')
                ->where('status', 'failed')
                ->where('updated_at', '>=', $now->copy()->subDays(30))
                ->count(),
            'refund_review' => (int) DB::table('payments')
                ->whereIn('status', ['refund_pending', 'refund_failed'])
                ->count(),
            'last_paid_at' => DB::table('payments')
                ->where('status', 'paid')
                ->max('paid_at'),
            'by_provider_currency_status' => $groups,
            ...$this->paymentWebhookOverview($now),
        ];
    }

    /**
     * Summarize provider webhook backlog without disclosing event IDs or payloads.
     *
     * @return array<string, mixed>
     */
    private function paymentWebhookOverview(mixed $now): array
    {
        $empty = [
            'unprocessed_webhook_events_older_than_15m' => 0,
            'unprocessed_webhook_events_by_provider' => [],
        ];

        if (! Schema::hasTable('payment_webhook_events')
            || ! Schema::hasColumns('payment_webhook_events', ['provider', 'processed_at', 'created_at'])) {
            return $empty;
        }

        $byProvider = DB::table('payment_webhook_events')
            ->whereNull('processed_at')
            ->select('provider')
            ->selectRaw('COUNT(*) AS event_count')
            ->groupBy('provider')
            ->orderBy('provider')
            ->get()
            ->map(static fn (object $row): array => [
                'provider' => (string) $row->provider,
                'event_count' => (int) $row->event_count,
            ])
            ->values()
            ->all();

        return [
            'unprocessed_webhook_events_older_than_15m' => (int) DB::table('payment_webhook_events')
                ->whereNull('processed_at')
                ->where('created_at', '<=', $now->copy()->subMinutes(15))
                ->count(),
            'unprocessed_webhook_events_by_provider' => $byProvider,
        ];
    }

    /**
     * Aggregate business-workspace usage against the persisted base-plan
     * entitlement. Temporary reward grants are intentionally excluded and
     * the returned values are labelled as a plan baseline, not write ACLs.
     *
     * @return array<string, mixed>
     */
    private function workspaceCapacityOverview(mixed $now): array
    {
        $empty = [
            'basis' => 'base_plan_entitlement',
            'tenants_with_business_workspaces' => 0,
            'tenants_with_multiple_active_subscriptions' => 0,
            'tenants_without_active_subscription' => 0,
            'configured_tenants' => 0,
            'unconfigured_tenants' => 0,
            'tenants_over_quota' => 0,
            'total_business_workspaces' => 0,
            'within_base_plan_capacity' => 0,
            'over_quota_workspaces' => 0,
            'by_plan' => [],
        ];

        if (! Schema::hasTable('tenants')
            || ! Schema::hasTable('workspaces')
            || ! Schema::hasTable('subscriptions')
            || ! Schema::hasTable('plans')
            || ! Schema::hasTable('plan_entitlements')) {
            return $empty;
        }

        // Collapse legacy duplicate active rows before joining workspace usage.
        // Highest persisted ID is a deterministic fallback; duplicates remain
        // visible as a platform integrity signal for operator review.
        $activeSubscriptionCounts = DB::table('subscriptions')
            ->where('status', 'active')
            ->where('starts_at', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', $now);
            })
            ->select('tenant_id')
            ->selectRaw('MAX(id) AS selected_subscription_id')
            ->selectRaw('COUNT(*) AS active_subscription_count')
            ->groupBy('tenant_id');

        $activeSubscriptions = DB::table('subscriptions as subscriptions')
            ->joinSub($activeSubscriptionCounts, 'active_subscription_counts', function ($join): void {
                $join->on('active_subscription_counts.selected_subscription_id', '=', 'subscriptions.id');
            })
            ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->select([
                'subscriptions.id as subscription_id',
                'subscriptions.tenant_id',
                'subscriptions.plan_id',
                'plans.code as plan_code',
                'active_subscription_counts.active_subscription_count',
            ]);

        $workspaceUsage = DB::table('workspaces')
            ->where('type', 'business')
            ->select('tenant_id')
            ->selectRaw('COUNT(*) AS workspace_count')
            ->groupBy('tenant_id');

        $rows = DB::table('tenants as tenants')
            ->leftJoinSub($activeSubscriptions, 'active_subscriptions', 'active_subscriptions.tenant_id', '=', 'tenants.id')
            ->leftJoinSub($workspaceUsage, 'workspace_usage', 'workspace_usage.tenant_id', '=', 'tenants.id')
            ->leftJoin('plan_entitlements as workspace_entitlements', function ($join): void {
                $join->on('workspace_entitlements.plan_id', '=', 'active_subscriptions.plan_id')
                    ->where('workspace_entitlements.feature_key', '=', 'business_workspaces');
            })
            ->select([
                'active_subscriptions.plan_code',
                'active_subscriptions.active_subscription_count',
                'workspace_entitlements.value as entitlement_value',
                'workspace_usage.workspace_count',
            ])
            ->get();

        $totals = $empty;
        $byPlan = [];

        foreach ($rows as $row) {
            if ((int) ($row->active_subscription_count ?? 0) > 1) {
                $totals['tenants_with_multiple_active_subscriptions']++;
            }

            $used = (int) ($row->workspace_count ?? 0);
            if ($used < 1) {
                continue;
            }

            $totals['tenants_with_business_workspaces']++;
            $totals['total_business_workspaces'] += $used;

            if ($row->plan_code === null) {
                $totals['tenants_without_active_subscription']++;
                continue;
            }

            $entitlement = is_array($row->entitlement_value)
                ? $row->entitlement_value
                : json_decode((string) $row->entitlement_value, true);

            if (! is_array($entitlement)) {
                $totals['unconfigured_tenants']++;
                continue;
            }

            $mode = $entitlement['mode'] ?? 'limited';
            $limit = $mode === 'multi' ? null : ($entitlement['limit'] ?? null);

            if ($mode !== 'multi' && (! is_int($limit) || $limit < 0)) {
                $totals['unconfigured_tenants']++;
                continue;
            }

            $totals['configured_tenants']++;
            $withinCapacity = $limit === null ? $used : min($used, $limit);
            $overQuota = $limit === null ? 0 : max(0, $used - $limit);

            $totals['within_base_plan_capacity'] += $withinCapacity;
            $totals['over_quota_workspaces'] += $overQuota;
            if ($overQuota > 0) {
                $totals['tenants_over_quota']++;
            }

            $planCode = (string) $row->plan_code;
            $byPlan[$planCode] ??= [
                'tenants' => 0,
                'workspaces' => 0,
                'within_capacity' => 0,
                'over_quota' => 0,
            ];
            $byPlan[$planCode]['tenants']++;
            $byPlan[$planCode]['workspaces'] += $used;
            $byPlan[$planCode]['within_capacity'] += $withinCapacity;
            $byPlan[$planCode]['over_quota'] += $overQuota;
        }

        ksort($byPlan);
        $totals['by_plan'] = $byPlan;

        return $totals;
    }

    /**
     * @return array<string, int|float|null>
     */
    /**
     * Aggregate Growth retention signals without exposing tenant, visitor,
     * event or media identifiers. Expired media count is date-based only:
     * published references may still prevent deletion.
     *
     * @return array{
     *   as_of:string,
     *   tracking:array{retention_days:int,cutoff_at:string,total_events:int,expired_events:int},
     *   media:array{total_assets:int,expired_by_policy_date:int}
     * }
     */
    private function growthRetentionOverview(mixed $now): array
    {
        $retentionDays = min(
            730,
            max(30, (int) config('growth.tracking.retention_days', 365)),
        );
        $cutoff = $now->copy()->subDays($retentionDays);

        $trackingTotal = 0;
        $trackingExpired = 0;
        if (Schema::hasTable('growth_tracking_events')
            && Schema::hasColumn('growth_tracking_events', 'occurred_at')) {
            $trackingQuery = DB::table('growth_tracking_events');
            $trackingTotal = (int) (clone $trackingQuery)->count();
            $trackingExpired = (int) (clone $trackingQuery)
                ->where('occurred_at', '<', $cutoff)
                ->count();
        }

        $mediaTotal = 0;
        $mediaExpired = 0;
        if (Schema::hasTable('growth_media_assets')
            && Schema::hasColumn('growth_media_assets', 'retention_until')) {
            $mediaQuery = DB::table('growth_media_assets');
            $mediaTotal = (int) (clone $mediaQuery)->count();
            $mediaExpired = (int) (clone $mediaQuery)
                ->whereNotNull('retention_until')
                ->where('retention_until', '<=', $now)
                ->count();
        }

        return [
            'as_of' => $now->toIso8601String(),
            'tracking' => [
                'retention_days' => $retentionDays,
                'cutoff_at' => $cutoff->toIso8601String(),
                'total_events' => $trackingTotal,
                'expired_events' => $trackingExpired,
            ],
            'media' => [
                'total_assets' => $mediaTotal,
                'expired_by_policy_date' => $mediaExpired,
            ],
        ];
    }

    /**
     * Last-run and last-success/failure summaries for the two Growth retention
     * jobs. Only aggregate counts and exception class names are exposed.
     *
     * @return array<string, array<string, mixed>>
     */
    private function retentionRunOverview(): array
    {
        $empty = [
            'last_run_status' => null,
            'last_run_mode' => null,
            'last_run_started_at' => null,
            'last_run_finished_at' => null,
            'last_run_selected_count' => 0,
            'last_run_eligible_count' => 0,
            'last_run_affected_count' => 0,
            'last_run_failure_type' => null,
            'is_stale' => false,
            'last_success_at' => null,
            'last_success_affected_count' => null,
            'last_failure_at' => null,
            'last_failure_type' => null,
        ];

        $result = [
            'tracking' => $empty,
            'media' => $empty,
            'intelligence' => $empty,
        ];

        if (! Schema::hasTable('platform_retention_status')) {
            return $result;
        }

        foreach ([
            'tracking' => 'growth_tracking_events',
            'media' => 'growth_media_assets',
            'intelligence' => 'platform_intelligence_events',
        ] as $key => $jobKey) {
            $row = DB::table('platform_retention_status')
                ->where('job_key', $jobKey)
                ->first([
                    'last_run_status',
                    'last_run_mode',
                    'last_run_started_at',
                    'last_run_finished_at',
                    'last_run_selected_count',
                    'last_run_eligible_count',
                    'last_run_affected_count',
                    'last_run_failure_type',
                    'updated_at',
                    'last_success_at',
                    'last_success_affected_count',
                    'last_failure_at',
                    'last_failure_type',
                ]);

            if ($row === null) {
                continue;
            }

            $result[$key] = [
                'last_run_status' => $row->last_run_status,
                'last_run_mode' => $row->last_run_mode,
                'last_run_started_at' => $row->last_run_started_at,
                'last_run_finished_at' => $row->last_run_finished_at,
                'last_run_selected_count' => (int) $row->last_run_selected_count,
                'last_run_eligible_count' => (int) $row->last_run_eligible_count,
                'last_run_affected_count' => (int) $row->last_run_affected_count,
                'last_run_failure_type' => $row->last_run_failure_type,
                // `updated_at` is refreshed by the worker heartbeat; using the
                // original start time would falsely flag every long-running job.
                'is_stale' => $row->last_run_status === 'running'
                    && ($row->updated_at === null
                        || strtotime((string) $row->updated_at) <= now()->subMinutes(30)->timestamp),
                'last_success_at' => $row->last_success_at,
                'last_success_affected_count' => $row->last_success_affected_count === null
                    ? null
                    : (int) $row->last_success_affected_count,
                'last_failure_at' => $row->last_failure_at,
                'last_failure_type' => $row->last_failure_type,
            ];
        }

        return $result;
    }

    private function storageOverview(mixed $now): array
    {
        $empty = [
            'tenant_count' => Schema::hasTable('tenants') ? (int) DB::table('tenants')->count() : 0,
            'tenants_with_usage' => 0,
            'total_used_bytes' => 0,
            'metered_used_bytes' => 0,
            'configured_quota_bytes' => 0,
            'configured_tenants' => 0,
            'unconfigured_tenants' => 0,
            'over_quota_tenants' => 0,
            'percent_used' => null,
        ];

        if (! Schema::hasTable('tenants')
            || ! Schema::hasTable('subscriptions')
            || ! Schema::hasTable('plans')) {
            return $empty;
        }

        // Storage is aggregated per tenant. Collapse duplicate effective
        // subscriptions before joining quota tables or a tenant would multiply
        // both its used bytes and its configured quota.
        $effectiveSubscriptionIds = DB::table('subscriptions')
            ->where('status', 'active')
            ->where('starts_at', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', $now);
            })
            ->select('tenant_id')
            ->selectRaw('MAX(id) AS selected_subscription_id')
            ->groupBy('tenant_id');

        $activeSubscriptions = DB::table('subscriptions as subscriptions')
            ->joinSub($effectiveSubscriptionIds, 'effective_subscription_ids', function ($join): void {
                $join->on('effective_subscription_ids.selected_subscription_id', '=', 'subscriptions.id');
            })
            ->select([
                'subscriptions.tenant_id',
                'subscriptions.plan_id',
            ]);

        $tenantUsage = DB::table('tenants as tenants')
            ->leftJoinSub($activeSubscriptions, 'active_subscriptions', 'active_subscriptions.tenant_id', '=', 'tenants.id')
            ->leftJoin('plans', 'plans.id', '=', 'active_subscriptions.plan_id');

        $hasPlanQuotas = Schema::hasTable('plan_storage_quotas');
        if ($hasPlanQuotas) {
            $tenantUsage->leftJoin('plan_storage_quotas', 'plan_storage_quotas.plan_id', '=', 'plans.id');
        }

        $hasTenantQuotas = Schema::hasTable('tenant_storage_quotas');
        if ($hasTenantQuotas) {
            $tenantUsage->leftJoin('tenant_storage_quotas', 'tenant_storage_quotas.tenant_id', '=', 'tenants.id');
        }

        $hasStorageFiles = Schema::hasTable('tenant_storage_files');
        if ($hasStorageFiles) {
            $storageByTenant = DB::table('tenant_storage_files')
                ->whereIn('status', ['stored', 'reserved'])
                ->select('tenant_id')
                ->selectRaw('SUM(size_bytes) AS used_bytes')
                ->groupBy('tenant_id');

            $tenantUsage->leftJoinSub($storageByTenant, 'storage_usage', 'storage_usage.tenant_id', '=', 'tenants.id');
            $usedExpression = 'COALESCE(storage_usage.used_bytes, 0)';
        } else {
            $usedExpression = '0';
        }

        $planCodeExpression = "COALESCE(plans.code, 'personal')";
        $planQuotaExpression = $hasPlanQuotas
            ? 'plan_storage_quotas.quota_bytes'
            : 'NULL';
        $tenantQuotaExpression = $hasTenantQuotas
            ? 'tenant_storage_quotas.quota_bytes'
            : 'NULL';

        $fallbackQuotaSql = "CASE {$planCodeExpression}
            WHEN 'personal' THEN ".self::DEFAULT_STORAGE_QUOTAS['personal']."
            WHEN 'start' THEN ".self::DEFAULT_STORAGE_QUOTAS['start']."
            WHEN 'growth_3' THEN ".self::DEFAULT_STORAGE_QUOTAS['growth_3']."
            WHEN 'professional' THEN ".self::DEFAULT_STORAGE_QUOTAS['professional']."
            WHEN 'business' THEN ".self::DEFAULT_STORAGE_QUOTAS['business']."
            WHEN 'growth' THEN ".self::DEFAULT_STORAGE_QUOTAS['growth']."
            ELSE NULL
        END";

        $quotaExpression = "CASE
            WHEN {$planCodeExpression} = 'enterprise' THEN {$tenantQuotaExpression}
            ELSE COALESCE({$planQuotaExpression}, {$fallbackQuotaSql})
        END";

        $tenantUsage
            ->select('tenants.id as tenant_id')
            ->selectRaw("{$usedExpression} AS used_bytes")
            ->selectRaw("{$quotaExpression} AS quota_bytes");

        $summary = DB::query()
            ->fromSub($tenantUsage, 'tenant_capacity')
            ->selectRaw('COUNT(*) AS tenant_count')
            ->selectRaw('SUM(CASE WHEN used_bytes > 0 THEN 1 ELSE 0 END) AS tenants_with_usage')
            ->selectRaw('COALESCE(SUM(used_bytes), 0) AS total_used_bytes')
            ->selectRaw('SUM(CASE WHEN quota_bytes > 0 THEN used_bytes ELSE 0 END) AS metered_used_bytes')
            ->selectRaw('SUM(CASE WHEN quota_bytes > 0 THEN quota_bytes ELSE 0 END) AS configured_quota_bytes')
            ->selectRaw('SUM(CASE WHEN quota_bytes > 0 THEN 1 ELSE 0 END) AS configured_tenants')
            ->selectRaw('SUM(CASE WHEN quota_bytes IS NULL OR quota_bytes < 1 THEN 1 ELSE 0 END) AS unconfigured_tenants')
            ->selectRaw('SUM(CASE WHEN quota_bytes > 0 AND used_bytes > quota_bytes THEN 1 ELSE 0 END) AS over_quota_tenants')
            ->first();

        $meteredUsed = (int) ($summary->metered_used_bytes ?? 0);
        $configuredQuota = (int) ($summary->configured_quota_bytes ?? 0);

        return [
            'tenant_count' => (int) ($summary->tenant_count ?? 0),
            'tenants_with_usage' => (int) ($summary->tenants_with_usage ?? 0),
            'total_used_bytes' => (int) ($summary->total_used_bytes ?? 0),
            'metered_used_bytes' => $meteredUsed,
            'configured_quota_bytes' => $configuredQuota,
            'configured_tenants' => (int) ($summary->configured_tenants ?? 0),
            'unconfigured_tenants' => (int) ($summary->unconfigured_tenants ?? 0),
            'over_quota_tenants' => (int) ($summary->over_quota_tenants ?? 0),
            'percent_used' => $configuredQuota > 0
                ? round(($meteredUsed / $configuredQuota) * 100, 1)
                : null,
        ];
    }
}
