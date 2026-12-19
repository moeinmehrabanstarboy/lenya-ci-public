<?php

namespace App\Services\PlatformIntelligence;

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
            'event_breakdown' => DB::table('platform_intelligence_events')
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
            'trend' => $this->dailyTrend($from, $to),
            'recent_activity' => $this->recentActivity($from, $to),
        ];
    }

    public function customers(?string $search = null): array
    {
        $activity = DB::table('platform_intelligence_events')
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

        if ($search !== null && trim($search) !== '') {
            $needle = '%'.trim($search).'%';
            $query->where(function ($builder) use ($needle): void {
                $builder->where('users.name', 'like', $needle)
                    ->orWhere('users.email', 'like', $needle);
            });
        }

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

        $trackedUsers = DB::table('platform_intelligence_events')
            ->whereNotNull('user_id')
            ->distinct()
            ->count('user_id');

        return [
            'status' => 'available',
            'summary' => [
                'users' => DB::table('users')->whereNull('disabled_at')->count(),
                'tracked_users' => $trackedUsers,
            ],
            'activity_status' => $trackedUsers > 0 ? 'available' : 'insufficient_data',
            'customers' => $customers,
            'limit' => 50,
        ];
    }

    public function products(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $modules = $this->moduleBreakdown($from, $to);

        return [
            'status' => $modules === [] ? 'insufficient_data' : 'available',
            'modules' => $modules,
            'tracked_events' => DB::table('platform_intelligence_events')
                ->whereBetween('occurred_at', [$from, $to])
                ->count(),
            'measurement_note' => 'این آمار فعلاً بازدید ماژول‌ها را می‌سنجد؛ استفاده از قابلیت و تکمیل گردش‌کار هنوز به رویدادهای اختصاصی متصل نشده است.',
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
        $pricingVisitors = (clone $pricingVisits)->whereNotNull('visitor_key')->distinct()->count('visitor_key');
        $paymentCount = array_sum(array_column($paymentStatuses, 'total'));
        $eventCount = array_sum(array_column($subscriptionEvents, 'total'));
        $totalSubscriptions = array_sum(array_column($statuses, 'total'));

        return [
            'status' => $totalSubscriptions + $paymentCount + $eventCount + $pricingViews > 0
                ? 'available'
                : 'insufficient_data',
            'summary' => [
                'subscriptions' => $totalSubscriptions,
                'plans' => DB::table('plans')->count(),
                'pricing_views' => $pricingViews,
                'pricing_visitors' => $pricingVisitors,
                'payments' => $paymentCount,
                'subscription_events' => $eventCount,
            ],
            'subscription_statuses' => $statuses,
            'subscription_events' => $subscriptionEvents,
            'payment_statuses' => $paymentStatuses,
            'measurement_note' => 'بازدید صفحه قیمت، وضعیت پرداخت و تاریخچه اشتراک از منابع واقعی و جداگانه خوانده می‌شوند. تا زمان اتصال شناسه انتساب مشترک، نرخ تبدیل قیف به‌عنوان عدد قطعی محاسبه نمی‌شود.',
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

    private function eventSummary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = DB::table('platform_intelligence_events')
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
        return DB::table('platform_intelligence_events')
            ->whereBetween('occurred_at', [$from, $to])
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

    private function dailyTrend(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $counts = DB::table('platform_intelligence_events')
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
        return DB::table('platform_intelligence_events')
            ->whereBetween('occurred_at', [$from, $to])
            ->orderByDesc('occurred_at')
            ->limit(10)
            ->get(['event_name', 'module', 'occurred_at'])
            ->map(fn (object $row): array => [
                'event_name' => (string) $row->event_name,
                'module' => $row->module,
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

    private function maskEmail(string $email): ?string
    {
        if (! str_contains($email, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }
}
