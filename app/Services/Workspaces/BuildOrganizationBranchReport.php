<?php

namespace App\Services\Workspaces;

use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BuildOrganizationBranchReport
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $filters = []): array
    {
        $tenant = $this->currentTenant->require();
        $actorRecord = DB::table('users')
            ->where('id', $actor->getKey())
            ->first(['disabled_at']);

        if (! $actorRecord || $actorRecord->disabled_at !== null) {
            throw new AuthorizationException('An active account is required to view branch reports.');
        }

        abort_unless(
            (int) $workspace->tenant_id === (int) $tenant->getKey()
                && $workspace->isBusiness()
                && ! $workspace->isArchived(),
            404,
        );

        $organization = Organization::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $tenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        $workspaceMembership = $tenantMember
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (! $workspaceMembership) {
            throw new AuthorizationException('عضویت فعال در این Tenant و Workspace برای مشاهده گزارش لازم است.');
        }

        $canViewWorkspaceReports = $this->permissions->allows(
            $workspaceMembership->role,
            'reports.view',
            (int) $workspace->getKey(),
        );

        $isOrganizationManager = $this->isOrganizationManager(
            $tenant,
            $workspace,
            $organization,
            $actor,
        );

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

        if (! $canViewWorkspaceReports && ! $isOrganizationManager && $managedBranchIds->isEmpty()) {
            throw new AuthorizationException('مجوز مشاهده گزارش شعب این سازمان را ندارید.');
        }

        $allowedBranchQuery = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey());

        if (! $canViewWorkspaceReports && ! $isOrganizationManager) {
            $allowedBranchQuery->whereIn('id', $managedBranchIds);
        }

        $allowedBranchIds = $allowedBranchQuery
            ->orderBy('name')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values();

        $requestedBranchIds = collect($filters['branch_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($requestedBranchIds->isNotEmpty()) {
            $unauthorizedIds = $requestedBranchIds->diff($allowedBranchIds);

            if ($unauthorizedIds->isNotEmpty()) {
                throw new AuthorizationException('گزارش شامل شعبه‌ای خارج از محدوده دسترسی شماست.');
            }

            $baseBranchIds = $requestedBranchIds;
        } else {
            $baseBranchIds = $allowedBranchIds;
        }

        $canViewFinancials = $this->permissions->allows(
            $workspaceMembership->role,
            'finance.view',
            (int) $workspace->getKey(),
        );
        $isWorkspaceWritable = $this->entitlements
            ->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());
        $canManageStaff = $isWorkspaceWritable && (
            $this->permissions->allows($workspaceMembership->role, 'members.manage', (int) $workspace->getKey())
            || $this->permissions->allows($workspaceMembership->role, 'branches.manage', (int) $workspace->getKey())
            || $isOrganizationManager
            || $managedBranchIds->isNotEmpty()
        );

        $timezone = $organization->timezone ?: (string) config('app.timezone', 'UTC');
        $fromUtc = ! empty($filters['from'])
            ? CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc()->toDateTimeString()
            : null;
        $toExclusiveUtc = ! empty($filters['to'])
            ? CarbonImmutable::parse($filters['to'], $timezone)->addDay()->startOfDay()->utc()->toDateTimeString()
            : null;

        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;
        $perPage = (int) ($filters['per_page'] ?? 15);

        $filteredBranchQuery = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->whereIn('id', $baseBranchIds)
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhere('city', 'like', '%'.$search.'%');
                });
            });

        $branchIds = $filteredBranchQuery
            ->orderBy('name')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values();

        $branchQuery = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->whereIn('id', $branchIds)
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhere('city', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->orderBy('id');

        $branches = $branchQuery
            ->paginate($perPage)
            ->withQueryString();

        $allMetrics = $this->branchMetrics(
            $tenant,
            $workspace,
            $branchIds,
            $fromUtc,
            $toExclusiveUtc,
            $canViewFinancials,
        );

        foreach ($branches->items() as $branch) {
            $branch->metrics = $allMetrics[(int) $branch->id] ?? $this->emptyMetrics($canViewFinancials);
        }

        $salesCount = 0;
        $purchaseOrders = 0;
        $restaurantOrdersCount = 0;
        $gamingSessionsCount = 0;
        $inventoryMovementCount = 0;
        $incomingTransferCount = 0;
        $outgoingTransferCount = 0;
        $salesByCurrency = [];
        $financialByCurrency = [];

        foreach ($allMetrics as $branchMetric) {
            $salesCount += $branchMetric['salesCount'];
            $purchaseOrders += $branchMetric['purchaseOrders'];
            $restaurantOrdersCount += $branchMetric['restaurantOrders'];
            $gamingSessionsCount += $branchMetric['gamingSessions'];
            $inventoryMovementCount += $branchMetric['inventoryMovements'];
            $incomingTransferCount += $branchMetric['incomingTransfers'];
            $outgoingTransferCount += $branchMetric['outgoingTransfers'];

            if ($canViewFinancials) {
                foreach ($branchMetric['sales'] as $sale) {
                    $currency = $sale['currency'];
                    $salesByCurrency[$currency] ??= [
                        'currency' => $currency,
                        'count' => 0,
                        'amount' => '0',
                    ];
                    $salesByCurrency[$currency]['count'] += $sale['count'];
                    $salesByCurrency[$currency]['amount'] = Decimal::add(
                        $salesByCurrency[$currency]['amount'],
                        (string) $sale['amount'],
                    );
                }

                foreach ($branchMetric['financial'] as $financial) {
                    $currency = $financial['currency'];
                    $financialByCurrency[$currency] ??= [
                        'currency' => $currency,
                        'income' => '0',
                        'expense' => '0',
                        'net' => '0',
                    ];
                    $financialByCurrency[$currency]['income'] = Decimal::add(
                        $financialByCurrency[$currency]['income'],
                        $financial['income'],
                    );
                    $financialByCurrency[$currency]['expense'] = Decimal::add(
                        $financialByCurrency[$currency]['expense'],
                        $financial['expense'],
                    );
                    $financialByCurrency[$currency]['net'] = Decimal::add(
                        $financialByCurrency[$currency]['net'],
                        $financial['net'],
                    );
                }
            }
        }

        ksort($salesByCurrency);
        ksort($financialByCurrency);

        $statusSummary = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->whereIn('id', $branchIds)
            ->selectRaw('COUNT(*) as total_branches')
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_branches")
            ->selectRaw("SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_branches")
            ->first();

        $activeStaffCount = $branchIds->isEmpty()
            ? 0
            : (int) DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('branch_id', $branchIds)
                ->where('status', 'active')
                ->distinct('user_id')
                ->count('user_id');

        $organizationWideTransfers = $branchIds->isEmpty()
            ? collect()
            : DB::table('branch_operation_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organization->getKey())
                ->where(function (Builder $query) use ($branchIds): void {
                    $query->whereIn('source_branch_id', $branchIds)
                        ->orWhereIn('destination_branch_id', $branchIds);
                })
                ->when($fromUtc, fn (Builder $query) => $query->where('created_at', '>=', $fromUtc))
                ->when($toExclusiveUtc, fn (Builder $query) => $query->where('created_at', '<', $toExclusiveUtc))
                ->select('status')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('status')
                ->get()
                ->mapWithKeys(static fn ($row): array => [$row->status => (int) $row->total]);

        $summary = [
            'totalBranches' => (int) ($statusSummary->total_branches ?? 0),
            'activeBranches' => (int) ($statusSummary->active_branches ?? 0),
            'inactiveBranches' => (int) ($statusSummary->inactive_branches ?? 0),
            'activeStaff' => $activeStaffCount,
            'salesCount' => $salesCount,
            'purchaseOrders' => $purchaseOrders,
            'restaurantOrders' => $restaurantOrdersCount,
            'gamingSessions' => $gamingSessionsCount,
            'inventoryMovements' => $inventoryMovementCount,
            'incomingTransfers' => $incomingTransferCount,
            'outgoingTransfers' => $outgoingTransferCount,
            'salesByCurrency' => $canViewFinancials ? array_values($salesByCurrency) : null,
            'financialByCurrency' => $canViewFinancials ? array_values($financialByCurrency) : null,
            'transfers' => [
                'total' => (int) $organizationWideTransfers->sum(),
                'completed' => (int) $organizationWideTransfers->get('completed', 0),
                'inProgress' => (int) (
                    $organizationWideTransfers->get('draft', 0)
                    + $organizationWideTransfers->get('requested', 0)
                    + $organizationWideTransfers->get('approved', 0)
                    + $organizationWideTransfers->get('in_transit', 0)
                    + $organizationWideTransfers->get('received', 0)
                ),
                'rejected' => (int) $organizationWideTransfers->get('rejected', 0),
                'cancelled' => (int) $organizationWideTransfers->get('cancelled', 0),
            ],
        ];

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => $workspace->name,
            ],
            'organization' => [
                'id' => (int) $organization->getKey(),
                'name' => $organization->name,
            ],
            'branches' => $branches,
            'availableBranches' => DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organization->getKey())
                ->whereIn('id', $allowedBranchIds)
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'status']),
            'summary' => $summary,
            'canViewFinancials' => $canViewFinancials,
            'canManageStaff' => $canManageStaff,
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'branchIds' => $requestedBranchIds->all(),
                'search' => $search,
                'status' => $status ?? 'all',
                'perPage' => $perPage,
            ],
        ];
    }

    private function branchMetrics(
        Tenant $tenant,
        Workspace $workspace,
        Collection $branchIds,
        ?string $fromUtc,
        ?string $toExclusiveUtc,
        bool $canViewFinancials,
    ): array {
        if ($branchIds->isEmpty()) {
            return [];
        }

        $metrics = [];
        foreach ($branchIds as $branchId) {
            $metrics[$branchId] = $this->emptyMetrics($canViewFinancials);
        }

        $staff = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('branch_id', $branchIds)
            ->where('status', 'active')
            ->select('branch_id')
            ->selectRaw('COUNT(*) as active_staff_assignments')
            ->selectRaw('COUNT(DISTINCT user_id) as unique_staff')
            ->groupBy('branch_id')
            ->get();

        foreach ($staff as $row) {
            $metrics[(int) $row->branch_id]['activeStaffAssignments'] = (int) $row->active_staff_assignments;
            $metrics[(int) $row->branch_id]['uniqueStaff'] = (int) $row->unique_staff;
        }

        $inventory = DB::table('operations_inventory_movements as movements')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'movements.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'movements.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'movements.workspace_id');
            })
            ->where('movements.tenant_id', $tenant->getKey())
            ->where('movements.workspace_id', $workspace->getKey())
            ->whereIn('warehouses.branch_id', $branchIds)
            ->when($fromUtc, fn (Builder $query) => $query->where('movements.created_at', '>=', $fromUtc))
            ->when($toExclusiveUtc, fn (Builder $query) => $query->where('movements.created_at', '<', $toExclusiveUtc))
            ->select('warehouses.branch_id')
            ->selectRaw('COUNT(*) as movement_count')
            ->groupBy('warehouses.branch_id')
            ->get();

        foreach ($inventory as $row) {
            $metrics[(int) $row->branch_id]['inventoryMovements'] = (int) $row->movement_count;
        }

        $sales = DB::table('operations_sales_orders as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('orders.tenant_id', $tenant->getKey())
            ->where('orders.workspace_id', $workspace->getKey())
            ->whereNotNull('orders.posted_at')
            ->whereIn('warehouses.branch_id', $branchIds)
            ->when($fromUtc, fn (Builder $query) => $query->where('orders.posted_at', '>=', $fromUtc))
            ->when($toExclusiveUtc, fn (Builder $query) => $query->where('orders.posted_at', '<', $toExclusiveUtc))
            ->select('warehouses.branch_id', 'orders.currency')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(orders.total_amount) as amount')
            ->groupBy('warehouses.branch_id', 'orders.currency')
            ->get();

        foreach ($sales as $row) {
            $metrics[(int) $row->branch_id]['sales'][] = [
                'currency' => $row->currency,
                'count' => (int) $row->total,
                'amount' => $canViewFinancials ? (string) $row->amount : null,
            ];
            $metrics[(int) $row->branch_id]['salesCount'] += (int) $row->total;
        }

        $purchases = DB::table('operations_purchase_orders as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('orders.tenant_id', $tenant->getKey())
            ->where('orders.workspace_id', $workspace->getKey())
            ->whereIn('warehouses.branch_id', $branchIds)
            ->when($fromUtc, fn (Builder $query) => $query->where('orders.created_at', '>=', $fromUtc))
            ->when($toExclusiveUtc, fn (Builder $query) => $query->where('orders.created_at', '<', $toExclusiveUtc))
            ->select('warehouses.branch_id', 'orders.status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('warehouses.branch_id', 'orders.status')
            ->get();

        foreach ($purchases as $row) {
            $metrics[(int) $row->branch_id]['purchaseOrders'] += (int) $row->total;
            $metrics[(int) $row->branch_id]['purchaseStatuses'][$row->status] = (int) $row->total;
        }

        if ($canViewFinancials) {
            $cashShifts = DB::table('operations_cash_shifts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('branch_id', $branchIds)
                ->when($fromUtc, fn (Builder $query) => $query->where('opened_at', '>=', $fromUtc))
                ->when($toExclusiveUtc, fn (Builder $query) => $query->where('opened_at', '<', $toExclusiveUtc))
                ->select('branch_id', 'status')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('branch_id', 'status')
                ->get();

            foreach ($cashShifts as $row) {
                $metrics[(int) $row->branch_id]['cashShifts'][$row->status] = (int) $row->total;
            }
        }

        $restaurantOrders = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('branch_id', $branchIds)
            ->when($fromUtc, fn (Builder $query) => $query->where('created_at', '>=', $fromUtc))
            ->when($toExclusiveUtc, fn (Builder $query) => $query->where('created_at', '<', $toExclusiveUtc))
            ->select('branch_id', 'status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('branch_id', 'status')
            ->get();

        foreach ($restaurantOrders as $row) {
            $metrics[(int) $row->branch_id]['restaurantOrders'] += (int) $row->total;
            $metrics[(int) $row->branch_id]['restaurantStatuses'][$row->status] = (int) $row->total;
        }

        $gamingSessions = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('branch_id', $branchIds)
            ->when($fromUtc, fn (Builder $query) => $query->where('started_at', '>=', $fromUtc))
            ->when($toExclusiveUtc, fn (Builder $query) => $query->where('started_at', '<', $toExclusiveUtc))
            ->select('branch_id', 'status')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(COALESCE(duration_seconds, 0)) as duration_seconds')
            ->groupBy('branch_id', 'status')
            ->get();

        foreach ($gamingSessions as $row) {
            $metrics[(int) $row->branch_id]['gamingSessions'] += (int) $row->total;
            $metrics[(int) $row->branch_id]['gamingDurationSeconds'] += (int) $row->duration_seconds;
            $metrics[(int) $row->branch_id]['gamingStatuses'][$row->status] = (int) $row->total;
        }

        $outgoingTransfers = DB::table('branch_operation_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('source_branch_id', $branchIds)
            ->when($fromUtc, fn (Builder $query) => $query->where('created_at', '>=', $fromUtc))
            ->when($toExclusiveUtc, fn (Builder $query) => $query->where('created_at', '<', $toExclusiveUtc))
            ->select('source_branch_id as branch_id', 'status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('source_branch_id', 'status')
            ->get();

        foreach ($outgoingTransfers as $row) {
            $metrics[(int) $row->branch_id]['outgoingTransfers'] += (int) $row->total;
            $metrics[(int) $row->branch_id]['outgoingTransferStatuses'][$row->status] = (int) $row->total;
        }

        $incomingTransfers = DB::table('branch_operation_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('destination_branch_id', $branchIds)
            ->when($fromUtc, fn (Builder $query) => $query->where('created_at', '>=', $fromUtc))
            ->when($toExclusiveUtc, fn (Builder $query) => $query->where('created_at', '<', $toExclusiveUtc))
            ->select('destination_branch_id as branch_id', 'status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('destination_branch_id', 'status')
            ->get();

        foreach ($incomingTransfers as $row) {
            $metrics[(int) $row->branch_id]['incomingTransfers'] += (int) $row->total;
            $metrics[(int) $row->branch_id]['incomingTransferStatuses'][$row->status] = (int) $row->total;
        }

        if ($canViewFinancials) {
            $this->attachFinancialMetrics(
                $metrics,
                $tenant,
                $workspace,
                $branchIds,
                $fromUtc,
                $toExclusiveUtc,
            );
        }

        return $metrics;
    }

    private function attachFinancialMetrics(
        array &$metrics,
        Tenant $tenant,
        Workspace $workspace,
        Collection $branchIds,
        ?string $fromUtc,
        ?string $toExclusiveUtc,
    ): void {
        $financialEntries = DB::table('ledger_entries as entries')
            ->leftJoin('ledger_entries as original', function ($join): void {
                $join->on('original.tenant_id', '=', 'entries.tenant_id')
                    ->on('original.workspace_id', '=', 'entries.workspace_id')
                    ->on('original.id', '=', 'entries.reversal_of_id');
            })
            ->where('entries.tenant_id', $tenant->getKey())
            ->where('entries.workspace_id', $workspace->getKey())
            ->whereIn('entries.branch_id', $branchIds)
            ->when($fromUtc, fn (Builder $query) => $query->where('entries.occurred_at', '>=', $fromUtc))
            ->when($toExclusiveUtc, fn (Builder $query) => $query->where('entries.occurred_at', '<', $toExclusiveUtc))
            ->select('entries.branch_id', 'entries.currency')
            ->selectRaw("
                SUM(
                    CASE
                        WHEN entries.type = 'income' THEN entries.amount
                        WHEN entries.type = 'reversal' AND original.type = 'income' THEN -entries.amount
                        ELSE 0
                    END
                ) as income_total
            ")
            ->selectRaw("
                SUM(
                    CASE
                        WHEN entries.type = 'expense' THEN entries.amount
                        WHEN entries.type = 'reversal' AND original.type = 'expense' THEN -entries.amount
                        ELSE 0
                    END
                ) as expense_total
            ")
            ->selectRaw("
                SUM(
                    CASE
                        WHEN entries.type = 'income' THEN entries.amount
                        WHEN entries.type = 'reversal' AND original.type = 'income' THEN -entries.amount
                        WHEN entries.type = 'expense' THEN -entries.amount
                        WHEN entries.type = 'reversal' AND original.type = 'expense' THEN entries.amount
                        ELSE 0
                    END
                ) as net_total
            ")
            ->groupBy('entries.branch_id', 'entries.currency')
            ->get();

        foreach ($financialEntries as $row) {
            $metrics[(int) $row->branch_id]['financial'][] = [
                'currency' => $row->currency,
                'income' => (string) $row->income_total,
                'expense' => (string) $row->expense_total,
                'net' => (string) $row->net_total,
            ];
        }
    }

    private function isOrganizationManager(
        Tenant $tenant,
        Workspace $workspace,
        Organization $organization,
        User $actor,
    ): bool {
        return DB::table('branch_memberships as membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'membership.branch_id')
                    ->on('branches.tenant_id', '=', 'membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'membership.workspace_id');
            })
            ->where('membership.tenant_id', $tenant->getKey())
            ->where('membership.workspace_id', $workspace->getKey())
            ->where('membership.user_id', $actor->getKey())
            ->where('membership.role', 'organization_manager')
            ->where('membership.status', 'active')
            ->where('branches.organization_id', $organization->getKey())
            ->exists();
    }

    private function emptyMetrics(bool $canViewFinancials): array
    {
        return [
            'activeStaffAssignments' => 0,
            'uniqueStaff' => 0,
            'inventoryMovements' => 0,
            'salesCount' => 0,
            'sales' => [],
            'purchaseOrders' => 0,
            'purchaseStatuses' => [],
            'restaurantOrders' => 0,
            'restaurantStatuses' => [],
            'gamingSessions' => 0,
            'gamingDurationSeconds' => 0,
            'gamingStatuses' => [],
            'cashShifts' => $canViewFinancials ? [] : null,
            'outgoingTransfers' => 0,
            'outgoingTransferStatuses' => [],
            'incomingTransfers' => 0,
            'incomingTransferStatuses' => [],
            'financial' => $canViewFinancials ? [] : null,
        ];
    }
}
