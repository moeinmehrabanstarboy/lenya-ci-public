<?php

namespace App\Services\PlatformIntelligence;

use App\Support\PlatformIntelligence\PlatformFeatureCatalog;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PlatformIntelligenceMetrics
{
    public function overview(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $events = $this->eventSummary($from, $to);

        return [
            'status' => $events['events'] > 0 ? 'available' : 'insufficient_data',
            'summary' => [
                'users' => DB::table('users')->whereNull('disabled_at')->count(),
                'tenants' => DB::table('tenants')->count(),
                'workspaces' => DB::table('workspaces')->whereNull('archived_at')->count(),
                'subscriptions' => DB::table('subscriptions')->count(),
                'tracked_events' => $events['events'],
                'active_users' => $events['active_users'],
            ],
            'trend' => $this->dailyTrend($from, $to),
            'modules' => $this->moduleBreakdown($from, $to),
            'feature_usage' => $this->featureBreakdown($from, $to),
            'recent_activity' => $this->recentActivity($from, $to),
            'subscription_statuses' => $this->subscriptionStatuses(),
            'event_data_status' => $events['events'] > 0 ? 'available' : 'insufficient_data',
        ];
    }

    public function behavior(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $summary = $this->eventSummary($from, $to);

        return [
            'status' => $summary['events'] > 0 ? 'available' : 'insufficient_data',
            'summary' => $summary,
            'event_breakdown' => $this->consentedEvents()
                ->whereBetween('occurred_at', [$from, $to])
                ->select('event_name')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('event_name')
                ->orderByDesc('total')
                ->get()
                ->map(fn (object $row): array => [
                    'event_name' => (string) $row->event_name,
                    'total' => (int) $row->total,
                ])->all(),
            'modules' => $this->moduleBreakdown($from, $to),
            'feature_usage' => $this->featureBreakdown($from, $to),
            'trend' => $this->dailyTrend($from, $to),
            'recent_activity' => $this->recentActivity($from, $to),
        ];
    }

    public function customers(
        ?string $search = null,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null,
        string $cohort = 'all',
    ): array {
        $to ??= CarbonImmutable::now()->endOfDay();
        $from ??= $to->subDays(29)->startOfDay();

        if (! in_array($cohort, ['all', 'new', 'active', 'consented'], true)) {
            $cohort = 'all';
        }

        // Activity is always measured from consented events in the selected window.
        $activity = $this->consentedEvents()
            ->whereBetween('occurred_at', [$from, $to])
            ->select('user_id')
            ->selectRaw('COUNT(*) as event_count, MAX(occurred_at) as last_active_at')
            ->whereNotNull('user_id')
            ->groupBy('user_id');

        $tenantMemberships = DB::table('tenant_user')
            ->where('status', 'active')
            ->select('user_id')
            ->selectRaw('COUNT(DISTINCT tenant_id) as tenant_count')
            ->groupBy('user_id');

        $workspaceMemberships = DB::table('workspace_user')
            ->where('status', 'active')
            ->select('user_id')
            ->selectRaw('COUNT(DISTINCT workspace_id) as workspace_count')
            ->groupBy('user_id');

        $enabledUsers = DB::table('users')->whereNull('disabled_at');
        $totalUsers = (clone $enabledUsers)->count();
        $newUsers = (clone $enabledUsers)
            ->whereBetween('created_at', [$from, $to])
            ->count();
        $consentedUsers = (clone $enabledUsers)
            ->whereNotNull('intelligence_analytics_consent_at')
            ->count();

        $activeUsers = $this->consentedEvents()
            ->whereBetween('occurred_at', [$from, $to])
            ->whereNotNull('user_id')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('users as enabled_users')
                    ->whereColumn('enabled_users.id', 'platform_intelligence_events.user_id')
                    ->whereNull('enabled_users.disabled_at');
            })
            ->distinct()
            ->count('user_id');

        $query = DB::table('users')
            ->leftJoinSub($activity, 'activity', 'activity.user_id', '=', 'users.id')
            ->leftJoinSub($tenantMemberships, 'tenant_stats', 'tenant_stats.user_id', '=', 'users.id')
            ->leftJoinSub($workspaceMemberships, 'workspace_stats', 'workspace_stats.user_id', '=', 'users.id')
            ->whereNull('users.disabled_at')
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.created_at',
                'activity.last_active_at',
            ])
            ->selectRaw('COALESCE(activity.event_count, 0) as event_count')
            ->selectRaw('COALESCE(tenant_stats.tenant_count, 0) as tenant_count')
            ->selectRaw('COALESCE(workspace_stats.workspace_count, 0) as workspace_count');

        match ($cohort) {
            'new' => $query->whereBetween('users.created_at', [$from, $to]),
            'active' => $query->whereNotNull('activity.last_active_at'),
            'consented' => $query->whereNotNull('users.intelligence_analytics_consent_at'),
            default => null,
        };

        if ($search !== null && trim($search) !== '') {
            $needle = '%'.trim($search).'%';
            $query->where(function ($builder) use ($needle): void {
                $builder->where('users.name', 'like', $needle)
                    ->orWhere('users.email', 'like', $needle);
            });
        }

        $filteredUsers = (clone $query)->count('users.id');
        $customers = $query
            ->orderByDesc('activity.last_active_at')
            ->orderByDesc('users.created_at')
            ->limit(50)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'email_hint' => $this->maskEmail((string) $row->email),
                'created_at' => $row->created_at,
                'last_active_at' => $row->last_active_at,
                'event_count' => (int) $row->event_count,
                'tenant_count' => (int) $row->tenant_count,
                'workspace_count' => (int) $row->workspace_count,
            ])->all();

        return [
            'status' => 'available',
            'summary' => [
                'users' => $totalUsers,
                'tracked_users' => $activeUsers,
            ],
            'cohort_trend' => $this->dailyCohortTrend($from, $to),
            'plan_breakdown' => $this->activePlanBreakdown($to),
            'workspace_profile_breakdown' => $this->consentedWorkspaceProfileBreakdown(),
            'cohort_counts' => [
                'all' => $totalUsers,
                'new' => $newUsers,
                'active' => $activeUsers,
                'consented' => $consentedUsers,
            ],
            'selected_cohort' => $cohort,
            'filtered_users' => $filteredUsers,
            'activity_status' => $activeUsers > 0 ? 'available' : 'insufficient_data',
            'customers' => $customers,
            'limit' => 50,
            'measurement_note' => 'Cohorts overlap. Active users are counted only from consented events in the selected date range; no observed event is not evidence of non-use.',
        ];
    }

    /**
     * Active subscription distribution as of the selected report end date.
     *
     * @return list<array{plan_code: string, tenants: int}>
     */
    private function activePlanBreakdown(CarbonImmutable $asOf): array
    {
        return DB::table('subscriptions as active_subscriptions')
            ->join('plans as subscribed_plans', 'subscribed_plans.id', '=', 'active_subscriptions.plan_id')
            ->where('active_subscriptions.status', 'active')
            ->where('active_subscriptions.starts_at', '<=', $asOf)
            ->where(function ($query) use ($asOf): void {
                $query->whereNull('active_subscriptions.ends_at')
                    ->orWhere('active_subscriptions.ends_at', '>', $asOf);
            })
            ->select('subscribed_plans.code as plan_code')
            ->selectRaw('COUNT(DISTINCT active_subscriptions.tenant_id) as tenant_count')
            ->groupBy('subscribed_plans.code')
            ->orderByDesc('tenant_count')
            ->orderBy('subscribed_plans.code')
            ->get()
            ->map(fn (object $row): array => [
                'plan_code' => (string) $row->plan_code,
                'tenants' => (int) $row->tenant_count,
            ])
            ->all();
    }

    /**
     * Current business workspace profiles with active, analytics-consenting members.
     * Workspace identity and member identity are intentionally omitted.
     *
     * @return list<array{profile_id: string, workspaces: int, consenting_members: int}>
     */
    private function consentedWorkspaceProfileBreakdown(): array
    {
        return DB::table('workspaces')
            ->join('workspace_user as workspace_memberships', function ($join): void {
                $join->on('workspace_memberships.workspace_id', '=', 'workspaces.id')
                    ->on('workspace_memberships.tenant_id', '=', 'workspaces.tenant_id')
                    ->where('workspace_memberships.status', 'active');
            })
            ->join('tenant_user as tenant_memberships', function ($join): void {
                $join->on('tenant_memberships.tenant_id', '=', 'workspaces.tenant_id')
                    ->on('tenant_memberships.user_id', '=', 'workspace_memberships.user_id')
                    ->where('tenant_memberships.status', 'active');
            })
            ->join('users as consenting_users', function ($join): void {
                $join->on('consenting_users.id', '=', 'workspace_memberships.user_id')
                    ->whereNotNull('consenting_users.intelligence_analytics_consent_at')
                    ->whereNull('consenting_users.disabled_at');
            })
            ->where('workspaces.type', 'business')
            ->whereNull('workspaces.archived_at')
            ->whereNotNull('workspaces.workspace_profile')
            ->select('workspaces.workspace_profile as profile_id')
            ->selectRaw(
                'COUNT(DISTINCT workspaces.id) as workspace_count, COUNT(DISTINCT consenting_users.id) as consenting_member_count'
            )
            ->groupBy('workspaces.workspace_profile')
            ->orderByDesc('workspace_count')
            ->orderBy('workspaces.workspace_profile')
            ->get()
            ->map(fn (object $row): array => [
                'profile_id' => (string) $row->profile_id,
                'workspaces' => (int) $row->workspace_count,
                'consenting_members' => (int) $row->consenting_member_count,
            ])
            ->all();
    }

    public function products(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $modules = $this->moduleBreakdown($from, $to);
        $features = $this->featureBreakdown($from, $to);

        return [
            'status' => $modules === [] && $features === [] ? 'insufficient_data' : 'available',
            'modules' => $modules,
            'feature_usage' => $features,
            'tracked_events' => $this->consentedEvents()
                ->whereBetween('occurred_at', [$from, $to])
                ->count(),
            'measurement_note' => 'بازدید ماژول‌ها و استفاده از قابلیت‌های ساختاریافته جداگانه شمرده می‌شوند. تکمیل گردش‌کار هنوز به همه ماژول‌ها متصل نشده است.',
        ];
    }

    public function health(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $windowFrom = $to->subDays(29)->startOfDay();

        $activity = $this->consentedEvents()
            ->whereBetween('occurred_at', [$windowFrom, $to])
            ->whereNotNull('user_id')
            ->select('user_id')
            ->selectRaw('COUNT(*) as tracked_events')
            ->selectRaw("SUM(CASE WHEN event_name = 'feature.used' THEN 1 ELSE 0 END) as feature_uses")
            ->selectRaw('MAX(occurred_at) as last_active_at')
            ->groupBy('user_id');

        $activeSubscriptions = DB::table('tenant_user as memberships')
            ->join('subscriptions', 'subscriptions.tenant_id', '=', 'memberships.tenant_id')
            ->where('memberships.status', 'active')
            ->where('subscriptions.status', 'active')
            ->where('subscriptions.starts_at', '<=', $to)
            ->where(function ($query) use ($to): void {
                $query->whereNull('subscriptions.ends_at')
                    ->orWhere('subscriptions.ends_at', '>', $to);
            })
            ->select('memberships.user_id')
            ->selectRaw('COUNT(DISTINCT subscriptions.id) as active_subscriptions')
            ->groupBy('memberships.user_id');

        $activeWorkspaces = DB::table('workspace_user')
            ->where('status', 'active')
            ->select('user_id')
            ->selectRaw('COUNT(DISTINCT workspace_id) as active_workspaces')
            ->groupBy('user_id');

        $rows = DB::table('users')
            ->leftJoinSub($activity, 'activity', 'activity.user_id', '=', 'users.id')
            ->leftJoinSub($activeSubscriptions, 'subscription_stats', 'subscription_stats.user_id', '=', 'users.id')
            ->leftJoinSub($activeWorkspaces, 'workspace_stats', 'workspace_stats.user_id', '=', 'users.id')
            ->whereNull('users.disabled_at')
            ->whereNotNull('users.intelligence_analytics_consent_at')
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.created_at',
                'activity.last_active_at',
            ])
            ->selectRaw('COALESCE(activity.tracked_events, 0) as tracked_events')
            ->selectRaw('COALESCE(activity.feature_uses, 0) as feature_uses')
            ->selectRaw('COALESCE(subscription_stats.active_subscriptions, 0) as active_subscriptions')
            ->selectRaw('COALESCE(workspace_stats.active_workspaces, 0) as active_workspaces')
            ->orderByDesc('activity.last_active_at')
            ->orderByDesc('users.created_at')
            ->limit(100)
            ->get();

        $customers = $rows->map(function (object $row) use ($to): array {
            $activityDays = $row->last_active_at === null
                ? null
                : CarbonImmutable::parse((string) $row->last_active_at)->diffInDays($to);
            $activityScore = $activityDays === null
                ? 0
                : ($activityDays <= 7 ? 30 : ($activityDays <= 30 ? 20 : 0));
            $featureScore = (int) $row->feature_uses > 0 ? 20 : 0;
            $subscriptionScore = (int) $row->active_subscriptions > 0 ? 25 : 0;
            $workspaceScore = (int) $row->active_workspaces > 0 ? 25 : 0;
            $score = $activityScore + $featureScore + $subscriptionScore + $workspaceScore;
            $healthStatus = $score >= 75 ? 'healthy' : ($score >= 45 ? 'watch' : 'at_risk');

            return [
                'name' => (string) $row->name,
                'email_hint' => $this->maskEmail((string) $row->email),
                'score' => $score,
                'status' => $healthStatus,
                'last_active_at' => $row->last_active_at,
                'activity_days_ago' => $activityDays,
                'tracked_events_30d' => (int) $row->tracked_events,
                'feature_uses_30d' => (int) $row->feature_uses,
                'active_subscriptions' => (int) $row->active_subscriptions,
                'active_workspaces' => (int) $row->active_workspaces,
            ];
        })->all();

        $summary = [
            'measured_users' => count($customers),
            'healthy' => count(array_filter($customers, static fn (array $customer): bool => $customer['status'] === 'healthy')),
            'watch' => count(array_filter($customers, static fn (array $customer): bool => $customer['status'] === 'watch')),
            'at_risk' => count(array_filter($customers, static fn (array $customer): bool => $customer['status'] === 'at_risk')),
        ];

        return [
            'status' => $summary['measured_users'] > 0 ? 'available' : 'insufficient_data',
            'summary' => $summary,
            'health_customers' => $customers,
            'measurement_note' => 'امتیاز یک شاخص عملیاتی و شفاف از تازگی فعالیت، استفاده از قابلیت، اشتراک فعال و فضای کاری فعال است؛ پیش‌بینی قطعی ریزش یا ارزیابی فردی نیست. فقط حساب‌های دارای رضایت تحلیلی وارد محاسبه می‌شوند. فهرست حداکثر ۱۰۰ حساب آخر را نشان می‌دهد.',
        ];
    }

    public function needs(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $modules = $this->moduleBreakdown($from, $to);
        $features = $this->featureBreakdown($from, $to);

        $repeatedFeatures = array_values(array_filter(
            $features,
            static fn (array $feature): bool => $feature['users'] >= 2,
        ));

        $interestModules = array_values(array_filter(
            $modules,
            static fn (array $module): bool => $module['users'] >= 2,
        ));

        $reportedNeeds = DB::table('platform_product_feedback')
            ->whereBetween('submitted_at', [$from, $to])
            ->where('category', 'missing_feature')
            ->select('module', 'feature_key')
            ->selectRaw('COUNT(*) as reports, COUNT(DISTINCT user_id) as users')
            ->groupBy('module', 'feature_key')
            ->orderByDesc('reports')
            ->orderBy('module')
            ->limit(20)
            ->get()
            ->map(fn (object $row): array => [
                'module' => $row->module,
                'feature_key' => $row->feature_key,
                'reports' => (int) $row->reports,
                'users' => (int) $row->users,
            ])->all();

        $hasSignals = $modules !== [] || $features !== [] || $reportedNeeds !== [];

        return [
            'status' => $hasSignals ? 'available' : 'insufficient_data',
            'summary' => [
                'observed_modules' => count($interestModules),
                'repeated_feature_signals' => count($repeatedFeatures),
            ],
            'observed_modules' => $interestModules,
            'repeated_features' => $repeatedFeatures,
            'reported_needs' => $reportedNeeds,
            'measurement_note' => 'الگوهای تکرارشونده استفاده فقط سیگنال احتمالی نیاز هستند؛ درخواست قابلیت در ستون جداگانه فقط پس از انتخاب صریح کاربر در فرم بازخورد گزارش می‌شود. داده رفتاری فقط از حساب‌های دارای رضایت تحلیل می‌آید.',
        ];
    }

    public function opportunities(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $moduleViews = $this->consentedEvents()
            ->whereBetween('occurred_at', [$from, $to])
            ->where('event_name', 'module.viewed')
            ->whereNotNull('workspace_id')
            ->select('workspace_id', 'module')
            ->selectRaw('COUNT(*) as views')
            ->groupBy('workspace_id', 'module')
            ->get()
            ->groupBy('workspace_id');

        $workspaceRows = DB::table('workspaces as workspaces')
            ->join('workspace_user as workspace_memberships', function ($join): void {
                $join->on('workspace_memberships.workspace_id', '=', 'workspaces.id')
                    ->on('workspace_memberships.tenant_id', '=', 'workspaces.tenant_id')
                    ->where('workspace_memberships.status', '=', 'active');
            })
            ->join('tenant_user as tenant_memberships', function ($join): void {
                $join->on('tenant_memberships.tenant_id', '=', 'workspaces.tenant_id')
                    ->on('tenant_memberships.user_id', '=', 'workspace_memberships.user_id')
                    ->where('tenant_memberships.status', '=', 'active');
            })
            ->join('users as consenting_users', function ($join): void {
                $join->on('consenting_users.id', '=', 'workspace_memberships.user_id')
                    ->whereNotNull('consenting_users.intelligence_analytics_consent_at');
            })
            ->join('subscriptions as subscriptions', function ($join) use ($to): void {
                $join->on('subscriptions.tenant_id', '=', 'workspaces.tenant_id')
                    ->where('subscriptions.status', '=', 'active')
                    ->where('subscriptions.starts_at', '<=', $to)
                    ->where(function ($query) use ($to): void {
                        $query->whereNull('subscriptions.ends_at')
                            ->orWhere('subscriptions.ends_at', '>', $to);
                    });
            })
            ->join('plan_entitlements as entitlements', function ($join): void {
                $join->on('entitlements.plan_id', '=', 'subscriptions.plan_id')
                    ->where('entitlements.feature_key', '=', 'workspace_modules');
            })
            ->leftJoin('organizations as organizations', function ($join): void {
                $join->on('organizations.workspace_id', '=', 'workspaces.id')
                    ->on('organizations.tenant_id', '=', 'workspaces.tenant_id');
            })
            ->where('workspaces.type', 'business')
            ->whereNull('workspaces.archived_at')
            ->select([
                'workspaces.id as workspace_id',
                'workspaces.name as workspace_name',
                'workspaces.workspace_profile',
                'organizations.business_type',
                'entitlements.value as entitlement_value',
                'consenting_users.id as consenting_user_id',
            ])
            ->get();

        $moduleLabels = collect(WorkspaceProfileCatalog::moduleOptions())
            ->mapWithKeys(static fn (array $module): array => [$module['key'] => $module['label']]);
        $opportunities = [];

        foreach ($workspaceRows->groupBy('workspace_id') as $workspaceId => $memberships) {
            $first = $memberships->first();
            $profile = $first->workspace_profile !== null
                ? WorkspaceProfileCatalog::find((string) $first->workspace_profile)
                : null;

            if ($profile === null && $first->business_type !== null) {
                $profile = WorkspaceProfileCatalog::find(
                    WorkspaceProfileCatalog::profileForBusinessType((string) $first->business_type),
                );
            }

            $entitlementValue = is_array($first->entitlement_value)
                ? $first->entitlement_value
                : json_decode((string) $first->entitlement_value, true);
            $licensedModules = is_array($entitlementValue)
                && is_array($entitlementValue['modules'] ?? null)
                ? array_values(array_intersect(WorkspaceProfileCatalog::moduleIds(), $entitlementValue['modules']))
                : [];

            $profileModules = is_array($profile) ? ($profile['modules'] ?? []) : [];
            $eligibleModules = array_values(array_intersect($profileModules, $licensedModules));
            $eligibleModules = array_values(array_intersect($eligibleModules, WorkspaceProfileCatalog::moduleIds()));

            $viewedModules = ($moduleViews->get($workspaceId) ?? collect())
                ->pluck('module')
                ->map(static fn ($module): string => (string) $module)
                ->all();
            $unusedModules = array_values(array_diff($eligibleModules, $viewedModules));

            if ($unusedModules === []) {
                continue;
            }

            $opportunities[] = [
                'workspace_id' => (int) $workspaceId,
                'workspace_name' => (string) $first->workspace_name,
                'profile_name' => $profile['name'] ?? 'پروفایل ثبت‌نشده',
                'eligible_members' => $memberships->pluck('consenting_user_id')->unique()->count(),
                'unused_licensed_modules' => array_map(
                    static fn (string $key): string => (string) $moduleLabels->get($key, $key),
                    $unusedModules,
                ),
                'unused_module_count' => count($unusedModules),
            ];
        }

        usort($opportunities, static fn (array $a, array $b): int => $b['unused_module_count'] <=> $a['unused_module_count']);

        return [
            'status' => $workspaceRows->isEmpty() ? 'insufficient_data' : 'available',
            'summary' => [
                'eligible_workspaces' => $workspaceRows->pluck('workspace_id')->unique()->count(),
                'workspaces_with_unused_licensed_modules' => count($opportunities),
                'unused_module_slots' => array_sum(array_column($opportunities, 'unused_module_count')),
            ],
            'opportunities' => array_slice($opportunities, 0, 50),
            'measurement_note' => 'این موارد فقط ماژول‌های مجاز در پروفایل و پلن هستند که در بازه انتخابی بازدید ثبت‌شده ندارند؛ فرصت فروش یا نیاز قطعی مشتری محسوب نمی‌شوند. عضویت و رضایت حداقل یک عضو باید فعال باشد.',
        ];
    }

    public function personalization(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $modules = $this->moduleBreakdown($from, $to);
        $features = $this->featureBreakdown($from, $to);

        return [
            'status' => $modules === [] && $features === [] ? 'insufficient_data' : 'available',
            'module_interests' => $modules,
            'feature_interests' => $features,
            'measurement_note' => 'این خروجی فقط گرایش‌های تجمیعی استفاده در میان حساب‌های دارای رضایت را نشان می‌دهد. هنوز برای هیچ کاربری محتوای خودکار، قیمت یا پیشنهاد تجاری تغییر نمی‌کند.',
        ];
    }

    public function growth(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $statuses = $this->subscriptionStatuses();
        $subscriptionEvents = DB::table('subscription_events')
            ->whereBetween('occurred_at', [$from, $to])
            ->select('event_type')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('event_type')
            ->orderByDesc('total')
            ->get()
            ->map(fn (object $row): array => [
                'event_type' => (string) $row->event_type,
                'total' => (int) $row->total,
            ])->all();

        $paymentStatuses = DB::table('payments')
            ->whereBetween('created_at', [$from, $to])
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(fn (object $row): array => [
                'status' => (string) $row->status,
                'total' => (int) $row->total,
            ])->all();

        $pricingVisits = DB::table('growth_tracking_events')
            ->whereBetween('occurred_at', [$from, $to])
            ->where('event_name', 'page_view')
            ->where('page_path', 'like', '%pricing%');

        $pricingViews = (clone $pricingVisits)->count();
        $pricingVisitors = (clone $pricingVisits)
            ->whereNotNull('visitor_key')
            ->distinct()
            ->count('visitor_key');

        $publicFunnel = DB::table('growth_tracking_events')
            ->whereBetween('occurred_at', [$from, $to])
            ->select('event_name')
            ->selectRaw('COUNT(*) as event_count')
            ->selectRaw('COUNT(DISTINCT visitor_key) as unique_visitors')
            ->groupBy('event_name')
            ->orderByDesc('event_count')
            ->orderBy('event_name')
            ->get()
            ->map(fn (object $row): array => [
                'event_name' => (string) $row->event_name,
                'event_count' => (int) $row->event_count,
                'unique_visitors' => (int) $row->unique_visitors,
            ])->all();

        $conversionTypes = DB::table('growth_conversions')
            ->whereBetween('converted_at', [$from, $to])
            ->select('conversion_type')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('conversion_type')
            ->orderByDesc('total')
            ->get()
            ->map(fn (object $row): array => [
                'conversion_type' => (string) $row->conversion_type,
                'total' => (int) $row->total,
            ])->all();

        $leadPipeline = DB::table('growth_leads')
            ->whereBetween('created_at', [$from, $to])
            ->select('stage', 'status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('stage', 'status')
            ->orderBy('stage')
            ->orderBy('status')
            ->get()
            ->map(fn (object $row): array => [
                'stage' => (string) $row->stage,
                'status' => (string) $row->status,
                'total' => (int) $row->total,
            ])->all();

        $paymentCount = array_sum(array_column($paymentStatuses, 'total'));
        $eventCount = array_sum(array_column($subscriptionEvents, 'total'));
        $totalSubscriptions = array_sum(array_column($statuses, 'total'));
        $leadCount = array_sum(array_column($leadPipeline, 'total'));
        $conversionCount = array_sum(array_column($conversionTypes, 'total'));

        return [
            'status' => $totalSubscriptions + $paymentCount + $eventCount + $pricingViews
                + $leadCount + $conversionCount > 0
                ? 'available'
                : 'insufficient_data',
            'summary' => [
                'subscriptions' => $totalSubscriptions,
                'plans' => DB::table('plans')->count(),
                'pricing_views' => $pricingViews,
                'pricing_visitors' => $pricingVisitors,
                'payments' => $paymentCount,
                'subscription_events' => $eventCount,
                'leads' => $leadCount,
                'conversions' => $conversionCount,
            ],
            'subscription_statuses' => $statuses,
            'subscription_events' => $subscriptionEvents,
            'payment_statuses' => $paymentStatuses,
            'public_funnel' => $publicFunnel,
            'conversion_types' => $conversionTypes,
            'lead_pipeline' => $leadPipeline,
            'measurement_note' => 'بازدیدها، سرنخ‌ها، تبدیل‌ها، پرداخت‌ها و تاریخچه اشتراک از منابع واقعی و جداگانه خوانده می‌شوند. مراحل قیف به‌صورت شمارش مستقل گزارش می‌شوند؛ تا زمان اتصال شناسه انتساب مشترک، نرخ تبدیل کل قیف محاسبه نمی‌شود.',
        ];
    }

    public function feedback(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $base = DB::table('platform_product_feedback')
            ->whereBetween('submitted_at', [$from, $to]);

        $summary = (clone $base)
            ->selectRaw('COUNT(*) as total_feedback')
            ->selectRaw('COUNT(DISTINCT user_id) as unique_users')
            ->selectRaw('AVG(rating) as average_rating')
            ->first();

        $categories = (clone $base)
            ->select('category')
            ->selectRaw('COUNT(*) as total, AVG(rating) as average_rating')
            ->groupBy('category')
            ->orderByDesc('total')
            ->orderBy('category')
            ->get()
            ->map(fn (object $row): array => [
                'category' => (string) $row->category,
                'total' => (int) $row->total,
                'average_rating' => round((float) $row->average_rating, 2),
            ])->all();

        $modules = (clone $base)
            ->whereNotNull('module')
            ->select('module')
            ->selectRaw('COUNT(*) as total, AVG(rating) as average_rating')
            ->groupBy('module')
            ->orderByDesc('total')
            ->limit(15)
            ->get()
            ->map(fn (object $row): array => [
                'module' => (string) $row->module,
                'total' => (int) $row->total,
                'average_rating' => round((float) $row->average_rating, 2),
            ])->all();

        $recent = (clone $base)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get(['rating', 'category', 'module', 'feature_key', 'submitted_at'])
            ->map(fn (object $row): array => [
                'rating' => (int) $row->rating,
                'category' => (string) $row->category,
                'module' => $row->module,
                'feature_key' => $row->feature_key,
                'submitted_at' => (string) $row->submitted_at,
            ])->all();

        $total = (int) ($summary->total_feedback ?? 0);

        return [
            'status' => $total > 0 ? 'available' : 'insufficient_data',
            'summary' => [
                'total_feedback' => $total,
                'unique_users' => (int) ($summary->unique_users ?? 0),
                'average_rating' => $total > 0 ? round((float) $summary->average_rating, 2) : null,
            ],
            'categories' => $categories,
            'modules' => $modules,
            'recent_feedback' => $recent,
            'measurement_note' => 'بازخوردها فقط پس از ارسال آگاهانه کاربر ثبت می‌شوند. فرم محتوای آزاد یا اطلاعات تماس نمی‌گیرد؛ گزارش فقط انتخاب‌های ساختاریافته را نمایش می‌دهد و نام یا شناسه ارسال‌کننده را افشا نمی‌کند.',
        ];
    }

    public function experiments(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $experiments = DB::table('growth_experiments')
            ->where('created_at', '<=', $to)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get([
                'id',
                'name',
                'goal_event',
                'status',
                'traffic_allocation',
                'created_at',
            ]);

        $results = $experiments->map(function (object $experiment) use ($from, $to): array {
            $variants = DB::table('growth_experiment_variants')
                ->where('experiment_id', $experiment->id)
                ->orderBy('id')
                ->get([
                    'id',
                    'variant_key',
                    'name',
                    'allocation_basis_points',
                ])
                ->map(function (object $variant) use ($experiment, $from, $to): array {
                    $assignments = DB::table('growth_experiment_assignments as assignments')
                        ->where('assignments.experiment_id', $experiment->id)
                        ->where('assignments.variant_id', $variant->id)
                        ->whereBetween('assignments.assigned_at', [$from, $to]);

                    $assigned = (clone $assignments)
                        ->distinct()
                        ->count('assignments.visitor_key');

                    $conversions = DB::table('growth_experiment_assignments as assignments')
                        ->join('growth_tracking_events as events', function ($join) use ($experiment): void {
                            $join->on('events.visitor_key', '=', 'assignments.visitor_key')
                                ->where('events.event_name', '=', $experiment->goal_event)
                                ->whereColumn('events.occurred_at', '>=', 'assignments.assigned_at');
                        })
                        ->where('assignments.experiment_id', $experiment->id)
                        ->where('assignments.variant_id', $variant->id)
                        ->whereBetween('assignments.assigned_at', [$from, $to])
                        ->where('events.occurred_at', '<=', $to)
                        ->distinct()
                        ->count('assignments.visitor_key');

                    $assigned = (int) $assigned;
                    $conversions = min($assigned, (int) $conversions);
                    $rate = $assigned > 0
                        ? round(($conversions / $assigned) * 100, 2)
                        : null;

                    return [
                        'key' => (string) $variant->variant_key,
                        'name' => (string) $variant->name,
                        'allocation_basis_points' => (int) $variant->allocation_basis_points,
                        'assigned' => $assigned,
                        'conversions' => $conversions,
                        'conversion_rate' => $rate,
                        'confidence_interval_95' => $this->wilsonInterval95($assigned, $conversions),
                        'sample_size_status' => $assigned < 100 ? 'insufficient' : 'directional',
                        'minimum_sample_target' => 100,
                    ];
                })->all();

            return [
                'id' => (int) $experiment->id,
                'name' => (string) $experiment->name,
                'goal_event' => (string) $experiment->goal_event,
                'status' => (string) $experiment->status,
                'traffic_allocation' => (int) $experiment->traffic_allocation,
                'created_at' => (string) $experiment->created_at,
                'variants' => $variants,
                'assigned_total' => array_sum(array_column($variants, 'assigned')),
                'conversion_total' => array_sum(array_column($variants, 'conversions')),
            ];
        })->all();

        $assignmentCount = DB::table('growth_experiment_assignments')
            ->whereBetween('assigned_at', [$from, $to])
            ->count();

        return [
            'status' => $experiments->isEmpty() ? 'insufficient_data' : 'available',
            'summary' => [
                'experiments' => $experiments->count(),
                'running' => $experiments->where('status', 'running')->count(),
                'assignments' => $assignmentCount,
            ],
            'experiments' => $results,
            'measurement_note' => 'نرخ تبدیل بر اساس بازدیدکننده مستعار تخصیص‌یافته و رویداد هدف پس از زمان تخصیص محاسبه شده است. بازه ویلسون ۹۵٪ راهنمای عدم‌قطعیت است؛ کمتر از ۱۰۰ تخصیص برای هر نسخه نمونه ناکافی محسوب می‌شود و این آستانه به‌تنهایی توان آماری را تضمین نمی‌کند. هیچ نسخه‌ای خودکار برنده اعلام نمی‌شود.',
        ];
    }

    /**
     * @return array{lower: float, upper: float}|null
     */
    private function wilsonInterval95(int $assigned, int $conversions): ?array
    {
        if ($assigned < 1) {
            return null;
        }

        $z = 1.96;
        $proportion = min(1, max(0, $conversions / $assigned));
        $zSquared = $z * $z;
        $denominator = 1 + ($zSquared / $assigned);
        $center = ($proportion + ($zSquared / (2 * $assigned))) / $denominator;
        $margin = ($z * sqrt(
            ($proportion * (1 - $proportion) / $assigned)
            + ($zSquared / (4 * $assigned * $assigned)),
        )) / $denominator;

        return [
            'lower' => round(max(0, $center - $margin) * 100, 2),
            'upper' => round(min(1, $center + $margin) * 100, 2),
        ];
    }

    public function flame(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $requests = DB::table('ai_requests')->whereBetween('created_at', [$from, $to]);
        $requestStatuses = (clone $requests)
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(fn (object $row): array => [
                'status' => (string) $row->status,
                'total' => (int) $row->total,
            ])->all();

        $requestCount = array_sum(array_column($requestStatuses, 'total'));
        $requestUsers = (clone $requests)->distinct()->count('user_id');

        $actions = DB::table('ai_action_runs')->whereBetween('created_at', [$from, $to]);
        $actionStatuses = (clone $actions)
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(fn (object $row): array => [
                'status' => (string) $row->status,
                'total' => (int) $row->total,
            ])->all();

        $actionCount = array_sum(array_column($actionStatuses, 'total'));
        $actionUsers = (clone $actions)->distinct()->count('user_id');

        $toolUsage = DB::table('ai_action_runs')
            ->whereBetween('created_at', [$from, $to])
            ->select('tool_key')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('tool_key')
            ->orderByDesc('total')
            ->limit(20)
            ->get()
            ->map(fn (object $row): array => [
                'tool_key' => (string) $row->tool_key,
                'total' => (int) $row->total,
            ])->all();

        // Latency is computed from a bounded sample of stored request timestamps.
        // Message bodies and encrypted tool arguments/results are never queried.
        $latencyRows = DB::table('ai_requests')
            ->whereBetween('created_at', [$from, $to])
            ->whereNotNull('started_at')
            ->whereNotNull('completed_at')
            ->orderByDesc('created_at')
            ->limit(500)
            ->get(['started_at', 'completed_at']);

        $durations = [];
        foreach ($latencyRows as $row) {
            $started = strtotime((string) $row->started_at);
            $completed = strtotime((string) $row->completed_at);

            if ($started !== false && $completed !== false && $completed >= $started) {
                $durations[] = ($completed - $started) * 1000;
            }
        }

        $total = $requestCount + $actionCount;

        return [
            'status' => $total > 0 ? 'available' : 'insufficient_data',
            'summary' => [
                'requests' => $requestCount,
                'request_users' => $requestUsers,
                'actions' => $actionCount,
                'action_users' => $actionUsers,
                'average_response_ms' => $durations === [] ? null : (int) round(array_sum($durations) / count($durations)),
                'latency_sample_size' => count($durations),
            ],
            'request_statuses' => $requestStatuses,
            'action_statuses' => $actionStatuses,
            'tool_usage' => $toolUsage,
            'measurement_note' => 'شاخص‌ها از وضعیت درخواست‌های AI و اجرای ابزارهای ساختاریافته محاسبه شده‌اند. متن مکالمه، محتوای پیام‌ها و آرگومان/نتیجه رمزگذاری‌شده ابزارها خوانده نمی‌شوند.',
        ];
    }

    /**
     * Assemble a bounded 360-degree account view from verified membership,
     * workspace profile, plan entitlement and structured product event records.
     *
     * @return array<string, mixed>
     */
    public function customerProfile(int $userId): array
    {
        $user = DB::table('users')
            ->where('id', $userId)
            ->whereNull('disabled_at')
            ->first(['id', 'name', 'email', 'created_at', 'intelligence_analytics_consent_at']);

        abort_unless($user !== null, 404);

        $tenants = DB::table('tenant_user as tenant_membership')
            ->join('tenants', 'tenants.id', '=', 'tenant_membership.tenant_id')
            ->leftJoin('subscriptions', 'subscriptions.tenant_id', '=', 'tenants.id')
            ->leftJoin('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->where('tenant_membership.user_id', $userId)
            ->where('tenant_membership.status', 'active')
            ->orderBy('tenants.name')
            ->get([
                'tenants.id as tenant_id',
                'tenants.name as tenant_name',
                'tenant_membership.role as tenant_role',
                'subscriptions.plan_id',
                'subscriptions.status as subscription_status',
                'subscriptions.starts_at as subscription_starts_at',
                'subscriptions.ends_at as subscription_ends_at',
                'subscriptions.cancel_at_period_end',
                'plans.code as plan_code',
                'plans.name as plan_name',
            ]);

        $planIds = $tenants->pluck('plan_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all();

        $moduleEntitlementRows = $planIds === []
            ? collect()
            : DB::table('plan_entitlements')
                ->whereIn('plan_id', $planIds)
                ->where('feature_key', 'workspace_modules')
                ->get(['plan_id', 'value']);

        $licensedModulesByPlan = [];
        foreach ($moduleEntitlementRows as $entitlement) {
            $value = is_array($entitlement->value)
                ? $entitlement->value
                : json_decode((string) $entitlement->value, true);

            if (! is_array($value) || ! is_array($value['modules'] ?? null)) {
                $licensedModulesByPlan[(int) $entitlement->plan_id] = null;

                continue;
            }

            $licensedModulesByPlan[(int) $entitlement->plan_id] = array_values(array_intersect(
                WorkspaceProfileCatalog::moduleIds(),
                $value['modules'],
            ));
        }

        $branchCounts = DB::table('branches')
            ->where('status', 'active')
            ->select('workspace_id')
            ->selectRaw('COUNT(*) as active_branch_count')
            ->groupBy('workspace_id');

        $workspaceRows = DB::table('workspace_user as workspace_membership')
            ->join('workspaces', 'workspaces.id', '=', 'workspace_membership.workspace_id')
            ->join('tenant_user as tenant_membership', function ($join) use ($userId): void {
                $join->on('tenant_membership.tenant_id', '=', 'workspace_membership.tenant_id')
                    ->where('tenant_membership.user_id', '=', $userId)
                    ->where('tenant_membership.status', '=', 'active');
            })
            ->join('tenants', 'tenants.id', '=', 'workspaces.tenant_id')
            ->leftJoin('organizations', function ($join): void {
                $join->on('organizations.workspace_id', '=', 'workspaces.id')
                    ->on('organizations.tenant_id', '=', 'workspaces.tenant_id');
            })
            ->leftJoinSub($branchCounts, 'branch_counts', 'branch_counts.workspace_id', '=', 'workspaces.id')
            ->where('workspace_membership.user_id', $userId)
            ->where('workspace_membership.status', 'active')
            ->whereColumn('workspace_membership.tenant_id', 'workspaces.tenant_id')
            ->whereNull('workspaces.archived_at')
            ->orderBy('tenants.name')
            ->orderByRaw("CASE WHEN workspaces.type = 'personal' THEN 0 ELSE 1 END")
            ->orderBy('workspaces.name')
            ->get([
                'workspaces.id',
                'workspaces.tenant_id',
                'workspaces.type',
                'workspaces.name',
                'workspaces.workspace_profile',
                'workspace_membership.role as workspace_role',
                'tenants.name as tenant_name',
                'organizations.business_type',
                'organizations.industry_type',
                'organizations.contracting_type',
                'branch_counts.active_branch_count',
            ]);

        $moduleLabels = collect(WorkspaceProfileCatalog::moduleOptions())
            ->mapWithKeys(static fn (array $module): array => [$module['key'] => $module['label']]);

        $workspaces = $workspaceRows->map(function (object $workspace) use (
            $tenants,
            $licensedModulesByPlan,
            $moduleLabels,
        ): array {
            $profile = $workspace->workspace_profile !== null
                ? WorkspaceProfileCatalog::find((string) $workspace->workspace_profile)
                : null;

            if ($profile === null && $workspace->industry_type !== null) {
                $profile = WorkspaceProfileCatalog::find('industrial.'.$workspace->industry_type);
            }

            if ($profile === null && $workspace->contracting_type !== null) {
                $profile = WorkspaceProfileCatalog::find('contracting.'.$workspace->contracting_type);
            }

            if ($profile === null && $workspace->business_type !== null) {
                $profileId = WorkspaceProfileCatalog::profileForBusinessType((string) $workspace->business_type);
                $profile = WorkspaceProfileCatalog::find($profileId);
            }

            $tenantPlan = $tenants->firstWhere('tenant_id', $workspace->tenant_id);
            $planId = $tenantPlan?->plan_id;
            $licensedModuleIds = $planId === null
                ? null
                : ($licensedModulesByPlan[(int) $planId] ?? null);

            return [
                'id' => (int) $workspace->id,
                'tenant_name' => (string) $workspace->tenant_name,
                'name' => (string) $workspace->name,
                'type' => (string) $workspace->type,
                'tenant_role' => (string) ($tenantPlan->tenant_role ?? ''),
                'workspace_role' => (string) $workspace->workspace_role,
                'profile_id' => $profile['id'] ?? null,
                'profile_name_en' => $profile['name_en'] ?? null,
                'profile_name' => $profile['name'] ?? null,
                'profile_family' => $profile['family'] ?? null,
                'business_type' => $workspace->business_type,
                'industry_type' => $workspace->industry_type,
                'contracting_type' => $workspace->contracting_type,
                'active_branches' => (int) ($workspace->active_branch_count ?? 0),
                'profile_module_keys' => array_values($profile['modules'] ?? []),
                'licensed_module_keys' => $licensedModuleIds,
                'profile_modules' => array_map(
                    static fn (string $key): string => (string) $moduleLabels->get($key, $key),
                    $profile['modules'] ?? [],
                ),
                'licensed_modules' => $licensedModuleIds === null
                    ? null
                    : array_map(
                        static fn (string $key): string => (string) $moduleLabels->get($key, $key),
                        $licensedModuleIds,
                    ),
            ];
        })->values()->all();

        $subscriptions = $tenants->map(static fn (object $tenant): array => [
            'tenant_id' => (int) $tenant->tenant_id,
            'tenant_name' => (string) $tenant->tenant_name,
            'tenant_role' => (string) $tenant->tenant_role,
            'plan_code' => $tenant->plan_code,
            'plan_name' => $tenant->plan_name,
            'status' => $tenant->subscription_status,
            'starts_at' => $tenant->subscription_starts_at,
            'ends_at' => $tenant->subscription_ends_at,
            'cancel_at_period_end' => (bool) $tenant->cancel_at_period_end,
        ])->all();

        $activity = $this->consentedEvents()
            ->where('user_id', $userId)
            ->selectRaw('COUNT(*) as event_count, MAX(occurred_at) as last_active_at')
            ->first();

        $recentActivity = $this->consentedEvents()
            ->where('user_id', $userId)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(12)
            ->get(['id', 'event_name', 'module', 'feature_key', 'occurred_at'])
            ->map(static fn (object $event): array => [
                'event_name' => (string) $event->event_name,
                'module' => $event->module,
                'feature_key' => $event->feature_key,
                'occurred_at' => (string) $event->occurred_at,
            ])->all();

        $analyticsConsentEnabled = $user->intelligence_analytics_consent_at !== null;
        $featureEvents = $analyticsConsentEnabled
            ? $this->consentedEvents()
                ->where('user_id', $userId)
                ->where('event_name', 'feature.used')
                ->whereNotNull('feature_key')
                ->select('feature_key')
                ->selectRaw('MAX(module) as module, COUNT(*) as uses, MIN(occurred_at) as first_used_at, MAX(occurred_at) as last_used_at')
                ->groupBy('feature_key')
                ->get()
                ->keyBy('feature_key')
            : collect();

        $catalogKeys = PlatformFeatureCatalog::keys();
        $featureUsage = $analyticsConsentEnabled
            ? collect(PlatformFeatureCatalog::all())->map(function (array $feature) use ($featureEvents): array {
                $event = $featureEvents->get($feature['key']);
                $uses = (int) ($event->uses ?? 0);

                return [
                    'feature_key' => $feature['key'],
                    'label' => $feature['label'],
                    'module' => (string) ($event->module ?? $feature['module']),
                    'uses' => $uses,
                    'first_used_at' => $event?->first_used_at,
                    'last_used_at' => $event?->last_used_at,
                    'status' => $uses > 0 ? 'used' : 'not_observed',
                ];
            })->all()
            : [];

        $unknownFeatures = $analyticsConsentEnabled
            ? $featureEvents
                ->reject(static fn (object $event): bool => in_array((string) $event->feature_key, $catalogKeys, true))
                ->map(static fn (object $event): array => [
                    'feature_key' => (string) $event->feature_key,
                    'module' => $event->module,
                    'uses' => (int) $event->uses,
                    'first_used_at' => $event->first_used_at,
                    'last_used_at' => $event->last_used_at,
                ])
                ->values()
                ->all()
            : [];

        $knownFeatureUses = (int) collect($featureUsage)->sum('uses');
        $totalRecordedFeatureUses = (int) $featureEvents->sum(static fn (object $event): int => (int) $event->uses);
        $observedFeatureCount = count(array_filter(
            $featureUsage,
            static fn (array $feature): bool => $feature['uses'] > 0,
        ));
        $mostUsedFeature = collect($featureUsage)
            ->filter(static fn (array $feature): bool => $feature['uses'] > 0)
            ->sortByDesc('uses')
            ->first();

        return [
            'user' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'email_hint' => $this->maskEmail((string) $user->email),
                'created_at' => (string) $user->created_at,
                'is_platform_admin' => in_array(
                    (int) $user->id,
                    config('growth.platform_admin_ids', []),
                    true,
                ),
            ],
            'analytics_consent' => $analyticsConsentEnabled,
            'feature_usage_status' => $analyticsConsentEnabled ? 'partial' : 'consent_required',
            'feature_usage_summary' => [
                'total_recorded_uses' => $totalRecordedFeatureUses,
                'known_feature_uses' => $knownFeatureUses,
                'observed_features' => $observedFeatureCount,
                'catalog_features' => count($featureUsage),
                'unregistered_features' => count($unknownFeatures),
                'most_used_feature_key' => $mostUsedFeature['feature_key'] ?? null,
            ],
            'feature_usage' => $featureUsage,
            'unknown_features' => $unknownFeatures,
            'summary' => [
                'tenants' => count($subscriptions),
                'workspaces' => count($workspaces),
                'active_branches' => array_sum(array_column($workspaces, 'active_branches')),
                'tracked_events' => (int) ($activity->event_count ?? 0),
                'last_active_at' => $activity->last_active_at,
            ],
            'subscriptions' => $subscriptions,
            'workspaces' => $workspaces,
            'recent_activity' => $recentActivity,
        ];
    }

    private function eventSummary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->consentedEvents()
            ->whereBetween('occurred_at', [$from, $to])
            ->selectRaw('COUNT(*) as events')
            ->selectRaw('COUNT(DISTINCT user_id) as active_users')
            ->selectRaw('COUNT(DISTINCT workspace_id) as active_workspaces')
            ->first();

        return [
            'events' => (int) ($row->events ?? 0),
            'active_users' => (int) ($row->active_users ?? 0),
            'active_workspaces' => (int) ($row->active_workspaces ?? 0),
        ];
    }

    private function moduleBreakdown(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->consentedEvents()
            ->whereBetween('occurred_at', [$from, $to])
            ->where('event_name', 'module.viewed')
            ->whereNotNull('module')
            ->select('module')
            ->selectRaw('COUNT(*) as views, COUNT(DISTINCT user_id) as users')
            ->groupBy('module')
            ->orderByDesc('views')
            ->limit(12)
            ->get()
            ->map(fn (object $row): array => [
                'module' => (string) $row->module,
                'views' => (int) $row->views,
                'users' => (int) $row->users,
            ])->all();
    }

    /**
     * @return list<array{feature_key: string, uses: int, users: int}>
     */
    private function featureBreakdown(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->consentedEvents()
            ->whereBetween('occurred_at', [$from, $to])
            ->where('event_name', 'feature.used')
            ->whereNotNull('feature_key')
            ->select('feature_key')
            ->selectRaw('COUNT(*) as uses, COUNT(DISTINCT user_id) as users')
            ->groupBy('feature_key')
            ->orderByDesc('uses')
            ->limit(20)
            ->get()
            ->map(fn (object $row): array => [
                'feature_key' => (string) $row->feature_key,
                'uses' => (int) $row->uses,
                'users' => (int) $row->users,
            ])->all();
    }

    /**
     * Return daily sign-ups and distinct active users without exposing account-level data.
     * Activity is sourced exclusively from users who granted analytics consent.
     *
     * @return list<array{date: string, new_users: int, active_users: int}>
     */
    private function dailyCohortTrend(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $newUsers = DB::table('users')
            ->whereNull('disabled_at')
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'day');

        $activeUsers = $this->consentedEvents()
            ->whereBetween('occurred_at', [$from, $to])
            ->whereNotNull('user_id')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('users as enabled_users')
                    ->whereColumn('enabled_users.id', 'platform_intelligence_events.user_id')
                    ->whereNull('enabled_users.disabled_at');
            })
            ->selectRaw('DATE(occurred_at) as day, COUNT(DISTINCT user_id) as total')
            ->groupByRaw('DATE(occurred_at)')
            ->pluck('total', 'day');

        $trend = [];
        for ($day = $from->startOfDay(); $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $trend[] = [
                'date' => $date,
                'new_users' => (int) ($newUsers[$date] ?? 0),
                'active_users' => (int) ($activeUsers[$date] ?? 0),
            ];
        }

        return $trend;
    }

    private function dailyTrend(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $counts = $this->consentedEvents()
            ->whereBetween('occurred_at', [$from, $to])
            ->selectRaw('DATE(occurred_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(occurred_at)')
            ->pluck('total', 'day');

        $trend = [];
        for ($day = $from->startOfDay(); $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $trend[] = [
                'date' => $date,
                'count' => (int) ($counts[$date] ?? 0),
            ];
        }

        return $trend;
    }

    private function recentActivity(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->consentedEvents()
            ->whereBetween('occurred_at', [$from, $to])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'event_name', 'module', 'feature_key', 'occurred_at'])
            ->map(fn (object $row): array => [
                'event_name' => (string) $row->event_name,
                'module' => $row->module,
                'feature_key' => $row->feature_key,
                'occurred_at' => (string) $row->occurred_at,
            ])->all();
    }

    private function subscriptionStatuses(): array
    {
        return DB::table('subscriptions')
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(fn (object $row): array => [
                'status' => (string) $row->status,
                'total' => (int) $row->total,
            ])->all();
    }

    private function consentedEvents()
    {
        return DB::table('platform_intelligence_events')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('users')
                    ->whereColumn('users.id', 'platform_intelligence_events.user_id')
                    ->whereNotNull('users.intelligence_analytics_consent_at');
            });
    }

    private function maskEmail(string $email): ?string
    {
        if (! str_contains($email, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }
}
