<?php

namespace App\Services\Restaurant;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Operations\SharedOperationsService;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RestaurantService
{
    private const ORDER_STATUSES = [
        'submitted',
        'confirmed',
        'preparing',
        'ready',
        'completed',
        'cancelled',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly RecordAuditEvent $auditEvents,
        private readonly WorkspacePermission $permissions,
        private readonly RecordFinancialTransaction $financialTransactions,
        private readonly SharedOperationsService $operations,
    ) {}

    private function context(
        int $workspaceId,
        int $branchId,
        User $actor,
        bool $write = false,
    ): array {
        $tenant = $this->currentTenant->require();
        $shouldLock = $write && DB::transactionLevel() > 0;
        $accountQuery = DB::table('users')->where('id', $actor->getKey());
        if ($write && DB::transactionLevel() > 0) {
            $accountQuery->lockForUpdate();
        }
        $account = $accountQuery->first(['disabled_at']);
        $accountIsEnabled = $account !== null && $account->disabled_at === null;
        $tenantMembershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $tenantMembershipQuery->lockForUpdate();
        }
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);

        if ($shouldLock) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->firstOrFail();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);
        $tenantMembershipExists = $accountIsEnabled
            && $tenantMembershipQuery->first(['user_id']) !== null;

        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $membershipQuery->lockForUpdate();
        }
        $membership = $tenantMembershipExists ? $membershipQuery->first() : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace برای عملیات رستوران لازم است.');
        }


        $organizationQuery = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('business_type', ['restaurant', 'cafe'])
            ->where('status', 'active');
        if ($shouldLock) {
            $organizationQuery->lockForUpdate();
        }
        $organization = $organizationQuery->first();

        abort_unless($organization, 404, 'Restaurant operations are not enabled for this workspace.');

        $branchQuery = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active');
        if ($shouldLock) {
            $branchQuery->lockForUpdate();
        }
        $branch = $branchQuery->first();

        abort_unless($branch, 404);

        $tenantMembershipExists = $accountIsEnabled
            && $tenantMembershipQuery->first(['user_id']) !== null;

        $anyBranchMembershipQuery = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $anyBranchMembershipQuery->lockForUpdate();
        }
        $hasAnyBranchMembership = $anyBranchMembershipQuery->first(['id']) !== null;

        $branchManagerQuery = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('role', 'branch_manager')
            ->where('status', 'active');
        if ($shouldLock) {
            $branchManagerQuery->lockForUpdate();
        }
        $hasBranchManagerAssignment = $branchManagerQuery->first(['id']) !== null;

        $workspaceWideRole = in_array($membership->role, ['owner', 'admin', 'manager'], true)
            || (! $hasAnyBranchMembership
                && ! $hasBranchManagerAssignment
                && $this->permissions->allows($membership->role, 'restaurant.view', (int) $workspace->getKey()));
        $branchMembershipQuery = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $branchMembershipQuery->lockForUpdate();
        }
        $branchMembership = $branchMembershipQuery->first();

        $organizationManagerQuery = DB::table('branch_memberships as branch_membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'branch_membership.branch_id')
                    ->on('branches.tenant_id', '=', 'branch_membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'branch_membership.workspace_id');
            })
            ->where('branch_membership.tenant_id', $tenant->getKey())
            ->where('branch_membership.workspace_id', $workspace->getKey())
            ->where('branch_membership.user_id', $actor->getKey())
            ->where('branch_membership.role', 'organization_manager')
            ->where('branch_membership.status', 'active')
            ->where('branches.organization_id', $organization->id);
        if ($shouldLock) {
            $organizationManagerQuery->lockForUpdate();
        }
        $organizationManager = $organizationManagerQuery->first() !== null;

        $workspaceCanManage = $this->permissions->allows($membership->role, 'restaurant.manage', (int) $workspace->getKey());
        $branchCanManage = $organizationManager
            || ($branchMembership && $branchMembership->role === 'branch_manager');
        $canManage = $workspaceCanManage || $branchCanManage;

        if ($write) {
            if (! $canManage) {
                throw new AuthorizationException('مجوز مدیریت عملیات رستوران در این شعبه را ندارید.');
            }

            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        } elseif (! $workspaceWideRole && ! $branchMembership && ! $organizationManager) {
            throw new AuthorizationException('برای مشاهده عملیات رستوران این شعبه، عضویت شعبه‌ای فعال لازم است.');
        }

        return [$tenant, $workspace, $branch, strtoupper($organization->currency), $canManage];
    }

    private function accessibleBranches(int $workspaceId, User $actor)
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('business_type', ['restaurant', 'cafe'])
            ->where('status', 'active')
            ->first();

        abort_unless($organization, 404);

        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();
        $tenantMembershipExists = $accountIsEnabled && DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        $membership = $tenantMembershipExists
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace برای مشاهده شعب رستوران لازم است.');
        }

        $branchMemberships = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->get(['branch_id', 'role']);

        $workspaceWideRole = in_array($membership->role, ['owner', 'admin', 'manager'], true)
            || ($branchMemberships->isEmpty()
                && $this->permissions->allows($membership->role, 'restaurant.view', (int) $workspace->getKey()));

        $organizationManager = DB::table('branch_memberships as branch_membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'branch_membership.branch_id')
                    ->on('branches.tenant_id', '=', 'branch_membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'branch_membership.workspace_id');
            })
            ->where('branch_membership.tenant_id', $tenant->getKey())
            ->where('branch_membership.workspace_id', $workspace->getKey())
            ->where('branch_membership.user_id', $actor->getKey())
            ->where('branch_membership.role', 'organization_manager')
            ->where('branch_membership.status', 'active')
            ->where('branches.organization_id', $organization->id)
            ->exists();

        $query = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->id)
            ->where('status', 'active');

        if (! $workspaceWideRole && ! $organizationManager) {
            $allowedIds = $branchMemberships->pluck('branch_id')->map(static fn ($id): int => (int) $id)->all();
            if ($allowedIds === []) {
                throw new AuthorizationException('عضویت فعال شعبه برای مشاهده عملیات رستوران لازم است.');
            }
            $query->whereIn('id', $allowedIds);
        }

        return $query
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'code', 'is_main']);
    }

    public function workspaceEntryBranchId(int $workspaceId, User $actor): ?int
    {
        $branch = $this->accessibleBranches($workspaceId, $actor)->first();

        if ($branch) {
            return (int) $branch->id;
        }

        $tenant = $this->currentTenant->require();
        $hasActiveWorkspaceBranch = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('status', 'active')
            ->exists();

        // A missing accessible branch is not a setup case when active branches
        // exist but the current user has no access to them.
        abort_if($hasActiveWorkspaceBranch, 403);

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        abort_unless(
            $this->permissions->allows($workspaceRole, 'branches.view', $workspaceId),
            403,
        );

        return null;
    }

    public function pageData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $branch, $currency, $canManage] = $this->context(
            $workspaceId,
            $branchId,
            $actor,
        );
        $availableBranches = $this->accessibleBranches($workspaceId, $actor)
            ->map(fn (object $item): array => [
                'id' => (int) $item->id,
                'name' => $item->name,
                'code' => $item->code,
                'isMain' => (bool) $item->is_main,
                'isActive' => (int) $item->id === (int) $branch->id,
            ])
            ->values();

        $scope = fn ($query) => $query
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $isWorkspaceWritable = $this->entitlements
            ->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());
        $canManage = $canManage && $isWorkspaceWritable;
        $canViewFinance = $this->permissions->allows($workspaceRole, 'finance.view', (int) $workspace->getKey())
            || $this->permissions->allows($workspaceRole, 'finance.manage', (int) $workspace->getKey());
        $canSettle = $isWorkspaceWritable
            && $this->permissions->allows($workspaceRole, 'finance.manage', (int) $workspace->getKey());
        $reservationNow = now()->utc();

        $orders = $scope(DB::table('restaurant_orders'))
            ->where('branch_id', $branch->id)
            ->whereIn('status', ['submitted', 'confirmed', 'preparing', 'ready', 'completed', 'cancelled'])
            ->orderByDesc('id')
            ->limit(100)
            ->get([
                'id',
                'branch_id',
                'table_id',
                'channel',
                'status',
                'revision',
                'currency',
                'notes',
                'created_at',
                'updated_at',
            ]);
        $orderItems = DB::table('restaurant_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('order_id', $orders->pluck('id'))
            ->orderBy('id')
            ->get([
                'id',
                'tenant_id',
                'workspace_id',
                'order_id',
                'menu_item_id',
                'item_name',
                'quantity',
                ...($canViewFinance ? ['unit_price'] : []),
                'currency',
                'notes',
                'created_at',
                'updated_at',
            ])
            ->groupBy('order_id');
        $orderItemModifiers = DB::table('restaurant_order_item_modifiers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('order_item_id', $orderItems->flatten()->pluck('id'))
            ->orderBy('id')
            ->get([
                'id',
                'order_item_id',
                'modifier_name',
                ...($canViewFinance ? ['price_delta'] : []),
                'currency',
            ])
            ->groupBy('order_item_id');

        $settlements = $canViewFinance
            ? DB::table('restaurant_order_settlements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('order_id', $orders->pluck('id'))
                ->whereNull('bill_id')
                ->get(['id', 'order_id', 'amount', 'currency', 'settled_at', 'ledger_entry_id'])
                ->keyBy('order_id')
            : collect();

        $billRows = $canViewFinance
            ? DB::table('restaurant_order_bills')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('order_id', $orders->pluck('id'))
                ->orderBy('id')
                ->get()
            : collect();
        $billItems = $billRows->isNotEmpty()
            ? DB::table('restaurant_order_bill_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('bill_id', $billRows->pluck('id'))
                ->orderBy('id')
                ->get()
                ->groupBy('bill_id')
            : collect();
        $billPayments = $billRows->isNotEmpty()
            ? DB::table('restaurant_order_settlements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('bill_id', $billRows->pluck('id'))
                ->orderBy('settled_at')
                ->get()
                ->groupBy('bill_id')
            : collect();
        $billsByOrder = $billRows->groupBy('order_id');

        $configurationEvents = DB::table('restaurant_configuration_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where(function ($query) use ($branch): void {
                $query->whereNull('events.branch_id')
                    ->orWhere('events.branch_id', $branch->id);
            })
            ->orderByDesc('events.occurred_at')
            ->limit(500)
            ->get([
                'events.id',
                'events.branch_id',
                'events.subject_type',
                'events.subject_id',
                'events.from_state',
                'events.to_state',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->map(fn (object $event): array => [
                'id' => (int) $event->id,
                'branchId' => $event->branch_id === null ? null : (int) $event->branch_id,
                'subjectType' => $event->subject_type,
                'subjectId' => (int) $event->subject_id,
                'fromState' => $event->from_state,
                'toState' => $event->to_state,
                'reason' => $event->reason,
                'actorName' => $event->actor_name,
                'occurredAt' => $event->occurred_at,
            ])
            ->values();

        $orderEvents = DB::table('restaurant_order_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->whereIn('events.order_id', $orders->pluck('id'))
            ->orderBy('events.occurred_at')
            ->orderBy('events.id')
            ->get([
                'events.id',
                'events.order_id',
                'events.from_status',
                'events.to_status',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->groupBy('order_id');

        $nowTimestamp = now()->getTimestamp();
        $orders->transform(static function (object $order) use ($orderEvents, $nowTimestamp): object {
            $latestEvent = $orderEvents->get($order->id, collect())->last();
            $statusStartedAt = $latestEvent !== null && $latestEvent->to_status === $order->status
                ? $latestEvent->occurred_at
                : $order->created_at;
            $order->statusElapsedSeconds = max(
                0,
                $nowTimestamp - strtotime((string) $statusStartedAt),
            );

            return $order;
        });

        return [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'currency' => $currency,
            ],
            'branches' => $availableBranches,
            'branch' => [
                'id' => $branch->id,
                'name' => $branch->name,
            ],
            'canManage' => $canManage,
            'restaurantInventory' => $this->restaurantInventoryPageData($tenant, $workspace, $branch, $canManage),
            'configurationEvents' => $configurationEvents,
            'menuCategories' => $scope(DB::table('restaurant_menu_categories'))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'sort_order', 'status', 'revision']),
            'menuItems' => DB::table('restaurant_menu_items')
                ->join('restaurant_menu_categories as categories', function ($join): void {
                    $join->on('categories.id', '=', 'restaurant_menu_items.category_id')
                        ->on('categories.tenant_id', '=', 'restaurant_menu_items.tenant_id')
                        ->on('categories.workspace_id', '=', 'restaurant_menu_items.workspace_id');
                })
                ->where('restaurant_menu_items.tenant_id', $tenant->getKey())
                ->where('restaurant_menu_items.workspace_id', $workspace->getKey())
                ->orderBy('restaurant_menu_items.name')
                ->get([
                    'restaurant_menu_items.id',
                    'restaurant_menu_items.category_id',
                    'restaurant_menu_items.name',
                    'restaurant_menu_items.description',
                    ...($canViewFinance ? ['restaurant_menu_items.price'] : []),
                    'restaurant_menu_items.currency',
                    'restaurant_menu_items.is_available',
                    'restaurant_menu_items.revision',
                    'categories.status as category_status',
                ])
                ->map(fn (object $item): array => [
                    'id' => (int) $item->id,
                    'category_id' => (int) $item->category_id,
                    'name' => $item->name,
                    'description' => $item->description,
                    'price' => $canViewFinance && isset($item->price) ? (string) $item->price : null,
                    'currency' => $item->currency,
                    'is_available' => (bool) $item->is_available,
                    'revision' => (int) $item->revision,
                    'category_status' => $item->category_status,
                ])
                ->values(),
            'modifierGroups' => $scope(DB::table('restaurant_modifier_groups'))
                ->orderBy('name')
                ->get(['id', 'name', 'min_selections', 'max_selections', 'status', 'revision']),
            'modifiers' => DB::table('restaurant_modifiers')
                ->join('restaurant_modifier_groups as groups', function ($join): void {
                    $join->on('groups.id', '=', 'restaurant_modifiers.group_id')
                        ->on('groups.tenant_id', '=', 'restaurant_modifiers.tenant_id')
                        ->on('groups.workspace_id', '=', 'restaurant_modifiers.workspace_id');
                })
                ->where('restaurant_modifiers.tenant_id', $tenant->getKey())
                ->where('restaurant_modifiers.workspace_id', $workspace->getKey())
                ->orderBy('restaurant_modifiers.name')
                ->get([
                    'restaurant_modifiers.id',
                    'restaurant_modifiers.group_id',
                    'restaurant_modifiers.name',
                    ...($canViewFinance ? ['restaurant_modifiers.price_delta'] : []),
                    'restaurant_modifiers.currency',
                    'restaurant_modifiers.is_available',
                    'restaurant_modifiers.revision',
                    'groups.status as group_status',
                ])
                ->map(fn (object $modifier): array => [
                    'id' => (int) $modifier->id,
                    'group_id' => (int) $modifier->group_id,
                    'name' => $modifier->name,
                    'price_delta' => $canViewFinance && isset($modifier->price_delta) ? (string) $modifier->price_delta : null,
                    'currency' => $modifier->currency,
                    'is_available' => (bool) $modifier->is_available,
                    'revision' => (int) $modifier->revision,
                    'group_status' => $modifier->group_status,
                ])
                ->values(),
            'menuItemModifierGroups' => $scope(DB::table('restaurant_menu_item_modifier_groups'))
                ->orderBy('menu_item_id')
                ->get(['menu_item_id', 'group_id']),
            'areas' => $scope(DB::table('restaurant_dining_areas'))
                ->where('branch_id', $branch->id)
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name']),
            'financialAccounts' => $canViewFinance
                ? DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true)
                    ->where('currency', $currency)
                    ->where(function ($query) use ($branch): void {
                        $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                    })
                    ->orderBy('name')
                    ->get(['id', 'name', 'currency', 'branch_id'])
                    ->values()
                : collect(),
            'incomeCategories' => $canViewFinance
                ? DB::table('financial_categories')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('type', 'income')
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->values()
                : collect(),
            'tables' => $scope(DB::table('restaurant_dining_tables'))
                ->where('branch_id', $branch->id)
                ->orderBy('table_number')
                ->get(['id', 'area_id', 'table_number', 'capacity', 'status', 'revision']),
            'arrivedReservations' => DB::table('restaurant_reservations as reservations')
                ->join('restaurant_dining_tables as tables', function ($join): void {
                    $join->on('tables.id', '=', 'reservations.table_id')
                        ->on('tables.tenant_id', '=', 'reservations.tenant_id')
                        ->on('tables.workspace_id', '=', 'reservations.workspace_id')
                        ->on('tables.branch_id', '=', 'reservations.branch_id');
                })
                ->where('reservations.tenant_id', $tenant->getKey())
                ->where('reservations.workspace_id', $workspace->getKey())
                ->where('reservations.branch_id', $branch->id)
                ->where('reservations.status', 'arrived')
                ->where('reservations.starts_at', '<=', $reservationNow)
                ->where('reservations.ends_at', '>', $reservationNow)
                ->orderBy('reservations.starts_at')
                ->get([
                    'reservations.id',
                    'reservations.guest_name',
                    'reservations.table_id',
                    'reservations.starts_at',
                    'reservations.ends_at',
                    'reservations.revision',
                    'tables.table_number',
                ])
                ->map(fn (object $reservation): array => [
                    'id' => (int) $reservation->id,
                    'guestName' => $reservation->guest_name,
                    'tableId' => (int) $reservation->table_id,
                    'tableNumber' => $reservation->table_number,
                    'startsAt' => $reservation->starts_at,
                    'endsAt' => $reservation->ends_at,
                    'revision' => (int) $reservation->revision,
                ])->values(),
            'canSettle' => $canSettle,
            'canViewFinance' => $canViewFinance,
            'orders' => $orders->map(fn (object $order): array => [
                ...(array) $order,
                'items' => $orderItems->get($order->id, collect())
                    ->map(fn (object $item): array => [
                        ...(array) $item,
                        'unit_price' => $canViewFinance && isset($item->unit_price)
                            ? (string) $item->unit_price
                            : null,
                        'modifiers' => $orderItemModifiers->get($item->id, collect())
                            ->map(fn (object $modifier): array => [
                                ...(array) $modifier,
                                'price_delta' => $canViewFinance && isset($modifier->price_delta)
                                    ? (string) $modifier->price_delta
                                    : null,
                            ])
                            ->values(),
                    ])
                    ->values(),
                'totalAmount' => $canViewFinance
                    ? $this->calculateOrderAmount(
                        $orderItems->get($order->id, collect()),
                        $orderItemModifiers,
                    )
                    : null,
                'settlement' => $canViewFinance && isset($settlements[$order->id])
                    ? [
                        'amount' => (string) $settlements[$order->id]->amount,
                        'currency' => $settlements[$order->id]->currency,
                        'settledAt' => $settlements[$order->id]->settled_at,
                        'ledgerEntryId' => (int) $settlements[$order->id]->ledger_entry_id,
                    ]
                    : null,
                'bills' => $canViewFinance
                    ? $billsByOrder->get($order->id, collect())->map(fn (object $bill): array => [
                        'id' => (int) $bill->id,
                        'billNumber' => $bill->bill_number,
                        'label' => $bill->label,
                        'currency' => $bill->currency,
                        'subtotalAmount' => (string) $bill->subtotal_amount,
                        'discountType' => $bill->discount_type,
                        'discountValue' => (string) $bill->discount_value,
                        'discountAmount' => (string) $bill->discount_amount,
                        'taxRate' => (string) $bill->tax_rate,
                        'taxAmount' => (string) $bill->tax_amount,
                        'totalAmount' => (string) $bill->total_amount,
                        'paidAmount' => (string) $bill->paid_amount,
                        'remainingAmount' => Decimal::subtract((string) $bill->total_amount, (string) $bill->paid_amount),
                        'status' => $bill->status,
                        'revision' => (int) $bill->revision,
                        'items' => $billItems->get($bill->id, collect())->map(fn (object $item): array => [
                            'id' => (int) $item->id,
                            'orderItemId' => (int) $item->order_item_id,
                            'itemName' => $item->item_name,
                            'quantity' => (string) $item->quantity,
                            'unitAmount' => (string) $item->unit_amount,
                            'lineTotal' => (string) $item->line_total,
                            'currency' => $item->currency,
                        ])->values()->all(),
                        'payments' => $billPayments->get($bill->id, collect())->map(fn (object $payment): array => [
                            'amount' => (string) $payment->amount,
                            'currency' => $payment->currency,
                            'settledAt' => $payment->settled_at,
                            'ledgerEntryId' => (int) $payment->ledger_entry_id,
                        ])->values()->all(),
                    ])->values()->all()
                    : [],
                'events' => $orderEvents->get($order->id, collect())
                    ->map(fn (object $event): array => [
                        'id' => (int) $event->id,
                        'fromStatus' => $event->from_status,
                        'toStatus' => $event->to_status,
                        'reason' => $event->reason,
                        'actorName' => $event->actor_name,
                        'occurredAt' => $event->occurred_at,
                    ])
                    ->values(),
            ])->values(),
        ];
    }

    /**
     * Return branch-scoped operational stock and the latest immutable recipes.
     * Financial valuation is deliberately omitted from this payload.
     */
    private function restaurantInventoryPageData(
        $tenant,
        Workspace $workspace,
        object $branch,
        bool $canManage,
    ): array {
        if (! $canManage) {
            return [
                'canManage' => false,
                'warehouseId' => null,
                'settingRevision' => null,
                'warehouses' => [],
                'products' => [],
                'recipes' => [],
            ];
        }

        $setting = DB::table('restaurant_inventory_settings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->first();

        $warehouses = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (object $warehouse): array => [
                'id' => (int) $warehouse->id,
                'name' => (string) $warehouse->name,
                'code' => (string) $warehouse->code,
            ])->values()->all();

        $products = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->where('type', 'product')
            ->where('track_inventory', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit']);

        $balances = collect();
        if ($setting !== null) {
            $balances = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $setting->warehouse_id)
                ->whereIn('product_id', $products->pluck('id'))
                ->get(['product_id', 'quantity', 'reserved_quantity'])
                ->keyBy('product_id');
        }

        $menuItemIds = DB::table('restaurant_menu_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $recipes = collect();
        if ($menuItemIds !== []) {
            $latest = DB::table('restaurant_menu_item_recipes')
                ->select('menu_item_id', DB::raw('MAX(revision) as latest_revision'))
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('menu_item_id', $menuItemIds)
                ->groupBy('menu_item_id');

            $recipes = DB::table('restaurant_menu_item_recipes as recipes')
                ->joinSub($latest, 'latest_recipes', function ($join): void {
                    $join->on('latest_recipes.menu_item_id', '=', 'recipes.menu_item_id')
                        ->on('latest_recipes.latest_revision', '=', 'recipes.revision');
                })
                ->where('recipes.tenant_id', $tenant->getKey())
                ->where('recipes.workspace_id', $workspace->getKey())
                ->orderBy('recipes.menu_item_id')
                ->get([
                    'recipes.id',
                    'recipes.menu_item_id',
                    'recipes.revision',
                    'recipes.is_active',
                ]);
        }

        $ingredients = collect();
        if ($recipes->isNotEmpty()) {
            $ingredients = DB::table('restaurant_menu_item_recipe_ingredients as ingredients')
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'ingredients.product_id')
                        ->on('products.tenant_id', '=', 'ingredients.tenant_id')
                        ->on('products.workspace_id', '=', 'ingredients.workspace_id');
                })
                ->where('ingredients.tenant_id', $tenant->getKey())
                ->where('ingredients.workspace_id', $workspace->getKey())
                ->whereIn('ingredients.recipe_id', $recipes->pluck('id'))
                ->orderBy('ingredients.sort_order')
                ->orderBy('products.name')
                ->get([
                    'ingredients.recipe_id',
                    'ingredients.product_id',
                    'ingredients.quantity_per_serving',
                    'ingredients.unit_snapshot',
                    'products.name as product_name',
                ])
                ->groupBy('recipe_id');
        }

        return [
            'canManage' => true,
            'warehouseId' => $setting === null ? null : (int) $setting->warehouse_id,
            'settingRevision' => $setting === null ? 0 : (int) $setting->revision,
            'warehouses' => $warehouses,
            'products' => $products->map(function (object $product) use ($balances): array {
                $balance = $balances->get($product->id);
                $available = $balance === null
                    ? '0.0000'
                    : Decimal::subtract(
                        (string) $balance->quantity,
                        (string) ($balance->reserved_quantity ?? '0.0000'),
                    );

                return [
                    'id' => (int) $product->id,
                    'sku' => (string) $product->sku,
                    'name' => (string) $product->name,
                    'unit' => (string) $product->unit,
                    'availableQuantity' => $available,
                ];
            })->values()->all(),
            'recipes' => $recipes->map(fn (object $recipe): array => [
                'menuItemId' => (int) $recipe->menu_item_id,
                'revision' => (int) $recipe->revision,
                'isActive' => (bool) $recipe->is_active,
                'ingredients' => $ingredients->get($recipe->id, collect())
                    ->map(fn (object $ingredient): array => [
                        'productId' => (int) $ingredient->product_id,
                        'productName' => (string) $ingredient->product_name,
                        'quantityPerServing' => (string) $ingredient->quantity_per_serving,
                        'unit' => (string) $ingredient->unit_snapshot,
                    ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * Preview recipe requirements against the branch's current free stock.
     *
     * This method is read-only. Order submission remains the only operation
     * that creates ingredient reservations.
     *
     * @return array{
     *   menuItemId:int,
     *   menuItemName:string,
     *   recipeRevision:int,
     *   servings:int,
     *   warehouseId:int,
     *   warehouseName:string,
     *   canProduce:bool,
     *   previewOnly:bool,
     *   ingredients:list<array{productId:int,productName:string,requiredQuantity:string,availableQuantity:string,shortfallQuantity:string,unit:string,sufficient:bool}>
     * }
     */
    public function previewMenuItemRecipeAvailability(
        int $workspaceId,
        int $branchId,
        int $menuItemId,
        int $servings,
        User $actor,
    ): array {
        if ($servings < 1 || $servings > 10000) {
            throw ValidationException::withMessages([
                'servings' => 'تعداد پرس برای پیش‌نمایش باید بین ۱ تا ۱۰۰۰۰ باشد.',
            ]);
        }

        [$tenant, $workspace, $branch] = $this->context(
            $workspaceId,
            $branchId,
            $actor,
            true,
        );

        $menuItem = DB::table('restaurant_menu_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $menuItemId)
            ->first(['id', 'name', 'is_available']);

        abort_unless($menuItem && (bool) $menuItem->is_available, 404);

        $setting = DB::table('restaurant_inventory_settings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->first(['warehouse_id']);

        if ($setting === null) {
            throw ValidationException::withMessages([
                'inventory' => 'برای این شعبه هنوز انبار مواد اولیه متصل نشده است.',
            ]);
        }

        $warehouse = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('id', $setting->warehouse_id)
            ->where('status', 'active')
            ->first(['id', 'name']);

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'inventory' => 'انبار متصل به شعبه فعال نیست؛ ابتدا اتصال انبار را اصلاح کنید.',
            ]);
        }

        $recipe = DB::table('restaurant_menu_item_recipes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('menu_item_id', $menuItemId)
            ->orderByDesc('revision')
            ->first(['id', 'revision', 'is_active']);

        if ($recipe === null || ! (bool) $recipe->is_active) {
            throw ValidationException::withMessages([
                'recipe' => 'برای این قلم منو نسخه فعال دستور مواد ذخیره نشده است.',
            ]);
        }

        $recipeIngredientCount = DB::table('restaurant_menu_item_recipe_ingredients')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('recipe_id', $recipe->id)
            ->count();

        $ingredients = DB::table('restaurant_menu_item_recipe_ingredients as ingredients')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'ingredients.product_id')
                    ->on('products.tenant_id', '=', 'ingredients.tenant_id')
                    ->on('products.workspace_id', '=', 'ingredients.workspace_id');
            })
            ->where('ingredients.tenant_id', $tenant->getKey())
            ->where('ingredients.workspace_id', $workspace->getKey())
            ->where('ingredients.recipe_id', $recipe->id)
            ->orderBy('ingredients.sort_order')
            ->orderBy('products.name')
            ->get([
                'ingredients.product_id',
                'ingredients.quantity_per_serving',
                'ingredients.unit_snapshot',
                'products.name as product_name',
                'products.status as product_status',
                'products.type as product_type',
                'products.track_inventory',
                'products.unit as current_unit',
            ]);

        if (
            $recipeIngredientCount < 1
            || $ingredients->count() !== $recipeIngredientCount
            || $ingredients->contains(fn (object $ingredient): bool => (
                $ingredient->product_status !== 'active'
                || $ingredient->product_type !== 'product'
                || ! (bool) $ingredient->track_inventory
                || (string) $ingredient->current_unit !== (string) $ingredient->unit_snapshot
            ))
        ) {
            throw ValidationException::withMessages([
                'recipe' => 'یکی از مواد اولیه دستور فعال نیست یا مشخصات واحد آن تغییر کرده است؛ ابتدا دستور مواد را بازبینی کنید.',
            ]);
        }

        $balances = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouse->id)
            ->whereIn('product_id', $ingredients->pluck('product_id'))
            ->get(['product_id', 'quantity', 'reserved_quantity'])
            ->keyBy('product_id');

        $canProduce = true;
        $previewIngredients = $ingredients->map(function (object $ingredient) use (
            $balances,
            $servings,
            &$canProduce,
        ): array {
            try {
                $required = Decimal::multiply(
                    (string) $ingredient->quantity_per_serving,
                    (string) $servings,
                );
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages([
                    'servings' => 'مقدار موردنیاز مواد از محدوده عددی پشتیبانی‌شده بیشتر است.',
                ]);
            }

            $balance = $balances->get($ingredient->product_id);
            $available = $balance === null
                ? '0.0000'
                : Decimal::subtract(
                    (string) $balance->quantity,
                    (string) ($balance->reserved_quantity ?? '0.0000'),
                );
            $sufficient = Decimal::compare($available, $required) >= 0;
            $shortfall = $sufficient
                ? '0.0000'
                : Decimal::subtract($required, $available);

            if (! $sufficient) {
                $canProduce = false;
            }

            return [
                'productId' => (int) $ingredient->product_id,
                'productName' => (string) $ingredient->product_name,
                'requiredQuantity' => $required,
                'availableQuantity' => $available,
                'shortfallQuantity' => $shortfall,
                'unit' => (string) $ingredient->unit_snapshot,
                'sufficient' => $sufficient,
            ];
        })->values()->all();

        return [
            'menuItemId' => (int) $menuItem->id,
            'menuItemName' => (string) $menuItem->name,
            'recipeRevision' => (int) $recipe->revision,
            'servings' => $servings,
            'warehouseId' => (int) $warehouse->id,
            'warehouseName' => (string) $warehouse->name,
            'canProduce' => $canProduce,
            'previewOnly' => true,
            'ingredients' => $previewIngredients,
        ];
    }

    public function setInventoryWarehouse(
        int $workspaceId,
        int $branchId,
        User $actor,
        int $warehouseId,
        int $expectedRevision,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $actor,
            $warehouseId,
            $expectedRevision,
            $idempotencyKey,
        ): void {
            [$tenant, $workspace, $branch] = $this->context(
                $workspaceId,
                $branchId,
                $actor,
                true,
            );
            $this->assertRestaurantIdempotencyKey($idempotencyKey);

            $payloadHash = hash('sha256', json_encode([
                'branch_id' => (int) $branch->id,
                'warehouse_id' => $warehouseId,
                'expected_revision' => $expectedRevision,
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR));

            $priorEvent = DB::table('restaurant_inventory_setting_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($priorEvent) {
                if (! hash_equals((string) $priorEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای اتصال انبار دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            $lockedBranch = DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $branch->id)
                ->lockForUpdate()
                ->first(['id']);

            abort_unless($lockedBranch, 404);

            $setting = DB::table('restaurant_inventory_settings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->lockForUpdate()
                ->first();

            $currentRevision = $setting === null ? 0 : (int) $setting->revision;
            if ($currentRevision !== $expectedRevision) {
                abort(409, 'تنظیم انبار توسط کاربر دیگری تغییر کرده است؛ صفحه را تازه‌سازی کنید.');
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $warehouseId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['id']);

            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'فقط انبار فعال متعلق به همین شعبه قابل انتخاب است.',
                ]);
            }

            $nextRevision = $currentRevision + 1;
            $previousWarehouseId = $setting === null ? null : (int) $setting->warehouse_id;

            if ($setting === null) {
                $settingId = (int) DB::table('restaurant_inventory_settings')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branch->id,
                    'warehouse_id' => $warehouseId,
                    'revision' => $nextRevision,
                    'updated_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $settingId = (int) $setting->id;
                DB::table('restaurant_inventory_settings')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $settingId)
                    ->update([
                        'warehouse_id' => $warehouseId,
                        'revision' => $nextRevision,
                        'updated_by' => $actor->getKey(),
                        'updated_at' => now(),
                    ]);
            }

            DB::table('restaurant_inventory_setting_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'setting_id' => $settingId,
                'actor_user_id' => $actor->getKey(),
                'from_warehouse_id' => $previousWarehouseId,
                'to_warehouse_id' => $warehouseId,
                'revision' => $nextRevision,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.inventory.warehouse_assigned',
                $settingId,
                [
                    'branch_id' => (int) $branch->id,
                    'warehouse_id' => $warehouseId,
                    'revision' => $nextRevision,
                ],
            );
        });
    }

    public function saveMenuItemRecipe(
        int $workspaceId,
        int $branchId,
        int $menuItemId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $menuItemId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context(
                $workspaceId,
                $branchId,
                $actor,
                true,
            );

            $this->assertRestaurantIdempotencyKey((string) $data['idempotency_key']);

            $menuItem = DB::table('restaurant_menu_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $menuItemId)
                ->lockForUpdate()
                ->first(['id']);

            abort_unless($menuItem, 404);

            $normalizedIngredients = [];
            foreach ($data['ingredients'] as $ingredient) {
                $productId = (int) $ingredient['product_id'];
                try {
                    $quantity = Decimal::add(trim((string) $ingredient['quantity_per_serving']), '0');
                } catch (\InvalidArgumentException) {
                    throw ValidationException::withMessages([
                        'ingredients' => 'مقدار هر ماده اولیه باید عدد معتبر با حداکثر چهار رقم اعشار باشد.',
                    ]);
                }

                if ($productId < 1 || Decimal::compare($quantity, '0') <= 0) {
                    throw ValidationException::withMessages([
                        'ingredients' => 'شناسه کالا و مقدار مصرف هر ماده اولیه باید معتبر و مثبت باشند.',
                    ]);
                }

                $normalizedIngredients[] = [
                    'product_id' => $productId,
                    'quantity_per_serving' => $quantity,
                ];
            }

            $productIds = array_column($normalizedIngredients, 'product_id');
            if (count($productIds) !== count(array_unique($productIds))) {
                throw ValidationException::withMessages([
                    'ingredients' => 'هر کالا فقط یک‌بار در دستور ساخت قابل ثبت است.',
                ]);
            }

            if ((bool) $data['is_active'] && $normalizedIngredients === []) {
                throw ValidationException::withMessages([
                    'ingredients' => 'برای فعال‌کردن دستور ساخت، حداقل یک ماده اولیه لازم است.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'menu_item_id' => $menuItemId,
                'is_active' => (bool) $data['is_active'],
                'ingredients' => $normalizedIngredients,
                'expected_revision' => (int) $data['expected_revision'],
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR));

            $priorRecipe = DB::table('restaurant_menu_item_recipes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($priorRecipe) {
                if (! hash_equals((string) $priorRecipe->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای نسخه دیگری از دستور ساخت استفاده شده است.',
                    ]);
                }

                return (int) $priorRecipe->id;
            }

            $latestRecipe = DB::table('restaurant_menu_item_recipes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('menu_item_id', $menuItemId)
                ->orderByDesc('revision')
                ->lockForUpdate()
                ->first();

            $currentRevision = $latestRecipe === null ? 0 : (int) $latestRecipe->revision;
            if ($currentRevision !== (int) $data['expected_revision']) {
                abort(409, 'دستور ساخت توسط کاربر دیگری تغییر کرده است؛ صفحه را تازه‌سازی کنید.');
            }

            $products = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $productIds)
                ->where('type', 'product')
                ->where('track_inventory', true)
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'unit']);

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages([
                    'ingredients' => 'تمام مواد اولیه باید کالاهای فعال و قابل ردیابی همین فضای کاری باشند.',
                ]);
            }

            $productsById = $products->keyBy('id');
            $nextRevision = $currentRevision + 1;
            $recipeId = (int) DB::table('restaurant_menu_item_recipes')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'menu_item_id' => $menuItemId,
                'revision' => $nextRevision,
                'is_active' => (bool) $data['is_active'],
                'idempotency_key' => $data['idempotency_key'],
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalizedIngredients as $index => $ingredient) {
                $product = $productsById->get($ingredient['product_id']);
                DB::table('restaurant_menu_item_recipe_ingredients')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'recipe_id' => $recipeId,
                    'product_id' => $ingredient['product_id'],
                    'quantity_per_serving' => $ingredient['quantity_per_serving'],
                    'unit_snapshot' => (string) $product->unit,
                    'sort_order' => $index,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.menu.recipe_revision_created',
                $recipeId,
                [
                    'branch_id' => (int) $branch->id,
                    'menu_item_id' => $menuItemId,
                    'revision' => $nextRevision,
                    'ingredient_count' => count($normalizedIngredients),
                    'is_active' => (bool) $data['is_active'],
                ],
            );

            return $recipeId;
        });
    }

    private function calculateOrderAmount($orderItems, $modifiersByItem): string
    {
        $total = '0.0000';

        foreach ($orderItems as $item) {
            $modifierTotal = '0.0000';
            foreach ($modifiersByItem->get($item->id, collect()) as $modifier) {
                $modifierTotal = Decimal::add($modifierTotal, (string) $modifier->price_delta);
            }

            $unitAmount = Decimal::add((string) $item->unit_price, $modifierTotal);
            $lineAmount = Decimal::multiply($unitAmount, (string) $item->quantity);
            $total = Decimal::add($total, $lineAmount);
        }

        return $total;
    }

    public function createBillBatch(
        int $workspaceId,
        int $branchId,
        int $orderId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $orderId, $actor, $data): int {
            [$tenant, $workspace, $branch, $currency] = $this->context(
                $workspaceId,
                $branchId,
                $actor,
                true,
            );
            $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            $currencySettings = $this->currencySettings($tenant, $workspace, $currency);

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای صدور فاکتور معتبر نیست.',
                ]);
            }

            $normalizedBills = [];
            foreach (($data['bills'] ?? []) as $bill) {
                $normalizedItems = [];
                foreach (($bill['items'] ?? []) as $item) {
                    $normalizedItems[] = [
                        'order_item_id' => (int) ($item['order_item_id'] ?? 0),
                        'quantity' => (string) ($item['quantity'] ?? ''),
                    ];
                }

                $normalizedBills[] = [
                    'label' => trim((string) ($bill['label'] ?? '')),
                    'discount_type' => (string) ($bill['discount_type'] ?? 'none'),
                    'discount_value' => (string) ($bill['discount_value'] ?? '0'),
                    'tax_rate' => (string) ($bill['tax_rate'] ?? '0'),
                    'items' => $normalizedItems,
                ];
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'order_id' => $orderId,
                'bills' => $normalizedBills,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $order = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            abort_unless($order, 404);

            $existingByKey = DB::table('restaurant_order_bill_batches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingByKey) {
                if (! hash_equals($existingByKey->payload_hash, $payloadHash)
                    || (int) $existingByKey->order_id !== $orderId
                    || (int) $existingByKey->branch_id !== (int) $branch->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای صدور فاکتور دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingByKey->id;
            }

            if ($order->status !== 'completed') {
                throw ValidationException::withMessages([
                    'order' => 'فقط سفارش تکمیل‌شده قابل صدور فاکتور است.',
                ]);
            }

            if (DB::table('restaurant_order_bill_batches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('order_id', $orderId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'order' => 'برای این سفارش قبلاً فاکتور صادر شده است.',
                ]);
            }

            if (DB::table('restaurant_order_settlements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('order_id', $orderId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'order' => 'سفارش دارای تسویه قبلی است و امکان تبدیل آن به فاکتور تفکیکی وجود ندارد.',
                ]);
            }

            if ($normalizedBills === [] || count($normalizedBills) > 50) {
                throw ValidationException::withMessages([
                    'bills' => 'برای صدور فاکتور، حداقل یک و حداکثر پنجاه بخش لازم است.',
                ]);
            }

            $orderItems = DB::table('restaurant_order_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('order_id', $orderId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($orderItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'سفارش بدون قلم قابل صدور فاکتور نیست.',
                ]);
            }

            $modifiers = DB::table('restaurant_order_item_modifiers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('order_item_id', $orderItems->keys())
                ->orderBy('id')
                ->get()
                ->groupBy('order_item_id');

            $allocated = [];
            $preparedBills = [];

            foreach ($normalizedBills as $billIndex => $bill) {
                $label = trim($bill['label']);
                if ($label === '' || mb_strlen($label) > 100) {
                    throw ValidationException::withMessages([
                        'bills.'.$billIndex.'.label' => 'عنوان فاکتور باید بین یک تا صد نویسه باشد.',
                    ]);
                }

                if (! in_array($bill['discount_type'], ['none', 'fixed', 'percent'], true)) {
                    throw ValidationException::withMessages([
                        'bills.'.$billIndex.'.discount_type' => 'نوع تخفیف معتبر نیست.',
                    ]);
                }

                if ($bill['items'] === [] || count($bill['items']) > 100) {
                    throw ValidationException::withMessages([
                        'bills.'.$billIndex.'.items' => 'هر فاکتور باید حداقل یک قلم داشته باشد.',
                    ]);
                }

                $subtotal = '0.0000';
                $preparedItems = [];
                $seenItemIds = [];

                foreach ($bill['items'] as $itemIndex => $line) {
                    $orderItemId = $line['order_item_id'];
                    $quantity = $line['quantity'];

                    if ($orderItemId < 1 || ! isset($orderItems[$orderItemId])) {
                        throw ValidationException::withMessages([
                            'bills.'.$billIndex.'.items.'.$itemIndex.'.order_item_id' => 'قلم انتخاب‌شده متعلق به این سفارش نیست.',
                        ]);
                    }

                    if (isset($seenItemIds[$orderItemId])
                        || Decimal::compare($quantity, '0') <= 0) {
                        throw ValidationException::withMessages([
                            'bills.'.$billIndex.'.items.'.$itemIndex.'.quantity' => 'قلم تکراری یا مقدار نامعتبر است.',
                        ]);
                    }
                    $seenItemIds[$orderItemId] = true;

                    $allocated[$orderItemId] = Decimal::add($allocated[$orderItemId] ?? '0.0000', $quantity);
                    if (Decimal::compare($allocated[$orderItemId], (string) $orderItems[$orderItemId]->quantity) > 0) {
                        throw ValidationException::withMessages([
                            'bills.'.$billIndex.'.items.'.$itemIndex.'.quantity' => 'تعداد تخصیص‌یافته از تعداد سفارش بیشتر است.',
                        ]);
                    }

                    $modifierTotal = '0.0000';
                    foreach ($modifiers->get($orderItemId, collect()) as $modifier) {
                        $modifierTotal = Decimal::add($modifierTotal, (string) $modifier->price_delta);
                    }

                    $unitAmount = $this->normalizeCurrencyAmount(
                        Decimal::add((string) $orderItems[$orderItemId]->unit_price, $modifierTotal),
                        $currencySettings,
                    );
                    $lineTotal = $this->normalizeCurrencyAmount(
                        Decimal::multiply($unitAmount, $quantity),
                        $currencySettings,
                    );
                    $subtotal = $this->normalizeCurrencyAmount(
                        Decimal::add($subtotal, $lineTotal),
                        $currencySettings,
                    );
                    $preparedItems[] = [
                        'order_item_id' => $orderItemId,
                        'item_name' => (string) $orderItems[$orderItemId]->item_name,
                        'quantity' => $quantity,
                        'unit_amount' => $unitAmount,
                        'line_total' => $lineTotal,
                    ];
                }

                $discountValue = $bill['discount_type'] === 'none'
                    ? '0.0000'
                    : $bill['discount_value'];
                if ($bill['discount_type'] === 'fixed') {
                    $discountValue = $this->normalizeCurrencyAmount($discountValue, $currencySettings);
                }
                $taxRate = $bill['tax_rate'];

                if (Decimal::compare($discountValue, '0') < 0
                    || Decimal::compare($taxRate, '0') < 0
                    || Decimal::compare($taxRate, '100') > 0) {
                    throw ValidationException::withMessages([
                        'bills.'.$billIndex => 'مقدار تخفیف یا نرخ مالیات خارج از محدوده است.',
                    ]);
                }

                $discountAmount = match ($bill['discount_type']) {
                    'fixed' => $discountValue,
                    'percent' => $this->percentageAmount($subtotal, $discountValue, $currencySettings),
                    default => '0.0000',
                };

                if (Decimal::compare($discountAmount, $subtotal) > 0) {
                    throw ValidationException::withMessages([
                        'bills.'.$billIndex.'.discount_value' => 'تخفیف نمی‌تواند از مبلغ پایه فاکتور بیشتر باشد.',
                    ]);
                }

                $taxableAmount = $this->normalizeCurrencyAmount(
                    Decimal::subtract($subtotal, $discountAmount),
                    $currencySettings,
                );
                $taxAmount = $this->percentageAmount($taxableAmount, $taxRate, $currencySettings);
                $totalAmount = $this->normalizeCurrencyAmount(
                    Decimal::add($taxableAmount, $taxAmount),
                    $currencySettings,
                );

                if (Decimal::compare($totalAmount, '0') <= 0) {
                    throw ValidationException::withMessages([
                        'bills.'.$billIndex => 'مبلغ نهایی فاکتور باید بیشتر از صفر باشد.',
                    ]);
                }

                $preparedBills[] = [
                    'label' => $label,
                    'discount_type' => $bill['discount_type'],
                    'discount_value' => $discountValue,
                    'discount_amount' => $discountAmount,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'subtotal_amount' => $subtotal,
                    'total_amount' => $totalAmount,
                    'items' => $preparedItems,
                ];
            }

            foreach ($orderItems as $orderItemId => $orderItem) {
                if (! isset($allocated[$orderItemId])
                    || Decimal::compare($allocated[$orderItemId], (string) $orderItem->quantity) !== 0) {
                    throw ValidationException::withMessages([
                        'bills' => 'مقدار هر قلم باید دقیقاً یک‌بار بین فاکتورها تخصیص پیدا کند.',
                    ]);
                }
            }

            $batchId = (int) DB::table('restaurant_order_bill_batches')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'order_id' => $orderId,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($preparedBills as $index => $bill) {
                $billId = (int) DB::table('restaurant_order_bills')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branch->id,
                    'order_id' => $orderId,
                    'batch_id' => $batchId,
                    'bill_number' => 'RB-'.$orderId.'-'.($index + 1),
                    'label' => $bill['label'],
                    'currency' => $currency,
                    'subtotal_amount' => $bill['subtotal_amount'],
                    'discount_type' => $bill['discount_type'],
                    'discount_value' => $bill['discount_value'],
                    'discount_amount' => $bill['discount_amount'],
                    'tax_rate' => $bill['tax_rate'],
                    'tax_amount' => $bill['tax_amount'],
                    'total_amount' => $bill['total_amount'],
                    'paid_amount' => '0.0000',
                    'status' => 'open',
                    'revision' => 1,
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($bill['items'] as $line) {
                    DB::table('restaurant_order_bill_items')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'branch_id' => $branch->id,
                        'order_id' => $orderId,
                        'bill_id' => $billId,
                        'order_item_id' => $line['order_item_id'],
                        'item_name' => $line['item_name'],
                        'quantity' => $line['quantity'],
                        'unit_amount' => $line['unit_amount'],
                        'line_total' => $line['line_total'],
                        'currency' => $currency,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            return $batchId;
        });
    }

    public function settleBill(
        int $workspaceId,
        int $branchId,
        int $orderId,
        int $billId,
        User $actor,
        int $financialAccountId,
        int $incomeCategoryId,
        string $amount,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $orderId,
            $billId,
            $actor,
            $financialAccountId,
            $incomeCategoryId,
            $amount,
            $idempotencyKey,
        ): int {
            [$tenant, $workspace, $branch, $currency] = $this->context(
                $workspaceId,
                $branchId,
                $actor,
                true,
            );
            $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            $currencySettings = $this->currencySettings($tenant, $workspace, $currency);

            if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $idempotencyKey) !== 1
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $amount)) {
                throw ValidationException::withMessages([
                    'payment' => 'مبلغ یا شناسه یکتای پرداخت معتبر نیست.',
                ]);
            }

            $amount = $this->normalizeCurrencyAmount($amount, $currencySettings);
            if (Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $order = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();
            abort_unless($order, 404);

            $bill = DB::table('restaurant_order_bills')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('order_id', $orderId)
                ->where('id', $billId)
                ->lockForUpdate()
                ->first();
            abort_unless($bill, 404);

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'order_id' => $orderId,
                'bill_id' => $billId,
                'amount' => $amount,
                'currency' => $bill->currency,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingByKey = DB::table('restaurant_order_settlements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingByKey) {
                if (! hash_equals($existingByKey->payload_hash, $payloadHash)
                    || (int) $existingByKey->order_id !== $orderId
                    || (int) $existingByKey->bill_id !== $billId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای پرداخت دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingByKey->ledger_entry_id;
            }

            if (! in_array($bill->status, ['open', 'partial'], true)) {
                throw ValidationException::withMessages([
                    'bill' => 'این فاکتور دیگر مانده قابل پرداخت ندارد.',
                ]);
            }

            $remaining = Decimal::subtract((string) $bill->total_amount, (string) $bill->paid_amount);
            if (Decimal::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت نمی‌تواند از مانده فاکتور بیشتر باشد.',
                ]);
            }

            $entry = $this->financialTransactions->execute($workspace, $actor, [
                'type' => 'income',
                'amount' => $amount,
                'currency' => $bill->currency,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
                'branch_id' => $branch->id,
                'description' => 'پرداخت فاکتور '.$bill->bill_number.' رستوران',
                'occurred_at' => now(),
                'idempotency_key' => hash('sha256', 'restaurant.bill.payment:'.$tenant->getKey().':'.$workspace->getKey().':'.$idempotencyKey),
            ]);

            DB::table('restaurant_order_settlements')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'order_id' => $orderId,
                'bill_id' => $billId,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
                'ledger_entry_id' => $entry->getKey(),
                'amount' => $amount,
                'currency' => $bill->currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'settled_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $newPaidAmount = Decimal::add((string) $bill->paid_amount, $amount);
            $newStatus = Decimal::compare($newPaidAmount, (string) $bill->total_amount) === 0
                ? 'settled'
                : 'partial';

            DB::table('restaurant_order_bills')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('order_id', $orderId)
                ->where('id', $billId)
                ->update([
                    'paid_amount' => $newPaidAmount,
                    'status' => $newStatus,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $unpaidBills = DB::table('restaurant_order_bills')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('order_id', $orderId)
                ->whereIn('status', ['open', 'partial'])
                ->exists();

            if (! $unpaidBills) {
                if ($order->table_id !== null) {
                    DB::table('restaurant_dining_tables')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('branch_id', $branch->id)
                        ->where('id', $order->table_id)
                        ->where('status', 'awaiting_payment')
                        ->lockForUpdate()
                        ->update([
                            'status' => 'available',
                            'revision' => DB::raw('revision + 1'),
                            'updated_at' => now(),
                        ]);
                }

                if ($order->reservation_id !== null) {
                    DB::table('restaurant_reservations')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('branch_id', $branch->id)
                        ->where('id', $order->reservation_id)
                        ->where('status', 'seated')
                        ->update([
                            'status' => 'completed',
                            'revision' => DB::raw('revision + 1'),
                            'updated_at' => now(),
                        ]);
                }
            }

            return (int) $entry->getKey();
        });
    }

    public function settleOrder(
        int $workspaceId,
        int $branchId,
        int $orderId,
        User $actor,
        int $financialAccountId,
        int $incomeCategoryId,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $orderId,
            $actor,
            $financialAccountId,
            $incomeCategoryId,
            $idempotencyKey,
        ): int {
            [$tenant, $workspace, $branch, $currency] = $this->context(
                $workspaceId,
                $branchId,
                $actor,
                true,
            );

            $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای تسویه معتبر نیست.',
                ]);
            }

            $order = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            abort_unless($order, 404);
            if ($order->status !== 'completed') {
                throw ValidationException::withMessages([
                    'order' => 'فقط سفارش تکمیل‌شده قابل تسویه است.',
                ]);
            }

            if (DB::table('restaurant_order_bill_batches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('order_id', $orderId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'order' => 'این سفارش دارای فاکتور تفکیکی است؛ پرداخت باید به هر فاکتور اختصاص یابد.',
                ]);
            }

            $items = DB::table('restaurant_order_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('order_id', $order->id)
                ->orderBy('id')
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'سفارش بدون قلم قابل تسویه نیست.',
                ]);
            }

            $modifiers = DB::table('restaurant_order_item_modifiers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('order_item_id', $items->pluck('id'))
                ->get()
                ->groupBy('order_item_id');
            $amount = $this->calculateOrderAmount($items, $modifiers);

            if (Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'order' => 'مبلغ سفارش برای تسویه معتبر نیست.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'order_id' => $order->id,
                'amount' => $amount,
                'currency' => $currency,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingByKey = DB::table('restaurant_order_settlements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingByKey) {
                if (! hash_equals($existingByKey->payload_hash, $payloadHash)
                    || (int) $existingByKey->order_id !== $orderId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای تسویه دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingByKey->ledger_entry_id;
            }

            if (DB::table('restaurant_order_settlements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('order_id', $order->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'order' => 'این سفارش قبلاً تسویه شده است.',
                ]);
            }

            $entry = $this->financialTransactions->execute($workspace, $actor, [
                'type' => 'income',
                'amount' => $amount,
                'currency' => $currency,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
                'branch_id' => $branch->id,
                'description' => 'تسویه سفارش رستوران #'.$order->id,
                'occurred_at' => now(),
                'idempotency_key' => hash('sha256', 'restaurant.order.settlement:'.$tenant->getKey().':'.$workspace->getKey().':'.$order->id),
            ]);

            DB::table('restaurant_order_settlements')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'order_id' => $order->id,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
                'ledger_entry_id' => $entry->getKey(),
                'amount' => $amount,
                'currency' => $currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'settled_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($order->table_id !== null) {
                DB::table('restaurant_dining_tables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $order->table_id)
                    ->where('status', 'awaiting_payment')
                    ->lockForUpdate()
                    ->update([
                        'status' => 'available',
                        'revision' => DB::raw('revision + 1'),
                        'updated_at' => now(),
                    ]);
            }

            if ($order->reservation_id !== null) {
                DB::table('restaurant_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $order->reservation_id)
                    ->where('status', 'seated')
                    ->update(['status' => 'completed', 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
            }

            DB::table('restaurant_order_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'order_id' => $order->id,
                'actor_user_id' => $actor->getKey(),
                'from_status' => 'completed',
                'to_status' => 'settled',
                'reason' => null,
                'idempotency_key' => 'settlement-'.$idempotencyKey,
                'payload_hash' => $payloadHash,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return (int) $entry->getKey();
        });
    }

    private function currencySettings(object $tenant, Workspace $workspace, string $currency): array
    {
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency']);

        if (! $organization || strtoupper((string) $organization->currency) !== strtoupper($currency)) {
            throw ValidationException::withMessages([
                'currency' => 'واحد پول فاکتور با ارز مبنای سازمان یکسان نیست.',
            ]);
        }

        $precision = match (strtoupper($currency)) {
            'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'IRR', 'JPY', 'KMF', 'KRW', 'PYG',
            'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' => 0,
            'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' => 3,
            'CLF', 'UYW' => 4,
            default => 2,
        };
        $roundingMode = 'half_up';

        if (Schema::hasColumn('organizations', 'currency_precision')) {
            $configured = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency_precision', 'rounding_mode']);

            if ($configured) {
                $precision = max(0, min(4, (int) $configured->currency_precision));
                $roundingMode = (string) ($configured->rounding_mode ?? 'half_up');
            }
        }

        if (! in_array($roundingMode, ['half_up', 'half_even', 'down', 'up'], true)) {
            throw ValidationException::withMessages([
                'rounding_mode' => 'سیاست گردکردن ارز سازمان معتبر نیست.',
            ]);
        }

        return ['precision' => $precision, 'rounding_mode' => $roundingMode];
    }

    private function normalizeCurrencyAmount(string $amount, array $settings): string
    {
        if (! preg_match('/^(-?)(0|[1-9][0-9]{0,15})(?:\\.([0-9]{1,4}))?$/', trim($amount), $matches)) {
            throw ValidationException::withMessages([
                'amount' => 'مبلغ باید عدد دقیق و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        $negative = ($matches[1] ?? '') === '-';
        $whole = $matches[2];
        $fraction = str_pad($matches[3] ?? '', 4, '0');
        $precision = $settings['precision'];
        $kept = substr($fraction, 0, $precision);
        $discarded = substr($fraction, $precision);
        $lastKept = $precision > 0 ? (int) substr($kept, -1) : (int) substr($whole, -1);
        $hasRemainder = trim($discarded, '0') !== '';
        $firstDiscarded = $discarded === '' ? 0 : (int) $discarded[0];
        $discardedTailNonZero = $discarded !== '' && trim(substr($discarded, 1), '0') !== '';

        $increment = match ($settings['rounding_mode']) {
            'down' => false,
            'up' => $hasRemainder,
            'half_even' => $firstDiscarded > 5
                || ($firstDiscarded === 5 && ($discardedTailNonZero || ($lastKept % 2) === 1)),
            default => $firstDiscarded >= 5,
        };

        $base = $whole.'.'.str_pad($kept, $precision, '0').str_repeat('0', 4 - $precision);
        if ($increment) {
            $step = match ($precision) {
                0 => '1.0000',
                1 => '0.1000',
                2 => '0.0100',
                3 => '0.0010',
                default => '0.0001',
            };
            $base = Decimal::add($base, $step);
        }

        return $negative && Decimal::compare($base, '0.0000') !== 0 ? '-'.$base : $base;
    }

    private function incrementIntegerString(string $value): string
    {
        $digits = str_split($value);
        for ($index = count($digits) - 1; $index >= 0; $index--) {
            if ($digits[$index] !== '9') {
                $digits[$index] = (string) ((int) $digits[$index] + 1);

                return implode('', $digits);
            }
            $digits[$index] = '0';
        }

        return '1'.implode('', $digits);
    }

    /**
     * Resolve organization currency rounding without requiring the advanced
     * finance migration. When that migration is present, honor its explicit
     * organization precision and rounding mode.
     *
     * @return array{precision: int, rounding_mode: string}
     */
    private function multiplyIntegerStrings(string $left, string $right): string
    {
        $left = ltrim($left, '0') ?: '0';
        $right = ltrim($right, '0') ?: '0';
        if ($left === '0' || $right === '0') {
            return '0';
        }

        $leftDigits = str_split($left);
        $rightDigits = str_split($right);
        $result = array_fill(0, count($leftDigits) + count($rightDigits), 0);

        for ($i = count($leftDigits) - 1; $i >= 0; $i--) {
            for ($j = count($rightDigits) - 1; $j >= 0; $j--) {
                $result[$i + $j + 1] += (int) $leftDigits[$i] * (int) $rightDigits[$j];
            }
        }

        for ($i = count($result) - 1; $i > 0; $i--) {
            $result[$i - 1] += intdiv($result[$i], 10);
            $result[$i] %= 10;
        }

        return ltrim(implode('', $result), '0') ?: '0';
    }

    private function percentageAmount(string $amount, string $percentage, array $settings): string
    {
        [$amountWhole, $amountFraction] = array_pad(explode('.', $amount, 2), 2, '');
        [$rateWhole, $rateFraction] = array_pad(explode('.', $percentage, 2), 2, '');
        $amountDigits = ltrim($amountWhole.str_pad($amountFraction, 4, '0'), '0') ?: '0';
        $rateDigits = ltrim($rateWhole.str_pad($rateFraction, 4, '0'), '0') ?: '0';

        // Inputs are scaled by 10^4. Divide their exact product by 100,
        // then round once to the configured currency precision.
        $product = $this->multiplyIntegerStrings($amountDigits, $rateDigits);
        $precision = $settings['precision'];
        $discardedDigits = 10 - $precision;
        $quotient = strlen($product) > $discardedDigits
            ? substr($product, 0, -$discardedDigits)
            : '0';
        $remainder = str_pad(
            strlen($product) > $discardedDigits ? substr($product, -$discardedDigits) : $product,
            $discardedDigits,
            '0',
            STR_PAD_LEFT,
        );

        $firstDiscarded = (int) $remainder[0];
        $tailNonZero = trim(substr($remainder, 1), '0') !== '';
        $lastKept = (int) substr($quotient, -1);
        $hasRemainder = trim($remainder, '0') !== '';
        $increment = match ($settings['rounding_mode']) {
            'down' => false,
            'up' => $hasRemainder,
            'half_even' => $firstDiscarded > 5
                || ($firstDiscarded === 5 && ($tailNonZero || ($lastKept % 2) === 1)),
            default => $firstDiscarded >= 5,
        };

        if ($increment) {
            $quotient = $this->incrementIntegerString($quotient);
        }

        $scaled = str_pad($quotient.str_repeat('0', 4 - $precision), 5, '0', STR_PAD_LEFT);
        if (strlen($scaled) > 20) {
            throw new \InvalidArgumentException('Percentage amount exceeds DECIMAL(20,4) range.');
        }

        return substr($scaled, 0, -4).'.'.substr($scaled, -4);
    }

    /**
     * Create an immutable batch of split bills for a completed order.
     *
     * @param  array{ idempotency_key: string, bills: array<int, array{label: string, discount_type?: string, discount_value?: string, tax_rate?: string, items: array<int, array{order_item_id: int, quantity: string}>}> }  $data
     */
    private function assertFinancePermission(int $workspaceId, int $tenantId, User $actor): void
    {
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (! $this->permissions->allows($role, 'finance.manage', $workspaceId)) {
            throw new AuthorizationException('برای تسویه سفارش، مجوز مدیریت مالی فضای کاری لازم است.');
        }
    }

    public function kitchenQueueData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $branch, , $canManage] = $this->context($workspaceId, $branchId, $actor);

        $orders = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->whereIn('status', ['submitted', 'confirmed', 'preparing', 'ready'])
            ->orderByRaw("FIELD(status, 'preparing', 'submitted', 'confirmed', 'ready')")
            ->orderBy('created_at')
            ->limit(100)
            ->get([
                'id', 'table_id', 'channel', 'status', 'revision',
                'notes', 'created_at', 'updated_at',
            ]);

        $items = DB::table('restaurant_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('order_id', $orders->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('order_id');

        $modifiers = DB::table('restaurant_order_item_modifiers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('order_item_id', $items->flatten()->pluck('id'))
            ->orderBy('id')
            ->get(['id', 'order_item_id', 'modifier_name'])
            ->groupBy('order_item_id');

        $ingredientReservations = DB::table('restaurant_order_ingredient_reservations as reservations')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'reservations.product_id')
                    ->on('products.tenant_id', '=', 'reservations.tenant_id')
                    ->on('products.workspace_id', '=', 'reservations.workspace_id');
            })
            ->where('reservations.tenant_id', $tenant->getKey())
            ->where('reservations.workspace_id', $workspace->getKey())
            ->where('reservations.branch_id', $branch->id)
            ->whereIn('reservations.order_item_id', $items->flatten()->pluck('id'))
            ->orderBy('reservations.product_id')
            ->get([
                'reservations.order_item_id',
                'reservations.required_quantity',
                'reservations.unit_snapshot',
                'reservations.status',
                'products.name as product_name',
            ])
            ->groupBy('order_item_id');

        $inventoryConfigured = DB::table('restaurant_inventory_settings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->exists();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'branch' => ['id' => (int) $branch->id, 'name' => $branch->name],
            'canManage' => $canManage,
            'inventoryConfigured' => $inventoryConfigured,
            'serverTime' => now()->toIso8601String(),
            'orders' => $orders->map(fn (object $order): array => [
                'id' => (int) $order->id,
                'tableId' => $order->table_id === null ? null : (int) $order->table_id,
                'channel' => $order->channel,
                'status' => $order->status,
                'revision' => (int) $order->revision,
                'notes' => $order->notes,
                'createdAt' => $order->created_at,
                'updatedAt' => $order->updated_at,
                'items' => $items->get($order->id, collect())->map(fn (object $item): array => [
                    'id' => (int) $item->id,
                    'name' => $item->item_name,
                    'quantity' => (string) $item->quantity,
                    'notes' => $item->notes,
                    'modifiers' => $modifiers->get($item->id, collect())
                        ->pluck('modifier_name')
                        ->values(),
                    'ingredients' => $ingredientReservations->get($item->id, collect())
                        ->map(fn (object $ingredient): array => [
                            'name' => (string) $ingredient->product_name,
                            'quantity' => (string) $ingredient->required_quantity,
                            'unit' => (string) $ingredient->unit_snapshot,
                            'status' => (string) $ingredient->status,
                        ])
                        ->values(),
                ])->values(),
            ])->values(),
        ];
    }

    public function updateMenuEntity(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $subjectType,
        int $subjectId,
        int $expectedRevision,
        array $data,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $actor,
            $subjectType,
            $subjectId,
            $expectedRevision,
            $data,
        ): void {
            [$tenant, $workspace, , $currency] = $this->context($workspaceId, $branchId, $actor, true);
            $idempotencyKey = trim((string) $data['idempotency_key']);
            $this->assertRestaurantIdempotencyKey($idempotencyKey);

            $definitions = [
                'menu_category' => 'restaurant_menu_categories',
                'menu_item' => 'restaurant_menu_items',
                'modifier_group' => 'restaurant_modifier_groups',
                'modifier' => 'restaurant_modifiers',
            ];
            $tableName = $definitions[$subjectType] ?? null;
            if ($tableName === null) {
                throw ValidationException::withMessages([
                    'subject_type' => 'نوع داده منو برای ویرایش معتبر نیست.',
                ]);
            }

            $record = DB::table($tableName)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $subjectId)
                ->lockForUpdate()
                ->first();

            abort_unless($record, 404);
            $payload = ['actor_id' => $actor->getKey(), 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'expected_revision' => $expectedRevision];

            switch ($subjectType) {
                case 'menu_category':
                    $name = trim((string) $data['name']);
                    $sortOrder = (int) $data['sort_order'];
                    if ($name === '' || $sortOrder < 0 || $sortOrder > 65535) {
                        throw ValidationException::withMessages([
                            'category' => 'نام یا ترتیب دسته‌بندی معتبر نیست.',
                        ]);
                    }
                    $duplicate = DB::table($tableName)
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('name', $name)
                        ->where('id', '!=', $subjectId)
                        ->exists();
                    if ($duplicate) {
                        throw ValidationException::withMessages(['name' => 'نام این دسته‌بندی قبلاً استفاده شده است.']);
                    }
                    $updates = ['name' => $name, 'sort_order' => $sortOrder];
                    $payload += $updates;
                    $auditMetadata = $updates;
                    break;

                case 'menu_item':
                    $categoryId = (int) $data['category_id'];
                    $category = DB::table('restaurant_menu_categories')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $categoryId)
                        ->where('status', 'active')
                        ->lockForUpdate()
                        ->first();
                    if (! $category) {
                        throw ValidationException::withMessages(['category_id' => 'دسته‌بندی فعال و معتبر انتخاب کنید.']);
                    }
                    $name = trim((string) $data['name']);
                    $description = trim((string) ($data['description'] ?? ''));
                    $price = trim((string) $data['price']);
                    if ($name === '' || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $price)) {
                        throw ValidationException::withMessages(['price' => 'نام یا قیمت قلم منو معتبر نیست.']);
                    }
                    $duplicate = DB::table($tableName)
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('name', $name)
                        ->where('id', '!=', $subjectId)
                        ->exists();
                    if ($duplicate) {
                        throw ValidationException::withMessages(['name' => 'نام این قلم منو قبلاً استفاده شده است.']);
                    }
                    $updates = [
                        'category_id' => $categoryId,
                        'name' => $name,
                        'description' => $description !== '' ? $description : null,
                        'price' => $price,
                        'currency' => $currency,
                    ];
                    $payload += $updates;
                    $auditMetadata = $updates;
                    break;

                case 'modifier_group':
                    $name = trim((string) $data['name']);
                    $minimum = (int) $data['min_selections'];
                    $maximum = (int) $data['max_selections'];
                    if ($name === '' || $minimum < 0 || $maximum < 1 || $minimum > $maximum || $maximum > 20) {
                        throw ValidationException::withMessages([
                            'selections' => 'نام یا محدوده انتخاب گروه افزودنی معتبر نیست.',
                        ]);
                    }
                    $duplicate = DB::table($tableName)
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('name', $name)
                        ->where('id', '!=', $subjectId)
                        ->exists();
                    if ($duplicate) {
                        throw ValidationException::withMessages(['name' => 'نام این گروه افزودنی قبلاً استفاده شده است.']);
                    }
                    $updates = [
                        'name' => $name,
                        'min_selections' => $minimum,
                        'max_selections' => $maximum,
                    ];
                    $payload += $updates;
                    $auditMetadata = $updates;
                    break;

                case 'modifier':
                    $groupId = (int) $data['group_id'];
                    $group = DB::table('restaurant_modifier_groups')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $groupId)
                        ->where('status', 'active')
                        ->lockForUpdate()
                        ->first();
                    if (! $group) {
                        throw ValidationException::withMessages(['group_id' => 'گروه فعال و معتبر برای افزودنی انتخاب کنید.']);
                    }
                    $name = trim((string) $data['name']);
                    $priceDelta = trim((string) $data['price_delta']);
                    if ($name === '' || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $priceDelta)) {
                        throw ValidationException::withMessages(['price_delta' => 'نام یا مبلغ افزودنی معتبر نیست.']);
                    }
                    $duplicate = DB::table($tableName)
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('group_id', $groupId)
                        ->where('name', $name)
                        ->where('id', '!=', $subjectId)
                        ->exists();
                    if ($duplicate) {
                        throw ValidationException::withMessages(['name' => 'نام این افزودنی در گروه انتخاب‌شده تکراری است.']);
                    }
                    $updates = [
                        'group_id' => $groupId,
                        'name' => $name,
                        'price_delta' => $priceDelta,
                        'currency' => $currency,
                    ];
                    $payload += $updates;
                    $auditMetadata = $updates;
                    break;

                default:
                    throw ValidationException::withMessages(['subject_type' => 'نوع داده منو معتبر نیست.']);
            }

            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('restaurant_configuration_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای ویرایش دیگری در پیکربندی رستوران استفاده شده است.',
                    ]);
                }

                return;
            }

            if ((int) $record->revision !== $expectedRevision) {
                abort(409, 'داده منو توسط کاربر دیگری تغییر کرده است.');
            }

            DB::table($tableName)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $subjectId)
                ->update($updates + [
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            DB::table('restaurant_configuration_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => null,
                'subject_type' => $subjectType.'_updated',
                'subject_id' => $subjectId,
                'from_state' => 'revision:'.(int) $record->revision,
                'to_state' => 'revision:'.($expectedRevision + 1),
                'reason' => null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.menu.entity_updated',
                $subjectId,
                ['subject_type' => $subjectType, 'revision' => $expectedRevision + 1] + $auditMetadata,
            );
        });
    }

    public function updateDiningTable(
        int $workspaceId,
        int $branchId,
        int $tableId,
        User $actor,
        int $expectedRevision,
        array $data,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $tableId, $actor, $expectedRevision, $data): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $idempotencyKey = trim((string) $data['idempotency_key']);
            $this->assertRestaurantIdempotencyKey($idempotencyKey);

            $table = DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $tableId)
                ->lockForUpdate()
                ->first();

            abort_unless($table, 404);
            if (! in_array($table->status, ['available', 'out_of_service'], true)) {
                throw ValidationException::withMessages([
                    'table' => 'فقط میز آزاد یا خارج از سرویس قابل ویرایش است.',
                ]);
            }

            $tableNumber = trim((string) $data['table_number']);
            $capacity = (int) $data['capacity'];
            $areaId = (int) $data['area_id'];
            if ($tableNumber === '' || $capacity < 1 || $capacity > 100) {
                throw ValidationException::withMessages([
                    'table' => 'شماره یا ظرفیت میز معتبر نیست.',
                ]);
            }

            $area = DB::table('restaurant_dining_areas')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $areaId)
                ->where('status', 'active')
                ->first();
            if (! $area) {
                throw ValidationException::withMessages(['area_id' => 'سالن فعال و معتبر انتخاب کنید.']);
            }

            $duplicate = DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('table_number', $tableNumber)
                ->where('id', '!=', $tableId)
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['table_number' => 'شماره میز در این شعبه تکراری است.']);
            }

            $payload = [
                'actor_id' => $actor->getKey(),
                'table_id' => $tableId,
                'expected_revision' => $expectedRevision,
                'table_number' => $tableNumber,
                'capacity' => $capacity,
                'area_id' => $areaId,
            ];
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('restaurant_configuration_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای ویرایش میز دیگری استفاده شده است.']);
                }

                return;
            }

            if ((int) $table->revision !== $expectedRevision) {
                abort(409, 'مشخصات میز توسط کاربر دیگری تغییر کرده است.');
            }

            $hasActiveReservations = DB::table('restaurant_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('table_id', $tableId)
                ->whereIn('status', ['confirmed', 'arrived', 'seated'])
                ->exists();
            $hasOpenOrders = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('table_id', $tableId)
                ->whereIn('status', ['submitted', 'confirmed', 'preparing', 'ready', 'completed'])
                ->exists();

            if ($hasActiveReservations || $hasOpenOrders) {
                throw ValidationException::withMessages([
                    'table' => 'میز دارای رزرو یا سفارش باز قابل جابه‌جایی یا تغییر ظرفیت نیست.',
                ]);
            }

            DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $tableId)
                ->update([
                    'area_id' => $areaId,
                    'table_number' => $tableNumber,
                    'capacity' => $capacity,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            DB::table('restaurant_configuration_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'subject_type' => 'dining_table_updated',
                'subject_id' => $tableId,
                'from_state' => 'revision:'.(int) $table->revision,
                'to_state' => 'revision:'.($expectedRevision + 1),
                'reason' => null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.dining_table.updated',
                $tableId,
                [
                    'branch_id' => (int) $branch->id,
                    'area_id' => $areaId,
                    'table_number' => $tableNumber,
                    'capacity' => $capacity,
                    'previous_revision' => $expectedRevision,
                ],
            );
        });
    }

    public function transitionMenuState(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $subjectType,
        int $subjectId,
        int $expectedRevision,
        string $nextState,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $actor,
            $subjectType,
            $subjectId,
            $expectedRevision,
            $nextState,
            $idempotencyKey,
        ): void {
            [$tenant, $workspace] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertRestaurantIdempotencyKey($idempotencyKey);

            $definitions = [
                'menu_category' => ['table' => 'restaurant_menu_categories', 'field' => 'status', 'states' => ['active', 'inactive'], 'boolean' => false],
                'menu_item' => ['table' => 'restaurant_menu_items', 'field' => 'is_available', 'states' => ['available', 'unavailable'], 'boolean' => true],
                'modifier_group' => ['table' => 'restaurant_modifier_groups', 'field' => 'status', 'states' => ['active', 'inactive'], 'boolean' => false],
                'modifier' => ['table' => 'restaurant_modifiers', 'field' => 'is_available', 'states' => ['available', 'unavailable'], 'boolean' => true],
            ];

            $definition = $definitions[$subjectType] ?? null;
            if ($definition === null || ! in_array($nextState, $definition['states'], true)) {
                throw ValidationException::withMessages([
                    'state' => 'نوع یا وضعیت انتخاب‌شده برای پیکربندی منو معتبر نیست.',
                ]);
            }

            $record = DB::table($definition['table'])
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $subjectId)
                ->lockForUpdate()
                ->first();

            abort_unless($record, 404);

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'expected_revision' => $expectedRevision,
                'next_state' => $nextState,
            ], JSON_THROW_ON_ERROR));

            $existing = DB::table('restaurant_configuration_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای تغییر دیگری در پیکربندی رستوران استفاده شده است.',
                    ]);
                }

                return;
            }

            if ((int) $record->revision !== $expectedRevision) {
                abort(409, 'پیکربندی منو توسط کاربر دیگری تغییر کرده است.');
            }

            if ($subjectType === 'menu_item' && $nextState === 'available') {
                $activeCategory = DB::table('restaurant_menu_categories')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $record->category_id)
                    ->where('status', 'active')
                    ->exists();

                if (! $activeCategory) {
                    throw ValidationException::withMessages([
                        'category_id' => 'برای فعال‌کردن قلم منو، دسته‌بندی آن باید فعال باشد.',
                    ]);
                }
            }

            if ($subjectType === 'modifier' && $nextState === 'available') {
                $activeGroup = DB::table('restaurant_modifier_groups')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $record->group_id)
                    ->where('status', 'active')
                    ->exists();

                if (! $activeGroup) {
                    throw ValidationException::withMessages([
                        'group_id' => 'برای فعال‌کردن افزودنی، گروه آن باید فعال باشد.',
                    ]);
                }
            }

            $field = $definition['field'];
            $currentState = $definition['boolean']
                ? ((bool) $record->{$field} ? 'available' : 'unavailable')
                : (string) $record->{$field};

            if ($currentState === $nextState) {
                return;
            }

            $nextValue = $definition['boolean']
                ? $nextState === 'available'
                : $nextState;

            DB::table($definition['table'])
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $subjectId)
                ->update([
                    $field => $nextValue,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            DB::table('restaurant_configuration_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => null,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'from_state' => $currentState,
                'to_state' => $nextState,
                'reason' => null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.menu.state_changed',
                $subjectId,
                [
                    'subject_type' => $subjectType,
                    'from' => $currentState,
                    'to' => $nextState,
                ],
            );
        });
    }

    public function transitionDiningTableStatus(
        int $workspaceId,
        int $branchId,
        int $tableId,
        User $actor,
        int $expectedRevision,
        string $nextStatus,
        string $idempotencyKey,
        ?string $reason = null,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $tableId,
            $actor,
            $expectedRevision,
            $nextStatus,
            $idempotencyKey,
            $reason,
        ): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertRestaurantIdempotencyKey($idempotencyKey);

            if (! in_array($nextStatus, ['available', 'out_of_service'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'وضعیت عملیاتی میز باید آزاد یا خارج از سرویس باشد.',
                ]);
            }

            $table = DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $tableId)
                ->lockForUpdate()
                ->first();

            abort_unless($table, 404);

            $reason = trim((string) $reason);
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'table_id' => $tableId,
                'expected_revision' => $expectedRevision,
                'next_status' => $nextStatus,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('restaurant_configuration_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای تغییر وضعیت میز دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            if ((int) $table->revision !== $expectedRevision) {
                abort(409, 'وضعیت میز توسط کاربر دیگری تغییر کرده است.');
            }

            $allowed = $table->status === 'available'
                ? ['out_of_service']
                : ($table->status === 'out_of_service' ? ['available'] : []);

            if (! in_array($nextStatus, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => 'میزهای رزروشده، اشغال و منتظر تسویه فقط از گردش‌کار خود آزاد یا تغییر می‌شوند.',
                ]);
            }

            $activeReservation = DB::table('restaurant_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('table_id', $tableId)
                ->whereIn('status', ['confirmed', 'arrived', 'seated'])
                ->exists();

            $activeOrder = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('table_id', $tableId)
                ->whereIn('status', ['submitted', 'confirmed', 'preparing', 'ready'])
                ->exists();

            if ($activeReservation || $activeOrder) {
                throw ValidationException::withMessages([
                    'table_id' => 'میزی که رزرو یا سفارش باز دارد قابل تغییر وضعیت عملیاتی نیست.',
                ]);
            }

            DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $tableId)
                ->update([
                    'status' => $nextStatus,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            DB::table('restaurant_configuration_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'subject_type' => 'dining_table',
                'subject_id' => $tableId,
                'from_state' => $table->status,
                'to_state' => $nextStatus,
                'reason' => $reason !== '' ? $reason : null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.dining_table.status_changed',
                $tableId,
                [
                    'branch_id' => (int) $branch->id,
                    'before' => $table->status,
                    'after' => $nextStatus,
                    'reason' => $reason !== '' ? $reason : null,
                ],
            );
        });
    }

    public function createMenuCategory(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $name,
        int $sortOrder = 0,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $name, $sortOrder): int {
            [$tenant, $workspace] = $this->context($workspaceId, $branchId, $actor, true);
            $name = trim($name);

            if (DB::table('restaurant_menu_categories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('name', $name)
                ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'این دسته‌بندی منو قبلاً ثبت شده است.',
                ]);
            }

            $id = (int) DB::table('restaurant_menu_categories')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => $name,
                'sort_order' => $sortOrder,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.menu_category.created',
                $id,
                ['sort_order' => $sortOrder],
            );

            return $id;
        });
    }

    public function createMenuItem(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, , $currency] = $this->context($workspaceId, $branchId, $actor, true);
            $category = DB::table('restaurant_menu_categories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $data['category_id'])
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $category) {
                throw ValidationException::withMessages([
                    'category_id' => 'دسته‌بندی انتخاب‌شده معتبر یا فعال نیست.',
                ]);
            }

            $name = trim($data['name']);
            if (DB::table('restaurant_menu_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('name', $name)
                ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'این آیتم منو قبلاً ثبت شده است.',
                ]);
            }

            $price = trim((string) $data['price']);
            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $price)) {
                throw ValidationException::withMessages([
                    'price' => 'قیمت باید عدد غیرمنفی با حداکثر چهار رقم اعشار باشد.',
                ]);
            }

            $id = (int) DB::table('restaurant_menu_items')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'category_id' => $category->id,
                'name' => $name,
                'description' => $data['description'] ?? null,
                'price' => $price,
                'currency' => $currency,
                'is_available' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.menu_item.created',
                $id,
                ['currency' => $currency, 'is_available' => true],
            );

            return $id;
        });
    }

    public function createModifierGroup(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $name,
        int $minimum,
        int $maximum,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $name, $minimum, $maximum): int {
            [$tenant, $workspace] = $this->context($workspaceId, $branchId, $actor, true);

            if ($minimum < 0 || $maximum < 1 || $minimum > $maximum || $maximum > 20) {
                throw ValidationException::withMessages([
                    'max_selections' => 'محدوده انتخاب افزودنی معتبر نیست.',
                ]);
            }

            $name = trim($name);
            if (DB::table('restaurant_modifier_groups')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('name', $name)
                ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'این گروه افزودنی قبلاً ثبت شده است.',
                ]);
            }

            $id = (int) DB::table('restaurant_modifier_groups')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => $name,
                'min_selections' => $minimum,
                'max_selections' => $maximum,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.modifier_group.created',
                $id,
                ['min_selections' => $minimum, 'max_selections' => $maximum],
            );

            return $id;
        });
    }

    public function createModifier(
        int $workspaceId,
        int $branchId,
        User $actor,
        int $groupId,
        string $name,
        string $priceDelta,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $groupId, $name, $priceDelta): int {
            [$tenant, $workspace, , $currency] = $this->context($workspaceId, $branchId, $actor, true);
            $group = DB::table('restaurant_modifier_groups')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $groupId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $group) {
                throw ValidationException::withMessages([
                    'group_id' => 'گروه افزودنی معتبر یا فعال نیست.',
                ]);
            }

            $priceDelta = trim($priceDelta);
            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $priceDelta)) {
                throw ValidationException::withMessages([
                    'price_delta' => 'مبلغ افزودنی باید عدد غیرمنفی با حداکثر چهار رقم اعشار باشد.',
                ]);
            }

            $name = trim($name);
            if (DB::table('restaurant_modifiers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('group_id', $group->id)
                ->where('name', $name)
                ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'این افزودنی قبلاً در گروه ثبت شده است.',
                ]);
            }

            $id = (int) DB::table('restaurant_modifiers')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'group_id' => $group->id,
                'name' => $name,
                'price_delta' => $priceDelta,
                'currency' => $currency,
                'is_available' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.modifier.created',
                $id,
                ['currency' => $currency],
            );

            return $id;
        });
    }

    public function attachModifierGroup(
        int $workspaceId,
        int $branchId,
        User $actor,
        int $menuItemId,
        int $groupId,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $actor, $menuItemId, $groupId): void {
            [$tenant, $workspace] = $this->context($workspaceId, $branchId, $actor, true);

            $menuItem = DB::table('restaurant_menu_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $menuItemId)
                ->lockForUpdate()
                ->first();
            $group = DB::table('restaurant_modifier_groups')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $groupId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $menuItem || ! $group) {
                throw ValidationException::withMessages([
                    'group_id' => 'آیتم منو یا گروه افزودنی معتبر نیست.',
                ]);
            }

            $exists = DB::table('restaurant_menu_item_modifier_groups')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('menu_item_id', $menuItem->id)
                ->where('group_id', $group->id)
                ->exists();

            if ($exists) {
                return;
            }

            DB::table('restaurant_menu_item_modifier_groups')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'menu_item_id' => $menuItem->id,
                'group_id' => $group->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.menu_item.modifier_group_attached',
                (int) $menuItem->id,
                ['modifier_group_id' => (int) $group->id],
            );
        });
    }

    public function createDiningArea(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $name,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $name): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $name = trim($name);

            if (DB::table('restaurant_dining_areas')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('name', $name)
                ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'این سالن قبلاً در شعبه ثبت شده است.',
                ]);
            }

            $id = (int) DB::table('restaurant_dining_areas')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'name' => $name,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.dining_area.created',
                $id,
                ['branch_id' => (int) $branch->id],
            );

            return $id;
        });
    }

    public function createDiningTable(
        int $workspaceId,
        int $branchId,
        User $actor,
        int $areaId,
        string $tableNumber,
        int $capacity,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $areaId, $tableNumber, $capacity): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $area = DB::table('restaurant_dining_areas')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $areaId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $area) {
                throw ValidationException::withMessages([
                    'area_id' => 'سالن انتخاب‌شده معتبر نیست.',
                ]);
            }

            $tableNumber = trim($tableNumber);
            if (DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('table_number', $tableNumber)
                ->exists()) {
                throw ValidationException::withMessages([
                    'table_number' => 'شماره میز در این شعبه تکراری است.',
                ]);
            }

            $id = (int) DB::table('restaurant_dining_tables')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'area_id' => $area->id,
                'table_number' => $tableNumber,
                'capacity' => $capacity,
                'status' => 'available',
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.dining_table.created',
                $id,
                ['branch_id' => (int) $branch->id, 'capacity' => $capacity],
            );

            return $id;
        });
    }

    /**
     * Return a bounded, branch-scoped restaurant report without guest or financial data.
     *
     * @return array<string, mixed>
     */
    public function reportData(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $from,
        string $to,
    ): array {
        [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor);

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if ($workspaceRole === null
            || ! $this->permissions->allows((string) $workspaceRole, 'reports.view', (int) $workspace->getKey())) {
            throw new AuthorizationException('برای مشاهده گزارش عملیاتی رستوران مجوز reports.view لازم است.');
        }

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $timezone = trim($timezone) !== '' ? $timezone : (string) config('app.timezone');

        try {
            $fromDate = CarbonImmutable::createFromFormat('!Y-m-d', $from, $timezone);
            $toDate = CarbonImmutable::createFromFormat('!Y-m-d', $to, $timezone);
        } catch (\Throwable) {
            $fromDate = null;
            $toDate = null;
        }

        if (! $fromDate
            || ! $toDate
            || $fromDate->format('Y-m-d') !== $from
            || $toDate->format('Y-m-d') !== $to
            || $toDate->lessThan($fromDate)
            || $fromDate->diffInDays($toDate) > 93) {
            throw ValidationException::withMessages([
                'from' => 'بازه گزارش باید معتبر، غیرمعکوس و حداکثر ۹۳ روز باشد.',
            ]);
        }

        $fromAt = $fromDate->startOfDay()->utc()->toDateTimeString();
        $toAt = $toDate->endOfDay()->utc()->toDateTimeString();
        $tenantId = (int) $tenant->getKey();
        $activeWorkspaceId = (int) $workspace->getKey();
        $activeBranchId = (int) $branch->id;

        $ordersByStatus = DB::table('restaurant_orders')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->whereBetween('created_at', [$fromAt, $toAt])
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 32, 'UTF-8'),
                'total' => max(0, (int) $row->total),
            ])
            ->values()
            ->all();

        $ordersByChannel = DB::table('restaurant_orders')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->whereBetween('created_at', [$fromAt, $toAt])
            ->select('channel')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('channel')
            ->orderBy('channel')
            ->get()
            ->map(static fn (object $row): array => [
                'channel' => mb_substr((string) ($row->channel ?? 'other'), 0, 32, 'UTF-8'),
                'total' => max(0, (int) $row->total),
            ])
            ->values()
            ->all();

        $reservationsByStatus = DB::table('restaurant_reservations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->whereBetween('starts_at', [$fromAt, $toAt])
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 32, 'UTF-8'),
                'total' => max(0, (int) $row->total),
            ])
            ->values()
            ->all();

        $waitlistByStatus = DB::table('restaurant_waitlist_entries')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->whereBetween('joined_at', [$fromAt, $toAt])
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 32, 'UTF-8'),
                'total' => max(0, (int) $row->total),
            ])
            ->values()
            ->all();

        $currentTablesByStatus = DB::table('restaurant_dining_tables')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 32, 'UTF-8'),
                'total' => max(0, (int) $row->total),
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'branch_name' => mb_substr((string) $branch->name, 0, 160, 'UTF-8'),
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
            'timezone' => $timezone,
            'summary' => [
                'orders_total' => array_sum(array_column($ordersByStatus, 'total')),
                'reservations_total' => array_sum(array_column($reservationsByStatus, 'total')),
                'waitlist_entries_total' => array_sum(array_column($waitlistByStatus, 'total')),
                'current_tables_total' => array_sum(array_column($currentTablesByStatus, 'total')),
            ],
            'orders_by_status' => $ordersByStatus,
            'orders_by_channel' => $ordersByChannel,
            'reservations_by_status' => $reservationsByStatus,
            'waitlist_entries_by_status' => $waitlistByStatus,
            'current_tables_by_status' => $currentTablesByStatus,
            'generated_at' => now()->utc()->toIso8601String(),
            'privacy' => 'Only branch-scoped operational counts are returned. Guest identities, contacts, private notes, order contents, reservation identifiers, bill amounts, settlement and payment records are never returned.',
        ];
    }

    public function createOrder(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch, $currency] = $this->context(
                $workspaceId,
                $branchId,
                $actor,
                true,
            );
            $nowUtc = now()->utc();

            $normalized = [
                'channel' => $data['channel'],
                'table_id' => $data['table_id'] ?? null,
                'reservation_id' => $data['reservation_id'] ?? null,
                'notes' => trim((string) ($data['notes'] ?? '')),
                'items' => collect($data['items'])->map(fn (array $item): array => [
                    'menu_item_id' => (int) $item['menu_item_id'],
                    'quantity' => (int) $item['quantity'],
                    'notes' => trim((string) ($item['notes'] ?? '')),
                    'modifier_ids' => collect($item['modifier_ids'] ?? [])
                        ->map(fn (mixed $id): int => (int) $id)
                        ->sort()
                        ->values()
                        ->all(),
                ])->sortBy('menu_item_id')->values()->all(),
            ];
            $payloadHash = hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکرار با اطلاعات سفارش قبلی استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            if ($normalized['channel'] === 'dine_in' && ! $normalized['table_id']) {
                throw ValidationException::withMessages([
                    'table_id' => 'برای سفارش سالن انتخاب میز الزامی است.',
                ]);
            }

            if ($normalized['channel'] !== 'dine_in' && $normalized['table_id'] !== null) {
                throw ValidationException::withMessages([
                    'table_id' => 'سفارش بیرون‌بر یا ارسال نباید به میز سالن متصل شود.',
                ]);
            }

            if ($normalized['reservation_id'] !== null && (
                $normalized['channel'] !== 'dine_in' || $normalized['table_id'] === null
            )) {
                throw ValidationException::withMessages([
                    'reservation_id' => 'ارجاع رزرو فقط برای سفارش سالن دارای میز مجاز است.',
                ]);
            }

            // Lock a reservation before its dining table. Reservation transitions use
            // the same reservation -> table lock order, preventing a cancellation/order
            // creation deadlock when both requests target the same arrived reservation.
            $reservation = null;
            if ($normalized['reservation_id'] !== null) {
                $reservation = DB::table('restaurant_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', (int) $normalized['reservation_id'])
                    ->where('table_id', (int) $normalized['table_id'])
                    ->where('status', 'arrived')
                    ->where('starts_at', '<=', $nowUtc)
                    ->where('ends_at', '>', $nowUtc)
                    ->lockForUpdate()
                    ->first();

                if (! $reservation) {
                    throw ValidationException::withMessages([
                        'reservation_id' => 'رزرو حاضر و معتبر برای این میز و زمان پیدا نشد.',
                    ]);
                }
            }

            $table = null;
            if ($normalized['table_id'] !== null) {
                $table = DB::table('restaurant_dining_tables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $normalized['table_id'])
                    ->lockForUpdate()
                    ->first();

                $expectedTableStatus = $normalized['reservation_id'] !== null ? 'reserved' : 'available';
                if (! $table || $table->status !== $expectedTableStatus) {
                    throw ValidationException::withMessages([
                        'table_id' => 'وضعیت میز با سفارش یا رزرو انتخاب‌شده سازگار نیست.',
                    ]);
                }

                if ($normalized['reservation_id'] !== null) {
                    if (! $reservation || (int) $reservation->table_id !== (int) $table->id) {
                        throw ValidationException::withMessages([
                            'reservation_id' => 'رزرو حاضر و معتبر برای این میز و زمان پیدا نشد.',
                        ]);
                    }
                } else {
                    $reservedNow = DB::table('restaurant_reservations')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('branch_id', $branch->id)
                        ->where('table_id', $table->id)
                        ->whereIn('status', ['confirmed', 'arrived', 'seated'])
                        ->where('starts_at', '<=', $nowUtc)
                        ->where('ends_at', '>', $nowUtc)
                        ->exists();

                    if ($reservedNow) {
                        throw ValidationException::withMessages([
                            'table_id' => 'این میز در بازه جاری به رزرو دیگری اختصاص دارد.',
                        ]);
                    }
                }
            }

            $itemIds = array_values(array_unique(array_column($normalized['items'], 'menu_item_id')));
            $menuItems = DB::table('restaurant_menu_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $itemIds)
                ->where('is_available', true)
                ->whereExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('restaurant_menu_categories as categories')
                        ->whereColumn('categories.id', 'restaurant_menu_items.category_id')
                        ->whereColumn('categories.tenant_id', 'restaurant_menu_items.tenant_id')
                        ->whereColumn('categories.workspace_id', 'restaurant_menu_items.workspace_id')
                        ->where('categories.status', 'active');
                })
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($menuItems->count() !== count($itemIds)) {
                throw ValidationException::withMessages([
                    'items' => 'یک یا چند آیتم منو غیرفعال یا خارج از فضای کاری هستند.',
                ]);
            }

            foreach ($menuItems as $menuItem) {
                if ($menuItem->currency !== $currency) {
                    throw ValidationException::withMessages([
                        'items' => 'ارز آیتم منو با ارز سازمان یکسان نیست.',
                    ]);
                }
            }

            $selectedModifiersByItem = [];
            foreach ($normalized['items'] as $line) {
                $groupRows = DB::table('restaurant_menu_item_modifier_groups as links')
                    ->join('restaurant_modifier_groups as groups', function ($join): void {
                        $join->on('links.tenant_id', '=', 'groups.tenant_id')
                            ->on('links.workspace_id', '=', 'groups.workspace_id')
                            ->on('links.group_id', '=', 'groups.id');
                    })
                    ->where('links.tenant_id', $tenant->getKey())
                    ->where('links.workspace_id', $workspace->getKey())
                    ->where('links.menu_item_id', $line['menu_item_id'])
                    ->where('groups.status', 'active')
                    ->lockForUpdate()
                    ->get(['groups.id', 'groups.min_selections', 'groups.max_selections']);

                $selectedIds = $line['modifier_ids'];
                $selectedModifiers = DB::table('restaurant_modifiers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('id', $selectedIds)
                    ->where('is_available', true)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($selectedModifiers->count() !== count($selectedIds)) {
                    throw ValidationException::withMessages([
                        'items' => 'یک یا چند افزودنی غیرفعال یا خارج از فضای کاری هستند.',
                    ]);
                }

                $allowedGroupIds = $groupRows->pluck('id')->map(fn ($id): int => (int) $id)->all();
                foreach ($selectedModifiers as $modifier) {
                    if (! in_array((int) $modifier->group_id, $allowedGroupIds, true)) {
                        throw ValidationException::withMessages([
                            'items' => 'افزودنی انتخاب‌شده به این آیتم منو متصل نیست.',
                        ]);
                    }

                    if ($modifier->currency !== $currency) {
                        throw ValidationException::withMessages([
                            'items' => 'ارز افزودنی با ارز سازمان یکسان نیست.',
                        ]);
                    }
                }

                foreach ($groupRows as $group) {
                    $count = $selectedModifiers->where('group_id', $group->id)->count();

                    if ($count < (int) $group->min_selections || $count > (int) $group->max_selections) {
                        throw ValidationException::withMessages([
                            'items' => 'تعداد افزودنی‌های انتخاب‌شده با محدودیت گروه منو سازگار نیست.',
                        ]);
                    }
                }

                $selectedModifiersByItem[$line['menu_item_id']] = $selectedModifiers;
            }

            $orderId = (int) DB::table('restaurant_orders')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'table_id' => $table?->id,
                'reservation_id' => $normalized['reservation_id'],
                'created_by' => $actor->getKey(),
                'channel' => $normalized['channel'],
                'status' => 'submitted',
                'revision' => 1,
                'currency' => $currency,
                'idempotency_key' => $data['idempotency_key'],
                'payload_hash' => $payloadHash,
                'notes' => $normalized['notes'] !== '' ? $normalized['notes'] : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $inventorySetting = DB::table('restaurant_inventory_settings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->lockForUpdate()
                ->first();

            if ($normalized['reservation_id'] !== null) {
                if (! $reservation || $reservation->status !== 'arrived'
                    || (int) $reservation->table_id !== (int) $table->id) {
                    throw ValidationException::withMessages([
                        'reservation_id' => 'رزرو پیش از ثبت سفارش تغییر کرده است.',
                    ]);
                }

                DB::table('restaurant_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', (int) $normalized['reservation_id'])
                    ->update(['status' => 'seated', 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);

                $reservationEventKey = hash('sha256', 'restaurant.reservation.seated:'.$orderId);
                $reservationHash = hash('sha256', json_encode([
                    'order_id' => $orderId,
                    'reservation_id' => (int) $normalized['reservation_id'],
                    'status' => 'seated',
                ], JSON_THROW_ON_ERROR));
                $this->recordReservationEvent(
                    $tenant->getKey(), $workspace->getKey(), $branch->id,
                    (int) $normalized['reservation_id'], $actor,
                    'arrived', 'seated', (int) $table->id, null,
                    $reservationEventKey, $reservationHash,
                );
            }

            $ingredientReservationItems = [];

            foreach ($normalized['items'] as $line) {
                $menuItem = $menuItems->get($line['menu_item_id']);
                $orderItemId = (int) DB::table('restaurant_order_items')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'order_id' => $orderId,
                    'menu_item_id' => $menuItem->id,
                    'item_name' => $menuItem->name,
                    'quantity' => $line['quantity'],
                    'unit_price' => $menuItem->price,
                    'currency' => $menuItem->currency,
                    'notes' => $line['notes'] !== '' ? $line['notes'] : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($inventorySetting !== null) {
                    $recipe = DB::table('restaurant_menu_item_recipes')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('menu_item_id', $menuItem->id)
                        ->orderByDesc('revision')
                        ->lockForUpdate()
                        ->first();

                    if (! $recipe || ! (bool) $recipe->is_active) {
                        throw ValidationException::withMessages([
                            'items' => 'برای همه اقلام این شعبه باید دستور مواد فعال ثبت شده باشد.',
                        ]);
                    }

                    $recipeIngredients = DB::table('restaurant_menu_item_recipe_ingredients')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('recipe_id', $recipe->id)
                        ->orderBy('product_id')
                        ->get(['product_id', 'quantity_per_serving', 'unit_snapshot']);

                    if ($recipeIngredients->isEmpty()) {
                        throw ValidationException::withMessages([
                            'items' => 'دستور مواد فعال فاقد مواد اولیه است؛ سفارش ثبت نشد.',
                        ]);
                    }

                    foreach ($recipeIngredients as $ingredient) {
                        $ingredientReservationItems[] = [
                            'order_item_id' => $orderItemId,
                            'menu_item_id' => (int) $menuItem->id,
                            'recipe_id' => (int) $recipe->id,
                            'product_id' => (int) $ingredient->product_id,
                            'quantity' => Decimal::multiply(
                                (string) $ingredient->quantity_per_serving,
                                (string) $line['quantity'],
                            ),
                            'unit_snapshot' => (string) $ingredient->unit_snapshot,
                        ];
                    }
                }

                foreach ($selectedModifiersByItem[$line['menu_item_id']] as $modifier) {
                    DB::table('restaurant_order_item_modifiers')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'order_item_id' => $orderItemId,
                        'modifier_id' => $modifier->id,
                        'modifier_name' => $modifier->name,
                        'price_delta' => $modifier->price_delta,
                        'currency' => $modifier->currency,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            if ($inventorySetting !== null) {
                $reservedIngredients = $this->operations->reserveRestaurantOrderIngredients(
                    $workspaceId,
                    (int) $branch->id,
                    $orderId,
                    (int) $inventorySetting->warehouse_id,
                    $actor,
                    $ingredientReservationItems,
                    hash('sha256', 'restaurant-order-ingredients:'.$data['idempotency_key']),
                );

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $actor,
                    'restaurant.order.inventory_reserved',
                    $orderId,
                    [
                        'branch_id' => (int) $branch->id,
                        'reservation_count' => count($reservedIngredients),
                        'product_count' => count(array_unique(array_column($reservedIngredients, 'productId'))),
                    ],
                );
            }

            if ($table) {
                DB::table('restaurant_dining_tables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $table->id)
                    ->update([
                        'status' => 'occupied',
                        'revision' => DB::raw('revision + 1'),
                        'updated_at' => now(),
                    ]);
            }

            DB::table('restaurant_order_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'order_id' => $orderId,
                'actor_user_id' => $actor->getKey(),
                'from_status' => null,
                'to_status' => 'submitted',
                'reason' => null,
                'idempotency_key' => 'created',
                'payload_hash' => $payloadHash,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.order.created',
                $orderId,
                [
                    'branch_id' => (int) $branch->id,
                    'channel' => $normalized['channel'],
                    'currency' => $currency,
                    'line_count' => count($normalized['items']),
                ],
            );

            return $orderId;
        });
    }

    public function transitionOrder(
        int $workspaceId,
        int $branchId,
        int $orderId,
        User $actor,
        array $data,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $orderId, $actor, $data): void {
            [$tenant, $workspace, $branch] = $this->context(
                $workspaceId,
                $branchId,
                $actor,
                true,
            );

            $normalized = [
                'expected_revision' => (int) $data['expected_revision'],
                'expected_status' => $data['expected_status'],
                'next_status' => $data['next_status'],
                'reason' => trim((string) ($data['reason'] ?? '')),
            ];
            $payloadHash = hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $order = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            abort_unless($order, 404);

            $existingEvent = DB::table('restaurant_order_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('order_id', $order->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existingEvent) {
                if (! hash_equals($existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکرار با تغییر وضعیت قبلی استفاده شده است.',
                    ]);
                }

                return;
            }

            if (
                (int) $order->revision !== $normalized['expected_revision']
                || $order->status !== $normalized['expected_status']
            ) {
                abort(409, 'سفارش توسط کاربر دیگری تغییر کرده است؛ اطلاعات را تازه‌سازی کنید.');
            }

            $allowed = [
                'submitted' => ['confirmed', 'cancelled'],
                'confirmed' => ['preparing', 'cancelled'],
                'preparing' => ['ready', 'cancelled'],
                'ready' => ['completed', 'cancelled'],
                'completed' => [],
                'cancelled' => [],
            ];

            if (! in_array($normalized['next_status'], $allowed[$order->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'next_status' => 'انتقال وضعیت سفارش مجاز نیست.',
                ]);
            }

            if ($normalized['next_status'] === 'cancelled' && $normalized['reason'] === '') {
                throw ValidationException::withMessages([
                    'reason' => 'برای لغو سفارش ثبت دلیل الزامی است.',
                ]);
            }

            // Keep the reservation -> dining table lock order used by order
            // creation and reservation transitions. This avoids reversing the
            // shared table/reservation dependency during cancellation.
            $reservation = null;
            if ($normalized['next_status'] === 'cancelled' && $order->reservation_id !== null) {
                $reservation = DB::table('restaurant_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $order->reservation_id)
                    ->where('status', 'seated')
                    ->lockForUpdate()
                    ->first();
            }

            if ($normalized['next_status'] === 'completed') {
                $this->operations->consumeRestaurantOrderIngredients(
                    $workspaceId,
                    (int) $branch->id,
                    (int) $order->id,
                    $actor,
                    hash('sha256', 'restaurant-order-inventory:'.$data['idempotency_key'].':consumed'),
                );
            } elseif ($normalized['next_status'] === 'cancelled') {
                $this->operations->releaseRestaurantOrderIngredients(
                    $workspaceId,
                    (int) $branch->id,
                    (int) $order->id,
                    $actor,
                    hash('sha256', 'restaurant-order-inventory:'.$data['idempotency_key'].':released'),
                );
            }

            $nextRevision = (int) $order->revision + 1;
            DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $order->id)
                ->update([
                    'status' => $normalized['next_status'],
                    'revision' => $nextRevision,
                    'updated_at' => now(),
                ]);

            if ($order->table_id !== null) {
                $tableStatus = match ($normalized['next_status']) {
                    'completed' => 'awaiting_payment',
                    'cancelled' => 'available',
                    default => null,
                };

                if ($tableStatus !== null) {
                    DB::table('restaurant_dining_tables')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('branch_id', $branch->id)
                        ->where('id', $order->table_id)
                        ->lockForUpdate()
                        ->update([
                            'status' => $tableStatus,
                            'revision' => DB::raw('revision + 1'),
                            'updated_at' => now(),
                        ]);
                }
            }

            if ($reservation !== null) {
                DB::table('restaurant_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $reservation->id)
                    ->update([
                        'status' => 'cancelled',
                        'revision' => DB::raw('revision + 1'),
                        'updated_at' => now(),
                    ]);

                $reservationEventKey = hash('sha256', 'restaurant.reservation.order-cancelled:'.$order->id);
                $reservationHash = hash('sha256', json_encode([
                    'order_id' => (int) $order->id,
                    'reservation_id' => (int) $reservation->id,
                    'reason' => $normalized['reason'],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                $this->recordReservationEvent(
                    $tenant->getKey(),
                    $workspace->getKey(),
                    $branch->id,
                    (int) $reservation->id,
                    $actor,
                    'seated',
                    'cancelled',
                    $reservation->table_id === null ? null : (int) $reservation->table_id,
                    $normalized['reason'],
                    $reservationEventKey,
                    $reservationHash,
                );

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $actor,
                    'restaurant.reservation.status_changed',
                    (int) $reservation->id,
                    [
                        'branch_id' => (int) $branch->id,
                        'from' => 'seated',
                        'to' => 'cancelled',
                        'table_id' => $reservation->table_id === null ? null : (int) $reservation->table_id,
                    ],
                );
            }

            DB::table('restaurant_order_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'order_id' => $order->id,
                'actor_user_id' => $actor->getKey(),
                'from_status' => $order->status,
                'to_status' => $normalized['next_status'],
                'reason' => $normalized['reason'] !== '' ? $normalized['reason'] : null,
                'idempotency_key' => $data['idempotency_key'],
                'payload_hash' => $payloadHash,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'restaurant.order.status_changed',
                (int) $order->id,
                [
                    'branch_id' => (int) $branch->id,
                    'before' => $order->status,
                    'after' => $normalized['next_status'],
                    'revision' => $nextRevision,
                    'has_reason' => $normalized['reason'] !== '',
                ],
            );
        });
    }

    private function recordReservationEvent(
        int $tenantId, int $workspaceId, int $branchId, int $reservationId, User $actor,
        ?string $fromStatus, string $toStatus, ?int $tableId, ?string $reason,
        string $idempotencyKey, string $payloadHash,
    ): void {
        DB::table('restaurant_reservation_events')->insert([
            'tenant_id' => $tenantId, 'workspace_id' => $workspaceId, 'branch_id' => $branchId,
            'reservation_id' => $reservationId, 'actor_user_id' => $actor->getKey(),
            'from_status' => $fromStatus, 'to_status' => $toStatus, 'table_id' => $tableId,
            'reason' => $reason, 'idempotency_key' => $idempotencyKey, 'payload_hash' => $payloadHash,
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assertRestaurantIdempotencyKey(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $key) !== 1) {
            throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای درخواست معتبر نیست.']);
        }
    }

    public function reservationsData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $branch, $currency, $canManage] = $this->context($workspaceId, $branchId, $actor);
        $timezone = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');

        $reservations = DB::table('restaurant_reservations')
            ->where('restaurant_reservations.tenant_id', $tenant->getKey())
            ->where('restaurant_reservations.workspace_id', $workspace->getKey())
            ->where('restaurant_reservations.branch_id', $branch->id)
            ->leftJoin('restaurant_dining_areas', function ($join): void {
                $join->on('restaurant_dining_areas.id', '=', 'restaurant_reservations.area_id')
                    ->on('restaurant_dining_areas.tenant_id', '=', 'restaurant_reservations.tenant_id')
                    ->on('restaurant_dining_areas.workspace_id', '=', 'restaurant_reservations.workspace_id')
                    ->on('restaurant_dining_areas.branch_id', '=', 'restaurant_reservations.branch_id');
            })
            ->leftJoin('restaurant_dining_tables', function ($join): void {
                $join->on('restaurant_dining_tables.id', '=', 'restaurant_reservations.table_id')
                    ->on('restaurant_dining_tables.tenant_id', '=', 'restaurant_reservations.tenant_id')
                    ->on('restaurant_dining_tables.workspace_id', '=', 'restaurant_reservations.workspace_id')
                    ->on('restaurant_dining_tables.branch_id', '=', 'restaurant_reservations.branch_id');
            })
            ->orderBy('restaurant_reservations.starts_at')
            ->limit(200)
            ->get([
                'restaurant_reservations.id',
                'restaurant_reservations.guest_name',
                'restaurant_reservations.contact',
                'restaurant_reservations.party_size',
                'restaurant_reservations.starts_at',
                'restaurant_reservations.ends_at',
                'restaurant_reservations.status',
                'restaurant_reservations.revision',
                'restaurant_reservations.source',
                'restaurant_reservations.table_id',
                'restaurant_reservations.area_id',
                'restaurant_dining_areas.name as area_name',
                'restaurant_dining_tables.table_number',
            ]);

        $reservationIds = $reservations->pluck('id');
        $reservationEvents = DB::table('restaurant_reservation_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where('events.branch_id', $branch->id)
            ->whereIn('events.reservation_id', $reservationIds)
            ->orderBy('events.occurred_at')
            ->get([
                'events.id',
                'events.reservation_id',
                'events.from_status',
                'events.to_status',
                'events.table_id',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->groupBy('reservation_id');

        $waitlistEntries = DB::table('restaurant_waitlist_entries')
            ->where('restaurant_waitlist_entries.tenant_id', $tenant->getKey())
            ->where('restaurant_waitlist_entries.workspace_id', $workspace->getKey())
            ->where('restaurant_waitlist_entries.branch_id', $branch->id)
            ->leftJoin('restaurant_dining_areas', function ($join): void {
                $join->on('restaurant_dining_areas.id', '=', 'restaurant_waitlist_entries.area_id')
                    ->on('restaurant_dining_areas.tenant_id', '=', 'restaurant_waitlist_entries.tenant_id')
                    ->on('restaurant_dining_areas.workspace_id', '=', 'restaurant_waitlist_entries.workspace_id')
                    ->on('restaurant_dining_areas.branch_id', '=', 'restaurant_waitlist_entries.branch_id');
            })
            ->orderBy('restaurant_waitlist_entries.joined_at')
            ->limit(200)
            ->get([
                'restaurant_waitlist_entries.id',
                'restaurant_waitlist_entries.guest_name',
                'restaurant_waitlist_entries.contact',
                'restaurant_waitlist_entries.party_size',
                'restaurant_waitlist_entries.area_id',
                'restaurant_waitlist_entries.status',
                'restaurant_waitlist_entries.revision',
                'restaurant_waitlist_entries.joined_at',
                'restaurant_dining_areas.name as area_name',
            ]);

        $waitlistIds = $waitlistEntries->pluck('id');
        $waitlistEvents = DB::table('restaurant_waitlist_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where('events.branch_id', $branch->id)
            ->whereIn('events.entry_id', $waitlistIds)
            ->orderBy('events.occurred_at')
            ->get([
                'events.id',
                'events.entry_id',
                'events.from_status',
                'events.to_status',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->groupBy('entry_id');

        $nowTimestamp = now()->getTimestamp();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name, 'currency' => $currency],
            'branch' => ['id' => (int) $branch->id, 'name' => $branch->name],
            'timezone' => $timezone ?: config('app.timezone'),
            'canManage' => $canManage,
            'areas' => DB::table('restaurant_dining_areas')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name']),
            'tables' => DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->orderBy('table_number')
                ->get(['id', 'area_id', 'table_number', 'capacity', 'status', 'revision']),
            'reservations' => $reservations->map(fn (object $reservation): array => [
                ...(array) $reservation,
                'events' => $reservationEvents->get($reservation->id, collect())->map(fn (object $event): array => [
                    'id' => (int) $event->id,
                    'fromStatus' => $event->from_status,
                    'toStatus' => $event->to_status,
                    'tableId' => $event->table_id === null ? null : (int) $event->table_id,
                    'reason' => $event->reason,
                    'actorName' => $event->actor_name,
                    'occurredAt' => $event->occurred_at,
                ])->values(),
            ])->values(),
            'waitlistEntries' => $waitlistEntries->map(function (object $entry) use ($waitlistEvents, $nowTimestamp): array {
                $entryEvents = $waitlistEvents->get($entry->id, collect());
                $queueIsActive = in_array($entry->status, ['waiting', 'ready'], true);
                $stoppedEvent = $queueIsActive
                    ? null
                    : $entryEvents->last(static fn (object $event): bool => $event->to_status === $entry->status);
                $endedAt = $queueIsActive
                    ? $nowTimestamp
                    : ($stoppedEvent === null
                        ? strtotime((string) $entry->joined_at)
                        : strtotime((string) $stoppedEvent->occurred_at));

                return [
                    ...(array) $entry,
                    'elapsed_seconds' => max(0, $endedAt - strtotime((string) $entry->joined_at)),
                    'events' => $entryEvents->map(fn (object $event): array => [
                        'id' => (int) $event->id,
                        'fromStatus' => $event->from_status,
                        'toStatus' => $event->to_status,
                        'reason' => $event->reason,
                        'actorName' => $event->actor_name,
                        'occurredAt' => $event->occurred_at,
                    ])->values(),
                ];
            })->values(),
        ];
    }

    /**
     * Return a bounded, branch-scoped table availability snapshot for one booking window.
     * This method never creates reservations, changes table status or holds inventory.
     *
     * @return array<string, mixed>
     */
    public function tableAvailability(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $startsAt,
        string $endsAt,
        int $partySize,
        ?int $areaId = null,
        int $limit = 20,
    ): array {
        [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor);
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $timezone = $timezone !== '' ? $timezone : (string) config('app.timezone');

        try {
            $start = CarbonImmutable::parse($startsAt, $timezone)->utc();
            $end = CarbonImmutable::parse($endsAt, $timezone)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'starts_at' => 'زمان شروع و پایان باید تاریخ‌وساعت معتبر باشند.',
            ]);
        }

        $durationMinutes = $start->diffInMinutes($end);
        if ($end->lessThanOrEqualTo($start)
            || $durationMinutes > 1440
            || $start->lessThanOrEqualTo(now()->utc())
            || $partySize < 1
            || $partySize > 100
            || $limit < 1
            || $limit > 50) {
            throw ValidationException::withMessages([
                'availability' => 'بازه رزرو باید در آینده، حداکثر ۲۴ ساعت و همراه با تعداد نفرات و محدودیت نتیجه معتبر باشد.',
            ]);
        }

        if ($areaId !== null && ! DB::table('restaurant_dining_areas')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('id', $areaId)
            ->where('status', 'active')
            ->exists()) {
            throw ValidationException::withMessages([
                'area_id' => 'زون انتخاب‌شده در این شعبه فعال نیست.',
            ]);
        }

        $tables = DB::table('restaurant_dining_tables as tables')
            ->join('restaurant_dining_areas as areas', function ($join): void {
                $join->on('areas.id', '=', 'tables.area_id')
                    ->on('areas.tenant_id', '=', 'tables.tenant_id')
                    ->on('areas.workspace_id', '=', 'tables.workspace_id')
                    ->on('areas.branch_id', '=', 'tables.branch_id');
            })
            ->where('tables.tenant_id', $tenant->getKey())
            ->where('tables.workspace_id', $workspace->getKey())
            ->where('tables.branch_id', $branch->id)
            ->where('tables.status', 'available')
            ->where('tables.capacity', '>=', $partySize)
            ->where('areas.status', 'active')
            ->when($areaId !== null, static fn ($query) => $query->where('tables.area_id', $areaId))
            ->orderBy('areas.name')
            ->orderBy('tables.table_number')
            ->get([
                'tables.id',
                'tables.area_id',
                'tables.table_number',
                'tables.capacity',
                'areas.name as area_name',
            ]);

        $candidateIds = $tables->pluck('id')->map(static fn ($id): int => (int) $id);
        $reservedTableIds = $candidateIds->isEmpty()
            ? collect()
            : DB::table('restaurant_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('table_id', $candidateIds->all())
                ->whereIn('status', ['confirmed', 'arrived', 'seated'])
                ->where('starts_at', '<', $end->toDateTimeString())
                ->where('ends_at', '>', $start->toDateTimeString())
                ->pluck('table_id')
                ->map(static fn ($id): int => (int) $id);

        // Match confirmReservation(): a table with an active order is not eligible,
        // even when that order's reservation window does not overlap this query.
        $activeOrderTableIds = $candidateIds->isEmpty()
            ? collect()
            : DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('table_id', $candidateIds->all())
                ->whereIn('status', ['submitted', 'confirmed', 'preparing', 'ready'])
                ->pluck('table_id')
                ->map(static fn ($id): int => (int) $id);

        $blockedIds = $reservedTableIds->merge($activeOrderTableIds)->unique()->flip();
        $available = $tables
            ->reject(static fn (object $table): bool => isset($blockedIds[(int) $table->id]))
            ->values();
        $total = $available->count();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'branch_name' => mb_substr((string) $branch->name, 0, 160, 'UTF-8'),
            'starts_at' => $start->toIso8601String(),
            'ends_at' => $end->toIso8601String(),
            'timezone' => $timezone,
            'party_size' => $partySize,
            'total_available_tables' => $total,
            'returned_tables' => min($limit, $total),
            'truncated' => $total > $limit,
            'tables' => $available->take($limit)->map(static fn (object $table): array => [
                'selector_id' => (int) $table->id,
                'table_id' => (int) $table->id,
                'table_number' => mb_substr((string) $table->table_number, 0, 32, 'UTF-8'),
                'area_name' => mb_substr((string) $table->area_name, 0, 100, 'UTF-8'),
                'capacity' => max(0, (int) $table->capacity),
            ])->values()->all(),
            'availability_is_snapshot' => true,
            'notice' => 'این نتیجه فقط snapshot ظرفیت است؛ هنگام تأیید رزرو، میز و تداخل زمانی دوباره در سرویس اصلی بررسی می‌شوند و این ابزار میز را رزرو یا قفل نمی‌کند.',
            'privacy' => 'Guest names, contact details, reservation identifiers, order contents and payment records are never returned.',
        ];
    }

    public function createReservation(int $workspaceId, int $branchId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $key = trim((string) $data['idempotency_key']);
            $this->assertRestaurantIdempotencyKey($key);
            $timezone = (string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->value('timezone');
            $startsAt = CarbonImmutable::parse((string) $data['starts_at'], $timezone ?: config('app.timezone'))->utc();
            $endsAt = CarbonImmutable::parse((string) $data['ends_at'], $timezone ?: config('app.timezone'))->utc();
            $minutes = $startsAt->diffInMinutes($endsAt);
            $guestName = trim((string) $data['guest_name']);
            $partySize = (int) $data['party_size'];
            $areaId = isset($data['area_id']) ? (int) $data['area_id'] : null;

            if ($endsAt->lessThanOrEqualTo($startsAt)
                || $minutes > 1440 || $guestName === '' || $partySize < 1 || $partySize > 100) {
                throw ValidationException::withMessages(['reservation' => 'زمان، نام مهمان یا تعداد نفرات معتبر نیست.']);
            }

            if ($areaId !== null && ! DB::table('restaurant_dining_areas')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $areaId)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['area_id' => 'زون انتخاب‌شده در این شعبه فعال نیست.']);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'guest_name' => $guestName,
                'contact' => trim((string) ($data['contact'] ?? '')), 'party_size' => $partySize,
                'area_id' => $areaId, 'starts_at' => $startsAt->toISOString(),
                'ends_at' => $endsAt->toISOString(), 'source' => (string) ($data['source'] ?? 'direct'),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('restaurant_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای رزرو دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($startsAt->lessThanOrEqualTo(now()->utc())) {
                throw ValidationException::withMessages([
                    'starts_at' => 'زمان شروع رزرو باید در آینده باشد.',
                ]);
            }

            $id = (int) DB::table('restaurant_reservations')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'branch_id' => $branch->id,
                'area_id' => $areaId, 'table_id' => null, 'guest_name' => $guestName,
                'contact' => trim((string) ($data['contact'] ?? '')) ?: null, 'party_size' => $partySize,
                'starts_at' => $startsAt, 'ends_at' => $endsAt, 'status' => 'pending', 'revision' => 1,
                'source' => (string) ($data['source'] ?? 'direct'), 'idempotency_key' => $key,
                'payload_hash' => $payloadHash, 'created_by' => $actor->getKey(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->recordReservationEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $id, $actor,
                null, 'pending', null, null, $key, $payloadHash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'restaurant.reservation.created', $id, [
                'branch_id' => (int) $branch->id,
                'party_size' => $partySize, 'starts_at' => $startsAt->toISOString(),
            ]);

            return $id;
        });
    }

    public function confirmReservation(
        int $workspaceId, int $branchId, int $reservationId, User $actor,
        int $expectedRevision, int $tableId, string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $reservationId, $actor, $expectedRevision, $tableId, $idempotencyKey): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertRestaurantIdempotencyKey($idempotencyKey);
            $reservation = DB::table('restaurant_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $reservationId)->lockForUpdate()->first();
            abort_unless($reservation, 404);

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'reservation_id' => $reservationId,
                'expected_revision' => $expectedRevision, 'table_id' => $tableId, 'status' => 'confirmed',
            ], JSON_THROW_ON_ERROR));
            $existing = DB::table('restaurant_reservation_events')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای تغییر رزرو دیگری استفاده شده است.']);
                }

                return;
            }

            if ($reservation->status !== 'pending' || (int) $reservation->revision !== $expectedRevision) {
                abort(409, 'رزرو توسط کاربر دیگری تغییر کرده یا قابل تأیید نیست.');
            }

            $table = DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $tableId)->lockForUpdate()->first();
            if (! $table || $table->status !== 'available' || (int) $table->capacity < (int) $reservation->party_size
                || ($reservation->area_id !== null && (int) $table->area_id !== (int) $reservation->area_id)) {
                throw ValidationException::withMessages(['table_id' => 'میز با ظرفیت و زون موردنیاز سازگار یا آزاد نیست.']);
            }

            $overlap = DB::table('restaurant_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('table_id', $tableId)
                ->whereIn('status', ['confirmed', 'arrived', 'seated'])
                ->where('starts_at', '<', $reservation->ends_at)->where('ends_at', '>', $reservation->starts_at)
                ->exists();
            $activeOrder = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('table_id', $tableId)
                ->whereIn('status', ['submitted', 'confirmed', 'preparing', 'ready'])->exists();
            if ($overlap || $activeOrder) {
                throw ValidationException::withMessages(['table_id' => 'این میز در بازه انتخاب‌شده رزرو یا سفارش فعال دارد.']);
            }

            DB::table('restaurant_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $reservationId)
                ->update(['table_id' => $tableId, 'status' => 'confirmed', 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);

            DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $tableId)
                ->update([
                    'status' => 'reserved',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $this->recordReservationEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $reservationId, $actor,
                'pending', 'confirmed', $tableId, null, $idempotencyKey, $payloadHash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'restaurant.reservation.confirmed', $reservationId, [
                'branch_id' => (int) $branch->id,
                'table_id' => $tableId,
            ]);
        });
    }

    public function transitionReservation(
        int $workspaceId, int $branchId, int $reservationId, User $actor,
        int $expectedRevision, string $nextStatus, ?string $reason, string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $reservationId, $actor, $expectedRevision, $nextStatus, $reason, $idempotencyKey): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertRestaurantIdempotencyKey($idempotencyKey);
            $reservation = DB::table('restaurant_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $reservationId)->lockForUpdate()->first();
            abort_unless($reservation, 404);
            $reason = trim((string) $reason);
            $nowUtc = now()->utc();
            $reservationStartsAt = CarbonImmutable::parse((string) $reservation->starts_at, 'UTC');
            $reservationEndsAt = CarbonImmutable::parse((string) $reservation->ends_at, 'UTC');

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'reservation_id' => $reservationId,
                'expected_revision' => $expectedRevision, 'next_status' => $nextStatus, 'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('restaurant_reservation_events')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای عملیات دیگری استفاده شده است.']);
                }

                return;
            }

            if ((int) $reservation->revision !== $expectedRevision) {
                abort(409, 'رزرو توسط کاربر دیگری تغییر کرده است.');
            }
            $allowed = match ($reservation->status) {
                'confirmed' => ['arrived', 'cancelled', 'no_show'],
                'arrived' => ['cancelled'],
                default => [],
            };
            if (! in_array($nextStatus, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'انتقال وضعیت رزرو مجاز نیست.']);
            }
            if (in_array($nextStatus, ['cancelled', 'no_show'], true) && $reason === '') {
                throw ValidationException::withMessages(['reason' => 'برای لغو یا عدم حضور، ثبت دلیل الزامی است.']);
            }
            if ($nextStatus === 'arrived' && (
                $reservationStartsAt->greaterThan($nowUtc)
                || $reservationEndsAt->lessThanOrEqualTo($nowUtc)
            )) {
                throw ValidationException::withMessages(['reservation' => 'ثبت حضور فقط در بازه رزرو ممکن است.']);
            }

            if ($nextStatus === 'no_show' && $reservationEndsAt->greaterThan($nowUtc)) {
                throw ValidationException::withMessages(['reservation' => 'ثبت عدم حضور فقط پس از پایان بازه رزرو مجاز است.']);
            }

            if ($reservation->status === 'arrived' && $nextStatus === 'cancelled'
                && $reservation->table_id !== null
                && DB::table('restaurant_orders')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('table_id', $reservation->table_id)
                    ->where('created_at', '>=', $reservation->starts_at)
                    ->where('created_at', '<=', $reservation->ends_at)
                    ->whereIn('status', ['submitted', 'confirmed', 'preparing', 'ready', 'completed'])
                    ->exists()) {
                throw ValidationException::withMessages(['reservation' => 'پس از شروع سفارش روی میز، لغو رزرو از این مسیر مجاز نیست.']);
            }

            DB::table('restaurant_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $reservationId)
                ->update(['status' => $nextStatus, 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
            if (in_array($nextStatus, ['cancelled', 'no_show'], true) && $reservation->table_id !== null) {
                DB::table('restaurant_dining_tables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $reservation->table_id)
                    ->where('status', 'reserved')
                    ->update([
                        'status' => 'available',
                        'revision' => DB::raw('revision + 1'),
                        'updated_at' => now(),
                    ]);
            }

            $this->recordReservationEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $reservationId, $actor,
                $reservation->status, $nextStatus, $reservation->table_id, $reason ?: null, $idempotencyKey, $payloadHash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'restaurant.reservation.status_changed', $reservationId, [
                'branch_id' => (int) $branch->id,
                'from' => $reservation->status, 'to' => $nextStatus, 'table_id' => $reservation->table_id,
            ]);
        });
    }

    public function waitlistData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor);

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'branch' => ['id' => (int) $branch->id, 'name' => $branch->name],
            'entries' => DB::table('restaurant_waitlist_entries')
                ->where('restaurant_waitlist_entries.tenant_id', $tenant->getKey())
                ->where('restaurant_waitlist_entries.workspace_id', $workspace->getKey())
                ->where('restaurant_waitlist_entries.branch_id', $branch->id)
                ->leftJoin('restaurant_dining_areas', function ($join): void {
                    $join->on('restaurant_dining_areas.id', '=', 'restaurant_waitlist_entries.area_id')
                        ->on('restaurant_dining_areas.tenant_id', '=', 'restaurant_waitlist_entries.tenant_id')
                        ->on('restaurant_dining_areas.workspace_id', '=', 'restaurant_waitlist_entries.workspace_id')
                        ->on('restaurant_dining_areas.branch_id', '=', 'restaurant_waitlist_entries.branch_id');
                })
                ->orderBy('restaurant_waitlist_entries.joined_at')
                ->limit(200)
                ->get([
                    'restaurant_waitlist_entries.id', 'restaurant_waitlist_entries.guest_name',
                    'restaurant_waitlist_entries.contact', 'restaurant_waitlist_entries.party_size',
                    'restaurant_waitlist_entries.status', 'restaurant_waitlist_entries.revision',
                    'restaurant_waitlist_entries.joined_at', 'restaurant_dining_areas.name as area_name',
                ]),
        ];
    }

    private function recordWaitlistEvent(
        int $tenantId, int $workspaceId, int $branchId, int $entryId, User $actor,
        ?string $fromStatus, string $toStatus, ?string $reason, string $key, string $hash,
    ): void {
        DB::table('restaurant_waitlist_events')->insert([
            'tenant_id' => $tenantId, 'workspace_id' => $workspaceId, 'branch_id' => $branchId,
            'entry_id' => $entryId, 'actor_user_id' => $actor->getKey(),
            'from_status' => $fromStatus, 'to_status' => $toStatus, 'reason' => $reason,
            'idempotency_key' => $key, 'payload_hash' => $hash, 'occurred_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function createWaitlistEntry(int $workspaceId, int $branchId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $key = trim((string) $data['idempotency_key']);
            $this->assertRestaurantIdempotencyKey($key);
            $name = trim((string) $data['guest_name']);
            $partySize = (int) $data['party_size'];
            $areaId = isset($data['area_id']) ? (int) $data['area_id'] : null;
            if ($name === '' || $partySize < 1 || $partySize > 100) {
                throw ValidationException::withMessages(['waitlist' => 'نام مهمان و تعداد نفرات معتبر نیست.']);
            }
            if ($areaId !== null && ! DB::table('restaurant_dining_areas')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $areaId)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['area_id' => 'زون انتخاب‌شده در این شعبه فعال نیست.']);
            }
            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'guest_name' => $name,
                'contact' => trim((string) ($data['contact'] ?? '')), 'party_size' => $partySize,
                'area_id' => $areaId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('restaurant_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای درخواست دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $id = (int) DB::table('restaurant_waitlist_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'branch_id' => $branch->id,
                'area_id' => $areaId, 'guest_name' => $name,
                'contact' => trim((string) ($data['contact'] ?? '')) ?: null, 'party_size' => $partySize,
                'status' => 'waiting', 'revision' => 1, 'joined_at' => now(),
                'idempotency_key' => $key, 'payload_hash' => $hash,
                'created_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->recordWaitlistEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $id, $actor,
                null, 'waiting', null, $key, $hash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'restaurant.waitlist.created', $id, [
                'branch_id' => (int) $branch->id,
                'party_size' => $partySize,
            ]);

            return $id;
        });
    }

    public function transitionWaitlistEntry(
        int $workspaceId, int $branchId, int $entryId, User $actor,
        int $expectedRevision, string $nextStatus, ?string $reason, string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $entryId, $actor, $expectedRevision, $nextStatus, $reason, $idempotencyKey): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertRestaurantIdempotencyKey($idempotencyKey);
            $entry = DB::table('restaurant_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $entryId)->lockForUpdate()->first();
            abort_unless($entry, 404);
            $reason = trim((string) $reason);
            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'entry_id' => $entryId,
                'expected_revision' => $expectedRevision, 'next_status' => $nextStatus, 'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('restaurant_waitlist_events')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای تغییر دیگری استفاده شده است.']);
                }

                return;
            }
            if ((int) $entry->revision !== $expectedRevision) {
                abort(409, 'وضعیت صف انتظار توسط کاربر دیگری تغییر کرده است.');
            }
            $allowed = $entry->status === 'waiting' ? ['ready', 'cancelled'] : ($entry->status === 'ready' ? ['cancelled'] : []);
            if (! in_array($nextStatus, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'انتقال وضعیت صف انتظار مجاز نیست.']);
            }
            if ($nextStatus === 'cancelled' && $reason === '') {
                throw ValidationException::withMessages(['reason' => 'برای لغو نوبت، دلیل الزامی است.']);
            }
            DB::table('restaurant_waitlist_entries')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)->where('id', $entryId)
                ->update(['status' => $nextStatus, 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
            $this->recordWaitlistEvent($tenant->getKey(), $workspace->getKey(), $branch->id, $entryId, $actor,
                $entry->status, $nextStatus, $reason ?: null, $idempotencyKey, $hash);
            $this->auditEvents->execute($tenant, $workspace, $actor, 'restaurant.waitlist.status_changed', $entryId, [
                'branch_id' => (int) $branch->id,
                'from' => $entry->status, 'to' => $nextStatus,
            ]);
        });
    }
}
