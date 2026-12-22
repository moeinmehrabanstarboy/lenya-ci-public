<?php

namespace App\Services\PlatformAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
            'workspace_memberships' => $activeMemberships,
            'workspace_capacity' => $this->workspaceCapacityOverview($now),
            'storage' => $this->storageOverview($now),
        ];
    }


    /**
     * Aggregate business-workspace usage against each active subscription's
     * persisted base-plan entitlement. Owner-selected read-only workspaces are
     * reported separately. Temporary reward grants are intentionally not
     * folded into this baseline report.
     *
     * @return array<string, mixed>
     */
    private function workspaceCapacityOverview(mixed $now): array
    {
        $empty = [
            'tenants_with_business_workspaces' => 0,
            'tenants_without_active_subscription' => 0,
            'configured_tenants' => 0,
            'unconfigured_tenants' => 0,
            'tenants_over_quota' => 0,
            'total_business_workspaces' => 0,
            'writable_business_workspaces' => 0,
            'read_only_business_workspaces' => 0,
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

        $activeSubscriptions = DB::table('subscriptions as subscriptions')
            ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->where('subscriptions.status', 'active')
            ->where('subscriptions.starts_at', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('subscriptions.ends_at')
                    ->orWhere('subscriptions.ends_at', '>', $now);
            })
            ->select([
                'subscriptions.id as subscription_id',
                'subscriptions.tenant_id',
                'plans.code as plan_code',
            ]);

        $workspaceUsage = DB::table('workspaces')
            ->where('type', 'business')
            ->select('tenant_id')
            ->selectRaw('COUNT(*) AS workspace_count')
            ->groupBy('tenant_id');

        $hasSelections = Schema::hasTable('subscription_workspace_selections');
        $selectionUsage = $hasSelections
            ? DB::table('subscription_workspace_selections')
                ->select(['tenant_id', 'subscription_id'])
                ->selectRaw('COUNT(*) AS selected_count')
                ->selectRaw('SUM(CASE WHEN is_writable = 1 THEN 1 ELSE 0 END) AS writable_count')
                ->groupBy('tenant_id', 'subscription_id')
            : null;

        $query = DB::table('tenants as tenants')
            ->leftJoinSub($activeSubscriptions, 'active_subscriptions', 'active_subscriptions.tenant_id', '=', 'tenants.id')
            ->leftJoinSub($workspaceUsage, 'workspace_usage', 'workspace_usage.tenant_id', '=', 'tenants.id')
            ->leftJoin('plan_entitlements as workspace_entitlements', function ($join): void {
                $join->on('workspace_entitlements.plan_id', '=', 'active_subscriptions.subscription_id')
                    ->where('workspace_entitlements.feature_key', '=', 'business_workspaces');
            });

        // Entitlements reference Plan IDs, not Subscription IDs. Join through
        // the plan relation without depending on driver-specific JSON queries.
        $query = DB::table('tenants as tenants')
            ->leftJoinSub($activeSubscriptions, 'active_subscriptions', 'active_subscriptions.tenant_id', '=', 'tenants.id')
            ->leftJoinSub($workspaceUsage, 'workspace_usage', 'workspace_usage.tenant_id', '=', 'tenants.id')
            ->leftJoin('subscriptions as quota_subscriptions', function ($join): void {
                $join->on('quota_subscriptions.tenant_id', '=', 'tenants.id')
                    ->on('quota_subscriptions.id', '=', 'active_subscriptions.subscription_id');
            })
            ->leftJoin('plan_entitlements as workspace_entitlements', function ($join): void {
                $join->on('workspace_entitlements.plan_id', '=', 'quota_subscriptions.plan_id')
                    ->where('workspace_entitlements.feature_key', '=', 'business_workspaces');
            });

        if ($hasSelections && $selectionUsage !== null) {
            $query->leftJoinSub($selectionUsage, 'selection_usage', function ($join): void {
                $join->on('selection_usage.tenant_id', '=', 'tenants.id')
                    ->on('selection_usage.subscription_id', '=', 'active_subscriptions.subscription_id');
            });
        }

        $rows = $query
            ->select([
                'active_subscriptions.plan_code',
                'workspace_entitlements.value as entitlement_value',
                'workspace_usage.workspace_count',
            ])
            ->when($hasSelections, function ($builder): void {
                $builder->addSelect([
                    'selection_usage.selected_count',
                    'selection_usage.writable_count',
                ]);
            })
            ->get();

        $totals = $empty;
        $byPlan = [];

        foreach ($rows as $row) {
            $used = (int) ($row->workspace_count ?? 0);
            if ($used < 1) {
                continue;
            }

            $totals['tenants_with_business_workspaces']++;
            $totals['total_business_workspaces'] += $used;

            if ($row->plan_code === null) {
                $totals['tenants_without_active_subscription']++;
                $totals['read_only_business_workspaces'] += $used;
                continue;
            }

            $entitlement = is_array($row->entitlement_value)
                ? $row->entitlement_value
                : json_decode((string) $row->entitlement_value, true);

            if (! is_array($entitlement)) {
                $totals['unconfigured_tenants']++;
                $totals['read_only_business_workspaces'] += $used;
                continue;
            }

            $mode = $entitlement['mode'] ?? 'limited';
            $limit = $mode === 'multi' ? null : ($entitlement['limit'] ?? null);

            if ($mode !== 'multi' && (! is_int($limit) || $limit < 0)) {
                $totals['unconfigured_tenants']++;
                $totals['read_only_business_workspaces'] += $used;
                continue;
            }

            $totals['configured_tenants']++;
            $quotaLimit = $limit === null ? $used : $limit;
            $overQuota = $limit === null ? 0 : max(0, $used - $limit);

            $selectedCount = (int) ($row->selected_count ?? 0);
            $writableCount = $hasSelections && $selectedCount > 0
                ? (int) ($row->writable_count ?? 0)
                : min($used, $quotaLimit);
            $writableCount = max(0, min($used, $writableCount));
            $readOnlyCount = $used - $writableCount;

            $totals['writable_business_workspaces'] += $writableCount;
            $totals['read_only_business_workspaces'] += $readOnlyCount;
            $totals['over_quota_workspaces'] += $overQuota;
            if ($overQuota > 0) {
                $totals['tenants_over_quota']++;
            }

            $planCode = (string) $row->plan_code;
            $byPlan[$planCode] ??= [
                'tenants' => 0,
                'workspaces' => 0,
                'writable' => 0,
                'read_only' => 0,
                'over_quota' => 0,
            ];
            $byPlan[$planCode]['tenants']++;
            $byPlan[$planCode]['workspaces'] += $used;
            $byPlan[$planCode]['writable'] += $writableCount;
            $byPlan[$planCode]['read_only'] += $readOnlyCount;
            $byPlan[$planCode]['over_quota'] += $overQuota;
        }

        ksort($byPlan);
        $totals['by_plan'] = $byPlan;

        return $totals;
    }

    /**
     * @return array<string, int|float|null>
     */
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

        $activeSubscriptions = DB::table('subscriptions as subscriptions')
            ->where('subscriptions.status', 'active')
            ->where('subscriptions.starts_at', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('subscriptions.ends_at')
                    ->orWhere('subscriptions.ends_at', '>', $now);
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
