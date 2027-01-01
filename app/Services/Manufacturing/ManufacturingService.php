<?php

namespace App\Services\Manufacturing;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Operations\BarcodeValue;
use App\Services\Operations\SharedOperationsService;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Workspaces\AutomaticBusinessResourceCodeGenerator;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManufacturingService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly EntitlementService $entitlements,
        private readonly RecordAuditEvent $auditEvents,
        private readonly RecordFinancialTransaction $financialTransactions,
        private readonly FinancialAccountAuthorization $financialAuthorization,
        private readonly SharedOperationsService $operations,
        private readonly ManufacturingLedgerAccountMappingService $ledgerAccountMappings,
        private readonly ManufacturingCostingLedgerService $costingLedger,
        private readonly AutomaticBusinessResourceCodeGenerator $resourceCodes,
    ) {}

    private function context(int $workspaceId, User $actor, bool $write = false): array
    {
        $tenant = $this->currentTenant->require();
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);
        if ($write) {
            $workspaceQuery->lockForUpdate();
        }
        $workspace = $workspaceQuery->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);
        $this->profileAccess->assertSupportsModule($workspace, 'manufacturing');

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        if ($actor->disabled_at !== null || ! $membership || ! DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists() || ! DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists()) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace لازم است.');
        }

        $permission = 'manufacturing.'.($write ? 'manage' : 'view');
        if (! $this->permissions->allows($membership->role, $permission, (int) $workspace->getKey())) {
            throw new AuthorizationException($write
                ? 'مجوز مدیریت تولید در این فضای کاری را ندارید.'
                : 'مجوز مشاهده تولید در این فضای کاری را ندارید.');
        }

        if ($write) {
            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['status']);

            if (! $organization || $organization->status !== 'active') {
                throw new AuthorizationException('عملیات تولید در سازمان غیرفعال مجاز نیست.');
            }

            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        }

        return [$tenant, $workspace, $membership];
    }

    private function canManageWorkspaceWideResources(string $role): bool
    {
        return in_array($role, ['owner', 'admin', 'manager'], true);
    }

    private function assertWorkspaceWideManagement(string $role, int $workspaceId): void
    {
        if ($this->canManageWorkspaceWideResources($role)) {
            return;
        }

        throw new AuthorizationException(
            'فرمول‌های تولید در سطح کل فضای کاری مشترک‌اند؛ مدیریت آن‌ها فقط برای مدیران فضای کاری مجاز است.',
        );
    }

    private function assertBranchAccess(
        int $tenantId,
        int $workspaceId,
        int $actorId,
        string $role,
        ?int $branchId,
        bool $write = false,
    ): void {
        if ($branchId === null) {
            if (! $write || in_array($role, ['owner', 'admin', 'manager'], true)) {
                return;
            }

            throw new AuthorizationException('عملیات نوشتن روی منابع مشترک بدون شعبه فقط برای مدیران فضای کاری مجاز است.');
        }

        $branch = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $branchId)
            ->where('status', 'active')
            ->first(['id', 'organization_id']);

        if (! $branch) {
            throw new AuthorizationException('شعبه فعال و متعلق به همین فضای کاری یافت نشد.');
        }

        if (in_array($role, ['owner', 'admin', 'manager'], true)) {
            return;
        }

        $branchRoles = $write
            ? ['branch_manager', 'supervisor', 'employee', 'operator']
            : ['branch_manager', 'supervisor', 'employee', 'viewer', 'operator'];

        $allowed = DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenantId)
            ->where('memberships.workspace_id', $workspaceId)
            ->where('memberships.user_id', $actorId)
            ->where('memberships.status', 'active')
            ->where('branches.status', 'active')
            ->where(function ($query) use ($branchId, $branch, $branchRoles): void {
                $query->where(function ($direct) use ($branchId, $branchRoles): void {
                    $direct->where('memberships.branch_id', $branchId)
                        ->whereIn('memberships.role', $branchRoles);
                })->orWhere(function ($organization) use ($branch): void {
                    $organization->where('memberships.role', 'organization_manager')
                        ->where('branches.organization_id', $branch->organization_id);
                });
            })
            ->exists();

        if (! $allowed) {
            throw new AuthorizationException('به انبار یا مرکز تولید این شعبه دسترسی ندارید.');
        }
    }

    private function audit($tenant, Workspace $workspace, User $actor, string $event, int $subjectId, array $metadata = []): void
    {
        $metadata['role'] ??= DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        $this->auditEvents->execute($tenant, $workspace, $actor, $event, $subjectId, $metadata);
    }

    private function positiveQuantity(mixed $value, string $field = 'quantity'): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([$field => 'مقدار باید به‌صورت رشته یا عدد صحیح دقیق ارسال شود.']);
        }

        try {
            $quantity = Decimal::add(trim((string) $value), '0');
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([$field => 'مقدار باید عدد معتبر با حداکثر چهار رقم اعشار باشد.']);
        }

        if (Decimal::compare($quantity, '0') <= 0) {
            throw ValidationException::withMessages([$field => 'مقدار باید بزرگ‌تر از صفر باشد.']);
        }

        return $quantity;
    }

    private function nonNegativeQuantity(mixed $value, string $field): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([$field => 'مقدار باید به‌صورت رشته یا عدد صحیح دقیق ارسال شود.']);
        }

        try {
            $quantity = Decimal::add(trim((string) $value), '0');
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([$field => 'مقدار باید عدد معتبر با حداکثر چهار رقم اعشار باشد.']);
        }

        if (Decimal::compare($quantity, '0') < 0) {
            throw ValidationException::withMessages([$field => 'مقدار نمی‌تواند منفی باشد.']);
        }

        return $quantity;
    }

    private function assertIdempotencyKey(mixed $key, string $field = 'idempotency_key'): string
    {
        if (! is_string($key) || preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $key) !== 1) {
            throw ValidationException::withMessages([$field => 'شناسه یکتای عملیات معتبر نیست.']);
        }

        return trim($key);
    }

    private function normalizeShiftWindows(mixed $windows, bool $isWorkingDay, int $capacityMinutes, string $field): array
    {
        if (! $isWorkingDay) {
            return [];
        }

        if ($windows === null) {
            $windows = [['start_time' => '00:00', 'end_time' => '24:00']];
        }
        if (! is_array($windows) || count($windows) < 1 || count($windows) > 4) {
            throw ValidationException::withMessages([$field => 'برای هر روز کاری بین یک تا چهار بازه شیفت تعریف کنید.']);
        }

        $normalized = [];
        foreach ($windows as $index => $window) {
            $start = is_array($window) ? trim((string) ($window['start_time'] ?? '')) : '';
            $end = is_array($window) ? trim((string) ($window['end_time'] ?? '')) : '';
            if (preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $start) !== 1
                || preg_match('/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/', $end) !== 1) {
                throw ValidationException::withMessages([$field.'.'.$index => 'زمان شروع یا پایان شیفت معتبر نیست.']);
            }

            $startMinute = ((int) substr($start, 0, 2) * 60) + (int) substr($start, 3, 2);
            $endMinute = $end === '24:00'
                ? 1440
                : ((int) substr($end, 0, 2) * 60) + (int) substr($end, 3, 2);
            if ($endMinute <= $startMinute) {
                throw ValidationException::withMessages([$field.'.'.$index => 'پایان هر شیفت باید بعد از شروع همان روز باشد.']);
            }

            $normalized[] = [
                'start_time' => $start,
                'end_time' => $end,
                'start_minute' => $startMinute,
                'end_minute' => $endMinute,
            ];
        }

        usort($normalized, static fn (array $left, array $right): int => $left['start_minute'] <=> $right['start_minute']);
        $availableMinutes = 0;
        $previousEnd = -1;
        foreach ($normalized as $window) {
            if ($window['start_minute'] < $previousEnd) {
                throw ValidationException::withMessages([$field => 'بازه‌های شیفت نباید با یکدیگر هم‌پوشانی داشته باشند.']);
            }
            $availableMinutes += $window['end_minute'] - $window['start_minute'];
            $previousEnd = $window['end_minute'];
        }

        if ($capacityMinutes < 1 || $capacityMinutes > $availableMinutes) {
            throw ValidationException::withMessages([$field => 'ظرفیت روزانه نباید از مجموع زمان بازه‌های کاری بیشتر باشد.']);
        }

        return array_map(
            static fn (array $window): array => [
                'start_time' => $window['start_time'],
                'end_time' => $window['end_time'],
            ],
            $normalized,
        );
    }

    private function decodeShiftWindows(mixed $windows, bool $isWorkingDay): array
    {
        if (! $isWorkingDay) {
            return [];
        }

        if (is_string($windows)) {
            $decoded = json_decode($windows, true);
            $windows = is_array($decoded) ? $decoded : null;
        }

        if (! is_array($windows) || $windows === []) {
            return [['start_time' => '00:00', 'end_time' => '24:00']];
        }

        $validWindows = array_values(array_filter(
            $windows,
            static fn ($window): bool => is_array($window)
                && isset($window['start_time'], $window['end_time']),
        ));
        if ($validWindows === []) {
            return [['start_time' => '00:00', 'end_time' => '24:00']];
        }

        $availableMinutes = array_sum(array_map(
            static function (array $window): int {
                $start = ((int) substr((string) $window['start_time'], 0, 2) * 60)
                    + (int) substr((string) $window['start_time'], 3, 2);
                $end = $window['end_time'] === '24:00'
                    ? 1440
                    : ((int) substr((string) $window['end_time'], 0, 2) * 60)
                        + (int) substr((string) $window['end_time'], 3, 2);

                return max(0, $end - $start);
            },
            $validWindows,
        ));

        return $this->normalizeShiftWindows($validWindows, true, max(1, $availableMinutes), 'shift_windows');
    }

    private function assertShiftWindowsPreserveAllocations(
        int $tenantId,
        int $workspaceId,
        int $centerId,
        string $date,
        array $windows,
    ): void {
        $allocations = DB::table('manufacturing_operation_capacity_allocations as allocations')
            ->join('manufacturing_production_orders as orders', function ($join): void {
                $join->on('orders.id', '=', 'allocations.production_order_id')
                    ->on('orders.tenant_id', '=', 'allocations.tenant_id')
                    ->on('orders.workspace_id', '=', 'allocations.workspace_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->where('allocations.work_center_id', $centerId)
            ->where('allocations.allocation_date', $date)
            ->whereIn('orders.status', ['planned', 'reserved', 'in_progress', 'paused'])
            ->whereColumn('allocations.schedule_revision', 'orders.schedule_revision')
            ->get(['allocations.allocation_start_at', 'allocations.allocation_end_at']);

        foreach ($allocations as $allocation) {
            if ($allocation->allocation_start_at === null || $allocation->allocation_end_at === null) {
                $isFullDay = count($windows) === 1
                    && $windows[0]['start_time'] === '00:00'
                    && $windows[0]['end_time'] === '24:00';
                if (! $isFullDay) {
                    throw ValidationException::withMessages([
                        'shift_windows' => 'برای این روز رزروهای قدیمی بدون ساعت دقیق وجود دارد؛ تا زمان بازبرنامه‌ریزی آن سفارش‌ها، ساعات کاری را محدود نکنید.',
                    ]);
                }

                continue;
            }

            $startAt = new \DateTimeImmutable((string) $allocation->allocation_start_at);
            $endAt = new \DateTimeImmutable((string) $allocation->allocation_end_at);
            $startMinute = ((int) $startAt->format('H') * 60) + (int) $startAt->format('i');
            $endMinute = $endAt->format('Y-m-d') > $date
                ? 1440
                : (((int) $endAt->format('H') * 60) + (int) $endAt->format('i'));
            $fits = false;

            foreach ($windows as $window) {
                $windowStart = ((int) substr($window['start_time'], 0, 2) * 60) + (int) substr($window['start_time'], 3, 2);
                $windowEnd = $window['end_time'] === '24:00'
                    ? 1440
                    : ((int) substr($window['end_time'], 0, 2) * 60) + (int) substr($window['end_time'], 3, 2);
                if ($startMinute >= $windowStart && $endMinute <= $windowEnd) {
                    $fits = true;
                    break;
                }
            }

            if (! $fits) {
                throw ValidationException::withMessages([
                    'shift_windows' => 'تغییر ساعات شیفت با یکی از تخصیص‌های فعال این روز تداخل دارد؛ ابتدا سفارش مربوط را بازبرنامه‌ریزی کنید.',
                ]);
            }
        }
    }

    private function assertProduct(int $tenantId, int $workspaceId, int $productId): object
    {
        $product = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $productId)
            ->where('type', 'product')
            ->where('track_inventory', true)
            ->where('status', 'active')
            ->first();

        if (! $product) {
            throw ValidationException::withMessages(['product_id' => 'کالای فعال و دارای کنترل موجودی در این فضای کاری انتخاب کنید.']);
        }

        return $product;
    }

    public function pageData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $scope = fn ($query) => $query->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());
        $canManage = $this->permissions->allows($membership->role, 'manufacturing.manage', (int) $workspace->getKey());
        $canViewFinance = $this->permissions->allows($membership->role, 'finance.view', (int) $workspace->getKey());
        $canManageFinance = $canManage && $this->permissions->allows($membership->role, 'finance.manage', (int) $workspace->getKey());
        $canApproveCostingPolicy = $this->financialAuthorization->canManage($workspace, $tenant, $actor);
        $ledgerAccountMappingData = $this->ledgerAccountMappings->dataForPage($workspace, $tenant, $actor);
        $organizationCurrency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $canViewAllBranches = in_array($membership->role, ['owner', 'admin', 'manager'], true);
        $branchIds = [];

        if (! $canViewAllBranches) {
            $branchMemberships = DB::table('branch_memberships as memberships')
                ->join('branches as assigned_branches', function ($join): void {
                    $join->on('assigned_branches.id', '=', 'memberships.branch_id')
                        ->on('assigned_branches.tenant_id', '=', 'memberships.tenant_id')
                        ->on('assigned_branches.workspace_id', '=', 'memberships.workspace_id');
                })
                ->where('memberships.tenant_id', $tenant->getKey())
                ->where('memberships.workspace_id', $workspace->getKey())
                ->where('memberships.user_id', $actor->getKey())
                ->where('memberships.status', 'active')
                ->where('assigned_branches.status', 'active')
                ->whereIn('memberships.role', [
                    'organization_manager',
                    'branch_manager',
                    'supervisor',
                    'employee',
                    'viewer',
                    'operator',
                ])
                ->get([
                    'memberships.branch_id',
                    'memberships.role',
                    'assigned_branches.organization_id',
                    'assigned_branches.status as assigned_branch_status',
                ]);

            // Direct branch roles only expose active branches. An organization
            // manager's organization-wide designation is resolved separately.
            $branchIds = $branchMemberships
                ->filter(static fn (object $item): bool => $item->assigned_branch_status === 'active')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $organizationIds = $branchMemberships
                ->where('role', 'organization_manager')
                ->pluck('organization_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($organizationIds !== []) {
                $organizationBranchIds = DB::table('branches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('status', 'active')
                    ->whereIn('organization_id', $organizationIds)
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                $branchIds = array_values(array_unique([
                    ...$branchIds,
                    ...$organizationBranchIds,
                ]));
            }
        }

        $branchOptionsQuery = $scope(DB::table('branches'))
            ->where('status', 'active');
        if (! $canViewAllBranches) {
            $branchOptionsQuery->whereIn('id', $branchIds);
        }
        $branches = $branchOptionsQuery
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $applyBranchScope = static function ($query, string $column = 'branch_id') use ($canViewAllBranches, $branchIds): void {
            if (! $canViewAllBranches) {
                // Branch-limited users cannot write to workspace-wide resources,
                // so keep them out of branchless selectors and resource lists.
                $query->whereNotNull($column)->whereIn($column, $branchIds);
            }
        };

        $products = $scope(DB::table('operations_products'))
            ->where('type', 'product')
            ->where('track_inventory', true)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit', 'unit_id']);

        $warehouseQuery = $scope(DB::table('operations_warehouses'))->where('status', 'active');
        $applyBranchScope($warehouseQuery);
        $warehouses = $warehouseQuery->orderBy('name')->get(['id', 'code', 'name', 'branch_id']);

        $centerQuery = $scope(DB::table('manufacturing_work_centers'))->where('status', 'active');
        $applyBranchScope($centerQuery);
        $centers = $centerQuery->orderBy('name')->get();
        $centerIds = $centers->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $weeklyCalendars = $centerIds === [] ? collect() : $scope(DB::table('manufacturing_work_center_weekly_calendars'))
            ->whereIn('work_center_id', $centerIds)
            ->orderBy('work_center_id')
            ->orderBy('weekday')
            ->get();
        $weeklyCalendars->transform(function (object $day): object {
            $day->shift_windows = $this->decodeShiftWindows($day->shift_windows, (bool) $day->is_working_day);

            return $day;
        });
        $capacityOverrides = $centerIds === [] ? collect() : $scope(DB::table('manufacturing_work_center_date_overrides'))
            ->whereIn('work_center_id', $centerIds)
            ->whereBetween('calendar_date', [today()->toDateString(), today()->addDays(30)->toDateString()])
            ->orderBy('calendar_date')
            ->get();
        $capacityOverrides->transform(function (object $override): object {
            $override->shift_windows = $override->shift_windows === null
                ? null
                : $this->decodeShiftWindows($override->shift_windows, (bool) $override->is_working_day);

            return $override;
        });

        $stations = $scope(DB::table('manufacturing_work_stations'))
            ->where('status', 'active')
            ->whereIn('work_center_id', $centerIds)
            ->orderBy('name')
            ->get();

        $boms = DB::table('manufacturing_boms as boms')
            ->where('boms.tenant_id', $tenant->getKey())
            ->where('boms.workspace_id', $workspace->getKey())
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'boms.product_id')
                    ->on('products.tenant_id', '=', 'boms.tenant_id')
                    ->on('products.workspace_id', '=', 'boms.workspace_id');
            })
            ->orderByDesc('boms.created_at')
            ->limit(100)
            ->get([
                'boms.id', 'boms.product_id', 'boms.version', 'boms.status',
                'boms.output_quantity', 'boms.yield_percent', 'boms.allowed_scrap_percent',
                'boms.valid_from', 'boms.valid_until', 'products.name as product_name', 'products.sku',
            ]);

        $orderQuery = DB::table('manufacturing_production_orders as orders')
            ->where('orders.tenant_id', $tenant->getKey())
            ->where('orders.workspace_id', $workspace->getKey());
        $applyBranchScope($orderQuery, 'orders.branch_id');
        $activeOrderStatuses = ['planned', 'reserved', 'in_progress', 'paused'];
        $workCenterOperationLoads = DB::table('manufacturing_production_order_operations as order_operations')
            ->join('manufacturing_production_orders as orders', function ($join): void {
                $join->on('orders.id', '=', 'order_operations.production_order_id')
                    ->on('orders.tenant_id', '=', 'order_operations.tenant_id')
                    ->on('orders.workspace_id', '=', 'order_operations.workspace_id');
            })
            ->where('order_operations.tenant_id', $tenant->getKey())
            ->where('order_operations.workspace_id', $workspace->getKey())
            ->whereIn('orders.id', (clone $orderQuery)->select('orders.id'))
            ->whereIn('orders.status', $activeOrderStatuses)
            ->whereIn('order_operations.status', ['planned', 'in_progress'])
            ->get([
                'order_operations.work_center_id',
                'order_operations.status',
                'order_operations.planned_minutes',
                'order_operations.actual_minutes',
            ]);

        $workCenterLoads = [];
        foreach ($workCenterOperationLoads as $operationLoad) {
            $remainingMinutes = (string) $operationLoad->planned_minutes;
            if ($operationLoad->status === 'in_progress') {
                $remainingMinutes = Decimal::subtract(
                    (string) $operationLoad->planned_minutes,
                    (string) $operationLoad->actual_minutes,
                );
            }
            if (Decimal::compare($remainingMinutes, '0') <= 0) {
                continue;
            }

            $centerId = (int) $operationLoad->work_center_id;
            $workCenterLoads[$centerId] = Decimal::add(
                $workCenterLoads[$centerId] ?? '0.0000',
                $remainingMinutes,
            );
        }

        $forecastStart = today()->toDateString();
        $forecastEnd = today()->addDays(13)->toDateString();
        $forecastUsageRows = DB::table('manufacturing_operation_capacity_allocations as allocations')
            ->join('manufacturing_production_orders as orders', function ($join): void {
                $join->on('orders.id', '=', 'allocations.production_order_id')
                    ->on('orders.tenant_id', '=', 'allocations.tenant_id')
                    ->on('orders.workspace_id', '=', 'allocations.workspace_id');
            })
            ->join('manufacturing_production_order_operations as operations', function ($join): void {
                $join->on('operations.id', '=', 'allocations.operation_id')
                    ->on('operations.tenant_id', '=', 'allocations.tenant_id')
                    ->on('operations.workspace_id', '=', 'allocations.workspace_id')
                    ->on('operations.production_order_id', '=', 'allocations.production_order_id');
            })
            ->where('allocations.tenant_id', $tenant->getKey())
            ->where('allocations.workspace_id', $workspace->getKey())
            ->whereIn('allocations.work_center_id', $centerIds)
            ->whereBetween('allocations.allocation_date', [$forecastStart, $forecastEnd])
            ->whereIn('orders.status', $activeOrderStatuses)
            ->whereIn('operations.status', ['planned', 'in_progress'])
            ->whereColumn('allocations.schedule_revision', 'orders.schedule_revision')
            ->orderBy('operations.id')
            ->orderBy('allocations.allocation_date')
            ->get([
                'allocations.work_center_id',
                'allocations.allocation_date',
                'allocations.planned_minutes as allocated_minutes',
                'operations.id as operation_id',
                'operations.status as operation_status',
                'operations.actual_minutes',
            ]);

        // Actual time is consumed against the earliest daily allocations for its operation.
        // Completed operations are omitted, and an in-progress operation only reserves its remaining planned minutes.
        $forecastUsage = [];
        $remainingActualByOperation = [];
        foreach ($forecastUsageRows as $allocation) {
            $operationId = (int) $allocation->operation_id;
            if (! array_key_exists($operationId, $remainingActualByOperation)) {
                $remainingActualByOperation[$operationId] = $allocation->operation_status === 'in_progress'
                    ? Decimal::add((string) $allocation->actual_minutes, '0')
                    : '0.0000';
            }

            $allocatedMinutes = Decimal::add((string) $allocation->allocated_minutes, '0');
            $consumedMinutes = Decimal::compare($remainingActualByOperation[$operationId], $allocatedMinutes) >= 0
                ? $allocatedMinutes
                : $remainingActualByOperation[$operationId];
            $remainingActualByOperation[$operationId] = Decimal::subtract(
                $remainingActualByOperation[$operationId],
                $consumedMinutes,
            );
            $remainingAllocatedMinutes = Decimal::subtract($allocatedMinutes, $consumedMinutes);

            if (Decimal::compare($remainingAllocatedMinutes, '0') <= 0) {
                continue;
            }

            $centerId = (int) $allocation->work_center_id;
            $date = (string) $allocation->allocation_date;
            $forecastUsage[$centerId][$date] = Decimal::add(
                $forecastUsage[$centerId][$date] ?? '0.0000',
                $remainingAllocatedMinutes,
            );
        }

        $centers->transform(static function (object $center) use ($workCenterLoads, $weeklyCalendars, $capacityOverrides, $forecastUsage, $forecastStart): object {
            $backlogMinutes = (string) ($workCenterLoads[$center->id] ?? '0');
            $workingDays = $weeklyCalendars
                ->filter(static fn (object $day): bool => (int) $day->work_center_id === (int) $center->id && (bool) $day->is_working_day);
            $workingDayCount = $workingDays->count();
            $weeklyCapacity = (int) $workingDays->sum(static fn (object $day): int => (int) $day->capacity_minutes);
            $dailyCapacity = $workingDayCount > 0 ? (int) ceil($weeklyCapacity / $workingDayCount) : 0;
            $center->planned_backlog_minutes = $backlogMinutes;
            $center->weekly_capacity_minutes = $weeklyCapacity;
            $center->daily_capacity_minutes = $dailyCapacity;
            $center->estimated_capacity_days = $dailyCapacity > 0
                ? (int) ceil(((float) $backlogMinutes) / $dailyCapacity)
                : null;

            $center->capacity_forecast = [];
            $forecastStartDate = new \DateTimeImmutable($forecastStart);
            for ($offset = 0; $offset < 14; $offset++) {
                $date = $forecastStartDate->modify('+'.$offset.' days');
                $dateString = $date->format('Y-m-d');
                $override = $capacityOverrides->first(
                    static fn (object $item): bool => (int) $item->work_center_id === (int) $center->id
                        && (string) $item->calendar_date === $dateString,
                );
                if ($override !== null) {
                    $isWorkingDay = (bool) $override->is_working_day;
                    $capacityMinutes = (string) $override->capacity_minutes;
                } else {
                    $weekday = (int) $date->format('N');
                    $weekly = $weeklyCalendars->first(
                        static fn (object $item): bool => (int) $item->work_center_id === (int) $center->id
                            && (int) $item->weekday === $weekday,
                    );
                    $isWorkingDay = $weekly !== null ? (bool) $weekly->is_working_day : true;
                    $capacityMinutes = $weekly !== null
                        ? (string) $weekly->capacity_minutes
                        : (string) ((int) $center->minutes_per_shift * (int) $center->shifts_per_day);
                }

                $usedMinutes = $forecastUsage[(int) $center->id][$dateString] ?? '0.0000';
                $remainingMinutes = Decimal::subtract($capacityMinutes, $usedMinutes);
                $overCapacity = Decimal::compare($remainingMinutes, '0') < 0;
                if ($overCapacity) {
                    $remainingMinutes = '0.0000';
                }
                $center->capacity_forecast[] = [
                    'date' => $dateString,
                    'weekday' => (int) $date->format('N'),
                    'is_working_day' => $isWorkingDay,
                    'capacity_minutes' => $capacityMinutes,
                    'used_minutes' => $usedMinutes,
                    'remaining_minutes' => $remainingMinutes,
                    'utilization_percent' => Decimal::compare($capacityMinutes, '0') > 0
                        ? (int) round(((float) $usedMinutes / (float) $capacityMinutes) * 100)
                        : (Decimal::compare($usedMinutes, '0') > 0 ? 100 : 0),
                    'is_over_capacity' => $overCapacity,
                ];
            }

            return $center;
        });
        $scheduleSummary = [
            'active' => (clone $orderQuery)->whereIn('orders.status', $activeOrderStatuses)->count(),
            'overdue' => (clone $orderQuery)->whereIn('orders.status', $activeOrderStatuses)
                ->whereNotNull('orders.planned_finish_on')
                ->whereDate('orders.planned_finish_on', '<', today()->toDateString())->count(),
            'due_soon' => (clone $orderQuery)->whereIn('orders.status', $activeOrderStatuses)
                ->whereBetween('orders.planned_finish_on', [today()->toDateString(), today()->addDays(7)->toDateString()])->count(),
            'completed_late' => (clone $orderQuery)->where('orders.status', 'completed')
                ->whereNotNull('orders.planned_finish_on')
                ->whereNotNull('orders.completed_at')
                ->whereRaw('DATE(orders.completed_at) > orders.planned_finish_on')->count(),
            'completed_on_time' => (clone $orderQuery)->where('orders.status', 'completed')
                ->whereNotNull('orders.planned_finish_on')
                ->whereNotNull('orders.completed_at')
                ->whereRaw('DATE(orders.completed_at) <= orders.planned_finish_on')->count(),
        ];

        $conversionCostSummary = null;
        if ($canViewFinance) {
            $plannedConversionRows = DB::table('manufacturing_production_order_operations as order_operations')
                ->leftJoin('manufacturing_bom_operations as bom_operations', function ($join): void {
                    $join->on('bom_operations.id', '=', 'order_operations.bom_operation_id')
                        ->on('bom_operations.tenant_id', '=', 'order_operations.tenant_id')
                        ->on('bom_operations.workspace_id', '=', 'order_operations.workspace_id');
                })
                ->where('order_operations.tenant_id', $tenant->getKey())
                ->where('order_operations.workspace_id', $workspace->getKey())
                ->whereIn('order_operations.production_order_id', (clone $orderQuery)->select('orders.id'))
                ->get([
                    'order_operations.planned_minutes',
                    'bom_operations.labor_rate',
                    'bom_operations.overhead_rate',
                ]);

            $plannedLabor = '0.0000';
            $plannedOverhead = '0.0000';
            foreach ($plannedConversionRows as $operation) {
                $plannedLabor = Decimal::add($plannedLabor, Decimal::multiply(
                    (string) ($operation->labor_rate ?? '0'),
                    (string) $operation->planned_minutes,
                ));
                $plannedOverhead = Decimal::add($plannedOverhead, Decimal::multiply(
                    (string) ($operation->overhead_rate ?? '0'),
                    (string) $operation->planned_minutes,
                ));
            }

            $actualConversionRows = DB::table('manufacturing_production_cost_entries as costs')
                ->join('manufacturing_production_orders as orders', function ($join): void {
                    $join->on('orders.id', '=', 'costs.production_order_id')
                        ->on('orders.tenant_id', '=', 'costs.tenant_id')
                        ->on('orders.workspace_id', '=', 'costs.workspace_id');
                })
                ->where('costs.tenant_id', $tenant->getKey())
                ->where('costs.workspace_id', $workspace->getKey())
                ->whereIn('orders.id', (clone $orderQuery)->select('orders.id'))
                ->whereIn('costs.cost_type', ['labor', 'overhead', 'operation'])
                ->get(['costs.cost_type', 'costs.amount']);

            $actualLabor = '0.0000';
            $actualOverhead = '0.0000';
            $actualOperation = '0.0000';
            foreach ($actualConversionRows as $cost) {
                $costType = (string) $cost->cost_type;
                if ($costType === 'labor') {
                    $actualLabor = Decimal::add($actualLabor, (string) $cost->amount);
                } elseif ($costType === 'overhead') {
                    $actualOverhead = Decimal::add($actualOverhead, (string) $cost->amount);
                } else {
                    $actualOperation = Decimal::add($actualOperation, (string) $cost->amount);
                }
            }
            $actualConversion = Decimal::add(Decimal::add($actualLabor, $actualOverhead), $actualOperation);
            $plannedConversion = Decimal::add($plannedLabor, $plannedOverhead);
            $conversionCostSummary = [
                'currency' => $organizationCurrency,
                'planned_labor' => $plannedLabor,
                'planned_overhead' => $plannedOverhead,
                'planned_total' => $plannedConversion,
                'actual_labor' => $actualLabor,
                'actual_overhead' => $actualOverhead,
                'actual_operation' => $actualOperation,
                'actual_total' => $actualConversion,
                'variance' => Decimal::add($actualConversion, '-'.$plannedConversion),
            ];
        }

        $visibleBomIds = $boms->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $bomItems = $visibleBomIds === [] ? collect() : DB::table('manufacturing_bom_items as items')
            ->where('items.tenant_id', $tenant->getKey())
            ->where('items.workspace_id', $workspace->getKey())
            ->join('manufacturing_boms as boms', function ($join): void {
                $join->on('boms.id', '=', 'items.bom_id')
                    ->on('boms.tenant_id', '=', 'items.tenant_id')
                    ->on('boms.workspace_id', '=', 'items.workspace_id');
            })
            ->join('operations_products as components', function ($join): void {
                $join->on('components.id', '=', 'items.product_id')
                    ->on('components.tenant_id', '=', 'items.tenant_id')
                    ->on('components.workspace_id', '=', 'items.workspace_id');
            })
            ->whereIn('items.bom_id', $visibleBomIds)
            ->orderBy('boms.id')
            ->orderBy('items.line_number')
            ->get([
                'items.id', 'items.bom_id', 'items.product_id', 'items.unit_id',
                'items.quantity', 'items.scrap_percent', 'items.supply_mode', 'items.line_number',
                'boms.version', 'boms.status as bom_status', 'boms.product_id as output_product_id',
                'components.name as component_name', 'components.sku as component_sku', 'components.unit as component_unit',
            ]);

        $bomItemIds = $bomItems->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $bomAlternatives = $bomItemIds === [] ? collect() : DB::table('manufacturing_bom_item_alternatives as alternatives')
            ->where('alternatives.tenant_id', $tenant->getKey())
            ->where('alternatives.workspace_id', $workspace->getKey())
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'alternatives.product_id')
                    ->on('products.tenant_id', '=', 'alternatives.tenant_id')
                    ->on('products.workspace_id', '=', 'alternatives.workspace_id');
            })
            ->whereIn('alternatives.bom_item_id', $bomItemIds)
            ->orderBy('alternatives.bom_item_id')
            ->orderBy('products.name')
            ->get([
                'alternatives.id', 'alternatives.bom_item_id', 'alternatives.product_id',
                'alternatives.quantity_factor', 'alternatives.notes', 'products.name as product_name', 'products.sku',
            ]);

        $bomOperations = collect();
        if ($visibleBomIds !== [] && $centerIds !== []) {
            $operationColumns = [
                'operations.id',
                'operations.bom_id',
                'operations.work_center_id',
                'operations.work_station_id',
                'operations.sequence',
                'operations.name',
                'operations.standard_minutes',
                'centers.name as work_center_name',
                'stations.name as work_station_name',
            ];
            if ($canViewFinance) {
                $operationColumns[] = 'operations.labor_rate';
                $operationColumns[] = 'operations.overhead_rate';
            } else {
                $operationColumns[] = DB::raw('NULL as labor_rate');
                $operationColumns[] = DB::raw('NULL as overhead_rate');
            }

            $bomOperations = DB::table('manufacturing_bom_operations as operations')
                ->join('manufacturing_work_centers as centers', function ($join): void {
                    $join->on('centers.id', '=', 'operations.work_center_id')
                        ->on('centers.tenant_id', '=', 'operations.tenant_id')
                        ->on('centers.workspace_id', '=', 'operations.workspace_id');
                })
                ->leftJoin('manufacturing_work_stations as stations', function ($join): void {
                    $join->on('stations.id', '=', 'operations.work_station_id')
                        ->on('stations.tenant_id', '=', 'operations.tenant_id')
                        ->on('stations.workspace_id', '=', 'operations.workspace_id');
                })
                ->where('operations.tenant_id', $tenant->getKey())
                ->where('operations.workspace_id', $workspace->getKey())
                ->whereIn('operations.bom_id', $visibleBomIds)
                ->whereIn('operations.work_center_id', $centerIds)
                ->orderBy('operations.bom_id')
                ->orderBy('operations.sequence')
                ->get($operationColumns);

            $bomOperations->transform(static function (object $operation): object {
                if ($operation->labor_rate !== null) {
                    $operation->labor_rate = Decimal::add('0.0000', (string) $operation->labor_rate);
                }

                if ($operation->overhead_rate !== null) {
                    $operation->overhead_rate = Decimal::add('0.0000', (string) $operation->overhead_rate);
                }

                return $operation;
            });
        }

        $orders = $orderQuery
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'orders.product_id')
                    ->on('products.tenant_id', '=', 'orders.tenant_id')
                    ->on('products.workspace_id', '=', 'orders.workspace_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->orderByDesc('orders.id')
            ->paginate(15, [
                'orders.id', 'orders.order_number', 'orders.product_id', 'orders.planned_quantity',
                'orders.produced_quantity', 'orders.status', 'orders.planned_start_on',
                'orders.planned_finish_on', 'orders.started_at', 'orders.completed_at',
                'orders.created_at', 'products.name as product_name', 'warehouses.name as warehouse_name',
            ]);

        $orders->getCollection()->transform(static function (object $order): object {
            $plannedFinish = $order->planned_finish_on;
            $actualFinish = $order->completed_at !== null
                ? substr((string) $order->completed_at, 0, 10)
                : null;
            $order->schedule_status = 'not_scheduled';
            $order->schedule_variance_days = null;

            if ($plannedFinish !== null) {
                if ($actualFinish !== null) {
                    $difference = (new \DateTimeImmutable($plannedFinish))
                        ->diff(new \DateTimeImmutable($actualFinish));
                    $days = (int) $difference->days;
                    $order->schedule_variance_days = $actualFinish > $plannedFinish ? $days : -$days;
                    $order->schedule_status = $actualFinish > $plannedFinish
                        ? 'late'
                        : ($actualFinish < $plannedFinish ? 'early' : 'on_time');
                } elseif (! in_array($order->status, ['cancelled', 'completed'], true)
                    && $plannedFinish < today()->toDateString()) {
                    $order->schedule_status = 'overdue';
                    $order->schedule_variance_days = (int) (new \DateTimeImmutable($plannedFinish))
                        ->diff(new \DateTimeImmutable(today()->toDateString()))->days;
                } else {
                    $order->schedule_status = 'on_track';
                }
            }

            return $order;
        });

        $policy = $scope(DB::table('manufacturing_costing_policies'))
            ->first(['inventory_valuation_method', 'selected_at']);

        $financialAccounts = collect();
        $expenseCategories = collect();
        if ($canManageFinance) {
            $accountQuery = $scope(DB::table('financial_accounts'))
                ->where('is_active', true)
                ->where('currency', $organizationCurrency);
            $applyBranchScope($accountQuery);
            $financialAccounts = $accountQuery->orderBy('name')->get(['id', 'name', 'currency', 'branch_id']);

            $expenseCategories = $scope(DB::table('financial_categories'))
                ->where('is_active', true)
                ->where('type', 'expense')
                ->orderBy('name')
                ->get(['id', 'name', 'type']);
        }

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'asOfDate' => today()->toDateString(),
            'canManage' => $canManage,
            'canViewFinance' => $canViewFinance,
            'canManageFinance' => $canManageFinance,
            'canApproveCostingPolicy' => $canApproveCostingPolicy,
            'canManageAllBranches' => $canViewAllBranches,
            'branches' => $branches,
            'financialAccounts' => $financialAccounts,
            'expenseCategories' => $expenseCategories,
            'products' => $products,
            'warehouses' => $warehouses,
            'workCenters' => $centers,
            'workStations' => $stations,
            'workCenterCalendars' => $weeklyCalendars,
            'workCenterDateOverrides' => $capacityOverrides,
            'boms' => $boms,
            'bomItems' => $bomItems,
            'bomAlternatives' => $bomAlternatives,
            'bomOperations' => $bomOperations,
            'orders' => $orders,
            'scheduleSummary' => $scheduleSummary,
            'conversionCostSummary' => $conversionCostSummary,
            'costingPolicy' => $policy ?? (object) ['inventory_valuation_method' => 'unselected', 'selected_at' => null],
            'costingNotice' => ($policy?->inventory_valuation_method ?? 'unselected') === 'moving_weighted_average'
                ? 'سیاست میانگین موزون متحرک دائمی برای این فضای کاری تصویب شده است؛ ارزش‌گذاری بر اساس گردش واقعی موجودی انجام می‌شود.'
                : 'بهای مواد و ارزش تولید در جریان ساخت تا زمان تصویب سیاست مصوب میانگین موزون متحرک دائمی، قابل نهایی‌سازی نیست.',
            ...$ledgerAccountMappingData,
        ];
    }

    public function approveCostingPolicy(int $workspaceId, User $actor, array $data): int
    {
        $reason = trim((string) ($data['reason'] ?? ''));

        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages([
                'reason' => 'علت تصویب باید حداقل ۱۰ و حداکثر ۲۵۵ نویسه باشد.',
            ]);
        }

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspaceId, $actor, $reason, $tenant): int {
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

            $this->financialAuthorization->assertCanManage($workspace, $tenant, $actor, true);

            $organizationStatus = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('status');

            if ($organizationStatus !== 'active') {
                throw new AuthorizationException('تصویب سیاست بهای تمام‌شده در سازمان غیرفعال مجاز نیست.');
            }

            $policy = DB::table('manufacturing_costing_policies')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first();

            if ($policy && $policy->inventory_valuation_method === 'moving_weighted_average') {
                if ($policy->selected_at === null) {
                    throw ValidationException::withMessages([
                        'policy' => 'وضعیت تصویب سیاست ناقص است؛ برای اصلاح سوابق با مدیر مالی تماس بگیرید.',
                    ]);
                }

                return (int) $policy->id;
            }

            if ($policy && $policy->inventory_valuation_method !== 'unselected') {
                throw ValidationException::withMessages([
                    'policy' => 'روش ارزش‌گذاری ثبت‌شده قابل بازنویسی نیست.',
                ]);
            }

            if ($policy && ($policy->selected_at !== null || $policy->selected_by !== null)) {
                throw ValidationException::withMessages([
                    'policy' => 'اطلاعات تصویب سیاست با وضعیت ثبت‌شده سازگار نیست؛ بازنویسی خودکار مجاز نیست.',
                ]);
            }

            $timestamp = now();
            if ($policy) {
                $policyId = (int) $policy->id;
                DB::table('manufacturing_costing_policies')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $policyId)
                    ->update([
                        'inventory_valuation_method' => 'moving_weighted_average',
                        'selected_at' => $timestamp,
                        'selected_by' => $actor->getKey(),
                        'updated_at' => $timestamp,
                    ]);
            } else {
                $policyId = (int) DB::table('manufacturing_costing_policies')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'inventory_valuation_method' => 'moving_weighted_average',
                    'selected_at' => $timestamp,
                    'selected_by' => $actor->getKey(),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);
            }

            $this->audit(
                $tenant,
                $workspace,
                $actor,
                'manufacturing.costing_policy.approved',
                $policyId,
                [
                    'inventory_valuation_method' => 'moving_weighted_average',
                    'reason' => $reason,
                ],
            );

            return $policyId;
        });
    }

    public function storeWorkCenter(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $name = trim((string) $data['name']);
            $branchId = isset($data['branch_id']) && $data['branch_id'] !== '' ? (int) $data['branch_id'] : null;
            $minutesPerShift = filter_var($data['minutes_per_shift'] ?? 480, FILTER_VALIDATE_INT);
            $shiftsPerDay = filter_var($data['shifts_per_day'] ?? 1, FILTER_VALIDATE_INT);

            if ($minutesPerShift === false || $minutesPerShift < 1 || $minutesPerShift > 1440
                || $shiftsPerDay === false || $shiftsPerDay < 1 || $shiftsPerDay > 4
                || ($minutesPerShift !== false && $shiftsPerDay !== false && ($minutesPerShift * $shiftsPerDay) > 1440)) {
                throw ValidationException::withMessages(['minutes_per_shift' => 'ظرفیت شیفت‌ها باید معتبر باشد و مجموع ظرفیت روزانه از ۱۴۴۰ دقیقه بیشتر نشود.']);
            }

            if ($name === '' || mb_strlen($name) > 160) {
                throw ValidationException::withMessages(['name' => 'عنوان مرکز تولید معتبر الزامی است.']);
            }

            if ($branchId !== null) {
                $branchExists = DB::table('branches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $branchId)
                    ->where('status', 'active')
                    ->exists();

                if (! $branchExists) {
                    throw ValidationException::withMessages(['branch_id' => 'شعبه انتخاب‌شده معتبر یا فعال نیست.']);
                }
            }

            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $branchId,
                true,
            );

            $hash = hash('sha256', json_encode([
                'branch_id' => $branchId,
                'name' => $name,
                'minutes_per_shift' => $minutesPerShift,
                'shifts_per_day' => $shiftsPerDay,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('manufacturing_work_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای مرکز تولید متفاوتی استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'workspace',
                'manufacturing.work_center',
                'LINE',
                'manufacturing_work_centers',
                'code',
            );

            try {
                $id = (int) DB::table('manufacturing_work_centers')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branchId,
                    'code' => $code,
                    'name' => $name,
                    'minutes_per_shift' => $minutesPerShift,
                    'shifts_per_day' => $shiftsPerDay,
                    'status' => 'active',
                    'idempotency_key' => $key,
                    'payload_hash' => $hash,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (QueryException $exception) {
                if (str_contains(strtolower($exception->getMessage()), 'duplicate')) {
                    throw ValidationException::withMessages(['code' => 'این کد مرکز تولید قبلاً ثبت شده است.']);
                }
                throw $exception;
            }

            $capacityMinutes = $minutesPerShift * $shiftsPerDay;
            $calendarRows = [];
            for ($weekday = 1; $weekday <= 7; $weekday++) {
                $calendarRows[] = [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'work_center_id' => $id,
                    'weekday' => $weekday,
                    'is_working_day' => true,
                    'capacity_minutes' => $capacityMinutes,
                    'shift_windows' => json_encode(
                        [['start_time' => '00:00', 'end_time' => '24:00']],
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                    ),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            DB::table('manufacturing_work_center_weekly_calendars')->insert($calendarRows);

            $this->audit($tenant, $workspace, $actor, 'manufacturing.work_center.created', $id, [
                'branch_scoped' => $branchId !== null,
                'minutes_per_shift' => $minutesPerShift,
                'shifts_per_day' => $shiftsPerDay,
            ]);

            return $id;
        });
    }

    private function activeWorkCenterCapacityUsage(int $tenantId, int $workspaceId, int $centerId): array
    {
        $rows = DB::table('manufacturing_operation_capacity_allocations as allocations')
            ->join('manufacturing_production_orders as orders', function ($join): void {
                $join->on('orders.id', '=', 'allocations.production_order_id')
                    ->on('orders.tenant_id', '=', 'allocations.tenant_id')
                    ->on('orders.workspace_id', '=', 'allocations.workspace_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->where('allocations.work_center_id', $centerId)
            ->whereIn('orders.status', ['planned', 'reserved', 'in_progress', 'paused'])
            ->whereColumn('allocations.schedule_revision', 'orders.schedule_revision')
            ->where('allocations.allocation_date', '>=', today()->toDateString())
            ->groupBy('allocations.allocation_date')
            ->get([
                'allocations.allocation_date',
                DB::raw('SUM(allocations.planned_minutes) as used_minutes'),
            ]);

        $usage = [];
        foreach ($rows as $row) {
            $usage[(string) $row->allocation_date] = (string) $row->used_minutes;
        }

        return $usage;
    }

    public function updateWorkCenterWeeklyCalendar(int $workspaceId, int $centerId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $centerId, $actor, $data): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $center = DB::table('manufacturing_work_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $centerId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $center) {
                abort(404);
            }

            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $center->branch_id !== null ? (int) $center->branch_id : null,
                true,
            );

            $days = $data['days'] ?? null;
            if (! is_array($days) || count($days) !== 7) {
                throw ValidationException::withMessages(['days' => 'تقویم هفتگی باید دقیقاً هفت روز داشته باشد.']);
            }

            $normalized = [];
            foreach ($days as $index => $day) {
                $weekday = filter_var($day['weekday'] ?? null, FILTER_VALIDATE_INT);
                $isWorking = filter_var($day['is_working_day'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $capacity = filter_var($day['capacity_minutes'] ?? null, FILTER_VALIDATE_INT);

                if ($weekday === false || $weekday < 1 || $weekday > 7 || isset($normalized[$weekday])) {
                    throw ValidationException::withMessages(['days.'.$index.'.weekday' => 'روز هفته تکراری یا نامعتبر است.']);
                }
                if ($isWorking === null || $capacity === false || $capacity < 0 || $capacity > 1440
                    || ($isWorking && $capacity < 1) || (! $isWorking && $capacity !== 0)) {
                    throw ValidationException::withMessages(['days.'.$index.'.capacity_minutes' => 'روز کاری باید ظرفیت مثبت و روز تعطیل باید ظرفیت صفر داشته باشد.']);
                }

                $shiftWindows = $this->normalizeShiftWindows(
                    $day['shift_windows'] ?? null,
                    $isWorking,
                    (int) $capacity,
                    'days.'.$index.'.shift_windows',
                );
                $normalized[$weekday] = [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'work_center_id' => $centerId,
                    'weekday' => $weekday,
                    'is_working_day' => $isWorking,
                    'capacity_minutes' => $capacity,
                    'shift_windows' => json_encode($shiftWindows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            if (count($normalized) !== 7) {
                throw ValidationException::withMessages(['days' => 'هر یک از روزهای هفته باید دقیقاً یک‌بار ارسال شود.']);
            }

            $previousWeeklyCalendar = DB::table('manufacturing_work_center_weekly_calendars')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('work_center_id', $centerId)
                ->orderBy('weekday')
                ->get(['weekday', 'is_working_day', 'capacity_minutes', 'shift_windows'])
                ->keyBy('weekday');

            $capacityUsage = $this->activeWorkCenterCapacityUsage(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $centerId,
            );
            $dateOverrides = DB::table('manufacturing_work_center_date_overrides')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('work_center_id', $centerId)
                ->where('calendar_date', '>=', today()->toDateString())
                ->pluck('calendar_date')
                ->mapWithKeys(static fn ($date) => [(string) $date => true])
                ->all();

            foreach ($capacityUsage as $date => $usedMinutes) {
                if (isset($dateOverrides[$date])) {
                    continue;
                }

                $weekday = (int) (new \DateTimeImmutable($date))->format('N');
                $newDay = $normalized[$weekday];
                if (! $newDay['is_working_day'] || Decimal::compare((string) $newDay['capacity_minutes'], $usedMinutes) < 0) {
                    throw ValidationException::withMessages([
                        'days' => 'ظرفیت روز '.$date.' از دقیقه‌های رزروشده سفارش‌های فعال کمتر می‌شود؛ ابتدا سفارش‌های مرتبط را بازبرنامه‌ریزی کنید.',
                    ]);
                }
                $this->assertShiftWindowsPreserveAllocations(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $centerId,
                    $date,
                    $newDay['shift_windows'],
                );
            }

            ksort($normalized);
            DB::table('manufacturing_work_center_weekly_calendars')->upsert(
                array_values($normalized),
                ['tenant_id', 'workspace_id', 'work_center_id', 'weekday'],
                ['is_working_day', 'capacity_minutes', 'shift_windows', 'updated_at'],
            );
            DB::table('manufacturing_work_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $centerId)
                ->update(['calendar_configured_at' => now(), 'updated_at' => now()]);

            $this->audit($tenant, $workspace, $actor, 'manufacturing.work_center.weekly_calendar_updated', $centerId, [
                'working_days' => collect($normalized)->where('is_working_day', true)->count(),
                'previous' => $previousWeeklyCalendar->map(static fn (object $day): array => [
                    'weekday' => (int) $day->weekday,
                    'is_working_day' => (bool) $day->is_working_day,
                    'capacity_minutes' => (int) $day->capacity_minutes,
                    'shift_windows' => json_decode((string) $day->shift_windows, true)
                        ?: ((bool) $day->is_working_day ? [['start_time' => '00:00', 'end_time' => '24:00']] : []),
                ])->values()->all(),
                'current' => collect($normalized)->map(static fn (array $day): array => [
                    'weekday' => (int) $day['weekday'],
                    'is_working_day' => (bool) $day['is_working_day'],
                    'capacity_minutes' => (int) $day['capacity_minutes'],
                    'shift_windows' => $day['shift_windows'],
                ])->values()->all(),
            ]);
        });
    }

    public function setWorkCenterDateOverride(int $workspaceId, int $centerId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $centerId, $actor, $data): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $center = DB::table('manufacturing_work_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $centerId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $center) {
                abort(404);
            }

            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $center->branch_id !== null ? (int) $center->branch_id : null,
                true,
            );

            $date = trim((string) ($data['calendar_date'] ?? ''));
            $isWorking = filter_var($data['is_working_day'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $capacity = filter_var($data['capacity_minutes'] ?? null, FILTER_VALIDATE_INT);
            if ($date === '' || $isWorking === null || $capacity === false || $capacity < 0 || $capacity > 1440
                || ($isWorking && $capacity < 1) || (! $isWorking && $capacity !== 0)) {
                throw ValidationException::withMessages(['calendar_date' => 'تاریخ و ظرفیت روز استثنا معتبر نیست؛ تعطیلی باید ظرفیت صفر داشته باشد.']);
            }

            try {
                $normalizedDate = (new \DateTimeImmutable($date))->format('Y-m-d');
            } catch (\Exception) {
                throw ValidationException::withMessages(['calendar_date' => 'تاریخ استثنا معتبر نیست.']);
            }
            if ($normalizedDate !== $date) {
                throw ValidationException::withMessages(['calendar_date' => 'تاریخ باید به قالب استاندارد سال-ماه-روز باشد.']);
            }
            if ($normalizedDate < today()->toDateString()) {
                throw ValidationException::withMessages(['calendar_date' => 'استثنای تقویم فقط برای امروز یا تاریخ آینده قابل ثبت است.']);
            }

            $usedMinutes = $this->activeWorkCenterCapacityUsage(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $centerId,
            )[$normalizedDate] ?? '0.0000';
            if (Decimal::compare($usedMinutes, (string) $capacity) > 0) {
                throw ValidationException::withMessages([
                    'capacity_minutes' => 'ظرفیت جدید از دقیقه‌های رزروشده سفارش‌های فعال کمتر است؛ ابتدا سفارش مربوط را بازبرنامه‌ریزی کنید.',
                ]);
            }

            $weeklyForDate = DB::table('manufacturing_work_center_weekly_calendars')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('work_center_id', $centerId)
                ->where('weekday', (int) (new \DateTimeImmutable($normalizedDate))->format('N'))
                ->first(['is_working_day', 'capacity_minutes', 'shift_windows']);
            if ($weeklyForDate === null) {
                throw ValidationException::withMessages([
                    'calendar_date' => 'تقویم هفتگی این مرکز ناقص است؛ ابتدا الگوی هفت روز را ذخیره کنید.',
                ]);
            }
            $shiftWindows = array_key_exists('shift_windows', $data) && $data['shift_windows'] !== null
                ? $this->normalizeShiftWindows(
                    $data['shift_windows'],
                    $isWorking,
                    (int) $capacity,
                    'shift_windows',
                )
                : null;
            $effectiveShiftWindows = $shiftWindows ?? $this->decodeShiftWindows(
                $weeklyForDate->shift_windows,
                $isWorking,
            );
            $effectiveShiftWindows = $this->normalizeShiftWindows(
                $effectiveShiftWindows,
                $isWorking,
                (int) $capacity,
                'shift_windows',
            );
            $this->assertShiftWindowsPreserveAllocations(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $centerId,
                $normalizedDate,
                $effectiveShiftWindows,
            );

            $overrideQuery = DB::table('manufacturing_work_center_date_overrides')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('work_center_id', $centerId)
                ->where('calendar_date', $normalizedDate);
            $existingOverride = $overrideQuery->lockForUpdate()->first();
            $overrideValues = [
                'is_working_day' => $isWorking,
                'capacity_minutes' => $capacity,
                'shift_windows' => $shiftWindows === null
                    ? null
                    : json_encode($shiftWindows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'created_by' => $actor->getKey(),
                'updated_at' => now(),
            ];
            if ($existingOverride) {
                unset($overrideValues['created_by']);
                $overrideQuery->update($overrideValues);
            } else {
                DB::table('manufacturing_work_center_date_overrides')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'work_center_id' => $centerId,
                    'calendar_date' => $normalizedDate,
                    ...$overrideValues,
                    'created_at' => now(),
                ]);
            }

            $this->audit($tenant, $workspace, $actor, 'manufacturing.work_center.date_override_set', $centerId, [
                'calendar_date' => $normalizedDate,
                'previous' => $existingOverride ? [
                    'is_working_day' => (bool) $existingOverride->is_working_day,
                    'capacity_minutes' => (int) $existingOverride->capacity_minutes,
                    'shift_windows' => $existingOverride->shift_windows !== null
                        ? json_decode((string) $existingOverride->shift_windows, true)
                        : null,
                    'note' => $existingOverride->note,
                ] : null,
                'current' => [
                    'is_working_day' => $isWorking,
                    'capacity_minutes' => $capacity,
                    'shift_windows' => $shiftWindows,
                    'effective_shift_windows' => $effectiveShiftWindows,
                    'note' => $overrideValues['note'],
                ],
            ]);
        });
    }

    public function clearWorkCenterDateOverride(int $workspaceId, int $centerId, User $actor, string $calendarDate): void
    {
        DB::transaction(function () use ($workspaceId, $centerId, $actor, $calendarDate): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $center = DB::table('manufacturing_work_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $centerId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $center) {
                abort(404);
            }

            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $center->branch_id !== null ? (int) $center->branch_id : null,
                true,
            );

            try {
                $normalizedDate = (new \DateTimeImmutable($calendarDate))->format('Y-m-d');
            } catch (\Exception) {
                throw ValidationException::withMessages(['calendar_date' => 'تاریخ استثنا معتبر نیست.']);
            }
            if ($normalizedDate !== $calendarDate) {
                throw ValidationException::withMessages(['calendar_date' => 'تاریخ باید به قالب استاندارد سال-ماه-روز باشد.']);
            }
            if ($normalizedDate < today()->toDateString()) {
                throw ValidationException::withMessages(['calendar_date' => 'استثنای تاریخ‌های گذشته برای حفظ سابقه تقویم قابل تغییر نیست.']);
            }

            $override = DB::table('manufacturing_work_center_date_overrides')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('work_center_id', $centerId)
                ->where('calendar_date', $normalizedDate)
                ->lockForUpdate()
                ->first();

            if ($override) {
                $usedMinutes = $this->activeWorkCenterCapacityUsage(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $centerId,
                )[$normalizedDate] ?? '0.0000';
                $weekly = DB::table('manufacturing_work_center_weekly_calendars')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('work_center_id', $centerId)
                    ->where('weekday', (int) (new \DateTimeImmutable($normalizedDate))->format('N'))
                    ->first(['is_working_day', 'capacity_minutes', 'shift_windows']);
                if ($weekly === null) {
                    throw ValidationException::withMessages([
                        'calendar_date' => 'تقویم هفتگی این مرکز ناقص است؛ ابتدا الگوی هفت روز را بازبینی و ذخیره کنید.',
                    ]);
                }
                $fallbackWorking = (bool) $weekly->is_working_day;
                $fallbackCapacity = (string) $weekly->capacity_minutes;

                if (! $fallbackWorking || Decimal::compare($fallbackCapacity, $usedMinutes) < 0) {
                    throw ValidationException::withMessages([
                        'calendar_date' => 'با حذف استثنا، ظرفیت الگوی هفتگی از دقیقه‌های رزروشده کمتر می‌شود؛ ابتدا سفارش‌های فعال را بازبرنامه‌ریزی کنید.',
                    ]);
                }
                $this->assertShiftWindowsPreserveAllocations(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $centerId,
                    $normalizedDate,
                    $this->decodeShiftWindows($weekly->shift_windows, $fallbackWorking),
                );
            }

            $deleted = DB::table('manufacturing_work_center_date_overrides')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('work_center_id', $centerId)
                ->where('calendar_date', $normalizedDate)
                ->delete();

            if ($deleted > 0) {
                $this->audit($tenant, $workspace, $actor, 'manufacturing.work_center.date_override_cleared', $centerId, [
                    'calendar_date' => $normalizedDate,
                    'previous' => [
                        'is_working_day' => (bool) $override->is_working_day,
                        'capacity_minutes' => (int) $override->capacity_minutes,
                        'shift_windows' => $override->shift_windows !== null
                            ? json_decode((string) $override->shift_windows, true)
                            : null,
                        'note' => $override->note,
                    ],
                ]);
            }
        });
    }

    public function planOrderSchedule(int $workspaceId, int $orderId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $orderId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                abort(404);
            }
            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $order->branch_id !== null ? (int) $order->branch_id : null,
                true,
            );

            $requestedStartOn = filled($data['start_on'] ?? null)
                ? trim((string) $data['start_on'])
                : null;
            $requestedStartTime = filled($data['start_time'] ?? null)
                ? trim((string) $data['start_time'])
                : null;
            if ($requestedStartTime !== null
                && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $requestedStartTime) !== 1) {
                throw ValidationException::withMessages([
                    'start_time' => 'زمان شروع برنامه باید در قالب ساعت و دقیقه معتبر باشد.',
                ]);
            }

            $startOn = $requestedStartOn
                ?? trim((string) ($order->planned_start_on ?? today()->toDateString()));
            try {
                $startDate = new \DateTimeImmutable($startOn.' 00:00:00');
            } catch (\Exception) {
                throw ValidationException::withMessages(['start_on' => 'تاریخ شروع برنامه معتبر نیست.']);
            }
            if ($startDate->format('Y-m-d') !== $startOn) {
                throw ValidationException::withMessages(['start_on' => 'تاریخ شروع باید به قالب استاندارد سال-ماه-روز باشد.']);
            }
            if ($startOn < today()->toDateString()) {
                throw ValidationException::withMessages(['start_on' => 'شروع برنامه جدید یا بازبرنامه‌ریزی باید از امروز به بعد باشد.']);
            }
            $earliestStartAt = new \DateTimeImmutable($startOn.' '.($requestedStartTime ?? '00:00').':00');

            // Keep the historic hash for older callers that do not send a start time.
            $payload = ['order_id' => $orderId, 'start_on' => $requestedStartOn];
            if ($requestedStartTime !== null) {
                $payload['start_time'] = $requestedStartTime;
            }
            $payloadHash = hash('sha256', json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
            ));

            $priorSchedule = DB::table('manufacturing_production_order_schedule_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->where('idempotency_key', $key)
                ->first(['revision_number', 'payload_hash', 'action']);
            if ($priorSchedule) {
                if (! hash_equals((string) $priorSchedule->payload_hash, $payloadHash)
                    || $priorSchedule->action !== 'planned') {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه قبلاً برای عملیات زمان‌بندی متفاوتی استفاده شده است.']);
                }

                return (int) $priorSchedule->revision_number;
            }

            if ($order->schedule_idempotency_key !== null
                && hash_equals((string) $order->schedule_idempotency_key, $key)) {
                if (! hash_equals((string) $order->schedule_payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای زمان‌بندی متفاوتی استفاده شده است.']);
                }

                return (int) $order->schedule_revision;
            }

            if (! in_array($order->status, ['planned', 'reserved'], true)) {
                throw ValidationException::withMessages(['order' => 'زمان‌بندی فقط قبل از شروع تولید قابل ایجاد یا بازبرنامه‌ریزی است.']);
            }

            $operations = DB::table('manufacturing_production_order_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->orderBy('sequence')
                ->lockForUpdate()
                ->get();

            if ($operations->isEmpty()) {
                throw ValidationException::withMessages(['operations' => 'برای سفارش عملیات قابل زمان‌بندی تعریف نشده است.']);
            }
            if ($operations->contains(static fn (object $operation): bool => $operation->status !== 'planned')) {
                throw ValidationException::withMessages(['operations' => 'پس از شروع یا تکمیل هر عملیات، بازبرنامه‌ریزی کامل مجاز نیست.']);
            }

            $centerIds = $operations->pluck('work_center_id')->map(static fn ($id): int => (int) $id)->unique()->sort()->values()->all();
            $centers = DB::table('manufacturing_work_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $centerIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($centers->count() !== count($centerIds)) {
                throw ValidationException::withMessages(['work_center_id' => 'یکی از مراکز عملیات دیگر فعال یا در دسترس نیست.']);
            }
            $canUseWorkspaceWideCenters = $this->canManageWorkspaceWideResources((string) $membership->role);
            foreach ($centers as $center) {
                if ($center->status !== 'active'
                    || ($center->branch_id !== null && (int) $center->branch_id !== (int) $order->branch_id)) {
                    throw ValidationException::withMessages(['work_center_id' => 'مرکز هر عملیات باید فعال و متعلق به محدوده شعب سفارش باشد.']);
                }
                if ($center->branch_id === null && ! $canUseWorkspaceWideCenters) {
                    throw new AuthorizationException(
                        'رزرو ظرفیت مرکز مشترک فضای کاری فقط برای مدیران فضای کاری مجاز است.',
                    );
                }
                if ($center->calendar_configured_at === null) {
                    throw ValidationException::withMessages([
                        'schedule' => 'ابتدا مدیر مرکز باید الگوی هفتگی روزهای کاری، ظرفیت و ساعات شیفت را ثبت و تأیید کند.',
                    ]);
                }
            }

            $horizonEnd = $startDate->modify('+730 days')->format('Y-m-d');
            $weeklyRows = DB::table('manufacturing_work_center_weekly_calendars')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('work_center_id', $centerIds)
                ->get()
                ->groupBy('work_center_id');
            $overrideRows = DB::table('manufacturing_work_center_date_overrides')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('work_center_id', $centerIds)
                ->whereBetween('calendar_date', [$startOn, $horizonEnd])
                ->get()
                ->groupBy('work_center_id');

            $weeklyMap = [];
            foreach ($weeklyRows as $centerId => $rows) {
                foreach ($rows as $row) {
                    $weeklyMap[(int) $centerId][(int) $row->weekday] = $row;
                }
            }
            $overrideMap = [];
            foreach ($overrideRows as $centerId => $rows) {
                foreach ($rows as $row) {
                    $overrideMap[(int) $centerId][(string) $row->calendar_date] = $row;
                }
            }

            $usageRows = DB::table('manufacturing_operation_capacity_allocations as allocations')
                ->join('manufacturing_production_orders as allocated_orders', function ($join): void {
                    $join->on('allocated_orders.id', '=', 'allocations.production_order_id')
                        ->on('allocated_orders.tenant_id', '=', 'allocations.tenant_id')
                        ->on('allocated_orders.workspace_id', '=', 'allocations.workspace_id');
                })
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->whereIn('allocations.work_center_id', $centerIds)
                ->whereBetween('allocations.allocation_date', [$startOn, $horizonEnd])
                ->where('allocations.production_order_id', '<>', $orderId)
                ->whereIn('allocated_orders.status', ['planned', 'reserved', 'in_progress', 'paused'])
                ->whereColumn('allocations.schedule_revision', 'allocated_orders.schedule_revision')
                ->orderBy('allocations.allocation_date')
                ->orderBy('allocations.allocation_start_at')
                ->get([
                    'allocations.work_center_id',
                    'allocations.allocation_date',
                    'allocations.planned_minutes',
                    'allocations.allocation_start_at',
                    'allocations.allocation_end_at',
                ]);

            $usedByCenterDate = [];
            $reservedIntervals = [];
            $legacyBlockedDates = [];
            foreach ($usageRows as $usage) {
                $centerId = (int) $usage->work_center_id;
                $date = (string) $usage->allocation_date;
                $usedByCenterDate[$centerId][$date] = Decimal::add(
                    $usedByCenterDate[$centerId][$date] ?? '0.0000',
                    (string) $usage->planned_minutes,
                );

                if ($usage->allocation_start_at === null || $usage->allocation_end_at === null) {
                    // Legacy day-only reservations have no safe intraday position.
                    // Conservatively block their day instead of scheduling through them.
                    $legacyBlockedDates[$centerId][$date] = true;

                    continue;
                }

                $reservedIntervals[$centerId][$date][] = [
                    'start' => (string) $usage->allocation_start_at,
                    'end' => (string) $usage->allocation_end_at,
                ];
            }

            $newRevision = (int) $order->schedule_revision + 1;
            $plannedAllocations = [];
            $lastFinishOn = $startOn;
            $nextOperationStart = $earliestStartAt;

            foreach ($operations as $operation) {
                $remaining = Decimal::add((string) $operation->planned_minutes, '0');
                if (Decimal::compare($remaining, '0') <= 0) {
                    continue;
                }

                $centerId = (int) $operation->work_center_id;
                $operationAllocationCount = 0;

                for ($offset = 0; $offset <= 730 && Decimal::compare($remaining, '0') > 0; $offset++) {
                    $date = $startDate->modify('+'.$offset.' days');
                    $dateString = $date->format('Y-m-d');
                    if ($dateString < $nextOperationStart->format('Y-m-d')) {
                        continue;
                    }

                    $override = $overrideMap[$centerId][$dateString] ?? null;
                    $weekday = (int) $date->format('N');
                    $weekly = $weeklyMap[$centerId][$weekday] ?? null;
                    if ($weekly === null) {
                        throw ValidationException::withMessages([
                            'schedule' => 'تقویم هفتگی مرکز '.$centerId.' ناقص است؛ زمان‌بندی تا تکمیل تقویم متوقف شد.',
                        ]);
                    }

                    $isWorking = $override !== null
                        ? (bool) $override->is_working_day
                        : (bool) $weekly->is_working_day;
                    $capacity = $override !== null
                        ? (string) $override->capacity_minutes
                        : (string) $weekly->capacity_minutes;
                    if (! $isWorking || Decimal::compare($capacity, '0') <= 0) {
                        continue;
                    }
                    if (! empty($legacyBlockedDates[$centerId][$dateString])) {
                        continue;
                    }

                    $windowSource = $override !== null && $override->shift_windows !== null
                        ? $override->shift_windows
                        : $weekly->shift_windows;
                    $windows = $this->decodeShiftWindows($windowSource, $isWorking);
                    if ($windows === []) {
                        continue;
                    }

                    $used = $usedByCenterDate[$centerId][$dateString] ?? '0.0000';
                    $available = Decimal::subtract($capacity, $used);
                    if (Decimal::compare($available, '0') <= 0) {
                        continue;
                    }

                    foreach ($windows as $window) {
                        if (Decimal::compare($remaining, '0') <= 0
                            || Decimal::compare($available, '0') <= 0) {
                            break;
                        }

                        $windowStartMinute = ((int) substr($window['start_time'], 0, 2) * 60)
                            + (int) substr($window['start_time'], 3, 2);
                        $windowEndMinute = $window['end_time'] === '24:00'
                            ? 1440
                            : ((int) substr($window['end_time'], 0, 2) * 60)
                                + (int) substr($window['end_time'], 3, 2);
                        $dayStart = $date->setTime(0, 0, 0);
                        $windowStart = $dayStart->modify('+'.$windowStartMinute.' minutes');
                        $windowEnd = $dayStart->modify('+'.$windowEndMinute.' minutes');
                        $earliestInWindow = $windowStart;
                        if ($dateString === $nextOperationStart->format('Y-m-d')
                            && $nextOperationStart > $earliestInWindow) {
                            $earliestInWindow = $nextOperationStart;
                        }

                        while (Decimal::compare($remaining, '0') > 0
                            && Decimal::compare($available, '0') > 0
                            && $earliestInWindow < $windowEnd) {
                            $intervals = $reservedIntervals[$centerId][$dateString] ?? [];
                            usort($intervals, static fn (array $left, array $right): int => strcmp($left['start'], $right['start']));

                            $candidate = $earliestInWindow;
                            $gapEnd = $windowEnd;
                            foreach ($intervals as $interval) {
                                $reservedStart = new \DateTimeImmutable($interval['start']);
                                $reservedEnd = new \DateTimeImmutable($interval['end']);
                                if ($reservedEnd <= $candidate) {
                                    continue;
                                }
                                if ($reservedStart <= $candidate) {
                                    $candidate = $reservedEnd;
                                    if ($candidate >= $windowEnd) {
                                        break;
                                    }

                                    continue;
                                }
                                if ($reservedStart < $gapEnd) {
                                    $gapEnd = $reservedStart;
                                }
                                break;
                            }

                            if ($candidate >= $gapEnd) {
                                break;
                            }

                            $gapSeconds = $gapEnd->getTimestamp() - $candidate->getTimestamp();
                            $gapUnits = intdiv($gapSeconds * 10000, 60);
                            $gapMinutes = intdiv($gapUnits, 10000).'.'.str_pad(
                                (string) ($gapUnits % 10000),
                                4,
                                '0',
                                STR_PAD_LEFT,
                            );
                            $allocationMinutes = $remaining;
                            if (Decimal::compare($available, $allocationMinutes) < 0) {
                                $allocationMinutes = $available;
                            }
                            if (Decimal::compare($gapMinutes, $allocationMinutes) < 0) {
                                $allocationMinutes = $gapMinutes;
                            }
                            if (Decimal::compare($allocationMinutes, '0') <= 0) {
                                break;
                            }

                            [$allocationWholeMinutes, $allocationFraction] = array_pad(
                                explode('.', $allocationMinutes, 2),
                                2,
                                '0',
                            );
                            $allocationMinuteUnits = ((int) $allocationWholeMinutes * 10000)
                                + (int) str_pad(substr($allocationFraction, 0, 4), 4, '0');
                            $allocationSeconds = intdiv(($allocationMinuteUnits * 60) + 9999, 10000);
                            $allocationEnd = $candidate->modify('+'.$allocationSeconds.' seconds');
                            if ($allocationEnd > $gapEnd) {
                                break;
                            }

                            $allocationKey = 'mfg-cap-'.substr(hash(
                                'sha256',
                                $key.':'.$operation->id.':'.$dateString.':'.$candidate->format('H:i:s').':'.$newRevision,
                            ), 0, 48);
                            $allocationPayload = [
                                'order_id' => $orderId,
                                'operation_id' => (int) $operation->id,
                                'work_center_id' => $centerId,
                                'allocation_date' => $dateString,
                                'allocation_start_at' => $candidate->format('Y-m-d H:i:s'),
                                'allocation_end_at' => $allocationEnd->format('Y-m-d H:i:s'),
                                'schedule_revision' => $newRevision,
                                'planned_minutes' => $allocationMinutes,
                            ];
                            $plannedAllocations[] = [
                                'tenant_id' => $tenant->getKey(),
                                'workspace_id' => $workspace->getKey(),
                                'production_order_id' => $orderId,
                                'operation_id' => (int) $operation->id,
                                'work_center_id' => $centerId,
                                'schedule_revision' => $newRevision,
                                'allocation_date' => $dateString,
                                'allocation_start_at' => $candidate->format('Y-m-d H:i:s'),
                                'allocation_end_at' => $allocationEnd->format('Y-m-d H:i:s'),
                                'planned_minutes' => $allocationMinutes,
                                'idempotency_key' => $allocationKey,
                                'payload_hash' => hash(
                                    'sha256',
                                    json_encode($allocationPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                                ),
                                'request_idempotency_key' => $key,
                                'request_payload_hash' => $payloadHash,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];

                            $reservedIntervals[$centerId][$dateString][] = [
                                'start' => $candidate->format('Y-m-d H:i:s'),
                                'end' => $allocationEnd->format('Y-m-d H:i:s'),
                            ];
                            $usedByCenterDate[$centerId][$dateString] = Decimal::add($used, $allocationMinutes);
                            $used = $usedByCenterDate[$centerId][$dateString];
                            $available = Decimal::subtract($capacity, $used);
                            $remaining = Decimal::subtract($remaining, $allocationMinutes);
                            $operationAllocationCount++;
                            $nextOperationStart = $allocationEnd;
                            $earliestInWindow = $allocationEnd;
                            if ($allocationEnd > $windowEnd) {
                                break;
                            }
                        }
                    }
                }

                if (Decimal::compare($remaining, '0') > 0 || $operationAllocationCount === 0) {
                    throw ValidationException::withMessages([
                        'schedule' => 'ظرفیت آزاد و بازه‌های زمانی مراکز برای تکمیل عملیات در بازه دو ساله کافی نیست.',
                    ]);
                }

                $lastAllocationEnd = $nextOperationStart;
                $lastAllocationDate = $lastAllocationEnd->format('Y-m-d');
                if ($lastAllocationDate > $lastFinishOn) {
                    $lastFinishOn = $lastAllocationDate;
                }
            }

            if ($plannedAllocations === []) {
                throw ValidationException::withMessages([
                    'operations' => 'حداقل یک عملیات باید زمان استاندارد مثبت داشته باشد تا ظرفیت آن قابل برنامه‌ریزی باشد.',
                ]);
            }

            foreach (array_chunk($plannedAllocations, 500) as $allocationChunk) {
                DB::table('manufacturing_operation_capacity_allocations')->insert($allocationChunk);
            }

            DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->update([
                    'planned_start_on' => $startOn,
                    'planned_finish_on' => $lastFinishOn,
                    'schedule_revision' => $newRevision,
                    'schedule_planned_at' => now(),
                    'schedule_idempotency_key' => $key,
                    'schedule_payload_hash' => $payloadHash,
                    'updated_at' => now(),
                ]);

            DB::table('manufacturing_production_order_schedule_revisions')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'production_order_id' => $orderId,
                'revision_number' => $newRevision,
                'action' => 'planned',
                'planned_start_on' => $startOn,
                'planned_finish_on' => $lastFinishOn,
                'idempotency_key' => $key,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordOrderEvent(
                $tenant,
                $workspace,
                $actor,
                $orderId,
                'schedule_planned',
                null,
                null,
                $key,
                [
                    'revision' => $newRevision,
                    'start_on' => $startOn,
                    'start_time' => $requestedStartTime,
                    'finish_on' => $lastFinishOn,
                    'allocation_count' => count($plannedAllocations),
                ],
            );
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.schedule_planned', $orderId, [
                'revision' => $newRevision,
                'start_on' => $startOn,
                'start_time' => $requestedStartTime,
                'finish_on' => $lastFinishOn,
                'allocation_count' => count($plannedAllocations),
            ]);

            return $newRevision;
        });
    }

    public function clearOrderSchedule(int $workspaceId, int $orderId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $orderId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                abort(404);
            }

            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $order->branch_id !== null ? (int) $order->branch_id : null,
                true,
            );

            $payloadHash = hash('sha256', json_encode([
                'order_id' => $orderId,
                'action' => 'clear_schedule',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $priorRevision = DB::table('manufacturing_production_order_schedule_revisions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->where('idempotency_key', $key)
                ->first(['revision_number', 'action', 'payload_hash']);

            if ($priorRevision) {
                if ($priorRevision->action !== 'cleared'
                    || ! hash_equals((string) $priorRevision->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه قبلاً برای عملیات دیگری روی برنامه تولید استفاده شده است.',
                    ]);
                }

                return (int) $priorRevision->revision_number;
            }

            if (! in_array($order->status, ['planned', 'reserved'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'فقط برنامه سفارشِ شروع‌نشده قابل لغو است؛ سفارش تولید یا عملیات آغازشده تغییر نمی‌کند.',
                ]);
            }
            if ((int) $order->schedule_revision < 1) {
                throw ValidationException::withMessages(['schedule' => 'برای این سفارش برنامه ظرفیتی ثبت نشده است.']);
            }

            $operations = DB::table('manufacturing_production_order_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->orderBy('sequence')
                ->lockForUpdate()
                ->get();

            if ($operations->isEmpty()
                || $operations->contains(static fn (object $operation): bool => $operation->status !== 'planned')) {
                throw ValidationException::withMessages([
                    'operations' => 'برنامه فقط زمانی آزاد می‌شود که تمام عملیات سفارش هنوز شروع‌نشده باشند.',
                ]);
            }

            $hasCurrentAllocations = DB::table('manufacturing_operation_capacity_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->where('schedule_revision', (int) $order->schedule_revision)
                ->exists();

            if (! $hasCurrentAllocations) {
                throw ValidationException::withMessages(['schedule' => 'برنامه فعال فعلی برای آزادسازی وجود ندارد.']);
            }

            $centerIds = $operations
                ->pluck('work_center_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $lockedCenters = DB::table('manufacturing_work_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $centerIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if (count($lockedCenters) !== count($centerIds)) {
                throw ValidationException::withMessages([
                    'work_center_id' => 'یکی از مراکز برنامه دیگر در دسترس نیست؛ آزادسازی برنامه انجام نشد.',
                ]);
            }

            $newRevision = (int) $order->schedule_revision + 1;
            DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->update([
                    'planned_start_on' => null,
                    'planned_finish_on' => null,
                    'schedule_revision' => $newRevision,
                    'schedule_planned_at' => now(),
                    'schedule_idempotency_key' => $key,
                    'schedule_payload_hash' => $payloadHash,
                    'updated_at' => now(),
                ]);

            DB::table('manufacturing_production_order_schedule_revisions')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'production_order_id' => $orderId,
                'revision_number' => $newRevision,
                'action' => 'cleared',
                'planned_start_on' => null,
                'planned_finish_on' => null,
                'idempotency_key' => $key,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordOrderEvent(
                $tenant,
                $workspace,
                $actor,
                $orderId,
                'schedule_cleared',
                null,
                null,
                $key,
                ['revision' => $newRevision, 'released_center_ids' => $centerIds],
            );
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.schedule_cleared', $orderId, [
                'revision' => $newRevision,
                'released_center_ids' => $centerIds,
            ]);

            return $newRevision;
        });
    }

    public function storeWorkStation(int $workspaceId, int $centerId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $centerId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $name = trim((string) ($data['name'] ?? ''));

            if ($name === '' || mb_strlen($name) > 160) {
                throw ValidationException::withMessages(['name' => 'عنوان ایستگاه کاری معتبر الزامی است.']);
            }

            $center = DB::table('manufacturing_work_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $centerId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $center) {
                throw ValidationException::withMessages(['work_center_id' => 'خط تولید فعال انتخاب کنید.']);
            }

            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $center->branch_id !== null ? (int) $center->branch_id : null,
                true,
            );

            $hash = hash('sha256', json_encode([
                'center_id' => $centerId,
                'name' => $name,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('manufacturing_work_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای ایستگاه کاری متفاوتی استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'work-center:'.$center->id,
                'manufacturing.work_station',
                'MST',
                'manufacturing_work_stations',
                'code',
                ['work_center_id' => (int) $center->id],
            );

            $id = (int) DB::table('manufacturing_work_stations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'work_center_id' => $center->id,
                'code' => $code,
                'name' => $name,
                'status' => 'active',
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant, $workspace, $actor, 'manufacturing.work_station.created', $id, ['work_center_id' => $centerId]);

            return $id;
        });
    }

    public function storeBom(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $this->assertWorkspaceWideManagement((string) $membership->role, (int) $workspace->getKey());
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $productId = (int) ($data['product_id'] ?? 0);
            $product = $this->assertProduct((int) $tenant->getKey(), (int) $workspace->getKey(), $productId);
            $quantity = $this->positiveQuantity($data['output_quantity'] ?? '1', 'output_quantity');

            $yieldPercent = $this->percentValue($data['yield_percent'] ?? '100', 'yield_percent');
            $allowedScrap = $this->percentValue($data['allowed_scrap_percent'] ?? '0', 'allowed_scrap_percent');
            $validFrom = $data['valid_from'] ?? null;
            $validUntil = $data['valid_until'] ?? null;
            if ($validFrom && $validUntil && $validUntil < $validFrom) {
                throw ValidationException::withMessages(['valid_until' => 'پایان اعتبار نمی‌تواند قبل از شروع باشد.']);
            }

            $items = $data['items'] ?? [];
            if (! is_array($items) || count($items) < 1 || count($items) > 100) {
                throw ValidationException::withMessages(['items' => 'فرمول باید بین ۱ تا ۱۰۰ قلم ماده یا نیمه‌ساخته داشته باشد.']);
            }

            $canonicalItems = [];
            $seenProducts = [];
            foreach ($items as $index => $item) {
                $componentId = (int) ($item['product_id'] ?? 0);
                if ($componentId === $productId || isset($seenProducts[$componentId])) {
                    throw ValidationException::withMessages(['items' => 'محصول نهایی نمی‌تواند جزء خودش باشد و هر کالا فقط یک‌بار در هر سطح ثبت می‌شود.']);
                }
                $seenProducts[$componentId] = true;
                $component = $this->assertProduct((int) $tenant->getKey(), (int) $workspace->getKey(), $componentId);
                $lineQuantity = $this->positiveQuantity($item['quantity'] ?? null, 'items.'.$index.'.quantity');
                $scrap = $this->percentValue($item['scrap_percent'] ?? '0', 'items.'.$index.'.scrap_percent');
                $unitId = isset($item['unit_id']) ? (int) $item['unit_id'] : (int) ($component->unit_id ?? 0);
                if ($unitId < 1 || (int) $component->unit_id !== $unitId) {
                    throw ValidationException::withMessages(['items.'.$index.'.unit_id' => 'واحد جزء باید با واحد پایه تعریف‌شده برای کالا یکسان باشد.']);
                }
                $supplyMode = (string) ($item['supply_mode'] ?? 'stock');
                if (! in_array($supplyMode, ['stock', 'manufacture', 'explode'], true)) {
                    throw ValidationException::withMessages(['items.'.$index.'.supply_mode' => 'روش تأمین جزء معتبر نیست.']);
                }
                $lineNumber = $index + 1;
                $itemKey = 'mfg-bom-item-'.substr(hash('sha256', $key.':'.$lineNumber), 0, 48);
                $itemNotes = isset($item['notes']) ? trim((string) $item['notes']) : null;
                $itemPayload = [
                    'product_id' => $componentId,
                    'unit_id' => $unitId,
                    'quantity' => $lineQuantity,
                    'scrap_percent' => $scrap,
                    'supply_mode' => $supplyMode,
                    'line_number' => $lineNumber,
                    'notes' => $itemNotes,
                ];
                $canonicalItems[] = [
                    ...$itemPayload,
                    'idempotency_key' => $itemKey,
                    'payload_hash' => hash('sha256', json_encode($itemPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
                ];
            }

            $payloadHash = hash('sha256', json_encode([
                'product_id' => $productId,
                'output_quantity' => $quantity,
                'yield_percent' => $yieldPercent,
                'allowed_scrap_percent' => $allowedScrap,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'items' => $canonicalItems,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('manufacturing_boms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه قبلاً برای فرمول متفاوتی استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $version = (int) DB::table('manufacturing_boms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->max('version') + 1;

            $bomId = (int) DB::table('manufacturing_boms')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $productId,
                'version' => $version,
                'status' => 'draft',
                'output_quantity' => $quantity,
                'yield_percent' => $yieldPercent,
                'allowed_scrap_percent' => $allowedScrap,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'idempotency_key' => $key,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($canonicalItems as $item) {
                $itemKey = 'mfg-bom-item-'.substr(hash('sha256', $key.':'.$item['line_number']), 0, 48);
                $itemHash = hash('sha256', json_encode($item, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

                DB::table('manufacturing_bom_items')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'bom_id' => $bomId,
                    ...$item,
                    'idempotency_key' => $itemKey,
                    'payload_hash' => $itemHash,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->audit($tenant, $workspace, $actor, 'manufacturing.bom.created', $bomId, ['version' => $version, 'line_count' => count($canonicalItems)]);

            return $bomId;
        });
    }

    private function percentValue(mixed $value, string $field): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([$field => 'درصد باید عدد معتبر باشد.']);
        }
        try {
            $percent = Decimal::add(trim((string) $value), '0');
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([$field => 'درصد باید حداکثر چهار رقم اعشار داشته باشد.']);
        }
        if (Decimal::compare($percent, '0') < 0 || Decimal::compare($percent, '100') > 0) {
            throw ValidationException::withMessages([$field => 'درصد باید بین صفر تا صد باشد.']);
        }

        return $percent;
    }

    public function addBomAlternative(int $workspaceId, int $bomItemId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $bomItemId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $this->assertWorkspaceWideManagement((string) $membership->role, (int) $workspace->getKey());
            $item = DB::table('manufacturing_bom_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bomItemId)
                ->lockForUpdate()
                ->first();

            if (! $item) {
                throw ValidationException::withMessages(['bom_item_id' => 'ردیف فرمول معتبر نیست.']);
            }

            $bom = DB::table('manufacturing_boms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $item->bom_id)
                ->lockForUpdate()
                ->first();

            if (! $bom) {
                abort(404);
            }

            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $alternative = $this->assertProduct((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $data['product_id']);
            if ((int) $alternative->unit_id !== (int) $item->unit_id) {
                throw ValidationException::withMessages(['product_id' => 'واحد کالای جایگزین باید با واحد جزء اصلی یکسان باشد.']);
            }

            if ((int) $alternative->id === (int) $item->product_id) {
                throw ValidationException::withMessages(['product_id' => 'کالای اصلی نمی‌تواند جایگزین خودش باشد.']);
            }

            $factor = $this->positiveQuantity($data['quantity_factor'] ?? '1', 'quantity_factor');
            $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
            $hash = hash('sha256', json_encode([
                'bom_item_id' => $bomItemId,
                'product_id' => (int) $alternative->id,
                'quantity_factor' => $factor,
                'notes' => $notes,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('manufacturing_bom_item_alternatives')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای جایگزین ماده دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($bom->status !== 'draft') {
                throw ValidationException::withMessages(['bom' => 'جایگزین فقط برای فرمول پیش‌نویس قابل تعریف است.']);
            }

            $id = (int) DB::table('manufacturing_bom_item_alternatives')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'bom_item_id' => $bomItemId,
                'product_id' => $alternative->id,
                'quantity_factor' => $factor,
                'notes' => $notes,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant, $workspace, $actor, 'manufacturing.bom.alternative_added', (int) $bom->id, ['alternative_count' => 1]);

            return $id;
        });
    }

    private function assertBomHasNoCycle(int $tenantId, int $workspaceId, int $bomId, int $outputProductId, array $path = [], int $depth = 0): void
    {
        if ($depth > 12 || in_array($outputProductId, $path, true)) {
            throw ValidationException::withMessages(['items' => 'فرمول چندسطحی دارای چرخه یا عمق بیش از ۱۲ سطح است.']);
        }
        $path[] = $outputProductId;
        $items = DB::table('manufacturing_bom_items')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('bom_id', $bomId)
            ->orderBy('line_number')
            ->get(['id', 'product_id', 'supply_mode']);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'فرمول تولید باید دست‌کم یک قلم داشته باشد.']);
        }

        foreach ($items as $item) {
            if ($item->supply_mode === 'stock') {
                continue;
            }

            $candidateProductIds = [(int) $item->product_id];
            $candidateAlternatives = DB::table('manufacturing_bom_item_alternatives')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('bom_item_id', $item->id)
                ->pluck('product_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $candidateProductIds = array_values(array_unique([...$candidateProductIds, ...$candidateAlternatives]));

            foreach ($candidateProductIds as $candidateProductId) {
                if (in_array($candidateProductId, $path, true)) {
                    throw ValidationException::withMessages(['items' => 'چرخه بین فرمول‌های چندسطحی یا مواد جایگزین مجاز نیست.']);
                }

                $nested = DB::table('manufacturing_boms')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('product_id', $candidateProductId)
                    ->where('status', 'approved')
                    ->where(function ($query): void {
                        $query->whereNull('valid_from')->orWhereDate('valid_from', '<=', today());
                    })
                    ->where(function ($query): void {
                        $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today());
                    })
                    ->orderByDesc('version')
                    ->first(['id', 'product_id']);

                if ($item->supply_mode === 'manufacture' && ! $nested) {
                    throw ValidationException::withMessages(['items' => 'برای کالای نیمه‌ساخته اصلی و جایگزین‌های آن با روش ساخت، فرمول تأییدشده لازم است.']);
                }
                if ($nested) {
                    $this->assertBomHasNoCycle($tenantId, $workspaceId, (int) $nested->id, (int) $nested->product_id, $path, $depth + 1);
                }
            }
        }
    }

    /**
     * Return a minimized, authorization-checked preview context for adding a
     * production step to a draft BOM. Internal selectors are never returned.
     *
     * @return array{bom_name: string, product_name: string, work_center_name: string, work_station_name: ?string}
     */
    public function assistantBomOperationPreview(
        int $workspaceId,
        int $bomId,
        int $workCenterId,
        ?int $workStationId,
        User $actor,
    ): array {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $this->assertWorkspaceWideManagement((string) $membership->role, (int) $workspace->getKey());

        $bom = DB::table('manufacturing_boms as boms')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'boms.product_id')
                    ->on('products.tenant_id', '=', 'boms.tenant_id')
                    ->on('products.workspace_id', '=', 'boms.workspace_id');
            })
            ->where('boms.tenant_id', $tenant->getKey())
            ->where('boms.workspace_id', $workspace->getKey())
            ->where('boms.id', $bomId)
            ->first(['boms.status', 'boms.version', 'products.name as product_name']);

        if (! $bom) {
            abort(404);
        }
        if ($bom->status !== 'draft') {
            throw ValidationException::withMessages([
                'bom_id' => 'افزودن مرحله عملیاتی فقط برای فرمول ساخت پیش‌نویس مجاز است.',
            ]);
        }

        $center = DB::table('manufacturing_work_centers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $workCenterId)
            ->where('status', 'active')
            ->first(['name', 'branch_id']);

        if (! $center) {
            throw ValidationException::withMessages([
                'work_center_id' => 'مرکز کاری فعال و قابل‌دسترسی انتخاب کنید.',
            ]);
        }

        $this->assertBranchAccess(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $actor->getKey(),
            (string) $membership->role,
            $center->branch_id !== null ? (int) $center->branch_id : null,
        );

        $stationName = null;
        if ($workStationId !== null) {
            $station = DB::table('manufacturing_work_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('work_center_id', $workCenterId)
                ->where('id', $workStationId)
                ->where('status', 'active')
                ->value('name');

            if (! is_string($station) || trim($station) === '') {
                throw ValidationException::withMessages([
                    'work_station_id' => 'ایستگاه فعال باید متعلق به همان مرکز کاری باشد.',
                ]);
            }
            $stationName = trim($station);
        }

        return [
            'bom_name' => 'فرمول نسخه '.(int) $bom->version,
            'product_name' => trim((string) $bom->product_name),
            'work_center_name' => trim((string) $center->name),
            'work_station_name' => $stationName,
        ];
    }

    public function addBomOperation(int $workspaceId, User $actor, int $bomId, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $bomId, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $this->assertWorkspaceWideManagement((string) $membership->role, (int) $workspace->getKey());
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $bom = DB::table('manufacturing_boms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bomId)
                ->lockForUpdate()
                ->first();

            if (! $bom) {
                abort(404);
            }

            $center = DB::table('manufacturing_work_centers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) ($data['work_center_id'] ?? 0))
                ->where('status', 'active')
                ->first();

            if (! $center) {
                throw ValidationException::withMessages(['work_center_id' => 'مرکز کاری فعال انتخاب کنید.']);
            }

            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $center->branch_id !== null ? (int) $center->branch_id : null,
                true,
            );

            $stationId = isset($data['work_station_id']) && $data['work_station_id'] !== ''
                ? (int) $data['work_station_id']
                : null;
            if ($stationId !== null && ! DB::table('manufacturing_work_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('work_center_id', $center->id)
                ->where('id', $stationId)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages(['work_station_id' => 'ایستگاه کاری متعلق به مرکز انتخاب‌شده نیست.']);
            }

            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 160) {
                throw ValidationException::withMessages(['name' => 'عنوان مرحله عملیاتی الزامی است.']);
            }

            $standardMinutes = $this->nonNegativeQuantity($data['standard_minutes'] ?? '0', 'standard_minutes');
            $laborRate = $this->nonNegativeQuantity($data['labor_rate'] ?? '0', 'labor_rate');
            $overheadRate = $this->nonNegativeQuantity($data['overhead_rate'] ?? '0', 'overhead_rate');
            if ((! $this->permissions->allows($membership->role, 'finance.manage', (int) $workspace->getKey()))
                && (Decimal::compare($laborRate, '0') > 0 || Decimal::compare($overheadRate, '0') > 0)) {
                throw new AuthorizationException('برای تعریف نرخ دستمزد و سربار عملیات، مجوز مدیریت مالی لازم است.');
            }
            $hash = hash('sha256', json_encode([
                'bom_id' => $bomId,
                'work_center_id' => (int) $center->id,
                'work_station_id' => $stationId,
                'name' => $name,
                'standard_minutes' => $standardMinutes,
                'labor_rate' => $laborRate,
                'overhead_rate' => $overheadRate,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('manufacturing_bom_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای مرحله عملیاتی دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($bom->status !== 'draft') {
                throw ValidationException::withMessages(['bom' => 'مراحل عملیات فقط به فرمول پیش‌نویس افزوده می‌شوند.']);
            }

            $sequence = (int) DB::table('manufacturing_bom_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('bom_id', $bomId)
                ->lockForUpdate()
                ->max('sequence') + 1;

            $id = (int) DB::table('manufacturing_bom_operations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'bom_id' => $bomId,
                'work_center_id' => $center->id,
                'work_station_id' => $stationId,
                'sequence' => $sequence,
                'name' => $name,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'standard_minutes' => $standardMinutes,
                'labor_rate' => $laborRate,
                'overhead_rate' => $overheadRate,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant, $workspace, $actor, 'manufacturing.bom.operation_added', $bomId, ['operation_id' => $id, 'sequence' => $sequence]);

            return $id;
        });
    }

    public function approveBom(int $workspaceId, User $actor, int $bomId): void
    {
        DB::transaction(function () use ($workspaceId, $actor, $bomId): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $this->assertWorkspaceWideManagement((string) $membership->role, (int) $workspace->getKey());
            $bom = DB::table('manufacturing_boms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bomId)
                ->lockForUpdate()
                ->first();

            if (! $bom) {
                abort(404);
            }
            if ($bom->status === 'approved') {
                return;
            }
            if ($bom->status !== 'draft') {
                throw ValidationException::withMessages(['bom' => 'فقط فرمول پیش‌نویس قابل تأیید است.']);
            }
            if ($bom->valid_from && $bom->valid_until && $bom->valid_until < $bom->valid_from) {
                throw ValidationException::withMessages(['valid_until' => 'بازه اعتبار فرمول نامعتبر است.']);
            }
            $product = $this->assertProduct((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $bom->product_id);
            $this->assertBomHasNoCycle((int) $tenant->getKey(), (int) $workspace->getKey(), $bomId, (int) $product->id);

            DB::table('manufacturing_boms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bomId)
                ->update(['status' => 'approved', 'approved_by' => $actor->getKey(), 'approved_at' => now(), 'updated_at' => now()]);

            $this->audit($tenant, $workspace, $actor, 'manufacturing.bom.approved', $bomId, ['version' => (int) $bom->version]);
        });
    }

    private function activeBomForProduct(int $tenantId, int $workspaceId, int $productId): ?object
    {
        return DB::table('manufacturing_boms')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('status', 'approved')
            ->where(function ($query): void {
                $query->whereNull('valid_from')->orWhereDate('valid_from', '<=', today());
            })
            ->where(function ($query): void {
                $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today());
            })
            ->orderByDesc('version')
            ->first();
    }

    private function expandRequirements(int $tenantId, int $workspaceId, int $bomId, string $plannedQuantity, array &$requirements, array $alternatives = [], array $path = [], int $level = 1): void
    {
        if ($level > 12) {
            throw ValidationException::withMessages(['bom_id' => 'عمق فرمول چندسطحی نمی‌تواند بیشتر از ۱۲ سطح باشد.']);
        }
        $bom = DB::table('manufacturing_boms')
            ->where('tenant_id', $tenantId)->where('workspace_id', $workspaceId)->where('id', $bomId)->first();
        if (! $bom || in_array((int) $bom->product_id, $path, true)) {
            throw ValidationException::withMessages(['bom_id' => 'چرخه یا فرمول چندسطحی نامعتبر شناسایی شد.']);
        }
        $path[] = (int) $bom->product_id;
        $yieldPercent = (string) $bom->yield_percent;
        if (Decimal::compare($yieldPercent, '0') <= 0) {
            throw ValidationException::withMessages(['bom_id' => 'بازده فرمول باید بیشتر از صفر باشد.']);
        }
        $outputQuantity = $this->positiveQuantity((string) $bom->output_quantity, 'output_quantity');
        $batchQuantity = Decimal::divide($plannedQuantity, $outputQuantity);
        $plannedQuantity = Decimal::divide(Decimal::multiply($batchQuantity, '100.0000'), $yieldPercent);
        $items = DB::table('manufacturing_bom_items')
            ->where('tenant_id', $tenantId)->where('workspace_id', $workspaceId)
            ->where('bom_id', $bomId)->orderBy('line_number')->get();

        foreach ($items as $item) {
            $selectedAlternativeId = $alternatives[(int) $item->id] ?? $alternatives[(string) $item->id] ?? null;
            $componentProductId = (int) $item->product_id;
            $alternativeFactor = '1.0000';

            if ($selectedAlternativeId !== null) {
                $alternative = DB::table('manufacturing_bom_item_alternatives')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('bom_item_id', $item->id)
                    ->where('product_id', (int) $selectedAlternativeId)
                    ->first(['product_id', 'quantity_factor']);

                if (! $alternative) {
                    throw ValidationException::withMessages([
                        'alternatives.'.$item->id => 'کالای جایگزین انتخاب‌شده به این ردیف فرمول تعلق ندارد.',
                    ]);
                }

                $component = $this->assertProduct($tenantId, $workspaceId, (int) $alternative->product_id);
                if ((int) $component->unit_id !== (int) $item->unit_id) {
                    throw ValidationException::withMessages([
                        'alternatives.'.$item->id => 'واحد کالای جایگزین با واحد ردیف فرمول یکسان نیست.',
                    ]);
                }

                $componentProductId = (int) $alternative->product_id;
                $alternativeFactor = (string) $alternative->quantity_factor;
            }

            $baseQuantity = Decimal::multiply(
                Decimal::multiply($plannedQuantity, (string) $item->quantity),
                $alternativeFactor,
            );
            $scrapPercent = Decimal::add((string) $item->scrap_percent, (string) $bom->allowed_scrap_percent);
            $scrapFactor = Decimal::add('1.0000', Decimal::multiply($scrapPercent, '0.0100'));
            $quantity = Decimal::multiply($baseQuantity, $scrapFactor);
            $allowedScrapQuantity = Decimal::subtract($quantity, $baseQuantity);
            $nestedBom = $this->activeBomForProduct($tenantId, $workspaceId, $componentProductId);

            if ($item->supply_mode === 'manufacture' && ! $nestedBom) {
                throw ValidationException::withMessages(['bom_id' => 'برای کالای نیمه‌ساخته با روش تأمین ساخت، فرمول تأییدشده لازم است.']);
            }

            if ($item->supply_mode === 'explode' && $nestedBom) {
                $this->expandRequirements($tenantId, $workspaceId, (int) $nestedBom->id, $quantity, $requirements, $alternatives, $path, $level + 1);

                continue;
            }

            $key = $componentProductId.':'.$item->supply_mode;
            if (! isset($requirements[$key])) {
                $requirements[$key] = [
                    'product_id' => $componentProductId,
                    'supply_mode' => (string) $item->supply_mode,
                    'bom_item_id' => (int) $item->id,
                    'bom_level' => $level,
                    'required_quantity' => $quantity,
                    'allowed_scrap_quantity' => $allowedScrapQuantity,
                ];
            } else {
                $requirements[$key]['required_quantity'] = Decimal::add($requirements[$key]['required_quantity'], $quantity);
                $requirements[$key]['allowed_scrap_quantity'] = Decimal::add($requirements[$key]['allowed_scrap_quantity'], $allowedScrapQuantity);
            }
        }
    }

    /**
     * Collect alternative-bearing BOM rows reachable through exploded sub-assemblies.
     * Each candidate alternative is traversed because choosing it can change the next BOM.
     *
     * @return list<int>
     */
    private function expandableBomItemIds(
        int $tenantId,
        int $workspaceId,
        int $bomId,
        array $productPath = [],
        int $level = 1,
    ): array {
        if ($level > 12) {
            return [];
        }

        $bom = DB::table('manufacturing_boms')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $bomId)
            ->where('status', 'approved')
            ->first(['id', 'product_id']);

        if (! $bom || in_array((int) $bom->product_id, $productPath, true)) {
            return [];
        }

        $productPath[] = (int) $bom->product_id;
        $items = DB::table('manufacturing_bom_items')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('bom_id', $bomId)
            ->orderBy('line_number')
            ->get(['id', 'product_id', 'supply_mode']);

        $eligibleIds = [];
        foreach ($items as $item) {
            $alternativeProductIds = DB::table('manufacturing_bom_item_alternatives')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('bom_item_id', $item->id)
                ->pluck('product_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($alternativeProductIds !== []) {
                $eligibleIds[] = (int) $item->id;
            }

            if (! in_array($item->supply_mode, ['explode', 'manufacture'], true)) {
                continue;
            }

            $candidateProductIds = array_merge([(int) $item->product_id], $alternativeProductIds);
            foreach (array_unique($candidateProductIds) as $candidateProductId) {
                $nestedBom = $this->activeBomForProduct($tenantId, $workspaceId, $candidateProductId);
                if (! $nestedBom || in_array($candidateProductId, $productPath, true)) {
                    continue;
                }

                $eligibleIds = array_merge(
                    $eligibleIds,
                    $this->expandableBomItemIds(
                        $tenantId,
                        $workspaceId,
                        (int) $nestedBom->id,
                        $productPath,
                        $level + 1,
                    ),
                );
            }
        }

        return array_values(array_unique($eligibleIds));
    }

    public function createProductionOrder(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $productId = (int) ($data['product_id'] ?? 0);
            $bomId = (int) ($data['bom_id'] ?? 0);
            $warehouseId = (int) ($data['warehouse_id'] ?? 0);
            $quantity = $this->positiveQuantity($data['planned_quantity'] ?? null, 'planned_quantity');

            $product = $this->assertProduct((int) $tenant->getKey(), (int) $workspace->getKey(), $productId);
            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $warehouseId)->where('status', 'active')->lockForUpdate()->first();
            $bom = DB::table('manufacturing_boms')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $bomId)->where('product_id', $productId)->where('status', 'approved')
                ->where(function ($query): void {
                    $query->whereNull('valid_from')->orWhereDate('valid_from', '<=', today());
                })
                ->where(function ($query): void {
                    $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today());
                })
                ->lockForUpdate()->first();

            if (! $warehouse || ! $bom) {
                throw ValidationException::withMessages(['bom_id' => 'فرمول تأییدشده و انبار فعال همان فضای کاری انتخاب کنید.']);
            }

            $branchId = $warehouse->branch_id !== null ? (int) $warehouse->branch_id : null;
            $this->assertBranchAccess((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), (string) $membership->role, $branchId, true);
            $canUseWorkspaceWideCenters = $this->canManageWorkspaceWideResources((string) $membership->role);
            $centerId = isset($data['work_center_id']) && $data['work_center_id'] !== '' ? (int) $data['work_center_id'] : null;
            if ($centerId !== null) {
                $center = DB::table('manufacturing_work_centers')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('id', $centerId)->where('status', 'active')->first();
                if (! $center
                    || ($center->branch_id !== null && (int) $center->branch_id !== $branchId)
                    || ($center->branch_id === null && ! $canUseWorkspaceWideCenters)) {
                    throw ValidationException::withMessages(['work_center_id' => 'مرکز تولید متعلق به شعبه یا محدوده مجاز شما نیست.']);
                }
            }

            if (! $canUseWorkspaceWideCenters && DB::table('manufacturing_bom_operations as operations')
                ->join('manufacturing_work_centers as centers', function ($join): void {
                    $join->on('centers.id', '=', 'operations.work_center_id')
                        ->on('centers.tenant_id', '=', 'operations.tenant_id')
                        ->on('centers.workspace_id', '=', 'operations.workspace_id');
                })
                ->where('operations.tenant_id', $tenant->getKey())
                ->where('operations.workspace_id', $workspace->getKey())
                ->where('operations.bom_id', $bomId)
                ->whereNull('centers.branch_id')
                ->exists()) {
                throw new AuthorizationException(
                    'فرمول انتخاب‌شده از مرکز تولید مشترک فضای کاری استفاده می‌کند؛ ثبت سفارش با این مرکز فقط برای مدیر فضای کاری مجاز است.',
                );
            }

            $eligibleBomItemIds = $this->expandableBomItemIds(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $bomId,
            );

            $selectedAlternatives = $data['alternatives'] ?? [];
            if (! is_array($selectedAlternatives) || count($selectedAlternatives) > 100) {
                throw ValidationException::withMessages(['alternatives' => 'فهرست مواد جایگزین معتبر نیست.']);
            }

            $normalizedAlternatives = [];
            foreach ($selectedAlternatives as $itemId => $alternativeProductId) {
                $itemId = filter_var((string) $itemId, FILTER_VALIDATE_INT);
                $alternativeProductId = filter_var($alternativeProductId, FILTER_VALIDATE_INT);
                if ($itemId === false || $alternativeProductId === false
                    || ! in_array((int) $itemId, $eligibleBomItemIds, true)
                    || (int) $alternativeProductId < 1) {
                    throw ValidationException::withMessages(['alternatives' => 'هر جایگزین باید به یک ردیف معتبر از فرمول انتخاب‌شده مربوط باشد.']);
                }
                $normalizedAlternatives[(int) $itemId] = (int) $alternativeProductId;
            }
            ksort($normalizedAlternatives);

            $start = $data['planned_start_on'] ?? null;
            $finish = $data['planned_finish_on'] ?? null;
            if ($start && $finish && $finish < $start) {
                throw ValidationException::withMessages(['planned_finish_on' => 'تاریخ پایان برنامه‌ریزی‌شده قبل از شروع است.']);
            }

            $payloadHash = hash('sha256', json_encode([
                'product_id' => $productId, 'bom_id' => $bomId, 'warehouse_id' => $warehouseId,
                'work_center_id' => $centerId, 'planned_quantity' => $quantity,
                'planned_start_on' => $start, 'planned_finish_on' => $finish,
                'alternatives' => $normalizedAlternatives,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)->lockForUpdate()->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای سفارش تولید متفاوتی استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $number = 'MFG-'.strtoupper(substr(hash('sha256', $workspaceId.':'.$key), 0, 12));
            $orderId = (int) DB::table('manufacturing_production_orders')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId, 'product_id' => $productId, 'bom_id' => $bomId,
                'warehouse_id' => $warehouseId, 'work_center_id' => $centerId,
                'order_number' => $number, 'planned_quantity' => $quantity,
                'allowed_scrap_percent' => (string) $bom->allowed_scrap_percent,
                'produced_quantity' => '0.0000',
                'status' => 'planned', 'planned_start_on' => $start, 'planned_finish_on' => $finish,
                'idempotency_key' => $key, 'payload_hash' => $payloadHash,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'created_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $requirements = [];
            $this->expandRequirements((int) $tenant->getKey(), (int) $workspace->getKey(), $bomId, $quantity, $requirements, $normalizedAlternatives);
            if ($requirements === []) {
                throw ValidationException::withMessages(['bom_id' => 'فرمول انتخاب‌شده ماده اولیه قابل برنامه‌ریزی ندارد.']);
            }
            foreach ($requirements as $requirement) {
                $materialId = (int) DB::table('manufacturing_production_order_materials')->insertGetId([
                    'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                    'production_order_id' => $orderId, 'bom_item_id' => $requirement['bom_item_id'],
                    'product_id' => $requirement['product_id'], 'warehouse_id' => $warehouseId,
                    'supply_mode' => $requirement['supply_mode'],
                    'bom_level' => $requirement['bom_level'], 'required_quantity' => $requirement['required_quantity'],
                    'allowed_scrap_quantity' => $requirement['allowed_scrap_quantity'],
                    'reserved_quantity' => '0.0000', 'consumed_quantity' => '0.0000', 'scrap_quantity' => '0.0000',
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                if ($requirement['supply_mode'] === 'manufacture') {
                    $childBom = $this->activeBomForProduct(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $requirement['product_id'],
                    );
                    if (! $childBom) {
                        throw ValidationException::withMessages(['bom_id' => 'برای ساخت کالای نیمه‌ساخته، فرمول تأییدشده و معتبر لازم است.']);
                    }

                    $childKey = 'mfg-child-'.substr(hash('sha256', $key.':'.$materialId), 0, 48);
                    $childEligibleAlternativeIds = $this->expandableBomItemIds(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $childBom->id,
                    );
                    $childAlternatives = array_intersect_key(
                        $normalizedAlternatives,
                        array_fill_keys($childEligibleAlternativeIds, true),
                    );
                    $childOrderId = $this->createProductionOrder($workspaceId, $actor, [
                        'product_id' => (int) $requirement['product_id'],
                        'bom_id' => (int) $childBom->id,
                        'warehouse_id' => $warehouseId,
                        'planned_quantity' => $requirement['required_quantity'],
                        'planned_start_on' => $start,
                        'planned_finish_on' => $finish,
                        'alternatives' => $childAlternatives,
                        'idempotency_key' => $childKey,
                        'notes' => 'سفارش فرزند خودکار برای سفارش '.$number,
                    ]);

                    DB::table('manufacturing_production_order_materials')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('production_order_id', $orderId)
                        ->where('id', $materialId)
                        ->update(['child_production_order_id' => $childOrderId, 'updated_at' => now()]);
                    DB::table('manufacturing_production_orders')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $childOrderId)
                        ->whereNull('parent_production_order_id')
                        ->update(['parent_production_order_id' => $orderId, 'updated_at' => now()]);
                }
            }

            $bomOperations = DB::table('manufacturing_bom_operations as operations')
                ->join('manufacturing_work_centers as centers', function ($join): void {
                    $join->on('centers.id', '=', 'operations.work_center_id')
                        ->on('centers.tenant_id', '=', 'operations.tenant_id')
                        ->on('centers.workspace_id', '=', 'operations.workspace_id');
                })
                ->where('operations.tenant_id', $tenant->getKey())
                ->where('operations.workspace_id', $workspace->getKey())
                ->where('operations.bom_id', $bomId)
                ->where(function ($query) use ($branchId, $canUseWorkspaceWideCenters): void {
                    $query->where('centers.branch_id', $branchId);
                    if ($canUseWorkspaceWideCenters) {
                        $query->orWhereNull('centers.branch_id');
                    }
                })
                ->orderBy('operations.sequence')
                ->get('operations.*');

            foreach ($bomOperations as $operation) {
                DB::table('manufacturing_production_order_operations')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'production_order_id' => $orderId,
                    'bom_operation_id' => $operation->id,
                    'work_center_id' => $operation->work_center_id,
                    'work_station_id' => $operation->work_station_id,
                    'sequence' => $operation->sequence,
                    'name' => $operation->name,
                    'status' => 'planned',
                    'planned_minutes' => Decimal::multiply((string) $operation->standard_minutes, $quantity),
                    'actual_minutes' => '0.0000',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->recordOrderEvent($tenant, $workspace, $actor, $orderId, 'created', null, 'planned', $key, ['material_lines' => count($requirements)]);
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.created', $orderId, ['material_lines' => count($requirements)]);

            return $orderId;
        });
    }

    private function recordOrderEvent($tenant, Workspace $workspace, User $actor, int $orderId, string $event, ?string $from, ?string $to, string $key, array $metadata = []): void
    {
        $eventKey = 'mfg-'.substr(hash('sha256', $event.':'.$orderId.':'.$key), 0, 60);
        $payloadHash = hash('sha256', json_encode([$event, $from, $to, $metadata], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        DB::table('manufacturing_order_events')->insertOrIgnore([
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId, 'actor_user_id' => $actor->getKey(),
            'event_key' => $event, 'from_status' => $from, 'to_status' => $to,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'idempotency_key' => $eventKey, 'payload_hash' => $payloadHash,
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function hasRecordedOrderEvent($tenant, Workspace $workspace, int $orderId, string $event, string $key, array $metadata = []): bool
    {
        $eventKey = 'mfg-'.substr(hash('sha256', $event.':'.$orderId.':'.$key), 0, 60);
        $existing = DB::table('manufacturing_order_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->where('idempotency_key', $eventKey)
            ->first();

        if (! $existing) {
            return false;
        }

        $payloadHash = hash('sha256', json_encode([
            $event,
            $existing->from_status,
            $existing->to_status,
            $metadata,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'این شناسه قبلاً برای تغییر وضعیت متفاوتی در سفارش استفاده شده است.',
            ]);
        }

        return true;
    }

    private function assertManufacturedChildrenCompleted($tenant, Workspace $workspace, int $orderId): void
    {
        $materials = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->where('supply_mode', 'manufacture')
            ->get(['id', 'child_production_order_id']);

        foreach ($materials as $material) {
            $child = $material->child_production_order_id === null ? null : DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $material->child_production_order_id)
                ->first(['id', 'status']);

            if (! $child || $child->status !== 'completed') {
                throw ValidationException::withMessages([
                    'materials' => 'برای ادامه سفارش، ابتدا تمام سفارش‌های تولید کالای نیمه‌ساخته را تکمیل کنید.',
                ]);
            }
        }
    }

    public function reserveMaterials(int $workspaceId, int $orderId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $orderId, $actor, $data): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)->lockForUpdate()->first();
            if (! $order) {
                abort(404);
            }
            $this->assertBranchAccess(
                (int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(),
                (string) $membership->role, $order->branch_id !== null ? (int) $order->branch_id : null, true,
            );

            $materials = DB::table('manufacturing_production_order_materials')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)->orderBy('product_id')->lockForUpdate()->get();
            if ($materials->isEmpty()) {
                throw ValidationException::withMessages(['materials' => 'مواد موردنیاز سفارش تعریف نشده‌اند.']);
            }

            if ($this->hasRecordedOrderEvent($tenant, $workspace, $orderId, 'materials_reserved', $key, ['line_count' => $materials->count()])) {
                return;
            }

            if (! in_array($order->status, ['planned', 'reserved'], true)) {
                throw ValidationException::withMessages(['order' => 'این سفارش در وضعیت قابل رزرو نیست.']);
            }

            $this->assertManufacturedChildrenCompleted($tenant, $workspace, $orderId);

            foreach ($materials as $material) {
                $toReserve = Decimal::subtract(
                    (string) $material->required_quantity,
                    (string) $material->reserved_quantity,
                );
                if (Decimal::compare($toReserve, '0') <= 0) {
                    continue;
                }
                $hash = hash('sha256', json_encode([
                    'order_id' => $orderId, 'material_id' => (int) $material->id,
                    'product_id' => (int) $material->product_id, 'quantity' => $toReserve,
                ], JSON_THROW_ON_ERROR));
                $reservationKey = 'mfg-reserve-'.substr(hash('sha256', $key.':'.$material->id), 0, 48);
                $existing = DB::table('manufacturing_material_reservations')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('idempotency_key', $reservationKey)->lockForUpdate()->first();
                if ($existing) {
                    if (! hash_equals((string) $existing->payload_hash, $hash)) {
                        throw ValidationException::withMessages(['idempotency_key' => 'شناسه رزرو قبلاً برای مقدار دیگری استفاده شده است.']);
                    }

                    continue;
                }

                $this->operations->reserveManufacturingStock(
                    $workspaceId,
                    $actor,
                    (int) $material->product_id,
                    (int) $material->warehouse_id,
                    $toReserve,
                );

                DB::table('manufacturing_material_reservations')->insert([
                    'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                    'production_order_id' => $orderId, 'order_material_id' => $material->id,
                    'product_id' => $material->product_id, 'warehouse_id' => $material->warehouse_id,
                    'quantity' => $toReserve,
                    'consumed_quantity' => '0.0000',
                    'released_quantity' => '0.0000',
                    'allocation_history_complete' => true,
                    'status' => 'reserved',
                    'idempotency_key' => $reservationKey, 'payload_hash' => $hash,
                    'created_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('manufacturing_production_order_materials')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('id', $material->id)
                    ->update(['reserved_quantity' => Decimal::add((string) $material->reserved_quantity, $toReserve), 'updated_at' => now()]);
            }

            DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)->update(['status' => 'reserved', 'updated_at' => now()]);
            $this->recordOrderEvent($tenant, $workspace, $actor, $orderId, 'materials_reserved', $order->status, 'reserved', $key, ['line_count' => $materials->count()]);
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.reserved', $orderId, ['line_count' => $materials->count()]);
        });
    }

    private function cancelUnstartedManufacturedChildren(
        $tenant,
        Workspace $workspace,
        User $actor,
        int $parentOrderId,
        string $parentIdempotencyKey,
        int $depth = 1,
    ): void {
        if ($depth > 12) {
            throw ValidationException::withMessages([
                'order' => 'عمق زنجیره سفارش‌های فرزند برای لغو معتبر نیست.',
            ]);
        }

        $materials = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $parentOrderId)
            ->where('supply_mode', 'manufacture')
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'child_production_order_id']);

        foreach ($materials as $material) {
            if ($material->child_production_order_id === null) {
                throw ValidationException::withMessages([
                    'order' => 'ارتباط سفارش فرزند برای یکی از اقلام ساخت داخل ناقص است.',
                ]);
            }

            $child = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $material->child_production_order_id)
                ->lockForUpdate()
                ->first();

            if (! $child) {
                throw ValidationException::withMessages([
                    'order' => 'یکی از سفارش‌های تولید فرزند پیدا نشد؛ لغو سفارش والد متوقف شد.',
                ]);
            }

            if (in_array($child->status, ['completed', 'cancelled'], true)) {
                continue;
            }

            if (! in_array($child->status, ['planned', 'reserved'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'لغو سفارش والد مجاز نیست؛ یکی از سفارش‌های فرزند شروع شده یا در حال اجرا است. ابتدا وضعیت تولید فرزند را تعیین‌تکلیف کنید.',
                ]);
            }

            $this->cancelUnstartedManufacturedChildren(
                $tenant,
                $workspace,
                $actor,
                (int) $child->id,
                $parentIdempotencyKey,
                $depth + 1,
            );

            $this->releaseRemainingReservations($tenant, $workspace, $child, $actor);

            $childCancelKey = 'mfg-parent-cancel-'.substr(
                hash('sha256', $parentIdempotencyKey.':'.$parentOrderId.':'.$child->id),
                0,
                44,
            );

            DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $child->id)
                ->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->recordOrderEvent(
                $tenant,
                $workspace,
                $actor,
                (int) $child->id,
                'status_cancel',
                (string) $child->status,
                'cancelled',
                $childCancelKey,
                ['cancelled_by_parent_order_id' => $parentOrderId],
            );
            $this->audit(
                $tenant,
                $workspace,
                $actor,
                'manufacturing.production_order.status_changed',
                (int) $child->id,
                ['from' => $child->status, 'to' => 'cancelled'],
            );
        }
    }

    private function calculateWipBalance(int $tenantId, int $workspaceId, int $orderId): string
    {
        $entries = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('production_order_id', $orderId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['entry_type', 'amount']);

        $debitTotal = '0.0000';
        $creditTotal = '0.0000';

        foreach ($entries as $entry) {
            $amount = Decimal::add('0.0000', (string) $entry->amount);

            if ($entry->entry_type === 'debit') {
                $debitTotal = Decimal::add($debitTotal, $amount);
            } else {
                $creditTotal = Decimal::add($creditTotal, $amount);
            }
        }

        return Decimal::add($debitTotal, '-'.$creditTotal);
    }

    public function transitionOrder(int $workspaceId, int $orderId, User $actor, string $action, array $data = []): void
    {
        DB::transaction(function () use ($workspaceId, $orderId, $actor, $action, $data): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)->lockForUpdate()->first();
            if (! $order) {
                abort(404);
            }
            $this->assertBranchAccess(
                (int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(),
                (string) $membership->role, $order->branch_id !== null ? (int) $order->branch_id : null, true,
            );

            $transitions = [
                'start' => ['reserved', 'in_progress'],
                'pause' => ['in_progress', 'paused'],
                'resume' => ['paused', 'in_progress'],
                'complete' => ['in_progress', 'completed'],
                'cancel' => [['planned', 'reserved', 'in_progress', 'paused'], 'cancelled'],
            ];
            if (! isset($transitions[$action])) {
                throw ValidationException::withMessages(['action' => 'عملیات سفارش تولید معتبر نیست.']);
            }
            [$allowed, $next] = $transitions[$action];
            if ($this->hasRecordedOrderEvent($tenant, $workspace, $orderId, 'status_'.$action, $key)) {
                return;
            }
            if ($action === 'start') {
                $currentScheduleRevision = (int) ($order->schedule_revision ?? 0);
                if ($currentScheduleRevision > 0) {
                    $scheduleState = DB::table('manufacturing_production_order_schedule_revisions')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('production_order_id', $orderId)
                        ->where('revision_number', $currentScheduleRevision)
                        ->value('action');
                    if ($scheduleState === 'cleared') {
                        throw ValidationException::withMessages([
                            'schedule' => 'برنامه ظرفیت این سفارش آزاد شده است؛ پیش از شروع تولید باید عملیات دوباره زمان‌بندی شود.',
                        ]);
                    }
                }

                $this->assertManufacturedChildrenCompleted($tenant, $workspace, $orderId);
            }

            if ($action === 'cancel' && $order->parent_production_order_id !== null) {
                $parent = DB::table('manufacturing_production_orders')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $order->parent_production_order_id)
                    ->first(['status']);

                if ($parent && $parent->status !== 'cancelled') {
                    throw ValidationException::withMessages([
                        'order' => 'لغو سفارش فرزند باید از طریق سفارش والد انجام شود تا زنجیره تولید یکپارچه بماند.',
                    ]);
                }
            }

            if ($action === 'cancel') {
                $wipBalance = (string) ($this->calculateWipBalance((int) $tenant->getKey(), (int) $workspace->getKey(), $orderId) ?? '0.0000');
                if (Decimal::compare($wipBalance, '0') !== 0) {
                    throw ValidationException::withMessages(['wip' => 'سفارش دارای مانده WIP است؛ تا زمان ثبت خروجی یا سند اصلاح/برگشت مالی، لغو آن مجاز نیست.']);
                }
                $this->cancelUnstartedManufacturedChildren(
                    $tenant,
                    $workspace,
                    $actor,
                    $orderId,
                    $key,
                );
            }

            if (is_array($allowed) ? ! in_array($order->status, $allowed, true) : $order->status !== $allowed) {
                throw ValidationException::withMessages(['status' => 'تغییر وضعیت از حالت فعلی مجاز نیست.']);
            }

            if ($action === 'start') {
                $incomplete = DB::table('manufacturing_production_order_materials')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $orderId)
                    ->whereRaw('reserved_quantity < required_quantity')
                    ->exists();
                if ($incomplete) {
                    throw ValidationException::withMessages(['materials' => 'پیش از شروع باید همه مواد موردنیاز رزرو شوند.']);
                }
            }

            if ($action === 'complete') {
                if (Decimal::compare((string) $order->produced_quantity, (string) $order->planned_quantity) < 0) {
                    throw ValidationException::withMessages(['produced_quantity' => 'برای تکمیل سفارش باید مقدار محصول نهایی به میزان برنامه‌ریزی‌شده ثبت شود.']);
                }

                $materialRows = DB::table('manufacturing_production_order_materials')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $orderId)
                    ->lockForUpdate()
                    ->get([
                        'required_quantity',
                        'allowed_scrap_quantity',
                        'consumed_quantity',
                        'scrap_quantity',
                    ]);

                $unconsumedMaterials = false;
                foreach ($materialRows as $material) {
                    $baseRequired = Decimal::compare(
                        (string) $material->required_quantity,
                        (string) $material->allowed_scrap_quantity,
                    ) > 0
                        ? Decimal::subtract(
                            (string) $material->required_quantity,
                            (string) $material->allowed_scrap_quantity,
                        )
                        : '0.0000';
                    $usableConsumed = Decimal::compare(
                        (string) $material->consumed_quantity,
                        (string) $material->scrap_quantity,
                    ) >= 0
                        ? Decimal::subtract(
                            (string) $material->consumed_quantity,
                            (string) $material->scrap_quantity,
                        )
                        : '0.0000';

                    if (Decimal::compare($usableConsumed, $baseRequired) < 0) {
                        $unconsumedMaterials = true;
                        break;
                    }
                }

                if ($unconsumedMaterials) {
                    throw ValidationException::withMessages(['materials' => 'برای تکمیل سفارش، مصرف تمام مواد موردنیاز باید ثبت شده باشد.']);
                }

                $wipBalance = (string) ($this->calculateWipBalance((int) $tenant->getKey(), (int) $workspace->getKey(), $orderId) ?? '0.0000');
                if (Decimal::compare($wipBalance, '0') < 0) {
                    throw ValidationException::withMessages(['wip' => 'مانده منفی WIP قابل تسویه خودکار نیست؛ ابتدا مغایرت دفتر را بررسی کنید.']);
                }
                if (Decimal::compare($wipBalance, '0') > 0) {
                    if (! $this->permissions->allows($membership->role, 'finance.manage', (int) $workspace->getKey())) {
                        throw ValidationException::withMessages(['wip' => 'برای بستن مانده WIP به مجوز مالی و ثبت دلیل واریانس نیاز است.']);
                    }
                    $varianceReason = trim((string) ($data['wip_variance_reason'] ?? ''));
                    if ($varianceReason === '' || mb_strlen($varianceReason) < 3 || mb_strlen($varianceReason) > 255) {
                        throw ValidationException::withMessages(['wip_variance_reason' => 'برای تسویه مانده WIP، دلیل واریانس ۳ تا ۲۵۵ نویسه‌ای ثبت کنید.']);
                    }
                    $wipCurrency = DB::table('manufacturing_wip_entries')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('production_order_id', $orderId)
                        ->orderBy('id')
                        ->value('currency');
                    if (! $wipCurrency) {
                        throw ValidationException::withMessages(['wip' => 'ارز دفتر WIP برای تسویه قابل تشخیص نیست.']);
                    }
                    $varianceKey = 'mfg-wip-variance-'.substr(hash('sha256', $key), 0, 40);
                    $varianceHash = hash('sha256', json_encode([$orderId, $wipBalance, $varianceReason, $wipCurrency], JSON_THROW_ON_ERROR));
                    $wipEntryId = (int) DB::table('manufacturing_wip_entries')->insertGetId([
                        'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                        'production_order_id' => $orderId, 'entry_type' => 'credit',
                        'quantity' => '0.0000', 'unit_cost' => $wipBalance,
                        'amount' => $wipBalance, 'currency' => $wipCurrency,
                        'source_type' => 'wip_variance', 'source_id' => $orderId,
                        'idempotency_key' => $varianceKey, 'payload_hash' => $varianceHash,
                        'created_by' => $actor->getKey(), 'occurred_at' => now(),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $this->costingLedger->postWipEntry($workspace, $actor, $wipEntryId);
                    $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.wip_variance_closed', $orderId, [
                        'amount' => $wipBalance, 'currency' => $wipCurrency, 'reason' => $varianceReason,
                    ]);
                }

                $unfinishedOperations = DB::table('manufacturing_production_order_operations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $orderId)
                    ->where('status', '<>', 'completed')
                    ->exists();
                if ($unfinishedOperations) {
                    throw ValidationException::withMessages(['operations' => 'پیش از تکمیل سفارش، همه مراحل خط تولید باید تکمیل شوند.']);
                }
                $this->releaseRemainingReservations($tenant, $workspace, $order, $actor);
            }

            if ($action === 'cancel') {
                $this->releaseRemainingReservations($tenant, $workspace, $order, $actor);
            }

            $updates = ['status' => $next, 'updated_at' => now()];
            if ($action === 'start') {
                $updates['started_at'] = now();
            }
            if ($action === 'complete') {
                $updates['completed_at'] = now();
            }
            if ($action === 'cancel') {
                $updates['cancelled_at'] = now();
            }

            DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)->update($updates);

            $event = 'status_'.$action;
            $this->recordOrderEvent($tenant, $workspace, $actor, $orderId, $event, $order->status, $next, $key);
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.status_changed', $orderId, ['from' => $order->status, 'to' => $next]);
        });
    }

    private function releaseRemainingReservations($tenant, Workspace $workspace, object $order, User $actor): void
    {
        $materials = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $order->id)->lockForUpdate()->get();

        foreach ($materials as $material) {
            $remaining = (string) $material->reserved_quantity;
            if (Decimal::compare($remaining, '0') <= 0) {
                continue;
            }

            $reservationRows = DB::table('manufacturing_material_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $order->id)
                ->where('order_material_id', $material->id)
                ->lockForUpdate()
                ->get([
                    'id',
                    'quantity',
                    'consumed_quantity',
                    'released_quantity',
                    'allocation_history_complete',
                ]);

            $trackedHistory = $reservationRows->isNotEmpty()
                && $reservationRows->every(static fn (object $row): bool => (bool) $row->allocation_history_complete);
            $reservationAvailableTotal = '0.0000';

            if ($trackedHistory) {
                foreach ($reservationRows as $reservationRow) {
                    $available = Decimal::subtract(
                        Decimal::subtract((string) $reservationRow->quantity, (string) $reservationRow->consumed_quantity),
                        (string) $reservationRow->released_quantity,
                    );
                    if (Decimal::compare($available, '0') < 0) {
                        throw ValidationException::withMessages([
                            'reservation' => 'تاریخچه رزرو دارای مقدار مصرف یا آزادسازی ناسازگار است؛ آزادسازی خودکار متوقف شد.',
                        ]);
                    }
                    $reservationAvailableTotal = Decimal::add($reservationAvailableTotal, $available);
                }

                if (Decimal::compare($reservationAvailableTotal, $remaining) !== 0) {
                    throw ValidationException::withMessages([
                        'reservation' => 'جمع باقیمانده رزروهای منبع با مقدار رزروشده ردیف مواد برابر نیست.',
                    ]);
                }
            }

            $this->operations->releaseManufacturingStock(
                (int) $workspace->getKey(),
                $actor,
                (int) $material->product_id,
                (int) $material->warehouse_id,
                $remaining,
            );

            DB::table('manufacturing_production_order_materials')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $material->id)->update(['reserved_quantity' => '0.0000', 'updated_at' => now()]);

            if ($trackedHistory) {
                foreach ($reservationRows as $reservationRow) {
                    $available = Decimal::subtract(
                        Decimal::subtract((string) $reservationRow->quantity, (string) $reservationRow->consumed_quantity),
                        (string) $reservationRow->released_quantity,
                    );
                    if (Decimal::compare($available, '0') <= 0) {
                        continue;
                    }

                    DB::table('manufacturing_material_reservations')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $reservationRow->id)
                        ->update([
                            'released_quantity' => Decimal::add((string) $reservationRow->released_quantity, $available),
                            'status' => 'released',
                            'released_at' => now(),
                            'updated_at' => now(),
                        ]);
                }
            } else {
                // Older rows can still be released using the aggregate stock
                // reservation, but they never become eligible for reversal.
                DB::table('manufacturing_material_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $order->id)
                    ->where('order_material_id', $material->id)
                    ->where('status', 'reserved')
                    ->update([
                        'allocation_history_complete' => false,
                        'status' => 'released',
                        'released_at' => now(),
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    /**
     * Resolve a barcode or QR value only when it identifies a reserved stock
     * material on this exact production order.
     *
     * The returned product.id is the order-material row ID so the common scan
     * queue can safely deduplicate by the consumable line, not by a free SKU.
     */
    public function resolveOrderMaterialScan(
        int $workspaceId,
        int $orderId,
        User $actor,
        string $rawValue,
        ?string $format = null,
    ): array {
        return $this->resolveOrderScan($workspaceId, $orderId, $actor, $rawValue, $format, false);
    }

    public function resolveOrderOutputScan(
        int $workspaceId,
        int $orderId,
        User $actor,
        string $rawValue,
        ?string $format = null,
    ): array {
        return $this->resolveOrderScan($workspaceId, $orderId, $actor, $rawValue, $format, true);
    }

    private function resolveOrderScan(
        int $workspaceId,
        int $orderId,
        User $actor,
        string $rawValue,
        ?string $format,
        bool $outputOnly,
    ): array {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, false);
        $value = BarcodeValue::assertValid($rawValue, $format);

        if (str_starts_with(strtoupper($value), 'LENYA-PRODUCT:')) {
            $value = substr($value, strlen('LENYA-PRODUCT:'));
        } elseif (str_starts_with(strtoupper($value), 'LENYA-SKU:')) {
            $value = substr($value, strlen('LENYA-SKU:'));
        }

        // Match the shared operations resolver's trust boundary: invalid/private
        // GS1 AIs are rejected before any barcode/SKU lookup or response payload.
        $prepared = BarcodeValue::prepareGs1ResolverValue($value, $format);
        $value = $prepared['resolver_value'] ?? '';
        if ($value === '') {
            return ['status' => 'unknown'];
        }

        $canonicalFormat = BarcodeValue::canonicalFormat($format);
        $gs1 = ($prepared['is_gs1'] ?? false) === true
            ? BarcodeValue::parseGs1($value)
            : [];

        $lookupValues = [$value];
        $gtin = $gs1['01'] ?? $gs1['02'] ?? null;
        if (is_string($gtin) && preg_match('/^\\d{14}$/', $gtin) === 1) {
            $lookupValues[] = $gtin;
            if ($gtin[0] === '0') {
                $lookupValues[] = substr($gtin, 1);
            }
            if (str_starts_with($gtin, '00')) {
                $lookupValues[] = substr($gtin, 2);
            }
        }
        $lookupValues = array_values(array_unique(array_filter(
            $lookupValues,
            static fn (string $candidate): bool => $candidate !== '',
        )));
        $hasSupplementalGs1Metadata = BarcodeValue::hasSupplementalGs1Metadata($gs1);

        $order = DB::table('manufacturing_production_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderId)
            ->first(['id', 'status', 'branch_id', 'product_id', 'planned_quantity', 'produced_quantity']);

        if (! $order) {
            abort(404);
        }

        $this->assertBranchAccess(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $actor->getKey(),
            (string) $membership->role,
            $order->branch_id !== null ? (int) $order->branch_id : null,
        );

        if ($order->status !== 'in_progress') {
            return ['status' => 'inactive'];
        }

        $registeredBarcode = $hasSupplementalGs1Metadata
            ? null
            : DB::table('operations_product_barcodes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('value_hash', hash('sha256', $value))
                ->first(['product_id', 'status']);

        $matchedBy = 'barcode';
        if (! $registeredBarcode && count($lookupValues) > 1) {
            $candidateHashes = array_map(
                static fn (string $candidate): string => hash('sha256', $candidate),
                array_slice($lookupValues, 1),
            );
            $candidateBarcodes = DB::table('operations_product_barcodes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('value_hash', $candidateHashes)
                ->get(['product_id', 'status']);

            $candidateProductIds = $candidateBarcodes->pluck('product_id')->unique();
            if ($candidateProductIds->count() > 1) {
                return ['status' => 'ambiguous'];
            }

            $activeCandidate = $candidateBarcodes->first(
                static fn (object $candidate): bool => $candidate->status === 'active',
            );
            if ($activeCandidate) {
                $registeredBarcode = $activeCandidate;
                $matchedBy = 'gs1_gtin';
            } elseif ($candidateBarcodes->isNotEmpty()) {
                return ['status' => 'inactive'];
            }
        }

        if ($registeredBarcode && $registeredBarcode->status !== 'active') {
            return ['status' => 'inactive'];
        }

        $productId = $registeredBarcode ? (int) $registeredBarcode->product_id : null;
        if ($productId === null) {
            // Preserve legacy SKU fallback while matching all exact barcode
            // candidates. Compare bytes in PHP because MySQL may use a
            // case-insensitive text collation.
            $legacyMatches = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where(function ($query) use ($lookupValues, $value): void {
                    $query->whereIn('barcode', $lookupValues)
                        ->orWhere('sku', $value);
                })
                ->limit(4)
                ->get(['id', 'sku', 'barcode', 'status', 'type', 'track_inventory'])
                ->filter(fn (object $product): bool => (
                    in_array((string) ($product->barcode ?? ''), $lookupValues, true)
                    || (string) $product->sku === $value
                )
                && ! (
                    $hasSupplementalGs1Metadata
                    && (string) ($product->barcode ?? '') === $value
                ))
                ->values();

            if ($legacyMatches->count() > 1) {
                return ['status' => 'ambiguous'];
            }

            $legacyProduct = $legacyMatches->first();
            if (! $legacyProduct) {
                return ['status' => 'unknown'];
            }

            if (
                $legacyProduct->status !== 'active'
                || $legacyProduct->type !== 'product'
                || ! (bool) $legacyProduct->track_inventory
            ) {
                return ['status' => 'inactive'];
            }

            $productId = (int) $legacyProduct->id;
            if (count($lookupValues) > 1 && (string) ($legacyProduct->barcode ?? '') !== $value) {
                $matchedBy = 'gs1_gtin';
            }
        }

        $product = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->first(['id', 'name', 'sku', 'unit', 'barcode', 'status', 'type', 'track_inventory']);

        if (
            ! $product
            || $product->status !== 'active'
            || $product->type !== 'product'
            || ! (bool) $product->track_inventory
        ) {
            return ['status' => 'inactive'];
        }

        if ($outputOnly) {
            if ((int) $product->id !== (int) $order->product_id) {
                return ['status' => 'unknown'];
            }

            $remainingOutput = Decimal::subtract(
                (string) $order->planned_quantity,
                (string) $order->produced_quantity,
            );

            if (Decimal::compare($remainingOutput, '0.0000') > 0) {
                return [
                    'status' => 'matched',
                    'matched_by' => $matchedBy,
                    'product' => [
                        'id' => (int) $product->id,
                        'product_id' => (int) $product->id,
                        'name' => (string) $product->name,
                        'sku' => (string) $product->sku,
                        'type' => 'manufacturing_output',
                        'unit' => (string) $product->unit,
                        'barcode' => (string) ($product->barcode ?? $value),
                        'scanned_value' => $value,
                        'remaining_quantity' => $remainingOutput,
                        'format' => $canonicalFormat,
                        'gs1' => $gs1,
                    ],
                ];
            }

            return ['status' => 'inactive'];
        }

        $materialRows = DB::table('manufacturing_production_order_materials as materials')
            ->where('materials.tenant_id', $tenant->getKey())
            ->where('materials.workspace_id', $workspace->getKey())
            ->where('materials.production_order_id', $orderId)
            ->where('materials.product_id', $productId)
            ->orderBy('materials.bom_level')
            ->orderBy('materials.id')
            ->get([
                'materials.id',
                'materials.product_id',
                'materials.supply_mode',
                'materials.required_quantity',
                'materials.reserved_quantity',
                'materials.consumed_quantity',
            ]);

        if ($materialRows->isEmpty()) {
            return ['status' => 'unknown'];
        }

        $eligibleMaterials = $materialRows
            ->filter(fn (object $material): bool => $material->supply_mode === 'stock'
                && Decimal::compare((string) $material->reserved_quantity, '0.0000') > 0
                && Decimal::compare(
                    Decimal::subtract(
                        (string) $material->required_quantity,
                        (string) $material->consumed_quantity,
                    ),
                    '0.0000',
                ) > 0
            )
            ->values();

        if ($eligibleMaterials->count() > 1) {
            return ['status' => 'ambiguous'];
        }

        if ($eligibleMaterials->isEmpty()) {
            return ['status' => 'inactive'];
        }

        $material = $eligibleMaterials->first();
        $remainingAllowance = Decimal::subtract(
            (string) $material->required_quantity,
            (string) $material->consumed_quantity,
        );
        $remainingReserved = (string) $material->reserved_quantity;
        $remaining = Decimal::compare($remainingAllowance, $remainingReserved) < 0
            ? $remainingAllowance
            : $remainingReserved;

        if (Decimal::compare($remaining, '0.0000') <= 0) {
            return ['status' => 'inactive'];
        }

        return [
            'status' => 'matched',
            'matched_by' => $matchedBy,
            'product' => [
                'id' => (int) $material->id,
                'material_id' => (int) $material->id,
                'product_id' => (int) $product->id,
                'name' => (string) $product->name,
                'sku' => (string) $product->sku,
                'type' => 'manufacturing_material',
                'unit' => (string) $product->unit,
                'barcode' => (string) ($product->barcode ?? $value),
                'scanned_value' => $value,
                'remaining_quantity' => $remaining,
                'format' => $canonicalFormat,
                'gs1' => $gs1,
            ],
        ];
    }

    public function consumeMaterial(int $workspaceId, int $orderId, int $materialId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $orderId, $materialId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $quantity = $this->positiveQuantity($data['quantity'] ?? null);
            $scrap = $this->nonNegativeQuantity($data['scrap_quantity'] ?? '0', 'scrap_quantity');

            if (Decimal::compare($scrap, $quantity) > 0) {
                throw ValidationException::withMessages(['scrap_quantity' => 'ضایعات باید بین صفر و مقدار مصرف باشد.']);
            }

            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)->lockForUpdate()->first();
            $material = DB::table('manufacturing_production_order_materials')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)->where('id', $materialId)->lockForUpdate()->first();

            if (! $order || ! $material) {
                throw ValidationException::withMessages(['order' => 'سفارش یا ردیف ماده اولیه یافت نشد.']);
            }
            $this->assertBranchAccess(
                (int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(),
                (string) $membership->role, $order->branch_id !== null ? (int) $order->branch_id : null, true,
            );

            $existing = DB::table('manufacturing_material_issues')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)->first();
            $payloadHash = hash('sha256', json_encode([$orderId, $materialId, $quantity, $scrap], JSON_THROW_ON_ERROR));
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای مصرف مواد متفاوتی استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($order->status !== 'in_progress') {
                throw ValidationException::withMessages(['order' => 'مصرف مواد فقط برای سفارش در حال اجرا مجاز است.']);
            }

            $remainingRequired = Decimal::compare(
                (string) $material->required_quantity,
                (string) $material->consumed_quantity,
            ) > 0
                ? Decimal::subtract(
                    (string) $material->required_quantity,
                    (string) $material->consumed_quantity,
                )
                : '0.0000';

            if (Decimal::compare($quantity, $remainingRequired) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'مصرف تجمعی این ماده نمی‌تواند از مقدار مصوب فرمول، با احتساب ضایعات مجاز، بیشتر شود.',
                ]);
            }

            $nextScrap = Decimal::add((string) $material->scrap_quantity, $scrap);
            if (Decimal::compare($nextScrap, (string) $material->allowed_scrap_quantity) > 0) {
                throw ValidationException::withMessages(['scrap_quantity' => 'ضایعات ثبت‌شده از حد مجاز مصوب این ماده در فرمول بیشتر است.']);
            }

            $remainingReserved = (string) $material->reserved_quantity;
            if (Decimal::compare($remainingReserved, $quantity) < 0) {
                throw ValidationException::withMessages(['quantity' => 'مصرف نمی‌تواند از مقدار رزروشده باقی‌مانده بیشتر باشد.']);
            }

            $reservationRows = DB::table('manufacturing_material_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->where('order_material_id', $materialId)
                ->where('status', 'reserved')
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get([
                    'id',
                    'quantity',
                    'consumed_quantity',
                    'released_quantity',
                    'allocation_history_complete',
                ]);

            $allocationHistoryComplete = $reservationRows->isNotEmpty();
            $trackedReservationAvailable = '0.0000';
            foreach ($reservationRows as $reservationRow) {
                if (! $reservationRow->allocation_history_complete) {
                    $allocationHistoryComplete = false;
                    break;
                }

                $reservationAvailable = Decimal::subtract(
                    Decimal::subtract((string) $reservationRow->quantity, (string) $reservationRow->consumed_quantity),
                    (string) $reservationRow->released_quantity,
                );
                if (Decimal::compare($reservationAvailable, '0') > 0) {
                    $trackedReservationAvailable = Decimal::add($trackedReservationAvailable, $reservationAvailable);
                }
            }

            if (Decimal::compare($trackedReservationAvailable, $remainingReserved) !== 0) {
                $allocationHistoryComplete = false;
            }

            $allocationPlan = [];
            if ($allocationHistoryComplete) {
                $remainingToAllocate = $quantity;
                $remainingScrapToAllocate = $scrap;

                foreach ($reservationRows as $reservationRow) {
                    if (Decimal::compare($remainingToAllocate, '0') <= 0) {
                        break;
                    }

                    $reservationAvailable = Decimal::subtract(
                        Decimal::subtract((string) $reservationRow->quantity, (string) $reservationRow->consumed_quantity),
                        (string) $reservationRow->released_quantity,
                    );
                    if (Decimal::compare($reservationAvailable, '0') <= 0) {
                        continue;
                    }

                    $allocatedQuantity = Decimal::compare($reservationAvailable, $remainingToAllocate) < 0
                        ? $reservationAvailable
                        : $remainingToAllocate;
                    $allocatedScrap = Decimal::compare($allocatedQuantity, $remainingToAllocate) === 0
                        ? $remainingScrapToAllocate
                        : Decimal::divide(Decimal::multiply($scrap, $allocatedQuantity), $quantity);

                    if (Decimal::compare($allocatedScrap, $remainingScrapToAllocate) > 0) {
                        $allocatedScrap = $remainingScrapToAllocate;
                    }
                    if (Decimal::compare($allocatedScrap, $allocatedQuantity) > 0) {
                        throw ValidationException::withMessages([
                            'scrap_quantity' => 'تخصیص ضایعات بین رزروها قابل تطبیق نیست.',
                        ]);
                    }

                    $allocationPlan[] = [
                        'reservation_id' => (int) $reservationRow->id,
                        'quantity' => $allocatedQuantity,
                        'scrap_quantity' => $allocatedScrap,
                    ];
                    $remainingToAllocate = Decimal::subtract($remainingToAllocate, $allocatedQuantity);
                    $remainingScrapToAllocate = Decimal::subtract($remainingScrapToAllocate, $allocatedScrap);
                }

                if (Decimal::compare($remainingToAllocate, '0') !== 0
                    || Decimal::compare($remainingScrapToAllocate, '0') !== 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'تخصیص دقیق مصرف به رزروهای قفل‌شده کامل نشد؛ عملیات تولید متوقف شد.',
                    ]);
                }
            }

            $balance = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $material->warehouse_id)->where('product_id', $material->product_id)
                ->lockForUpdate()->first();
            if (! $balance
                || Decimal::compare((string) $balance->quantity, $quantity) < 0
                || Decimal::compare((string) $balance->reserved_quantity, $quantity) < 0) {
                throw ValidationException::withMessages(['quantity' => 'موجودی فیزیکی یا رزروشده برای مصرف کافی نیست.']);
            }

            $movementKey = 'mfg-issue-'.substr(hash('sha256', $key), 0, 48);
            $movementId = $this->operations->consumeManufacturingStock(
                $workspaceId,
                $actor,
                (int) $material->product_id,
                (int) $material->warehouse_id,
                $quantity,
                $movementKey,
                $orderId,
                'مصرف مواد سفارش تولید '.$order->order_number,
            );

            $movement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $movementId)->first(['unit_cost', 'total_cost', 'valuation_currency']);
            if (! $movement || $movement->unit_cost === null || $movement->total_cost === null || $movement->valuation_currency === null) {
                throw ValidationException::withMessages(['quantity' => 'بهای مصرف مواد قابل تعیین نیست؛ عملیات تولید متوقف شد.']);
            }

            $issueId = (int) DB::table('manufacturing_material_issues')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'production_order_id' => $orderId, 'order_material_id' => $materialId,
                'product_id' => $material->product_id, 'warehouse_id' => $material->warehouse_id,
                'quantity' => $quantity,
                'scrap_quantity' => $scrap,
                'allocation_history_complete' => $allocationHistoryComplete,
                'inventory_movement_id' => $movementId,
                'idempotency_key' => $key, 'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            if ($allocationHistoryComplete) {
                foreach ($allocationPlan as $allocation) {
                    $reservationRow = $reservationRows->firstWhere('id', $allocation['reservation_id']);
                    if (! $reservationRow) {
                        throw ValidationException::withMessages([
                            'reservation' => 'ردیف رزرو برای ثبت تاریخچه مصرف پیدا نشد.',
                        ]);
                    }

                    $nextConsumedQuantity = Decimal::add(
                        (string) $reservationRow->consumed_quantity,
                        (string) $allocation['quantity'],
                    );
                    $remainingReservation = Decimal::subtract(
                        Decimal::subtract((string) $reservationRow->quantity, $nextConsumedQuantity),
                        (string) $reservationRow->released_quantity,
                    );

                    DB::table('manufacturing_material_issue_reservation_allocations')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'material_issue_id' => $issueId,
                        'reservation_id' => $reservationRow->id,
                        'quantity' => $allocation['quantity'],
                        'scrap_quantity' => $allocation['scrap_quantity'],
                        'created_by' => $actor->getKey(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('manufacturing_material_reservations')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $reservationRow->id)
                        ->update([
                            'consumed_quantity' => $nextConsumedQuantity,
                            'status' => Decimal::compare($remainingReservation, '0') === 0 ? 'consumed' : 'reserved',
                            'consumed_at' => Decimal::compare($remainingReservation, '0') === 0 ? now() : null,
                            'updated_at' => now(),
                        ]);
                }
            } else {
                // Older reservation rows predate per-issue allocation history.
                // Keep aggregate consumption working, but permanently disqualify
                // those rows from claiming source-level reversal support.
                DB::table('manufacturing_material_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $orderId)
                    ->where('order_material_id', $materialId)
                    ->where('status', 'reserved')
                    ->update(['allocation_history_complete' => false, 'updated_at' => now()]);
            }

            $wipKey = 'mfg-wip-issue-'.substr(hash('sha256', $key), 0, 40);
            $wipPayloadHash = hash('sha256', json_encode([$orderId, $issueId, $quantity, $movement->total_cost, $movement->valuation_currency], JSON_THROW_ON_ERROR));
            $wipEntryId = (int) DB::table('manufacturing_wip_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'production_order_id' => $orderId, 'entry_type' => 'debit',
                'quantity' => $quantity, 'unit_cost' => $movement->unit_cost,
                'amount' => $movement->total_cost, 'currency' => $movement->valuation_currency,
                'source_type' => 'material_issue', 'source_id' => $issueId,
                'idempotency_key' => $wipKey, 'payload_hash' => $wipPayloadHash,
                'created_by' => $actor->getKey(), 'occurred_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->costingLedger->postWipEntry($workspace, $actor, $wipEntryId);

            DB::table('manufacturing_production_order_materials')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $materialId)->update([
                    'reserved_quantity' => Decimal::subtract($remainingReserved, $quantity),
                    'consumed_quantity' => Decimal::add((string) $material->consumed_quantity, $quantity),
                    'scrap_quantity' => Decimal::add((string) $material->scrap_quantity, $scrap),
                    'updated_at' => now(),
                ]);

            if (! $allocationHistoryComplete
                && Decimal::compare(Decimal::subtract($remainingReserved, $quantity), '0') === 0) {
                DB::table('manufacturing_material_reservations')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $orderId)->where('order_material_id', $materialId)
                    ->where('status', 'reserved')
                    ->update(['status' => 'consumed', 'consumed_at' => now(), 'updated_at' => now()]);
            }

            $this->recordOrderEvent($tenant, $workspace, $actor, $orderId, 'material_consumed', $order->status, $order->status, $key, ['issue_id' => $issueId, 'product_id' => (int) $material->product_id]);
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.material_consumed', $orderId, ['product_id' => (int) $material->product_id]);

            return $issueId;
        });
    }

    public function recordOutput(int $workspaceId, int $orderId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $orderId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $quantity = $this->positiveQuantity($data['quantity'] ?? null);
            $scrap = $this->nonNegativeQuantity($data['scrap_quantity'] ?? '0', 'scrap_quantity');
            $traceability = $data['traceability'] ?? [];
            if (! is_array($traceability) || count($traceability) > 100) {
                throw ValidationException::withMessages([
                    'traceability' => 'برای هر رسید تولید حداکثر ۱۰۰ شناسه ردیابی مجاز است.',
                ]);
            }
            if (Decimal::compare($scrap, '0') < 0) {
                throw ValidationException::withMessages(['scrap_quantity' => 'مقدار ضایعات نمی‌تواند منفی باشد.']);
            }

            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)->lockForUpdate()->first();
            if (! $order) {
                abort(404);
            }
            $this->assertBranchAccess(
                (int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(),
                (string) $membership->role, $order->branch_id !== null ? (int) $order->branch_id : null, true,
            );
            $hash = hash('sha256', json_encode(
                [$orderId, $quantity, $scrap, $traceability],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
            ));
            $existing = DB::table('manufacturing_production_outputs')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای رسید تولید دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($order->status !== 'in_progress') {
                throw ValidationException::withMessages(['order' => 'ثبت محصول فقط برای سفارش در حال اجرا مجاز است.']);
            }

            $nextProduced = Decimal::add((string) $order->produced_quantity, $quantity);
            $maxAllowed = (string) $order->planned_quantity;
            if (Decimal::compare($nextProduced, $maxAllowed) > 0) {
                throw ValidationException::withMessages(['quantity' => 'مقدار تولید از حد مجاز سفارش بیشتر است.']);
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $order->warehouse_id)->where('status', 'active')->first();
            if (! $warehouse) {
                throw ValidationException::withMessages(['warehouse_id' => 'انبار رسید محصول فعال نیست.']);
            }

            $remainingPlanned = Decimal::subtract((string) $order->planned_quantity, (string) $order->produced_quantity);
            $wipBalance = $this->calculateWipBalance((int) $tenant->getKey(), (int) $workspace->getKey(), $orderId);
            $wipBalance = (string) ($wipBalance ?? '0.0000');
            if (Decimal::compare($wipBalance, '0') <= 0 || Decimal::compare($remainingPlanned, '0') <= 0) {
                throw ValidationException::withMessages(['quantity' => 'برای رسید محصول، مانده بهای واقعی و مثبت در حساب WIP لازم است.']);
            }

            $wipCurrency = DB::table('manufacturing_wip_entries')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->orderBy('id')->value('currency');
            $organizationCurrency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->value('currency'));
            if (! $wipCurrency || strtoupper($wipCurrency) !== $organizationCurrency) {
                throw ValidationException::withMessages(['currency' => 'ارز حساب WIP با ارز عملیاتی Workspace سازگار نیست.']);
            }

            // Allocate the pre-output WIP balance across the remaining planned good units.
            $allocatedWip = Decimal::divide(Decimal::multiply($wipBalance, $quantity), $remainingPlanned);
            if (Decimal::compare($allocatedWip, $wipBalance) > 0) {
                $allocatedWip = $wipBalance;
            }
            $outputUnitCost = Decimal::divide($allocatedWip, $quantity);
            if (Decimal::compare($outputUnitCost, '0') <= 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'بهای واحد خروجی پس از دقت چهار رقم اعشار قابل ثبت نیست؛ برای حفظ ارزش واقعی WIP، مقدار خروجی را کاهش دهید.',
                ]);
            }

            $movementKey = 'mfg-output-'.substr(hash('sha256', $key), 0, 48);
            $movementId = $this->operations->receiveManufacturingStock(
                $workspaceId,
                $actor,
                (int) $order->product_id,
                (int) $order->warehouse_id,
                $quantity,
                $outputUnitCost,
                $organizationCurrency,
                $movementKey,
                $orderId,
                'رسید محصول سفارش '.$order->order_number,
                $traceability,
            );

            $movement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $movementId)
                ->first(['unit_cost', 'total_cost', 'valuation_currency']);

            if (! $movement
                || $movement->unit_cost === null
                || $movement->total_cost === null
                || $movement->valuation_currency === null
                || strtoupper((string) $movement->valuation_currency) !== $organizationCurrency) {
                throw ValidationException::withMessages([
                    'quantity' => 'ارزش قطعی رسید موجودی برای تطبیق حساب WIP در دسترس نیست.',
                ]);
            }

            $capitalizedWip = (string) $movement->total_cost;
            if (Decimal::compare($capitalizedWip, '0') <= 0
                || Decimal::compare($capitalizedWip, $wipBalance) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'بهای رسید خروجی با مانده واقعی WIP سازگار نیست؛ ثبت تولید متوقف شد.',
                ]);
            }

            $outputId = (int) DB::table('manufacturing_production_outputs')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'production_order_id' => $orderId, 'product_id' => $order->product_id,
                'warehouse_id' => $order->warehouse_id, 'quantity' => $quantity, 'scrap_quantity' => $scrap,
                'inventory_movement_id' => $movementId, 'idempotency_key' => $key,
                'payload_hash' => $hash, 'created_by' => $actor->getKey(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $wipCreditKey = 'mfg-wip-output-'.substr(hash('sha256', $key), 0, 38);
            $wipCreditHash = hash('sha256', json_encode([$orderId, $outputId, $quantity, $capitalizedWip, $organizationCurrency], JSON_THROW_ON_ERROR));
            $wipEntryId = (int) DB::table('manufacturing_wip_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'production_order_id' => $orderId, 'entry_type' => 'credit',
                'quantity' => $quantity, 'unit_cost' => (string) $movement->unit_cost,
                'amount' => $capitalizedWip, 'currency' => $organizationCurrency,
                'source_type' => 'production_output', 'source_id' => $outputId,
                'idempotency_key' => $wipCreditKey, 'payload_hash' => $wipCreditHash,
                'created_by' => $actor->getKey(), 'occurred_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->costingLedger->postWipEntry($workspace, $actor, $wipEntryId);
            DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)->update(['produced_quantity' => $nextProduced, 'updated_at' => now()]);

            $this->recordOrderEvent($tenant, $workspace, $actor, $orderId, 'output_recorded', $order->status, $order->status, $key, ['output_id' => $outputId]);
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.output_recorded', $orderId, ['output_id' => $outputId]);

            return $outputId;
        });
    }

    public function updateOperationStatus(int $workspaceId, int $orderId, int $operationId, User $actor, string $action, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $orderId, $operationId, $actor, $action, $data): void {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();
            $operation = DB::table('manufacturing_production_order_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->where('id', $operationId)
                ->lockForUpdate()
                ->first();

            if (! $order || ! $operation) {
                throw ValidationException::withMessages(['operation' => 'سفارش یا مرحله تولید یافت نشد.']);
            }
            $this->assertBranchAccess(
                (int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(),
                (string) $membership->role, $order->branch_id !== null ? (int) $order->branch_id : null, true,
            );

            if ($this->hasRecordedOrderEvent(
                $tenant,
                $workspace,
                $orderId,
                'operation_'.$action,
                $key,
                ['operation_id' => $operationId],
            )) {
                return;
            }

            if ($order->status !== 'in_progress') {
                throw ValidationException::withMessages(['operation' => 'مرحله انتخاب‌شده متعلق به سفارش در حال اجرا نیست.']);
            }

            $transitions = [
                'start' => ['planned', 'in_progress'],
                'complete' => ['in_progress', 'completed'],
            ];
            if (! isset($transitions[$action]) || $operation->status !== $transitions[$action][0]) {
                throw ValidationException::withMessages(['status' => 'تغییر وضعیت مرحله تولید مجاز نیست.']);
            }

            $updates = [
                'status' => $transitions[$action][1],
                'updated_at' => now(),
            ];
            if ($action === 'start') {
                $updates['started_at'] = now();
            } else {
                $updates['completed_at'] = now();
            }

            DB::table('manufacturing_production_order_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $operationId)
                ->update($updates);

            $this->recordOrderEvent($tenant, $workspace, $actor, $orderId, 'operation_'.$action, $operation->status, $updates['status'], $key, ['operation_id' => $operationId]);
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.operation_status_changed', $orderId, ['operation_id' => $operationId, 'to' => $updates['status']]);
        });
    }

    public function recordOperationTime(int $workspaceId, int $orderId, int $operationId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $orderId, $operationId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();
            $operation = DB::table('manufacturing_production_order_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->where('id', $operationId)
                ->lockForUpdate()
                ->first();

            if (! $order || ! $operation) {
                throw ValidationException::withMessages(['operation_id' => 'سفارش یا مرحله تولید یافت نشد.']);
            }
            $this->assertBranchAccess(
                (int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(),
                (string) $membership->role, $order->branch_id !== null ? (int) $order->branch_id : null, true,
            );
            if (! in_array($operation->status, ['in_progress', 'completed'], true)) {
                throw ValidationException::withMessages(['operation_id' => 'برای این مرحله، ثبت زمان مجاز نیست.']);
            }

            $operatorId = isset($data['operator_user_id']) ? (int) $data['operator_user_id'] : (int) $actor->getKey();
            // Lock the operator's workspace membership so concurrent requests
            // for different orders cannot record overlapping time for this user.
            $operatorMembership = DB::table('workspace_user as workspace_members')
                ->join('tenant_user as tenant_members', function ($join): void {
                    $join->on('tenant_members.tenant_id', '=', 'workspace_members.tenant_id')
                        ->on('tenant_members.user_id', '=', 'workspace_members.user_id');
                })
                ->where('workspace_members.tenant_id', $tenant->getKey())
                ->where('workspace_members.workspace_id', $workspace->getKey())
                ->where('workspace_members.user_id', $operatorId)
                ->where('workspace_members.status', 'active')
                ->lockForUpdate()
                ->first(['workspace_members.user_id']);

            if (! $operatorMembership) {
                throw ValidationException::withMessages(['operator_user_id' => 'اپراتور باید عضو فعال همین فضای کاری باشد.']);
            }
            if ($order->branch_id !== null && ! DB::table('branch_memberships as memberships')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'memberships.branch_id')
                        ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                        ->on('branches.workspace_id', '=', 'memberships.workspace_id');
                })
                ->where('memberships.tenant_id', $tenant->getKey())
                ->where('memberships.workspace_id', $workspace->getKey())
                ->where('memberships.branch_id', $order->branch_id)
                ->where('memberships.user_id', $operatorId)
                ->where('memberships.status', 'active')
                ->where('branches.status', 'active')
                ->whereIn('memberships.role', ['branch_manager', 'supervisor', 'employee', 'operator'])
                ->exists()) {
                throw ValidationException::withMessages([
                    'operator_user_id' => 'اپراتور باید عضو فعال و مجاز همان شعبه سفارش تولید باشد.',
                ]);
            }

            try {
                $storageTimezone = new \DateTimeZone((string) config('app.timezone', 'UTC'));
                $startedAt = (new \DateTimeImmutable((string) $data['started_at'], $storageTimezone))
                    ->setTimezone($storageTimezone);
                $endedAt = (new \DateTimeImmutable((string) $data['ended_at'], $storageTimezone))
                    ->setTimezone($storageTimezone);
            } catch (\Exception) {
                throw ValidationException::withMessages(['started_at' => 'زمان شروع یا پایان معتبر نیست.']);
            }

            $seconds = $endedAt->getTimestamp() - $startedAt->getTimestamp();
            if ($seconds < 1 || $seconds > 86400) {
                throw ValidationException::withMessages(['ended_at' => 'بازه ثبت‌شده باید بین یک ثانیه و ۲۴ ساعت باشد.']);
            }

            $scaledMinutes = intdiv($seconds * 10000, 60);
            $minutes = intdiv($scaledMinutes, 10000).'.'.str_pad((string) ($scaledMinutes % 10000), 4, '0', STR_PAD_LEFT);
            $note = isset($data['note']) ? trim((string) $data['note']) : null;

            $hash = hash('sha256', json_encode([
                'order_id' => $orderId,
                'operation_id' => $operationId,
                'operator_user_id' => $operatorId,
                'started_at' => $startedAt->format(DATE_ATOM),
                'ended_at' => $endedAt->format(DATE_ATOM),
                'minutes' => $minutes,
                'note' => $note,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('manufacturing_operation_time_logs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای ثبت زمان دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $overlappingTime = DB::table('manufacturing_operation_time_logs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('operator_user_id', $operatorId)
                ->where('started_at', '<', $endedAt->format('Y-m-d H:i:s'))
                ->where(function ($query) use ($startedAt): void {
                    $query->whereNull('ended_at')
                        ->orWhere('ended_at', '>', $startedAt->format('Y-m-d H:i:s'));
                })
                ->lockForUpdate()
                ->first(['id']);

            if ($overlappingTime !== null) {
                throw ValidationException::withMessages([
                    'started_at' => 'بازه زمانی اپراتور با ثبت زمان دیگری هم‌پوشانی دارد.',
                ]);
            }

            $id = (int) DB::table('manufacturing_operation_time_logs')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'operation_id' => $operationId,
                'operator_user_id' => $operatorId,
                'started_at' => $startedAt->format('Y-m-d H:i:s'),
                'ended_at' => $endedAt->format('Y-m-d H:i:s'),
                'minutes' => $minutes,
                'note' => $note,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('manufacturing_production_order_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $operationId)
                ->update([
                    'actual_minutes' => Decimal::add((string) $operation->actual_minutes, $minutes),
                    'updated_at' => now(),
                ]);

            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.time_recorded', $orderId, ['operation_id' => $operationId, 'operator_user_id' => $operatorId]);

            return $id;
        });
    }

    /**
     * Reverse a source-backed WIP capitalization. Supported source corrections
     * are finished-good receipts (with a matching stock issue) and posted direct
     * costs. Material-issue reversal stays blocked until reservation/scrap
     * allocations can be reversed at their original source granularity.
     */
    public function reverseWipEntry(int $workspaceId, int $orderId, int $wipEntryId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $orderId, $wipEntryId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $reason = trim((string) ($data['reason'] ?? ''));

            if (mb_strlen($reason) < 10 || mb_strlen($reason) > 255) {
                throw ValidationException::withMessages([
                    'reason' => 'علت برگشت باید حداقل ۱۰ و حداکثر ۲۵۵ نویسه باشد.',
                ]);
            }

            if (! $this->permissions->allows($membership->role, 'finance.manage', (int) $workspace->getKey())) {
                throw new AuthorizationException('برای برگشت WIP مجوز مدیریت مالی لازم است.');
            }

            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                abort(404);
            }

            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) $membership->role,
                $order->branch_id === null ? null : (int) $order->branch_id,
                true,
            );

            if (! in_array($order->status, ['in_progress', 'paused'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'برگشت WIP فقط پیش از تکمیل یا لغو سفارش تولید مجاز است.',
                ]);
            }

            $original = DB::table('manufacturing_wip_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->where('id', $wipEntryId)
                ->lockForUpdate()
                ->first();

            if (! $original) {
                abort(404);
            }

            if (! in_array($original->source_type, ['production_output', 'material_issue', 'direct_cost'], true)
                || ($original->source_type === 'production_output' && $original->entry_type !== 'credit')
                || ($original->source_type === 'material_issue' && $original->entry_type !== 'debit')
                || ($original->source_type === 'direct_cost' && $original->entry_type !== 'debit')) {
                throw ValidationException::withMessages([
                    'wip' => 'این منبع هنوز برگشت ایمن و کامل ندارد؛ منبع اصلی و دفترکل بدون تغییر باقی ماند.',
                ]);
            }

            $originalLink = DB::table('manufacturing_cost_ledger_links')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('wip_entry_id', $wipEntryId)
                ->where('source_type', 'wip_entry')
                ->lockForUpdate()
                ->first();

            if (! $originalLink
                || Decimal::compare((string) $originalLink->amount, (string) $original->amount) !== 0
                || strtoupper((string) $originalLink->currency) !== strtoupper((string) $original->currency)) {
                throw ValidationException::withMessages([
                    'wip' => 'سند منبع هنوز پیوند قطعی و منطبق با دفترکل ندارد؛ برگشت خودکار مجاز نیست.',
                ]);
            }

            $quantity = '0.0000';
            $reversalAmount = '0.0000';
            $unitCost = '0.0000';
            $sourceId = (int) $original->source_id;
            $originalMovementId = null;
            $reversalMovementId = null;
            $scrapQuantity = '0.0000';
            $materialIssue = null;
            $issueAllocations = collect();

            if ($original->source_type === 'production_output') {
                $output = DB::table('manufacturing_production_outputs')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $sourceId)
                    ->where('production_order_id', $orderId)
                    ->lockForUpdate()
                    ->first();

                $movement = $output
                    ? DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $output->inventory_movement_id)
                        ->first()
                    : null;

                if (! $output || ! $movement
                    || (int) $output->created_by !== (int) $original->created_by
                    || (int) $movement->created_by !== (int) $original->created_by
                    || $movement->type !== 'manufacturing_output'
                    || $movement->unit_cost === null
                    || $movement->total_cost === null
                    || $movement->valuation_currency === null
                    || Decimal::compare((string) $original->quantity, (string) $output->quantity) !== 0
                    || Decimal::compare((string) $original->unit_cost, (string) $movement->unit_cost) !== 0
                    || Decimal::compare((string) $original->amount, (string) $movement->total_cost) !== 0
                    || strtoupper((string) $original->currency) !== strtoupper((string) $movement->valuation_currency)) {
                    throw ValidationException::withMessages([
                        'wip' => 'رسید محصول و ردیف WIP اصلی قابل تطبیق نیستند.',
                    ]);
                }

                $quantity = trim((string) ($data['quantity'] ?? ''));
                if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $quantity)
                    || Decimal::compare($quantity, '0') <= 0) {
                    throw ValidationException::withMessages(['quantity' => 'مقدار برگشت خروجی باید مثبت و معتبر باشد.']);
                }

                $unitCost = (string) $movement->unit_cost;
                $reversalAmount = Decimal::multiply($quantity, $unitCost);
                $originalMovementId = (int) $movement->id;
            } elseif ($original->source_type === 'material_issue') {
                $materialIssue = DB::table('manufacturing_material_issues')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $sourceId)
                    ->where('production_order_id', $orderId)
                    ->lockForUpdate()
                    ->first();

                $movement = $materialIssue
                    ? DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $materialIssue->inventory_movement_id)
                        ->where('type', 'manufacturing_consumption')
                        ->where('reference_type', 'manufacturing_order')
                        ->where('reference_id', $orderId)
                        ->lockForUpdate()
                        ->first()
                    : null;

                if (! $materialIssue || ! $movement
                    || ! $materialIssue->allocation_history_complete
                    || (int) $materialIssue->created_by !== (int) $original->created_by
                    || (int) $movement->created_by !== (int) $original->created_by
                    || Decimal::compare((string) $materialIssue->quantity, (string) $original->quantity) !== 0
                    || Decimal::compare((string) $materialIssue->scrap_quantity, '0') < 0
                    || Decimal::compare((string) $movement->quantity, '-'.(string) $materialIssue->quantity) !== 0
                    || $movement->unit_cost === null
                    || $movement->total_cost === null
                    || $movement->valuation_currency === null
                    || Decimal::compare((string) $original->unit_cost, (string) $movement->unit_cost) !== 0
                    || Decimal::compare((string) $original->amount, (string) $movement->total_cost) !== 0
                    || strtoupper((string) $original->currency) !== strtoupper((string) $movement->valuation_currency)) {
                    throw ValidationException::withMessages([
                        'wip' => 'مصرف مواد و تاریخچه تخصیص رزرو برای برگشت کامل قابل تطبیق نیست.',
                    ]);
                }

                $issueAllocations = DB::table('manufacturing_material_issue_reservation_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('material_issue_id', $sourceId)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $allocatedQuantity = '0.0000';
                $allocatedScrap = '0.0000';
                foreach ($issueAllocations as $allocation) {
                    $allocatedQuantity = Decimal::add($allocatedQuantity, (string) $allocation->quantity);
                    $allocatedScrap = Decimal::add($allocatedScrap, (string) $allocation->scrap_quantity);
                }

                if ($issueAllocations->isEmpty()
                    || Decimal::compare($allocatedQuantity, (string) $materialIssue->quantity) !== 0
                    || Decimal::compare($allocatedScrap, (string) $materialIssue->scrap_quantity) !== 0) {
                    throw ValidationException::withMessages([
                        'reservation' => 'جمع تخصیص رزرو و ضایعات با سند مصرف اصلی برابر نیست.',
                    ]);
                }

                $outputAlreadyCapitalizedThisIssue = DB::table('manufacturing_wip_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $orderId)
                    ->where('source_type', 'production_output')
                    ->where('id', '>', $original->id)
                    ->exists();

                if ($outputAlreadyCapitalizedThisIssue) {
                    throw ValidationException::withMessages([
                        'wip' => 'این مصرف پیش از یک یا چند خروجی محصول در WIP جذب شده است؛ برگشت خودکار منبع بدون محاسبه مجدد بهای خروجی مجاز نیست.',
                    ]);
                }

                $quantity = trim((string) ($data['quantity'] ?? ''));
                if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $quantity)
                    || Decimal::compare($quantity, (string) $materialIssue->quantity) !== 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'برگشت مصرف مواد فقط به‌صورت کامل و مطابق مقدار سند اصلی مجاز است.',
                    ]);
                }

                $scrapQuantity = (string) $materialIssue->scrap_quantity;
                $unitCost = (string) $movement->unit_cost;
                $reversalAmount = (string) $movement->total_cost;
                $originalMovementId = (int) $movement->id;
            } else {
                $cost = DB::table('manufacturing_production_cost_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $sourceId)
                    ->where('production_order_id', $orderId)
                    ->lockForUpdate()
                    ->first(['amount', 'currency', 'ledger_entry_id', 'created_by']);

                if (! $cost
                    || (int) $cost->created_by !== (int) $original->created_by
                    || Decimal::compare((string) $cost->amount, (string) $original->amount) !== 0
                    || strtoupper((string) $cost->currency) !== strtoupper((string) $original->currency)) {
                    throw ValidationException::withMessages([
                        'wip' => 'هزینه واقعی اصلی و ردیف WIP قابل تطبیق نیستند.',
                    ]);
                }

                $outputAlreadyCapitalizedCost = DB::table('manufacturing_wip_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $orderId)
                    ->where('source_type', 'production_output')
                    ->where('id', '>', $original->id)
                    ->exists();

                if ($outputAlreadyCapitalizedCost) {
                    throw ValidationException::withMessages([
                        'wip' => 'این هزینه پیش از یک یا چند خروجی محصول در WIP جذب شده است؛ برگشت خودکار منبع بدون محاسبه مجدد بهای خروجی مجاز نیست.',
                    ]);
                }

                $amount = trim((string) ($data['amount'] ?? ''));
                if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $amount)
                    || Decimal::compare($amount, '0') <= 0) {
                    throw ValidationException::withMessages(['amount' => 'مبلغ برگشت هزینه باید مثبت و معتبر باشد.']);
                }

                $reversalAmount = $amount;
                $unitCost = $amount;
            }

            $payloadHash = hash('sha256', json_encode([
                'order_id' => $orderId,
                'original_wip_entry_id' => $wipEntryId,
                'source_type' => $original->source_type,
                'quantity' => $quantity,
                'amount' => $reversalAmount,
                'reason' => $reason,
                'actor_id' => $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('manufacturing_wip_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first(['id', 'payload_hash']);

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه قبلاً برای برگشت متفاوتی استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $previous = DB::table('manufacturing_wip_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('original_wip_entry_id', $wipEntryId)
                ->lockForUpdate()
                ->get(['quantity', 'amount']);

            $alreadyReversedAmount = '0.0000';
            $alreadyReversedQuantity = '0.0000';
            foreach ($previous as $reversal) {
                $alreadyReversedAmount = Decimal::add($alreadyReversedAmount, (string) $reversal->amount);
                $alreadyReversedQuantity = Decimal::add($alreadyReversedQuantity, (string) $reversal->quantity);
            }

            if (Decimal::compare(
                Decimal::add($alreadyReversedAmount, $reversalAmount),
                (string) $original->amount,
            ) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مجموع برگشت‌ها نمی‌تواند از مبلغ منبع اصلی بیشتر شود.',
                ]);
            }

            if ($original->source_type === 'material_issue'
                && (Decimal::compare($alreadyReversedAmount, '0') !== 0
                    || Decimal::compare($alreadyReversedQuantity, '0') !== 0
                    || Decimal::compare($reversalAmount, (string) $original->amount) !== 0)) {
                throw ValidationException::withMessages([
                    'quantity' => 'برگشت مصرف مواد فقط یک‌بار و برای کل سند مصرف اصلی انجام می‌شود.',
                ]);
            }

            if ($original->source_type === 'production_output') {
                if (Decimal::compare(
                    Decimal::add($alreadyReversedQuantity, $quantity),
                    (string) $original->quantity,
                ) > 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'مجموع مقدار برگشتی نمی‌تواند از مقدار رسید اصلی بیشتر شود.',
                    ]);
                }

                $reversalMovementKey = 'mfg-out-reversal-'.substr(hash('sha256', $key), 0, 40);
                $reversalMovementId = $this->operations->reverseManufacturingOutputStock(
                    $workspaceId,
                    $actor,
                    $sourceId,
                    $quantity,
                    $reversalMovementKey,
                    $reason,
                );
            } elseif ($original->source_type === 'material_issue') {
                $wipBalance = (string) ($this->calculateWipBalance((int) $tenant->getKey(), (int) $workspace->getKey(), $orderId) ?? '0.0000');

                if (Decimal::compare($reversalAmount, $wipBalance) > 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'مانده WIP برای برگشت کامل این مصرف کافی نیست؛ ابتدا خروجی‌های وابسته را منبع‌محور اصلاح کنید.',
                    ]);
                }

                $reversalMovementKey = 'mfg-issue-reversal-'.substr(hash('sha256', $key), 0, 40);
                $reversalMovementId = $this->operations->reverseManufacturingIssueStock(
                    $workspaceId,
                    $actor,
                    $sourceId,
                    $quantity,
                    $reversalMovementKey,
                    $reason,
                );
            } else {
                $wipBalance = (string) ($this->calculateWipBalance((int) $tenant->getKey(), (int) $workspace->getKey(), $orderId) ?? '0.0000');

                if (Decimal::compare($reversalAmount, $wipBalance) > 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'مبلغ برگشت از مانده قابل‌استفاده WIP بیشتر است؛ ابتدا خروجی‌های مرتبط را به‌صورت منبع‌محور اصلاح کنید.',
                    ]);
                }
            }

            $reversalWipKey = 'mfg-wip-reversal-'.substr(hash('sha256', $key), 0, 40);
            $reversalWipEntryId = (int) DB::table('manufacturing_wip_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'production_order_id' => $orderId,
                'entry_type' => $original->source_type === 'production_output' ? 'debit' : 'credit',
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'amount' => $reversalAmount,
                'currency' => $original->currency,
                'source_type' => 'wip_reversal',
                'source_id' => $wipEntryId,
                'idempotency_key' => $reversalWipKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $reversalId = (int) DB::table('manufacturing_wip_reversals')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'source_type' => $original->source_type,
                'source_id' => $sourceId,
                'production_order_id' => $orderId,
                'original_wip_entry_id' => $wipEntryId,
                'reversal_wip_entry_id' => $reversalWipEntryId,
                'original_inventory_movement_id' => $originalMovementId,
                'reversal_inventory_movement_id' => $reversalMovementId,
                'quantity' => $quantity,
                'scrap_quantity' => $scrapQuantity,
                'unit_cost' => $unitCost,
                'amount' => $reversalAmount,
                'currency' => $original->currency,
                'reason' => $reason,
                'idempotency_key' => $key,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'reversed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($original->source_type === 'material_issue') {
                $materialLine = DB::table('manufacturing_production_order_materials')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $orderId)
                    ->where('id', $materialIssue->order_material_id)
                    ->lockForUpdate()
                    ->first();

                if (! $materialLine
                    || Decimal::compare((string) $materialLine->consumed_quantity, $quantity) < 0
                    || Decimal::compare((string) $materialLine->scrap_quantity, $scrapQuantity) < 0) {
                    throw ValidationException::withMessages([
                        'reservation' => 'مانده مصرف یا ضایعات ردیف ماده برای برگشت کافی نیست.',
                    ]);
                }

                foreach ($issueAllocations as $allocation) {
                    $reservation = DB::table('manufacturing_material_reservations')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('production_order_id', $orderId)
                        ->where('order_material_id', $materialIssue->order_material_id)
                        ->where('id', $allocation->reservation_id)
                        ->lockForUpdate()
                        ->first([
                            'id',
                            'production_order_id',
                            'order_material_id',
                            'product_id',
                            'warehouse_id',
                            'quantity',
                            'consumed_quantity',
                            'released_quantity',
                            'allocation_history_complete',
                            'status',
                            'consumed_at',
                        ]);

                    if (! $reservation
                        || ! $reservation->allocation_history_complete
                        || (int) $reservation->production_order_id !== $orderId
                        || (int) $reservation->order_material_id !== (int) $materialIssue->order_material_id
                        || (int) $reservation->product_id !== (int) $materialIssue->product_id
                        || (int) $reservation->warehouse_id !== (int) $materialIssue->warehouse_id
                        || Decimal::compare((string) $reservation->consumed_quantity, (string) $allocation->quantity) < 0
                        || $reservation->status === 'released') {
                        throw ValidationException::withMessages([
                            'reservation' => 'وضعیت رزرو اصلی برای برگشت این مصرف دیگر قابل بازیابی نیست.',
                        ]);
                    }

                    $nextConsumed = Decimal::subtract(
                        (string) $reservation->consumed_quantity,
                        (string) $allocation->quantity,
                    );
                    $remainingReservation = Decimal::subtract(
                        Decimal::subtract((string) $reservation->quantity, $nextConsumed),
                        (string) $reservation->released_quantity,
                    );

                    if (Decimal::compare($remainingReservation, '0') < 0) {
                        throw ValidationException::withMessages([
                            'reservation' => 'مقدار رزرو پس از برگشت منفی می‌شود.',
                        ]);
                    }

                    DB::table('manufacturing_material_issue_reversal_allocations')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'wip_reversal_id' => $reversalId,
                        'source_allocation_id' => $allocation->id,
                        'reservation_id' => $reservation->id,
                        'quantity' => $allocation->quantity,
                        'scrap_quantity' => $allocation->scrap_quantity,
                        'created_by' => $actor->getKey(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('manufacturing_material_reservations')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $reservation->id)
                        ->update([
                            'consumed_quantity' => $nextConsumed,
                            'status' => Decimal::compare($remainingReservation, '0') > 0 ? 'reserved' : 'consumed',
                            'consumed_at' => Decimal::compare($remainingReservation, '0') > 0 ? null : $reservation->consumed_at,
                            'updated_at' => now(),
                        ]);
                }

                DB::table('manufacturing_production_order_materials')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $materialLine->id)
                    ->update([
                        'reserved_quantity' => Decimal::add((string) $materialLine->reserved_quantity, $quantity),
                        'consumed_quantity' => Decimal::subtract((string) $materialLine->consumed_quantity, $quantity),
                        'scrap_quantity' => Decimal::subtract((string) $materialLine->scrap_quantity, $scrapQuantity),
                        'updated_at' => now(),
                    ]);
            }

            $this->costingLedger->postWipEntry($workspace, $actor, $reversalWipEntryId);

            if ($original->source_type === 'production_output') {
                $nextProduced = Decimal::subtract((string) $order->produced_quantity, $quantity);
                if (Decimal::compare($nextProduced, '0') < 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'مقدار برگشت از مقدار تولید ثبت‌شده بیشتر است.',
                    ]);
                }

                DB::table('manufacturing_production_orders')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $orderId)
                    ->update(['produced_quantity' => $nextProduced, 'updated_at' => now()]);
            }

            $this->recordOrderEvent(
                $tenant,
                $workspace,
                $actor,
                $orderId,
                'wip_source_reversed',
                $order->status,
                $order->status,
                $key,
                [
                    'reversal_id' => $reversalId,
                    'original_wip_entry_id' => $wipEntryId,
                    'source_type' => $original->source_type,
                    'quantity' => $quantity,
                    'amount' => $reversalAmount,
                    'currency' => $original->currency,
                ],
            );
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.wip_source_reversed', $orderId, [
                'reversal_id' => $reversalId,
                'original_wip_entry_id' => $wipEntryId,
                'source_type' => $original->source_type,
                'quantity' => $quantity,
                'amount' => $reversalAmount,
                'currency' => $original->currency,
                'reason' => $reason,
            ]);

            return $reversalId;
        });
    }

    public function recordDirectCost(int $workspaceId, int $orderId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $orderId, $actor, $data): int {
            [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor, true);
            if (! $this->permissions->allows($membership->role, 'finance.manage', (int) $workspace->getKey())) {
                throw new AuthorizationException('برای ثبت هزینه تولید، مجوز مدیریت مالی لازم است.');
            }
            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)->lockForUpdate()->first();
            if (! $order) {
                throw ValidationException::withMessages(['order' => 'سفارش تولید برای ثبت هزینه معتبر نیست.']);
            }
            $this->assertBranchAccess(
                (int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(),
                (string) $membership->role, $order->branch_id !== null ? (int) $order->branch_id : null, true,
            );
            $key = $this->assertIdempotencyKey($data['idempotency_key'] ?? null);
            $costType = (string) ($data['cost_type'] ?? '');
            if (! in_array($costType, ['labor', 'overhead', 'operation', 'scrap', 'other'], true)) {
                throw ValidationException::withMessages(['cost_type' => 'نوع هزینه تولید معتبر نیست.']);
            }
            $amount = $this->positiveQuantity($data['amount'] ?? null, 'amount');
            $currency = strtoupper((string) $data['currency']);
            $existing = DB::table('manufacturing_production_cost_entries')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)->first();
            if ($existing) {
                if ((int) $existing->production_order_id !== $orderId
                    || $existing->cost_type !== $costType
                    || Decimal::compare((string) $existing->amount, $amount) !== 0
                    || strtoupper((string) $existing->currency) !== $currency) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای هزینه تولید متفاوتی استفاده شده است.']);
                }

                return (int) $existing->id;
            }
            if ($order->status === 'completed') {
                throw ValidationException::withMessages(['order' => 'پس از تکمیل سفارش، هزینه جدید باید از مسیر اصلاح/واریانس مالی ثبت شود.']);
            }
            if ($order->status === 'cancelled') {
                throw ValidationException::withMessages(['order' => 'برای سفارش لغوشده امکان ثبت هزینه جدید وجود ندارد.']);
            }
            if (! in_array($order->status, ['in_progress', 'paused'], true)) {
                throw ValidationException::withMessages(['order' => 'هزینه واقعی فقط برای سفارش در حال اجرا یا متوقف‌شده قابل ثبت است.']);
            }
            if (in_array($costType, ['labor', 'overhead', 'operation'], true)
                && Decimal::compare((string) $order->produced_quantity, (string) $order->planned_quantity) >= 0) {
                throw ValidationException::withMessages(['order' => 'هزینه سرمایه‌ای باید پیش از ثبت آخرین خروجی تولید ثبت شود؛ گردش واریانس پس از تولید هنوز در دسترس نیست.']);
            }
            $organizationCurrency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->value('currency'));
            if (in_array($costType, ['labor', 'overhead', 'operation'], true) && $currency !== $organizationCurrency) {
                throw ValidationException::withMessages(['currency' => 'ارز هزینه سرمایه‌ای WIP باید با ارز عملیاتی Workspace یکسان باشد؛ تبدیل ارز تأییدشده برای WIP هنوز در دسترس نیست.']);
            }
            $entry = $this->financialTransactions->execute($workspace, $actor, [
                'type' => 'expense',
                'amount' => $amount,
                'currency' => $currency,
                'financial_account_id' => (int) $data['financial_account_id'],
                'category_id' => (int) $data['category_id'],
                'cost_center_id' => isset($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'branch_id' => $order->branch_id,
                'description' => 'هزینه '.$costType.' سفارش تولید '.$order->order_number,
                'occurred_at' => $data['occurred_at'] ?? now(),
                'idempotency_key' => 'mfg-cost-'.substr(hash('sha256', $key), 0, 48),
            ]);

            $id = (int) DB::table('manufacturing_production_cost_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'production_order_id' => $orderId, 'ledger_entry_id' => $entry->getKey(),
                'cost_type' => $costType, 'amount' => $entry->amount, 'currency' => $entry->currency,
                'idempotency_key' => $key, 'created_by' => $actor->getKey(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if (in_array($costType, ['labor', 'overhead', 'operation'], true)) {
                $wipKey = 'mfg-wip-cost-'.substr(hash('sha256', $key), 0, 40);
                $wipHash = hash('sha256', json_encode([$orderId, $id, $costType, (string) $entry->amount, $currency], JSON_THROW_ON_ERROR));
                $wipEntryId = (int) DB::table('manufacturing_wip_entries')->insertGetId([
                    'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                    'production_order_id' => $orderId, 'entry_type' => 'debit',
                    'quantity' => '1.0000', 'unit_cost' => $entry->amount,
                    'amount' => $entry->amount, 'currency' => $currency,
                    'source_type' => 'direct_cost', 'source_id' => $id,
                    'idempotency_key' => $wipKey, 'payload_hash' => $wipHash,
                    'created_by' => $actor->getKey(), 'occurred_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->costingLedger->postWipEntry($workspace, $actor, $wipEntryId);
            }
            $this->audit($tenant, $workspace, $actor, 'manufacturing.production_order.cost_recorded', $orderId, ['cost_type' => $costType]);

            return $id;
        });
    }

    public function orderDetails(int $workspaceId, int $orderId, User $actor): array
    {
        [$tenant, $workspace, $membership] = $this->context($workspaceId, $actor);
        $order = DB::table('manufacturing_production_orders as orders')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'orders.product_id')
                    ->on('products.tenant_id', '=', 'orders.tenant_id')
                    ->on('products.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('orders.tenant_id', $tenant->getKey())->where('orders.workspace_id', $workspace->getKey())
            ->where('orders.id', $orderId)->first(['orders.*', 'products.name as product_name']);

        if (! $order) {
            abort(404);
        }

        $this->assertBranchAccess(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $actor->getKey(),
            (string) $membership->role,
            $order->branch_id !== null ? (int) $order->branch_id : null,
        );

        $plannedFinish = $order->planned_finish_on;
        $orderEvents = DB::table('manufacturing_order_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        $actualFinish = $order->completed_at !== null
            ? substr((string) $order->completed_at, 0, 10)
            : null;
        $order->schedule_status = 'not_scheduled';
        $order->schedule_variance_days = null;
        if ($plannedFinish !== null) {
            if ($actualFinish !== null) {
                $difference = (new \DateTimeImmutable($plannedFinish))
                    ->diff(new \DateTimeImmutable($actualFinish));
                $days = (int) $difference->days;
                $order->schedule_variance_days = $actualFinish > $plannedFinish ? $days : -$days;
                $order->schedule_status = $actualFinish > $plannedFinish
                    ? 'late'
                    : ($actualFinish < $plannedFinish ? 'early' : 'on_time');
            } elseif (! in_array($order->status, ['cancelled', 'completed'], true)
                && $plannedFinish < today()->toDateString()) {
                $order->schedule_status = 'overdue';
                $order->schedule_variance_days = (int) (new \DateTimeImmutable($plannedFinish))
                    ->diff(new \DateTimeImmutable(today()->toDateString()))->days;
            } else {
                $order->schedule_status = 'on_track';
            }
        }

        $canManage = $this->permissions->allows($membership->role, 'manufacturing.manage', (int) $workspace->getKey());
        $canViewFinance = $this->permissions->allows($membership->role, 'finance.view', (int) $workspace->getKey());
        $canManageFinance = $canManage && $this->permissions->allows($membership->role, 'finance.manage', (int) $workspace->getKey());

        $eligibleOperatorsQuery = DB::table('workspace_user as workspace_members')
            ->join('tenant_user as tenant_members', function ($join): void {
                $join->on('tenant_members.tenant_id', '=', 'workspace_members.tenant_id')
                    ->on('tenant_members.user_id', '=', 'workspace_members.user_id');
            })
            ->join('users as operators', 'operators.id', '=', 'workspace_members.user_id')
            ->where('workspace_members.tenant_id', $tenant->getKey())
            ->where('workspace_members.workspace_id', $workspace->getKey())
            ->where('workspace_members.status', 'active');

        if ($order->branch_id !== null) {
            $eligibleOperatorsQuery
                ->join('branch_memberships as branch_members', function ($join): void {
                    $join->on('branch_members.tenant_id', '=', 'workspace_members.tenant_id')
                        ->on('branch_members.workspace_id', '=', 'workspace_members.workspace_id')
                        ->on('branch_members.user_id', '=', 'workspace_members.user_id');
                })
                ->join('branches as assigned_branches', function ($join): void {
                    $join->on('assigned_branches.id', '=', 'branch_members.branch_id')
                        ->on('assigned_branches.tenant_id', '=', 'branch_members.tenant_id')
                        ->on('assigned_branches.workspace_id', '=', 'branch_members.workspace_id');
                })
                ->where('branch_members.branch_id', (int) $order->branch_id)
                ->where('branch_members.status', 'active')
                ->where('assigned_branches.status', 'active')
                ->whereIn('branch_members.role', ['branch_manager', 'supervisor', 'employee', 'operator']);
        }

        $eligibleOperators = $eligibleOperatorsQuery
            ->orderBy('operators.name')
            ->orderBy('operators.id')
            ->get([
                'operators.id',
                'operators.name',
            ]);

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $financialAccounts = $canManageFinance
            ? DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->where('currency', $currency)
                ->where(function ($query) use ($order): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $order->branch_id);
                })
                ->orderBy('name')
                ->get(['id', 'name', 'currency'])
            : collect();
        $expenseCategories = $canManageFinance
            ? DB::table('financial_categories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->where('type', 'expense')
                ->orderBy('name')
                ->get(['id', 'name', 'type'])
            : collect();

        $costs = $canViewFinance
            ? DB::table('manufacturing_production_cost_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->orderBy('created_at')
                ->get()
            : collect();
        $directCostTotal = '0.0000';
        $directCostByType = [];
        foreach ($costs as $cost) {
            $directCostTotal = Decimal::add($directCostTotal, (string) $cost->amount);
            $type = (string) $cost->cost_type;
            $directCostByType[$type] = Decimal::add($directCostByType[$type] ?? '0.0000', (string) $cost->amount);
        }

        $operationColumns = ['order_operations.*'];
        if ($canViewFinance) {
            $operationColumns[] = 'bom_operations.labor_rate';
            $operationColumns[] = 'bom_operations.overhead_rate';
        } else {
            $operationColumns[] = DB::raw('NULL as labor_rate');
            $operationColumns[] = DB::raw('NULL as overhead_rate');
        }

        $operations = DB::table('manufacturing_production_order_operations as order_operations')
            ->leftJoin('manufacturing_bom_operations as bom_operations', function ($join): void {
                $join->on('bom_operations.id', '=', 'order_operations.bom_operation_id')
                    ->on('bom_operations.tenant_id', '=', 'order_operations.tenant_id')
                    ->on('bom_operations.workspace_id', '=', 'order_operations.workspace_id');
            })
            ->where('order_operations.tenant_id', $tenant->getKey())
            ->where('order_operations.workspace_id', $workspace->getKey())
            ->where('order_operations.production_order_id', $orderId)
            ->orderBy('order_operations.sequence')
            ->get($operationColumns);

        $nowTimestamp = now()->getTimestamp();
        $pauseEvents = $orderEvents->whereIn('event_key', ['status_pause', 'status_resume']);
        $operations->transform(static function (object $operation) use ($nowTimestamp, $pauseEvents, $order): object {
            $operation->elapsed_seconds = null;
            if ($operation->started_at !== null) {
                $startedAt = strtotime((string) $operation->started_at);
                $endedAt = $operation->completed_at !== null
                    ? strtotime((string) $operation->completed_at)
                    : ($order->status === 'cancelled' && $order->cancelled_at !== null
                        ? strtotime((string) $order->cancelled_at)
                        : $nowTimestamp);
                $totalSeconds = max(0, $endedAt - $startedAt);
                $pausedSeconds = 0;
                $pauseStartedAt = null;

                foreach ($pauseEvents as $pauseEvent) {
                    $eventAt = strtotime((string) $pauseEvent->occurred_at);
                    if ($pauseEvent->event_key === 'status_pause' && $pauseStartedAt === null) {
                        $pauseStartedAt = max($startedAt, $eventAt);
                    } elseif ($pauseEvent->event_key === 'status_resume' && $pauseStartedAt !== null) {
                        $pauseEndedAt = min($endedAt, $eventAt);
                        $pausedSeconds += max(0, $pauseEndedAt - $pauseStartedAt);
                        $pauseStartedAt = null;
                    }
                }

                if ($pauseStartedAt !== null) {
                    $pausedSeconds += max(0, $endedAt - $pauseStartedAt);
                }

                $operation->elapsed_seconds = max(0, $totalSeconds - $pausedSeconds);
            }

            $operation->planned_minutes = Decimal::add('0.0000', (string) $operation->planned_minutes);

            if ($operation->actual_minutes !== null) {
                $operation->actual_minutes = Decimal::add('0.0000', (string) $operation->actual_minutes);
            }

            if ($operation->labor_rate !== null) {
                $operation->labor_rate = Decimal::add('0.0000', (string) $operation->labor_rate);
            }

            if ($operation->overhead_rate !== null) {
                $operation->overhead_rate = Decimal::add('0.0000', (string) $operation->overhead_rate);
            }

            return $operation;
        });

        $plannedLaborCost = '0.0000';
        $plannedOverheadCost = '0.0000';
        if ($canViewFinance) {
            foreach ($operations as $operation) {
                $plannedLaborCost = Decimal::add(
                    $plannedLaborCost,
                    Decimal::multiply(
                        (string) ($operation->labor_rate ?? '0'),
                        (string) $operation->planned_minutes,
                    ),
                );
                $plannedOverheadCost = Decimal::add(
                    $plannedOverheadCost,
                    Decimal::multiply(
                        (string) ($operation->overhead_rate ?? '0'),
                        (string) $operation->planned_minutes,
                    ),
                );
            }
        }

        $actualConversionCost = '0.0000';
        foreach (['labor', 'overhead', 'operation'] as $conversionCostType) {
            $actualConversionCost = Decimal::add(
                $actualConversionCost,
                $directCostByType[$conversionCostType] ?? '0.0000',
            );
        }
        $plannedConversionCost = Decimal::add($plannedLaborCost, $plannedOverheadCost);
        $conversionCostVariance = Decimal::add($actualConversionCost, '-'.$plannedConversionCost);

        $wipEntries = $canViewFinance
            ? DB::table('manufacturing_wip_entries as entries')
                ->leftJoinSub(
                    DB::table('manufacturing_wip_reversals')
                        ->select('original_wip_entry_id')
                        ->selectRaw('SUM(quantity) AS reversed_quantity')
                        ->selectRaw('SUM(amount) AS reversed_amount')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->groupBy('original_wip_entry_id'),
                    'reversals',
                    static fn ($join) => $join->on('reversals.original_wip_entry_id', '=', 'entries.id'),
                )
                ->leftJoin('manufacturing_material_issues as issue_sources', function ($join): void {
                    $join->on('issue_sources.tenant_id', '=', 'entries.tenant_id')
                        ->on('issue_sources.workspace_id', '=', 'entries.workspace_id')
                        ->on('issue_sources.id', '=', 'entries.source_id')
                        ->where('entries.source_type', '=', 'material_issue');
                })
                ->leftJoin('manufacturing_cost_ledger_links as ledger_links', function ($join): void {
                    $join->on('ledger_links.tenant_id', '=', 'entries.tenant_id')
                        ->on('ledger_links.workspace_id', '=', 'entries.workspace_id')
                        ->on('ledger_links.wip_entry_id', '=', 'entries.id')
                        ->where('ledger_links.source_type', '=', 'wip_entry');
                })
                ->where('entries.tenant_id', $tenant->getKey())
                ->where('entries.workspace_id', $workspace->getKey())
                ->where('entries.production_order_id', $orderId)
                ->orderBy('entries.id')
                ->get([
                    'entries.id',
                    'entries.entry_type',
                    'entries.quantity',
                    'entries.unit_cost',
                    'entries.amount',
                    'entries.currency',
                    'entries.source_type',
                    'entries.source_id',
                    'ledger_links.ledger_entry_id',
                    'entries.created_at',
                    DB::raw('COALESCE(reversals.reversed_quantity, 0) as reversed_quantity'),
                    DB::raw('COALESCE(reversals.reversed_amount, 0) as reversed_amount'),
                    DB::raw('COALESCE(issue_sources.allocation_history_complete, 0) as issue_allocation_history_complete'),
                ])
                ->map(static function (object $entry): object {
                    $entry->remaining_reversible_quantity = Decimal::compare(
                        (string) $entry->quantity,
                        (string) $entry->reversed_quantity,
                    ) > 0
                        ? Decimal::subtract((string) $entry->quantity, (string) $entry->reversed_quantity)
                        : '0.0000';
                    $entry->remaining_reversible_amount = Decimal::compare(
                        (string) $entry->amount,
                        (string) $entry->reversed_amount,
                    ) > 0
                        ? Decimal::subtract((string) $entry->amount, (string) $entry->reversed_amount)
                        : '0.0000';

                    return $entry;
                })
            : collect();
        $wipDebitTotal = '0.0000';
        $wipCreditTotal = '0.0000';
        foreach ($wipEntries as $wipEntry) {
            if ($wipEntry->entry_type === 'debit') {
                $wipDebitTotal = Decimal::add($wipDebitTotal, (string) $wipEntry->amount);
            } else {
                $wipCreditTotal = Decimal::add($wipCreditTotal, (string) $wipEntry->amount);
            }
        }
        $wipBalance = Decimal::add($wipDebitTotal, '-'.$wipCreditTotal);

        return [
            'canManage' => $canManage,
            'canViewFinance' => $canViewFinance,
            'canManageFinance' => $canManageFinance,
            'canManageFinancialReferences' => $canManageFinance
                && $canViewFinance
                && in_array((string) $membership->role, ['owner', 'admin'], true),
            'directCostTotal' => $canViewFinance ? $directCostTotal : null,
            'directCostByType' => $canViewFinance ? $directCostByType : [],
            'plannedLaborCost' => $canViewFinance ? $plannedLaborCost : null,
            'plannedOverheadCost' => $canViewFinance ? $plannedOverheadCost : null,
            'plannedConversionCost' => $canViewFinance ? $plannedConversionCost : null,
            'actualConversionCost' => $canViewFinance ? $actualConversionCost : null,
            'conversionCostVariance' => $canViewFinance ? $conversionCostVariance : null,
            'currency' => $currency,
            'financialAccounts' => $financialAccounts,
            'expenseCategories' => $expenseCategories,
            'order' => $order,
            'scheduleHistory' => DB::table('manufacturing_production_order_schedule_revisions as revisions')
                ->leftJoinSub(
                    DB::table('manufacturing_operation_capacity_allocations')
                        ->select('tenant_id', 'workspace_id', 'production_order_id', 'schedule_revision')
                        ->selectRaw('SUM(planned_minutes) as total_planned_minutes')
                        ->selectRaw('COUNT(*) as allocation_count')
                        ->selectRaw('MIN(allocation_start_at) as first_start_at')
                        ->selectRaw('MAX(allocation_end_at) as last_end_at')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('production_order_id', $orderId)
                        ->groupBy('tenant_id', 'workspace_id', 'production_order_id', 'schedule_revision'),
                    'allocations',
                    function ($join): void {
                        $join->on('allocations.tenant_id', '=', 'revisions.tenant_id')
                            ->on('allocations.workspace_id', '=', 'revisions.workspace_id')
                            ->on('allocations.production_order_id', '=', 'revisions.production_order_id')
                            ->on('allocations.schedule_revision', '=', 'revisions.revision_number');
                    },
                )
                ->where('revisions.tenant_id', $tenant->getKey())
                ->where('revisions.workspace_id', $workspace->getKey())
                ->where('revisions.production_order_id', $orderId)
                ->orderByDesc('revisions.revision_number')
                ->get([
                    'revisions.revision_number as schedule_revision',
                    'revisions.action',
                    'revisions.planned_start_on',
                    'revisions.planned_finish_on',
                    'revisions.created_at',
                    DB::raw('COALESCE(allocations.total_planned_minutes, 0) as total_planned_minutes'),
                    DB::raw('COALESCE(allocations.allocation_count, 0) as allocation_count'),
                    'allocations.first_start_at',
                    'allocations.last_end_at',
                ]),
            'scheduleAllocations' => DB::table('manufacturing_operation_capacity_allocations as allocations')
                ->join('manufacturing_production_order_operations as operations', function ($join): void {
                    $join->on('operations.id', '=', 'allocations.operation_id')
                        ->on('operations.tenant_id', '=', 'allocations.tenant_id')
                        ->on('operations.workspace_id', '=', 'allocations.workspace_id');
                })
                ->join('manufacturing_work_centers as centers', function ($join): void {
                    $join->on('centers.id', '=', 'allocations.work_center_id')
                        ->on('centers.tenant_id', '=', 'allocations.tenant_id')
                        ->on('centers.workspace_id', '=', 'allocations.workspace_id');
                })
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.production_order_id', $orderId)
                ->where('allocations.schedule_revision', (int) $order->schedule_revision)
                ->orderBy('allocations.allocation_date')
                ->orderBy('operations.sequence')
                ->get([
                    'allocations.id',
                    'allocations.allocation_date',
                    'allocations.allocation_start_at',
                    'allocations.allocation_end_at',
                    'allocations.planned_minutes',
                    'operations.sequence',
                    'operations.name as operation_name',
                    'centers.name as work_center_name',
                ]),
            'materials' => DB::table('manufacturing_production_order_materials as materials')
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'materials.product_id')
                        ->on('products.tenant_id', '=', 'materials.tenant_id')
                        ->on('products.workspace_id', '=', 'materials.workspace_id');
                })
                ->leftJoin('manufacturing_production_orders as child_orders', function ($join): void {
                    $join->on('child_orders.id', '=', 'materials.child_production_order_id')
                        ->on('child_orders.tenant_id', '=', 'materials.tenant_id')
                        ->on('child_orders.workspace_id', '=', 'materials.workspace_id');
                })
                ->where('materials.tenant_id', $tenant->getKey())
                ->where('materials.workspace_id', $workspace->getKey())
                ->where('materials.production_order_id', $orderId)
                ->orderBy('materials.bom_level')->orderBy('products.name')
                ->get([
                    'materials.*',
                    'products.name as product_name',
                    'products.sku',
                    'child_orders.order_number as child_order_number',
                    'child_orders.status as child_order_status',
                ])
                ->map(static function (object $material): object {
                    $required = (string) $material->required_quantity;
                    $consumed = (string) $material->consumed_quantity;
                    $allowedScrap = (string) $material->allowed_scrap_quantity;
                    $scrap = (string) $material->scrap_quantity;
                    $baseRequired = Decimal::compare($required, $allowedScrap) > 0
                        ? Decimal::subtract($required, $allowedScrap)
                        : '0.0000';
                    $usableConsumed = Decimal::compare($consumed, $scrap) >= 0
                        ? Decimal::subtract($consumed, $scrap)
                        : '0.0000';

                    $material->base_required_quantity = $baseRequired;
                    $material->remaining_required_quantity = Decimal::compare($baseRequired, $usableConsumed) > 0
                        ? Decimal::subtract($baseRequired, $usableConsumed)
                        : '0.0000';
                    $material->over_consumed_quantity = Decimal::compare($usableConsumed, $baseRequired) > 0
                        ? Decimal::subtract($usableConsumed, $baseRequired)
                        : '0.0000';
                    $material->remaining_consumption_allowance = Decimal::compare($required, $consumed) > 0
                        ? Decimal::subtract($required, $consumed)
                        : '0.0000';
                    $material->remaining_scrap_allowance = Decimal::compare($allowedScrap, $scrap) > 0
                        ? Decimal::subtract($allowedScrap, $scrap)
                        : '0.0000';

                    return $material;
                }),
            'events' => $orderEvents,
            'operations' => $operations,
            'operators' => $eligibleOperators,
            'timeLogs' => DB::table('manufacturing_operation_time_logs as logs')
                ->join('manufacturing_production_order_operations as operations', function ($join): void {
                    $join->on('operations.id', '=', 'logs.operation_id')
                        ->on('operations.tenant_id', '=', 'logs.tenant_id')
                        ->on('operations.workspace_id', '=', 'logs.workspace_id');
                })
                ->join('users as operators', 'operators.id', '=', 'logs.operator_user_id')
                ->where('logs.tenant_id', $tenant->getKey())->where('logs.workspace_id', $workspace->getKey())
                ->where('operations.production_order_id', $orderId)
                ->orderBy('logs.started_at')
                ->get(['logs.*', 'operators.name as operator_name']),
            'outputs' => DB::table('manufacturing_production_outputs')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)->orderBy('created_at')->get(),
            'issues' => DB::table('manufacturing_material_issues')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)->orderBy('created_at')->get(),
            'costs' => $costs,
            'wipEntries' => $wipEntries,
            'wipDebitTotal' => $canViewFinance ? $wipDebitTotal : null,
            'wipCreditTotal' => $canViewFinance ? $wipCreditTotal : null,
            'wipBalance' => $canViewFinance ? $wipBalance : null,
        ];
    }
}
