<?php

namespace App\Services\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BuildVerticalOperationalReport
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
    ) {}

    public function execute(
        string $vertical,
        int $workspaceId,
        ?int $branchId,
        User $actor,
        array $filters = [],
        string $reportUrl = '',
    ): array {
        [$tenantId, $workspace, $timezone, $branchIds, $canViewWorkspace, $canViewFinance, $branch] =
            $this->context($workspaceId, $branchId, $actor, $vertical);

        $fromUtc = ! empty($filters['from'])
            ? CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc()->toDateTimeString()
            : null;
        $toExclusiveUtc = ! empty($filters['to'])
            ? CarbonImmutable::parse($filters['to'], $timezone)->addDay()->startOfDay()->utc()->toDateTimeString()
            : null;

        $payload = match ($vertical) {
            'store' => $this->store($tenantId, $workspaceId, $branchIds, $canViewWorkspace, $canViewFinance, $fromUtc, $toExclusiveUtc),
            'restaurant' => $this->restaurant($tenantId, $workspaceId, (int) $branchId, $fromUtc, $toExclusiveUtc, $canViewFinance),
            'gaming' => $this->gaming($tenantId, $workspaceId, (int) $branchId, $fromUtc, $toExclusiveUtc, $canViewFinance, (string) ($filters['session_limit'] ?? '5')),
            'hospitality' => $this->hospitality($tenantId, $workspaceId, (int) $branchId, $fromUtc, $toExclusiveUtc, $filters, $canViewFinance),
            default => abort(404),
        };

        $titles = [
            'store' => ['گزارش فروشگاه', 'فروش ناخالص ثبت‌شده، خریدها و وضعیت واقعی موجودی'],
            'restaurant' => ['گزارش رستوران', 'سفارش‌ها، رزروها، اقلام پرفروش و تسویه‌های ثبت‌شده'],
            'gaming' => ['گزارش گیم‌نت', 'جلسه‌ها، زمان استفاده، ایستگاه‌ها و پرداخت‌های ثبت‌شده'],
            'hospitality' => ['گزارش هتل و اقامتگاه', 'رزروها، اقامت‌ها، اشغال اتاق و مانده دفتر مهمان'],
        ];

        return [
            'title' => $titles[$vertical][0],
            'subtitle' => $titles[$vertical][1],
            'workspace' => ['id' => (int) $workspace->id, 'name' => $workspace->name],
            'branch' => $branch ? ['id' => (int) $branch->id, 'name' => $branch->name] : null,
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'session_limit' => (string) ($filters['session_limit'] ?? '5'),
            ],
            'reportUrl' => $reportUrl,
            'canViewFinancials' => $canViewFinance,
            'financialNote' => $vertical === 'store' ? 'فروش ناخالص ثبت‌شده؛ مبالغ برگشت از این شاخص کسر نشده‌اند.' : 'فقط پرداخت‌ها و تسویه‌های ثبت‌شده در دفتر مالی نمایش داده می‌شوند.',
            ...$payload,
        ];
    }

    private function context(int $workspaceId, ?int $branchId, User $actor, string $vertical): array
    {
        $tenant = $this->currentTenant->require();
        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();

        $tenantMembershipIsActive = $accountIsEnabled && DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $tenantMembershipIsActive) {
            throw new AuthorizationException('An enabled account with active Tenant membership is required to view operational reports.');
        }

        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->first(['id', 'timezone']);

        abort_unless($organization, 404);

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        $role = (string) $membership->role;
        if ($vertical === 'gaming'
            && ! $this->permissions->allows($role, 'reports.view', (int) $workspace->getKey())) {
            throw new AuthorizationException('برای مشاهده گزارش‌های مدیریتی گیم‌نت، مجوز گزارش لازم است.');
        }

        $canViewWorkspace = $this->permissions->allows($role, 'reports.view', (int) $workspace->getKey());
        $verticalPermission = match ($vertical) {
            'store', 'hospitality' => 'operations.view',
            'restaurant' => 'restaurant.view',
            'gaming' => 'gaming.view',
            default => 'reports.view',
        };
        $hasVerticalPermission = $this->permissions->allows($role, $verticalPermission, (int) $workspace->getKey());

        $memberBranchIds = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $managedBranchIds = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('role', 'branch_manager')
            ->where('status', 'active')
            ->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $isOrganizationManager = DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenant->getKey())
            ->where('memberships.workspace_id', $workspace->getKey())
            ->where('memberships.user_id', $actor->getKey())
            ->where('memberships.role', 'organization_manager')
            ->where('memberships.status', 'active')
            ->where('branches.organization_id', $organization->id)
            ->exists();

        $canViewWorkspace = $canViewWorkspace || $isOrganizationManager
            || ($memberBranchIds->isEmpty() && $hasVerticalPermission);

        if (! $canViewWorkspace && ! $hasVerticalPermission && $managedBranchIds->isEmpty()) {
            throw new AuthorizationException('مجوز مشاهده گزارش این بخش را ندارید.');
        }

        $allowedBranches = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->id);

        if (! $canViewWorkspace) {
            $restrictedBranchIds = $hasVerticalPermission ? $memberBranchIds : $managedBranchIds;
            if ($restrictedBranchIds->isEmpty()) {
                throw new AuthorizationException('برای مشاهده گزارش، عضویت و مجوز فعال در شعبه لازم است.');
            }
            $allowedBranches->whereIn('id', $restrictedBranchIds);
        }

        $allowedBranchIds = $allowedBranches
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $branch = null;
        if ($branchId !== null) {
            $branch = DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organization->id)
                ->where('id', $branchId)
                ->first(['id', 'name']);

            abort_unless($branch, 404);
            if (! $canViewWorkspace && ! in_array($branchId, $allowedBranchIds, true)) {
                throw new AuthorizationException('گزارش این شعبه خارج از محدوده دسترسی شماست.');
            }
        }

        return [
            (int) $tenant->getKey(),
            $workspace,
            $organization->timezone ?: (string) config('app.timezone', 'UTC'),
            $branchId !== null ? [$branchId] : $allowedBranchIds,
            $canViewWorkspace,
            $this->permissions->allows($role, 'finance.view', (int) $workspace->getKey())
                || $this->permissions->allows($role, 'finance.manage', (int) $workspace->getKey()),
            $branch,
        ];
    }

    private function applyDates(Builder $query, string $column, ?string $fromUtc, ?string $toExclusiveUtc): void
    {
        if ($fromUtc !== null) {
            $query->where($column, '>=', $fromUtc);
        }
        if ($toExclusiveUtc !== null) {
            $query->where($column, '<', $toExclusiveUtc);
        }
    }

    private function store(
        int $tenantId,
        int $workspaceId,
        array $branchIds,
        bool $canViewWorkspace,
        bool $canViewFinance,
        ?string $fromUtc,
        ?string $toExclusiveUtc,
    ): array {
        $sales = DB::table('operations_sales_orders as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('orders.tenant_id', $tenantId)
            ->where('orders.workspace_id', $workspaceId)
            ->where('orders.status', 'posted')
            ->when(! $canViewWorkspace, fn ($query) => $query->whereIn('warehouses.branch_id', $branchIds));
        $this->applyDates($sales, 'orders.posted_at', $fromUtc, $toExclusiveUtc);

        $purchases = DB::table('operations_purchase_orders as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('orders.tenant_id', $tenantId)
            ->where('orders.workspace_id', $workspaceId)
            ->whereIn('orders.status', ['partially_received', 'received'])
            ->when(! $canViewWorkspace, fn ($query) => $query->whereIn('warehouses.branch_id', $branchIds));
        $this->applyDates($purchases, 'orders.updated_at', $fromUtc, $toExclusiveUtc);

        $stock = DB::table('operations_stock_balances as balances')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'balances.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'balances.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'balances.workspace_id');
            })
            ->where('balances.tenant_id', $tenantId)
            ->where('balances.workspace_id', $workspaceId)
            ->when(! $canViewWorkspace, fn ($query) => $query->whereIn('warehouses.branch_id', $branchIds));

        $topItems = DB::table('operations_sales_order_items as items')
            ->join('operations_sales_orders as orders', function ($join): void {
                $join->on('orders.id', '=', 'items.sale_order_id')
                    ->on('orders.tenant_id', '=', 'items.tenant_id')
                    ->on('orders.workspace_id', '=', 'items.workspace_id');
            })
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')
                    ->on('products.tenant_id', '=', 'items.tenant_id')
                    ->on('products.workspace_id', '=', 'items.workspace_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('items.tenant_id', $tenantId)
            ->where('items.workspace_id', $workspaceId)
            ->where('orders.status', 'posted')
            ->when(! $canViewWorkspace, fn ($query) => $query->whereIn('warehouses.branch_id', $branchIds));
        $this->applyDates($topItems, 'orders.posted_at', $fromUtc, $toExclusiveUtc);
        $topItems = $topItems
            ->select('products.name')
            ->selectRaw('SUM(items.quantity - items.returned_quantity) AS quantity')
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('quantity')
            ->limit(8)
            ->get()
            ->map(fn ($item): array => ['name' => $item->name, 'quantity' => (string) $item->quantity])
            ->all();

        $trend = (clone $sales)
            ->selectRaw('DATE(orders.posted_at) AS label')
            ->selectRaw('COUNT(*) AS count')
            ->groupByRaw('DATE(orders.posted_at)')
            ->orderByRaw('DATE(orders.posted_at) DESC')
            ->limit(31)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($row): array => ['label' => $row->label, 'count' => (int) $row->count])
            ->all();

        $financialTotals = $canViewFinance
            ? (clone $sales)
                ->select('orders.currency')
                ->selectRaw('SUM(orders.total_amount) AS amount')
                ->selectRaw('COUNT(*) AS count')
                ->groupBy('orders.currency')
                ->orderBy('orders.currency')
                ->get()
                ->map(fn ($row): array => ['currency' => $row->currency, 'amount' => (string) $row->amount, 'count' => (int) $row->count])
                ->all()
            : [];

        $salesCount = (clone $sales)->count();
        $purchaseCount = (clone $purchases)->count();
        $positiveStock = (clone $stock)->where('balances.quantity', '>', 0)->distinct()->count('balances.product_id');
        $zeroStock = (clone $stock)->where('balances.quantity', '<=', 0)->count();
        $activeProducts = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('status', 'active')
            ->count();

        return [
            'metrics' => [
                ['label' => 'فروش‌های ثبت‌شده', 'value' => (string) $salesCount, 'hint' => 'سفارش‌های نهایی‌شده در بازه'],
                ['label' => 'خریدهای دریافت‌شده', 'value' => (string) $purchaseCount, 'hint' => 'خریدهای دریافت‌شده یا بخشی‌دریافت‌شده'],
                ['label' => 'اقلام دارای موجودی', 'value' => (string) $positiveStock, 'hint' => 'مانده مثبت در انبارهای مجاز'],
                ['label' => 'کالاهای فعال', 'value' => (string) $activeProducts, 'hint' => $zeroStock.' ردیف مانده انبار صفر یا منفی دارد'],
            ],
            'financialTotals' => $financialTotals,
            'trend' => $trend,
            'breakdown' => $topItems,
            'breakdownTitle' => 'کالاهای پرفروش بر اساس تعداد',
            'details' => [],
        ];
    }

    private function restaurant(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        ?string $fromUtc,
        ?string $toExclusiveUtc,
        bool $canViewFinance,
    ): array {
        $orders = DB::table('restaurant_orders')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId);
        $this->applyDates($orders, 'created_at', $fromUtc, $toExclusiveUtc);

        $reservations = DB::table('restaurant_reservations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId);
        $this->applyDates($reservations, 'starts_at', $fromUtc, $toExclusiveUtc);

        $settlements = null;
        if (Schema::hasTable('restaurant_order_settlements')) {
            $settlements = DB::table('restaurant_order_settlements')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('branch_id', $branchId);
            $this->applyDates($settlements, 'settled_at', $fromUtc, $toExclusiveUtc);
        }

        $topItems = DB::table('restaurant_order_items as items')
            ->join('restaurant_orders as orders', function ($join): void {
                $join->on('orders.id', '=', 'items.order_id')
                    ->on('orders.tenant_id', '=', 'items.tenant_id')
                    ->on('orders.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenantId)
            ->where('items.workspace_id', $workspaceId)
            ->where('orders.branch_id', $branchId)
            ->whereNotIn('orders.status', ['cancelled', 'void']);
        $this->applyDates($topItems, 'orders.created_at', $fromUtc, $toExclusiveUtc);
        $topItems = $topItems
            ->select('items.item_name as name')
            ->selectRaw('SUM(items.quantity) AS quantity')
            ->groupBy('items.item_name')
            ->orderByDesc('quantity')
            ->limit(8)
            ->get()
            ->map(fn ($item): array => ['name' => $item->name, 'quantity' => (string) $item->quantity])
            ->all();

        $trend = (clone $orders)
            ->selectRaw('DATE(created_at) AS label')
            ->selectRaw('COUNT(*) AS count')
            ->groupByRaw('DATE(created_at)')
            ->orderByRaw('DATE(created_at) DESC')
            ->limit(31)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($row): array => ['label' => $row->label, 'count' => (int) $row->count])
            ->all();

        $breakdown = (clone $orders)
            ->select('channel as name')
            ->selectRaw('COUNT(*) AS quantity')
            ->groupBy('channel')
            ->orderByDesc('quantity')
            ->get()
            ->map(fn ($row): array => ['name' => $row->name, 'quantity' => (string) $row->quantity])
            ->all();

        $financialTotals = $canViewFinance && $settlements !== null
            ? (clone $settlements)
                ->select('currency')
                ->selectRaw('SUM(amount) AS amount')
                ->selectRaw('COUNT(*) AS count')
                ->groupBy('currency')
                ->orderBy('currency')
                ->get()
                ->map(fn ($row): array => ['currency' => $row->currency, 'amount' => (string) $row->amount, 'count' => (int) $row->count])
                ->all()
            : [];

        $occupiedTables = DB::table('restaurant_dining_tables')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->where('status', 'occupied')
            ->count();

        return [
            'metrics' => [
                ['label' => 'کل سفارش‌ها', 'value' => (string) (clone $orders)->count(), 'hint' => 'سفارش‌های ثبت‌شده در بازه'],
                ['label' => 'سفارش‌های تکمیل‌شده', 'value' => (string) (clone $orders)->where('status', 'completed')->count(), 'hint' => 'با وضعیت تکمیل‌شده در دیتابیس'],
                ['label' => 'رزروها', 'value' => (string) (clone $reservations)->count(), 'hint' => 'رزروهای شروع‌شده در بازه'],
                ['label' => 'میزهای اشغال', 'value' => (string) $occupiedTables, 'hint' => 'وضعیت فعلی میزهای همین شعبه'],
            ],
            'financialTotals' => $financialTotals,
            'trend' => $trend,
            'breakdown' => $topItems,
            'breakdownTitle' => 'غذاها و نوشیدنی‌های پرفروش بر اساس تعداد',
            'details' => $breakdown,
            'detailsTitle' => 'ترکیب کانال سفارش',
        ];
    }

    private function gaming(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        ?string $fromUtc,
        ?string $toExclusiveUtc,
        bool $canViewFinance,
        string $sessionLimit,
    ): array {
        $sessions = DB::table('gaming_sessions')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId);
        $this->applyDates($sessions, 'started_at', $fromUtc, $toExclusiveUtc);

        $reservations = DB::table('gaming_reservations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId);
        $this->applyDates($reservations, 'starts_at', $fromUtc, $toExclusiveUtc);

        $payments = null;
        if (Schema::hasTable('gaming_session_payments')) {
            $payments = DB::table('gaming_session_payments')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('branch_id', $branchId);
            $this->applyDates($payments, 'paid_at', $fromUtc, $toExclusiveUtc);
        }

        $completedHistoryQuery = DB::table('gaming_sessions as sessions')
            ->join('gaming_stations as stations', function ($join): void {
                $join->on('stations.id', '=', 'sessions.station_id')
                    ->on('stations.tenant_id', '=', 'sessions.tenant_id')
                    ->on('stations.workspace_id', '=', 'sessions.workspace_id')
                    ->on('stations.branch_id', '=', 'sessions.branch_id');
            })
            ->where('sessions.tenant_id', $tenantId)
            ->where('sessions.workspace_id', $workspaceId)
            ->where('sessions.branch_id', $branchId)
            ->where('sessions.status', 'completed')
            ->whereNotNull('sessions.ended_at');
        $this->applyDates($completedHistoryQuery, 'sessions.ended_at', $fromUtc, $toExclusiveUtc);

        $sessionHistoryCount = (clone $completedHistoryQuery)->count();
        $sessionHistoryQuery = (clone $completedHistoryQuery)
            ->select([
                'sessions.id',
                'stations.name as station_name',
                'sessions.started_at',
                'sessions.ended_at',
                'sessions.duration_seconds',
                ...($canViewFinance ? ['sessions.charge_amount', 'sessions.currency_snapshot'] : []),
            ])
            ->orderByDesc('sessions.ended_at')
            ->orderByDesc('sessions.id');
        if ($sessionLimit !== 'all') {
            $sessionHistoryQuery->limit(max(5, min(10000, (int) $sessionLimit)));
        }
        $sessionHistory = $sessionHistoryQuery
            ->get()
            ->map(fn ($session): array => [
                'id' => (int) $session->id,
                'stationName' => (string) $session->station_name,
                'startedAt' => (string) $session->started_at,
                'endedAt' => (string) $session->ended_at,
                'durationSeconds' => $session->duration_seconds === null ? null : (int) $session->duration_seconds,
                'chargeAmount' => $canViewFinance && isset($session->charge_amount) ? (string) $session->charge_amount : null,
                'currency' => $canViewFinance && isset($session->currency_snapshot) ? (string) $session->currency_snapshot : null,
            ])
            ->all();

        $stationEvents = DB::table('gaming_station_events as events')
            ->join('gaming_stations as stations', function ($join): void {
                $join->on('stations.id', '=', 'events.station_id')
                    ->on('stations.tenant_id', '=', 'events.tenant_id')
                    ->on('stations.workspace_id', '=', 'events.workspace_id')
                    ->on('stations.branch_id', '=', 'events.branch_id');
            })
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenantId)
            ->where('events.workspace_id', $workspaceId)
            ->where('events.branch_id', $branchId);
        $this->applyDates($stationEvents, 'events.occurred_at', $fromUtc, $toExclusiveUtc);
        $stationEvents = $stationEvents
            ->orderByDesc('events.occurred_at')
            ->orderByDesc('events.id')
            ->limit(100)
            ->get([
                'events.id',
                'events.station_id',
                'stations.name as station_name',
                'events.from_status',
                'events.to_status',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->map(fn ($event): array => [
                'id' => (int) $event->id,
                'stationId' => (int) $event->station_id,
                'stationName' => (string) $event->station_name,
                'fromStatus' => $event->from_status,
                'toStatus' => $event->to_status,
                'reason' => $event->reason,
                'actorName' => $event->actor_name,
                'occurredAt' => (string) $event->occurred_at,
            ])
            ->all();

        $sessionEvents = DB::table('gaming_session_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenantId)
            ->where('events.workspace_id', $workspaceId)
            ->where('events.branch_id', $branchId);
        $this->applyDates($sessionEvents, 'events.occurred_at', $fromUtc, $toExclusiveUtc);
        $sessionEvents = $sessionEvents
            ->orderByDesc('events.occurred_at')
            ->orderByDesc('events.id')
            ->limit(100)
            ->get([
                'events.id',
                'events.session_id',
                'events.from_status',
                'events.to_status',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->map(fn ($event): array => [
                'id' => (int) $event->id,
                'sessionId' => (int) $event->session_id,
                'fromStatus' => $event->from_status,
                'toStatus' => $event->to_status,
                'reason' => $event->reason,
                'actorName' => $event->actor_name,
                'occurredAt' => (string) $event->occurred_at,
            ])
            ->all();

        $topItems = DB::table('gaming_sessions as sessions')
            ->join('gaming_stations as stations', function ($join): void {
                $join->on('stations.id', '=', 'sessions.station_id')
                    ->on('stations.tenant_id', '=', 'sessions.tenant_id')
                    ->on('stations.workspace_id', '=', 'sessions.workspace_id')
                    ->on('stations.branch_id', '=', 'sessions.branch_id');
            })
            ->where('sessions.tenant_id', $tenantId)
            ->where('sessions.workspace_id', $workspaceId)
            ->where('sessions.branch_id', $branchId);
        $this->applyDates($topItems, 'sessions.started_at', $fromUtc, $toExclusiveUtc);
        $topItems = $topItems
            ->select('stations.name')
            ->selectRaw('COUNT(*) AS quantity')
            ->groupBy('stations.id', 'stations.name')
            ->orderByDesc('quantity')
            ->limit(8)
            ->get()
            ->map(fn ($item): array => ['name' => $item->name, 'quantity' => (string) $item->quantity])
            ->all();

        $trend = (clone $sessions)
            ->selectRaw('DATE(started_at) AS label')
            ->selectRaw('COUNT(*) AS count')
            ->groupByRaw('DATE(started_at)')
            ->orderByRaw('DATE(started_at) DESC')
            ->limit(31)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($row): array => ['label' => $row->label, 'count' => (int) $row->count])
            ->all();

        $financialTotals = $canViewFinance && $payments !== null
            ? (clone $payments)
                ->select('currency')
                ->selectRaw('SUM(amount) AS amount')
                ->selectRaw('COUNT(*) AS count')
                ->groupBy('currency')
                ->orderBy('currency')
                ->get()
                ->map(fn ($row): array => ['currency' => $row->currency, 'amount' => (string) $row->amount, 'count' => (int) $row->count])
                ->all()
            : [];

        $stationCount = DB::table('gaming_stations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->count();
        $activeSessions = (clone $sessions)->where('status', 'active')->count();
        $duration = (clone $sessions)->whereNotNull('duration_seconds')->sum('duration_seconds');

        return [
            'metrics' => [
                ['label' => 'جلسه‌ها', 'value' => (string) (clone $sessions)->count(), 'hint' => 'جلسه‌های شروع‌شده در بازه'],
                ['label' => 'جلسه‌های فعال', 'value' => (string) $activeSessions, 'hint' => 'جلسه‌های در حال اجرا'],
                ['label' => 'ایستگاه‌ها', 'value' => (string) $stationCount, 'hint' => 'همه ایستگاه‌های ثبت‌شده در شعبه'],
                ['label' => 'زمان استفاده', 'value' => (string) (int) floor(((int) $duration) / 3600).' ساعت', 'hint' => 'مجموع مدت جلسه‌های پایان‌یافته'],
                ['label' => 'رزروها', 'value' => (string) (clone $reservations)->count(), 'hint' => 'رزروهای شروع‌شده در بازه'],
            ],
            'financialTotals' => $financialTotals,
            'trend' => $trend,
            'breakdown' => $topItems,
            'breakdownTitle' => 'ایستگاه‌ها بر اساس تعداد جلسه',
            'details' => [],
            'gamingSessionHistory' => $sessionHistory,
            'sessionHistoryCount' => (int) $sessionHistoryCount,
            'stationEvents' => $stationEvents,
            'sessionEvents' => $sessionEvents,
        ];
    }

    private function hospitality(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        ?string $fromUtc,
        ?string $toExclusiveUtc,
        array $filters,
        bool $canViewFinance,
    ): array {
        $reservations = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId);

        if (! empty($filters['from'])) {
            $reservations->where('arrival_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $reservations->where('arrival_date', '<=', $filters['to']);
        }

        $folios = DB::table('hospitality_folios')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId);
        $settledFolios = (clone $folios)->whereNotNull('settled_at');
        $this->applyDates($settledFolios, 'settled_at', $fromUtc, $toExclusiveUtc);

        $stays = DB::table('hospitality_stays')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId);

        $topItems = DB::table('hospitality_reservations as reservations')
            ->join('hospitality_room_types as types', function ($join): void {
                $join->on('types.id', '=', 'reservations.room_type_id')
                    ->on('types.tenant_id', '=', 'reservations.tenant_id')
                    ->on('types.workspace_id', '=', 'reservations.workspace_id');
            })
            ->where('reservations.tenant_id', $tenantId)
            ->where('reservations.workspace_id', $workspaceId)
            ->where('reservations.branch_id', $branchId);
        if (! empty($filters['from'])) {
            $topItems->where('reservations.arrival_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $topItems->where('reservations.arrival_date', '<=', $filters['to']);
        }
        $topItems = $topItems
            ->select('types.name')
            ->selectRaw('COUNT(*) AS quantity')
            ->groupBy('types.id', 'types.name')
            ->orderByDesc('quantity')
            ->limit(8)
            ->get()
            ->map(fn ($item): array => ['name' => $item->name, 'quantity' => (string) $item->quantity])
            ->all();

        $trend = (clone $reservations)
            ->selectRaw('arrival_date AS label')
            ->selectRaw('COUNT(*) AS count')
            ->groupBy('arrival_date')
            ->orderByDesc('arrival_date')
            ->limit(31)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($row): array => ['label' => $row->label, 'count' => (int) $row->count])
            ->all();

        $financialTotals = [];
        if ($canViewFinance) {
            $totalsByCurrency = [];
            $appendTotals = static function ($rows) use (&$totalsByCurrency): void {
                foreach ($rows as $row) {
                    $currency = strtoupper((string) $row->currency);
                    $current = $totalsByCurrency[$currency] ?? [
                        'currency' => $currency,
                        'amount' => '0.0000',
                        'count' => 0,
                        'refund_amount' => '0.0000',
                        'refund_count' => 0,
                    ];
                    $current['amount'] = Decimal::add($current['amount'], (string) $row->amount);
                    $current['count'] += (int) $row->count;
                    $totalsByCurrency[$currency] = $current;
                }
            };

            if (Schema::hasTable('hospitality_folio_payments')) {
                if (Schema::hasColumn('hospitality_reservations', 'deposit_amount')) {
                    $deposits = (clone $reservations)
                        ->where('deposit_amount', '>', 0);
                    $this->applyDates($deposits, 'created_at', $fromUtc, $toExclusiveUtc);
                    $appendTotals(
                        $deposits
                            ->select('currency')
                            ->selectRaw('SUM(deposit_amount) AS amount')
                            ->selectRaw('COUNT(*) AS count')
                            ->groupBy('currency')
                            ->orderBy('currency')
                            ->get(),
                    );
                }

                $cashPayments = DB::table('hospitality_folio_payments')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('branch_id', $branchId)
                    ->where('payment_type', 'payment');
                $this->applyDates($cashPayments, 'created_at', $fromUtc, $toExclusiveUtc);
                $appendTotals(
                    $cashPayments
                        ->select('currency')
                        ->selectRaw('SUM(amount) AS amount')
                        ->selectRaw('COUNT(*) AS count')
                        ->groupBy('currency')
                        ->orderBy('currency')
                        ->get(),
                );

                // Preserve totals for historical folios settled before payment
                // records were introduced. New deposit applications are excluded
                // because their original cash receipt is counted at reservation.
                $legacySettlements = (clone $settledFolios)
                    ->where('status', 'settled')
                    ->whereNotExists(function ($query): void {
                        $query->selectRaw('1')
                            ->from('hospitality_folio_payments as payments')
                            ->whereColumn('payments.tenant_id', 'hospitality_folios.tenant_id')
                            ->whereColumn('payments.workspace_id', 'hospitality_folios.workspace_id')
                            ->whereColumn('payments.branch_id', 'hospitality_folios.branch_id')
                            ->whereColumn('payments.folio_id', 'hospitality_folios.id');
                    });
                $appendTotals(
                    $legacySettlements
                        ->select('currency')
                        ->selectRaw('SUM(paid_amount) AS amount')
                        ->selectRaw('COUNT(*) AS count')
                        ->groupBy('currency')
                        ->orderBy('currency')
                        ->get(),
                );
            } else {
                // Older installations retain the original one-shot settlement model.
                $appendTotals(
                    (clone $settledFolios)
                        ->where('status', 'settled')
                        ->select('currency')
                        ->selectRaw('SUM(paid_amount) AS amount')
                        ->selectRaw('COUNT(*) AS count')
                        ->groupBy('currency')
                        ->orderBy('currency')
                        ->get(),
                );
            }

            if (Schema::hasTable('hospitality_reservation_deposit_refunds')) {
                $refunds = DB::table('hospitality_reservation_deposit_refunds')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('branch_id', $branchId);
                $this->applyDates($refunds, 'refunded_at', $fromUtc, $toExclusiveUtc);

                foreach (
                    $refunds
                        ->select('currency')
                        ->selectRaw('SUM(amount) AS amount')
                        ->selectRaw('COUNT(*) AS count')
                        ->groupBy('currency')
                        ->orderBy('currency')
                        ->get() as $row
                ) {
                    $currency = strtoupper((string) $row->currency);
                    $current = $totalsByCurrency[$currency] ?? [
                        'currency' => $currency,
                        'amount' => '0.0000',
                        'count' => 0,
                        'refund_amount' => '0.0000',
                        'refund_count' => 0,
                    ];
                    $current['refund_amount'] = Decimal::add($current['refund_amount'], (string) $row->amount);
                    $current['refund_count'] += (int) $row->count;
                    $totalsByCurrency[$currency] = $current;
                }
            }

            foreach ($totalsByCurrency as $currency => $totals) {
                $totals['net_amount'] = Decimal::subtract($totals['amount'], $totals['refund_amount']);
                $totalsByCurrency[$currency] = $totals;
            }
            ksort($totalsByCurrency);
            $financialTotals = array_values($totalsByCurrency);
        }

        return [
            'metrics' => [
                ['label' => 'رزروها', 'value' => (string) (clone $reservations)->count(), 'hint' => 'بر اساس تاریخ ورود'],
                ['label' => 'رزروهای لغوشده', 'value' => (string) (clone $reservations)->where('status', 'cancelled')->count(), 'hint' => 'وضعیت فعلی رزرو'],
                ['label' => 'اقامت‌های فعال', 'value' => (string) (clone $stays)->where('status', 'active')->count(), 'hint' => 'مهمانان حاضر در حال حاضر'],
                ['label' => 'پرونده‌های دارای مانده', 'value' => (string) (clone $folios)->whereIn('status', ['open', 'partial'])->count(), 'hint' => 'دفترهای مهمان با مبلغ دریافت‌نشده'],
            ],
            'financialTotals' => $financialTotals,
            'trend' => $trend,
            'breakdown' => $topItems,
            'breakdownTitle' => 'رزروها بر اساس نوع اتاق',
            'details' => [],
        ];
    }
}
