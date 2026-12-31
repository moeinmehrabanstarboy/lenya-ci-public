<?php

namespace App\Services\IndustryWorkflows;

use App\Models\Branch;
use App\Models\IndustryPackInstallation;
use App\Models\IndustryWorkflowEvent;
use App\Models\IndustryWorkflowItem;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Operations\SharedOperationsService;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Support\IndustryPacks\IndustryPackSettingsSchemaRegistry;
use App\Support\IndustryWorkflows\IndustryWorkflowCatalog;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

final class WorkspaceIndustryWorkflowService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly IndustryPackRegistry $packRegistry,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly WorkspacePermission $permissions,
        private readonly FinancialAccountAuthorization $financialAuthorization,
        private readonly FinancialDocumentService $financialDocuments,
    ) {}

    public function workspaceEntryBranchId(int $workspaceId, User $actor): ?int
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw new AuthorizationException('این گردش‌کار فقط در فضای کاری تجاری فعال در دسترس است.');
        }

        $this->profileAccess->assertSupportsModule($workspace, 'industry_workflows');
        $membership = $this->membership($tenant, $workspace, $actor);
        if (! $this->permissions->allows($membership->role, 'industry_workflows.view', (int) $workspace->getKey())) {
            throw new AuthorizationException('مجوز مشاهده گردش‌کارهای تخصصی را ندارید.');
        }

        $branchScope = $this->financialAuthorization->branchScope($workspace, $tenant, $actor);

        return Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->value('id');
    }

    /** @return array<string, mixed> */
    public function definition(Workspace $workspace, Branch $branch, User $actor): array
    {
        [$tenant, $lockedWorkspace, , $profile, $role] = $this->context($workspace, $branch, $actor, false);

        try {
            $definition = IndustryWorkflowCatalog::forProfile($profile);
            if ($definition['key'] === 'distribution'
                && ! $this->canViewStoreOrderRecords($tenant, $lockedWorkspace, $actor)) {
                unset($definition['record_types']['delivery_stop']['fields']['order_reference']);
                unset($definition['record_types']['delivery_run']['fields']['order_references']);
            }

            $canViewOperations = $this->permissions->allows(
                $role,
                'operations.view',
                (int) $lockedWorkspace->getKey(),
            );
            if ($definition['key'] === 'auto_service') {
                $resources = $this->autoServiceResources($tenant, $lockedWorkspace, $branch);
                $this->applyAutoServiceResourceOptions($definition, $resources);
            }
            if (! $canViewOperations && $definition['key'] === 'food_retail') {
                unset(
                    $definition['record_types']['food_lot']['fields']['store_sku'],
                    $definition['record_types']['food_lot']['fields']['supplier_code'],
                    $definition['record_types']['food_batch']['fields']['store_sku'],
                );
            }
            if (! $canViewOperations && $definition['key'] === 'recycling') {
                unset(
                    $definition['record_types']['material_lot']['fields']['store_sku'],
                    $definition['record_types']['material_lot']['fields']['store_lot_number'],
                    $definition['record_types']['material_lot']['fields']['supplier_code'],
                );
            }
            if (! $canViewOperations && $definition['key'] === 'bakery_grains') {
                unset($definition['record_types']['production_batch']['fields']['store_sku']);
            }
            if (! $canViewOperations && $definition['key'] === 'wood_mdf') {
                unset($definition['record_types']['production_job']['fields']['store_sku']);
            }
            if (! $canViewOperations && $definition['key'] === 'after_sales') {
                unset(
                    $definition['record_types']['support_case']['fields']['store_sku'],
                    $definition['record_types']['support_case']['fields']['rma_reference'],
                    $definition['record_types']['support_case']['fields']['rma_supplier_code'],
                );
            }

            if (
                $definition['key'] === 'auto_service'
                && ! $canViewOperations
            ) {
                unset(
                    $definition['record_types']['part_request']['fields']['store_sku'],
                    $definition['record_types']['part_request']['fields']['store_warehouse_id'],
                    $definition['record_types']['part_request']['fields']['store_lot_number'],
                    $definition['record_types']['part_request']['fields']['store_serial_numbers'],
                );
            }

            return $definition;
        } catch (InvalidArgumentException $exception) {
            throw new AuthorizationException('برای این پروفایل گردش‌کار تخصصی ثبت نشده است.', previous: $exception);
        }
    }

    /** @return array<string, mixed> */
    /**
     * @param  array{q?: string|null, record_type?: string|null, status?: string|null, page?: int|string|null}  $filters
     * @return array<string, mixed>
     */
    public function pageData(Workspace $workspace, Branch $branch, User $actor, array $filters = []): array
    {
        [$tenant, $lockedWorkspace, $lockedBranch, $profile, $role, $canManage] = $this->context($workspace, $branch, $actor, false);
        $definition = IndustryWorkflowCatalog::forProfile($profile);
        $canViewStoreOrders = $definition['key'] === 'distribution'
            && $this->canViewStoreOrderRecords($tenant, $lockedWorkspace, $actor);
        $canViewOperations = $this->permissions->allows($role, 'operations.view', (int) $lockedWorkspace->getKey());
        $canManageOperations = $this->permissions->allows($role, 'operations.manage', (int) $lockedWorkspace->getKey());
        $autoServiceResources = $definition['key'] === 'auto_service'
            ? $this->autoServiceResources($tenant, $lockedWorkspace, $lockedBranch)
            : collect();
        if ($definition['key'] === 'auto_service') {
            $this->applyAutoServiceResourceOptions($definition, $autoServiceResources);
        }
        $canViewDistributionCollections = $canViewStoreOrders
            && $this->permissions->allows($role, 'finance.view', (int) $lockedWorkspace->getKey());
        $canCollectDistributionPayments = $canViewDistributionCollections
            && $canManage
            && $this->permissions->allows($role, 'finance.manage', (int) $lockedWorkspace->getKey());
        $collectionAccounts = $canCollectDistributionPayments
            ? DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('is_active', true)
                ->where(function ($query) use ($role, $lockedBranch): void {
                    if (in_array($role, ['owner', 'admin'], true)) {
                        $query->whereNull('branch_id')
                            ->orWhere('branch_id', $lockedBranch->getKey());
                    } else {
                        $query->where('branch_id', $lockedBranch->getKey());
                    }
                })
                ->orderBy('name')
                ->get(['id', 'name', 'currency'])
                ->map(static fn ($account): array => [
                    'id' => (int) $account->id,
                    'name' => (string) $account->name,
                    'currency' => strtoupper((string) $account->currency),
                ])
                ->values()
            : collect();
        if ($definition['key'] === 'distribution' && ! $canViewStoreOrders) {
            unset($definition['record_types']['delivery_stop']['fields']['order_reference']);
            unset($definition['record_types']['delivery_run']['fields']['order_references']);
        }
        if ($definition['key'] === 'food_retail' && ! $canViewOperations) {
            unset(
                $definition['record_types']['food_lot']['fields']['store_sku'],
                $definition['record_types']['food_lot']['fields']['supplier_code'],
                $definition['record_types']['food_batch']['fields']['store_sku'],
            );
        }
        if ($definition['key'] === 'recycling' && ! $canViewOperations) {
            unset(
                $definition['record_types']['material_lot']['fields']['store_sku'],
                $definition['record_types']['material_lot']['fields']['store_lot_number'],
                $definition['record_types']['material_lot']['fields']['supplier_code'],
            );
        }
        if ($definition['key'] === 'bakery_grains' && ! $canViewOperations) {
            unset($definition['record_types']['production_batch']['fields']['store_sku']);
        }
        if ($definition['key'] === 'wood_mdf' && ! $canViewOperations) {
            unset($definition['record_types']['production_job']['fields']['store_sku']);
        }
        if ($definition['key'] === 'after_sales' && ! $canViewOperations) {
            unset(
                $definition['record_types']['support_case']['fields']['store_sku'],
                $definition['record_types']['support_case']['fields']['rma_reference'],
                $definition['record_types']['support_case']['fields']['rma_supplier_code'],
            );
        }
        $storeWarehouseOptionLabels = [];
        if ($definition['key'] === 'auto_service') {
            if ($canViewOperations) {
                $storeWarehouses = DB::table('operations_warehouses')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->get(['id', 'name']);
                $storeWarehouseOptionLabels = $storeWarehouses
                    ->mapWithKeys(static fn ($warehouse): array => [
                        (string) $warehouse->id => (string) $warehouse->name,
                    ])
                    ->all();
                $definition['record_types']['part_request']['fields']['store_warehouse_id']['options'] = $storeWarehouses
                    ->map(static fn ($warehouse): string => (string) $warehouse->id)
                    ->all();
                $definition['record_types']['part_request']['fields']['store_warehouse_id']['option_labels'] = $storeWarehouseOptionLabels;
            } else {
                unset(
                    $definition['record_types']['part_request']['fields']['store_sku'],
                    $definition['record_types']['part_request']['fields']['store_warehouse_id'],
                    $definition['record_types']['part_request']['fields']['store_lot_number'],
                    $definition['record_types']['part_request']['fields']['store_serial_numbers'],
                );
            }
        }
        $baseQuery = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('domain_key', $definition['key']);
        $filteredQuery = clone $baseQuery;
        $search = trim((string) ($filters['q'] ?? ''));
        $recordTypeFilter = trim((string) ($filters['record_type'] ?? ''));
        $statusFilter = trim((string) ($filters['status'] ?? ''));

        if ($search !== '') {
            $filteredQuery->where(static function ($query) use ($search): void {
                $query->where('title', 'like', '%'.$search.'%')
                    ->orWhere('reference', 'like', '%'.$search.'%');
            });
        }

        if ($recordTypeFilter !== '') {
            $filteredQuery->where('record_type', $recordTypeFilter);
        }

        if ($statusFilter !== '') {
            $filteredQuery->where('status', $statusFilter);
        }

        $perPage = 25;
        $filteredTotal = (clone $filteredQuery)->count();
        $lastPage = max(1, (int) ceil($filteredTotal / $perPage));
        $currentPage = min(max(1, (int) ($filters['page'] ?? 1)), $lastPage);
        $items = (clone $filteredQuery)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->offset(($currentPage - 1) * $perPage)
            ->limit($perPage)
            ->get();
        $pagination = [
            'currentPage' => $currentPage,
            'lastPage' => $lastPage,
            'perPage' => $perPage,
            'total' => $filteredTotal,
            'from' => $filteredTotal === 0 ? 0 : (($currentPage - 1) * $perPage) + 1,
            'to' => min($currentPage * $perPage, $filteredTotal),
        ];

        $linkedProductsById = [];
        if ($canViewOperations) {
            $linkedProductIds = $items
                ->pluck('linked_product_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($linkedProductIds !== []) {
                $linkedProductsById = DB::table('operations_products')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->whereIn('id', $linkedProductIds)
                    ->get(['id', 'sku', 'name', 'status', 'unit', 'tracking_mode'])
                    ->keyBy('id')
                    ->map(static fn ($product): array => [
                        'id' => (int) $product->id,
                        'sku' => (string) $product->sku,
                        'name' => (string) $product->name,
                        'status' => (string) $product->status,
                        'unit' => (string) $product->unit,
                        'trackingMode' => (string) $product->tracking_mode,
                        'branchOnHand' => '0.0000',
                    ])
                    ->all();

                // A linked product is Workspace-wide, but this operational
                // summary must remain scoped to warehouses in the selected
                // branch and must never be presented as available stock.
                $branchStockRows = DB::table('operations_stock_balances as balances')
                    ->join('operations_warehouses as warehouses', function ($join) use (
                        $lockedBranch,
                    ): void {
                        $join->on('warehouses.id', '=', 'balances.warehouse_id')
                            ->on('warehouses.tenant_id', '=', 'balances.tenant_id')
                            ->on('warehouses.workspace_id', '=', 'balances.workspace_id')
                            ->where('warehouses.branch_id', $lockedBranch->getKey());
                    })
                    ->where('balances.tenant_id', $tenant->getKey())
                    ->where('balances.workspace_id', $lockedWorkspace->getKey())
                    ->whereIn('balances.product_id', $linkedProductIds)
                    ->get(['balances.product_id', 'balances.quantity']);

                foreach ($branchStockRows as $stockRow) {
                    $productId = (int) $stockRow->product_id;
                    if (! isset($linkedProductsById[$productId])) {
                        continue;
                    }

                    $linkedProductsById[$productId]['branchOnHand'] = Decimal::add(
                        (string) $linkedProductsById[$productId]['branchOnHand'],
                        (string) $stockRow->quantity,
                    );
                }
            }
        }

        $linkedStockReservationsById = [];
        if ($definition['key'] === 'auto_service' && $canViewOperations) {
            $reservationIds = $items
                ->pluck('linked_stock_reservation_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($reservationIds !== []) {
                $linkedStockReservationsById = DB::table('operations_stock_reservations as reservations')
                    ->leftJoin('operations_warehouses as warehouses', function ($join): void {
                        $join->on('warehouses.id', '=', 'reservations.warehouse_id')
                            ->on('warehouses.tenant_id', '=', 'reservations.tenant_id')
                            ->on('warehouses.workspace_id', '=', 'reservations.workspace_id');
                    })
                    ->where('reservations.tenant_id', $tenant->getKey())
                    ->where('reservations.workspace_id', $lockedWorkspace->getKey())
                    ->where('warehouses.branch_id', $lockedBranch->getKey())
                    ->whereNull('reservations.sale_order_id')
                    ->whereIn('reservations.id', $reservationIds)
                    ->get([
                        'reservations.id',
                        'reservations.reference',
                        'reservations.status',
                        'reservations.quantity',
                        'reservations.warehouse_id',
                        'warehouses.name as warehouse_name',
                    ])
                    ->keyBy('id')
                    ->map(static function ($reservation): array {
                        $status = (string) $reservation->status;

                        return [
                            'id' => (int) $reservation->id,
                            'reference' => (string) ($reservation->reference ?? ''),
                            'status' => $status,
                            'statusLabel' => match ($status) {
                                'reserved' => 'رزرو شده',
                                'consumed' => 'مصرف شده',
                                'released' => 'آزاد شده',
                                default => $status,
                            },
                            'quantity' => Decimal::add((string) $reservation->quantity, '0'),
                            'warehouseId' => (int) $reservation->warehouse_id,
                            'warehouseName' => $reservation->warehouse_name === null
                                ? null
                                : (string) $reservation->warehouse_name,
                        ];
                    })
                    ->all();
            }
        }

        $linkedInventoryLotsByItemId = [];
        if (in_array($definition['key'], ['food_retail', 'recycling', 'bakery_grains'], true) && $canViewOperations) {
            $lotCandidatesByItem = [];
            $lotPairs = [];
            foreach ($items as $workflowItem) {
                $isFoodLot = $definition['key'] === 'food_retail'
                    && in_array($workflowItem->record_type, ['food_lot', 'food_batch'], true);
                $isRecyclingLot = $definition['key'] === 'recycling'
                    && $workflowItem->record_type === 'material_lot';
                $isBakeryBatch = $definition['key'] === 'bakery_grains'
                    && $workflowItem->record_type === 'production_batch';

                if (
                    (! $isFoodLot && ! $isRecyclingLot && ! $isBakeryBatch)
                    || $workflowItem->linked_product_id === null
                ) {
                    continue;
                }

                $productId = (int) $workflowItem->linked_product_id;
                $product = $linkedProductsById[$productId] ?? null;
                $details = is_array($workflowItem->details) ? $workflowItem->details : [];
                $referenceKey = $isRecyclingLot
                    ? 'store_lot_number'
                    : ($isBakeryBatch
                        ? 'production_lot'
                        : ($workflowItem->record_type === 'food_batch' ? 'batch_reference' : 'lot_reference'));
                $expiryKey = $isRecyclingLot
                    ? null
                    : ($isBakeryBatch
                        ? 'best_before'
                        : ($workflowItem->record_type === 'food_batch' ? 'best_before' : 'expires_on'));
                $lotNumber = trim((string) ($details[$referenceKey] ?? ''));

                if (! $product || $product['trackingMode'] !== 'lot' || $lotNumber === '') {
                    continue;
                }

                $normalizedLot = Str::lower($lotNumber);
                $pairKey = $productId.'|'.$normalizedLot;
                $expectedExpiry = null;
                if ($expiryKey !== null && isset($details[$expiryKey])) {
                    try {
                        $expectedExpiry = CarbonImmutable::parse((string) $details[$expiryKey])->toDateString();
                    } catch (\Throwable) {
                        // Malformed legacy JSON must not break the workflow page.
                        $expectedExpiry = null;
                    }
                }

                $lotCandidatesByItem[(int) $workflowItem->getKey()] = [
                    'pairKey' => $pairKey,
                    'productId' => $productId,
                    'lotNumber' => $lotNumber,
                    'expectedExpiry' => $expectedExpiry,
                ];
                $lotPairs[$pairKey] = [
                    'productId' => $productId,
                    'normalizedLot' => $normalizedLot,
                ];
            }

            if ($lotPairs !== []) {
                $traceQuery = DB::table('operations_inventory_traceability_units as trace_units')
                    ->join('operations_warehouses as trace_warehouses', function ($join) use (
                        $lockedBranch,
                    ): void {
                        $join->on('trace_warehouses.id', '=', 'trace_units.warehouse_id')
                            ->on('trace_warehouses.tenant_id', '=', 'trace_units.tenant_id')
                            ->on('trace_warehouses.workspace_id', '=', 'trace_units.workspace_id')
                            ->where('trace_warehouses.branch_id', $lockedBranch->getKey());
                    })
                    ->where('trace_units.tenant_id', $tenant->getKey())
                    ->where('trace_units.workspace_id', $lockedWorkspace->getKey())
                    ->where('trace_units.tracking_mode', 'lot')
                    ->whereIn(
                        'trace_units.product_id',
                        array_values(array_unique(array_column($lotPairs, 'productId'))),
                    )
                    ->where(function ($query) use ($lotPairs): void {
                        foreach ($lotPairs as $pair) {
                            $query->orWhere(function ($pairQuery) use ($pair): void {
                                $pairQuery->where('trace_units.product_id', $pair['productId'])
                                    ->whereRaw('LOWER(trace_units.lot_number) = ?', [$pair['normalizedLot']]);
                            });
                        }
                    });

                $traceRows = $traceQuery
                    ->select('trace_units.product_id')
                    ->selectRaw('LOWER(trace_units.lot_number) AS normalized_lot_number')
                    ->selectRaw('MIN(trace_units.lot_number) AS canonical_lot_number')
                    ->selectRaw('COUNT(*) AS trace_unit_count')
                    ->selectRaw("COALESCE(SUM(trace_units.remaining_quantity), '0.0000') AS physical_remaining")
                    ->selectRaw('MIN(trace_units.expires_on) AS earliest_expiry')
                    ->selectRaw('MAX(trace_units.expires_on) AS latest_expiry')
                    ->selectRaw(
                        'COALESCE(SUM(CASE WHEN trace_units.expires_on IS NOT NULL AND trace_units.expires_on < ? THEN trace_units.remaining_quantity ELSE 0 END), 0) AS expired_remaining',
                        [CarbonImmutable::today()->toDateString()],
                    )
                    ->selectRaw(
                        'COALESCE(SUM(CASE WHEN trace_units.expires_on IS NOT NULL AND trace_units.expires_on < ? AND trace_units.remaining_quantity > 0 THEN 1 ELSE 0 END), 0) AS expired_unit_count',
                        [CarbonImmutable::today()->toDateString()],
                    )
                    ->groupBy('trace_units.product_id')
                    ->groupByRaw('LOWER(trace_units.lot_number)')
                    ->get()
                    ->keyBy(static fn ($row): string => (int) $row->product_id.'|'.Str::lower((string) $row->normalized_lot_number)
                    );

                foreach ($lotCandidatesByItem as $itemId => $candidate) {
                    $traceRow = $traceRows->get($candidate['pairKey']);
                    if (! $traceRow) {
                        $linkedInventoryLotsByItemId[$itemId] = [
                            'matched' => false,
                            'lotNumber' => $candidate['lotNumber'],
                            'traceUnitCount' => 0,
                            'physicalRemaining' => '0.0000',
                            'earliestExpiry' => null,
                            'latestExpiry' => null,
                            'expiredRemaining' => '0.0000',
                            'expiredUnitCount' => 0,
                            'expiryMismatch' => null,
                        ];

                        continue;
                    }

                    $earliestExpiry = $traceRow->earliest_expiry === null
                        ? null
                        : CarbonImmutable::parse((string) $traceRow->earliest_expiry)->toDateString();
                    $latestExpiry = $traceRow->latest_expiry === null
                        ? null
                        : CarbonImmutable::parse((string) $traceRow->latest_expiry)->toDateString();
                    $expectedExpiry = $candidate['expectedExpiry'];

                    $linkedInventoryLotsByItemId[$itemId] = [
                        'matched' => true,
                        'lotNumber' => (string) $traceRow->canonical_lot_number,
                        'traceUnitCount' => (int) $traceRow->trace_unit_count,
                        'physicalRemaining' => Decimal::add((string) $traceRow->physical_remaining, '0'),
                        'earliestExpiry' => $earliestExpiry,
                        'latestExpiry' => $latestExpiry,
                        'expiredRemaining' => Decimal::add((string) $traceRow->expired_remaining, '0'),
                        'expiredUnitCount' => (int) $traceRow->expired_unit_count,
                        'expiryMismatch' => $expectedExpiry !== null
                            && ($earliestExpiry !== $expectedExpiry || $latestExpiry !== $expectedExpiry),
                    ];
                }
            }
        }

        $linkedInventorySerialByItemId = [];
        if ($definition['key'] === 'after_sales' && $canViewOperations) {
            $serialCandidatesByItem = [];
            $serialPairs = [];

            foreach ($items as $workflowItem) {
                if ($workflowItem->record_type !== 'support_case') {
                    continue;
                }

                $itemId = (int) $workflowItem->getKey();
                $linkedInventorySerialByItemId[$itemId] = [
                    'matched' => false,
                    'traceUnitCount' => 0,
                    'physicalRemaining' => '0.0000',
                ];
                if ($workflowItem->linked_product_id === null) {
                    continue;
                }

                $productId = (int) $workflowItem->linked_product_id;
                $product = $linkedProductsById[$productId] ?? null;
                if (! $product || $product['trackingMode'] !== 'serial') {
                    continue;
                }

                $details = is_array($workflowItem->details) ? $workflowItem->details : [];
                $serialNumber = trim((string) ($details['serial_number'] ?? ''));
                if ($serialNumber === '') {
                    continue;
                }

                $normalizedSerialNumber = Str::lower($serialNumber);
                $pairKey = $productId.'|'.$normalizedSerialNumber;
                $serialCandidatesByItem[$itemId] = ['pairKey' => $pairKey];
                $serialPairs[$pairKey] = [
                    'productId' => $productId,
                    'serialNumber' => $normalizedSerialNumber,
                ];
            }

            if ($serialPairs !== []) {
                // Keep the database predicate branch-scoped, but aggregate in PHP.
                // This avoids MySQL/SQLite differences around grouped expressions and
                // aliased LOWER(TRIM(...)) columns while retaining bounded pair lookup.
                $serialTraceRows = DB::table('operations_inventory_traceability_units as trace_units')
                    ->join('operations_warehouses as trace_warehouses', function ($join) use (
                        $lockedBranch,
                    ): void {
                        $join->on('trace_warehouses.id', '=', 'trace_units.warehouse_id')
                            ->on('trace_warehouses.tenant_id', '=', 'trace_units.tenant_id')
                            ->on('trace_warehouses.workspace_id', '=', 'trace_units.workspace_id')
                            ->where('trace_warehouses.branch_id', $lockedBranch->getKey());
                    })
                    ->where('trace_units.tenant_id', $tenant->getKey())
                    ->where('trace_units.workspace_id', $lockedWorkspace->getKey())
                    ->where('trace_units.tracking_mode', 'serial')
                    ->where(function ($query) use ($serialPairs): void {
                        foreach ($serialPairs as $pair) {
                            $query->orWhere(function ($pairQuery) use ($pair): void {
                                $pairQuery->where('trace_units.product_id', $pair['productId'])
                                    ->whereRaw('LOWER(TRIM(trace_units.serial_number)) = ?', [$pair['serialNumber']]);
                            });
                        }
                    })
                    ->get([
                        'trace_units.product_id',
                        'trace_units.serial_number',
                        'trace_units.remaining_quantity',
                    ]);

                $serialTraceByPair = [];
                foreach ($serialTraceRows as $traceRow) {
                    $pairKey = (int) $traceRow->product_id.'|'.Str::lower(trim((string) $traceRow->serial_number));
                    $summary = $serialTraceByPair[$pairKey] ?? [
                        'traceUnitCount' => 0,
                        'physicalRemaining' => '0.0000',
                    ];
                    $summary['traceUnitCount']++;
                    $summary['physicalRemaining'] = Decimal::add(
                        $summary['physicalRemaining'],
                        (string) $traceRow->remaining_quantity,
                    );
                    $serialTraceByPair[$pairKey] = $summary;
                }

                foreach ($serialCandidatesByItem as $itemId => $candidate) {
                    $traceRow = $serialTraceByPair[$candidate['pairKey']] ?? null;
                    $linkedInventorySerialByItemId[$itemId] = [
                        'matched' => $traceRow !== null,
                        'traceUnitCount' => $traceRow['traceUnitCount'] ?? 0,
                        'physicalRemaining' => $traceRow['physicalRemaining'] ?? '0.0000',
                    ];
                }
            }
        }

        $linkedSuppliersById = [];
        if ($canViewOperations) {
            $linkedSupplierPartyIds = $items
                ->pluck('linked_supplier_party_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($linkedSupplierPartyIds !== []) {
                $linkedSuppliersById = DB::table('operations_parties')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->whereIn('id', $linkedSupplierPartyIds)
                    ->whereIn('type', ['supplier', 'both'])
                    ->get(['id', 'code', 'name', 'status'])
                    ->keyBy('id')
                    ->map(static fn ($supplier): array => [
                        'id' => (int) $supplier->id,
                        'code' => (string) ($supplier->code ?? ''),
                        'name' => (string) $supplier->name,
                        'status' => (string) $supplier->status,
                    ])
                    ->all();
            }
        }

        $statusCounts = (clone $baseQuery)
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(static fn ($count): int => (int) $count)
            ->all();

        $deliveryLinesByStop = [];
        $collectionSummariesByOrder = [];
        $sportsAttendanceSummaries = [];
        $sportsAttendanceSummaryLimited = false;

        if ($definition['key'] === 'sports_facility') {
            $bookingReferences = $items
                ->filter(static fn (IndustryWorkflowItem $item): bool => $item->record_type === 'facility_booking')
                ->map(static fn (IndustryWorkflowItem $item): string => Str::lower(trim((string) (($item->details ?? [])['booking_reference'] ?? '')))
                )
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($bookingReferences !== []) {
                // The summary is intentionally aggregate-only. Select no member
                // reference or other detail fields. Filter to the visible bookings
                // in SQL before applying the bounded scan so unrelated attendance
                // cannot exhaust this page's reporting cap.
                $attendanceReferenceExpression = match (DB::connection()->getDriverName()) {
                    'mysql' => "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(industry_workflow_items.details, '$.booking_reference'))))",
                    'sqlite' => "LOWER(TRIM(json_extract(industry_workflow_items.details, '$.booking_reference')))",
                    default => null,
                };

                $attendanceQuery = (clone $baseQuery)
                    ->where('record_type', 'attendance_entry')
                    ->where('status', 'recorded');

                if ($attendanceReferenceExpression !== null) {
                    $placeholders = implode(',', array_fill(0, count($bookingReferences), '?'));
                    $attendanceQuery->whereRaw(
                        $attendanceReferenceExpression.' IN ('.$placeholders.')',
                        $bookingReferences,
                    );
                }

                $attendanceRows = $attendanceQuery
                    ->orderBy('id')
                    ->limit(10001)
                    ->get([
                        'details->booking_reference as booking_reference',
                        'details->attendance_result as attendance_result',
                    ]);

                $sportsAttendanceSummaryLimited = $attendanceRows->count() > 10000;
                if (! $sportsAttendanceSummaryLimited) {
                    foreach ($attendanceRows as $attendanceRow) {
                        $bookingReference = Str::lower(trim((string) ($attendanceRow->booking_reference ?? '')));
                        if ($bookingReference === '' || ! in_array($bookingReference, $bookingReferences, true)) {
                            continue;
                        }

                        $sportsAttendanceSummaries[$bookingReference] ??= [
                            'total' => 0,
                            'present' => 0,
                            'late' => 0,
                        ];
                        $sportsAttendanceSummaries[$bookingReference]['total']++;
                        if ($attendanceRow->attendance_result === 'present') {
                            $sportsAttendanceSummaries[$bookingReference]['present']++;
                        } elseif ($attendanceRow->attendance_result === 'late') {
                            $sportsAttendanceSummaries[$bookingReference]['late']++;
                        }
                    }
                }
            }
        }

        if ($definition['key'] === 'distribution' && $canViewStoreOrders) {
            $deliveryStopIds = $items
                ->filter(static fn (IndustryWorkflowItem $item): bool => $item->record_type === 'delivery_stop' && $item->linked_sales_order_id !== null
                )
                ->modelKeys();

            if ($deliveryStopIds !== []) {
                if ($canViewDistributionCollections) {
                    $deliveryOrderIds = $items
                        ->filter(static fn (IndustryWorkflowItem $item): bool => $item->record_type === 'delivery_stop' && $item->linked_sales_order_id !== null
                        )
                        ->map(static fn (IndustryWorkflowItem $item): int => (int) $item->linked_sales_order_id)
                        ->unique()
                        ->values()
                        ->all();

                    if ($deliveryOrderIds !== []) {
                        $receivables = DB::table('financial_receivables as receivables')
                            ->join('operations_sales_orders as sales_orders', function ($join): void {
                                $join->on('sales_orders.id', '=', 'receivables.sale_order_id')
                                    ->on('sales_orders.tenant_id', '=', 'receivables.tenant_id')
                                    ->on('sales_orders.workspace_id', '=', 'receivables.workspace_id');
                            })
                            ->join('operations_warehouses as sales_warehouses', function ($join): void {
                                $join->on('sales_warehouses.id', '=', 'sales_orders.warehouse_id')
                                    ->on('sales_warehouses.tenant_id', '=', 'sales_orders.tenant_id')
                                    ->on('sales_warehouses.workspace_id', '=', 'sales_orders.workspace_id');
                            })
                            ->join('ledger_entries as receivable_journals', function ($join): void {
                                $join->on('receivable_journals.id', '=', 'receivables.journal_entry_id')
                                    ->on('receivable_journals.tenant_id', '=', 'receivables.tenant_id')
                                    ->on('receivable_journals.workspace_id', '=', 'receivables.workspace_id');
                            })
                            ->where('receivables.tenant_id', $tenant->getKey())
                            ->where('receivables.workspace_id', $lockedWorkspace->getKey())
                            ->where('receivables.branch_id', $lockedBranch->getKey())
                            ->whereIn('receivables.sale_order_id', $deliveryOrderIds)
                            ->whereIn('receivables.status', ['open', 'partially_paid', 'paid'])
                            ->where('sales_orders.status', 'posted')
                            ->whereNotNull('sales_orders.posted_at')
                            ->where('sales_warehouses.branch_id', $lockedBranch->getKey())
                            ->where('receivable_journals.branch_id', $lockedBranch->getKey())
                            ->get([
                                'receivables.sale_order_id',
                                'receivables.total_amount',
                                'receivables.received_amount',
                                'receivables.currency',
                                'receivables.status',
                            ]);

                        foreach ($receivables as $receivable) {
                            $totalAmount = Decimal::add((string) $receivable->total_amount, '0');
                            $receivedAmount = Decimal::add((string) $receivable->received_amount, '0');
                            $currency = strtoupper((string) $receivable->currency);
                            $status = (string) $receivable->status;

                            if (
                                Decimal::compare($totalAmount, '0') < 0
                                || Decimal::compare($receivedAmount, '0') < 0
                                || Decimal::compare($receivedAmount, $totalAmount) > 0
                                || strlen($currency) !== 3
                            ) {
                                continue;
                            }

                            $expectedStatus = Decimal::compare($receivedAmount, $totalAmount) === 0
                                ? 'paid'
                                : (Decimal::compare($receivedAmount, '0') === 0 ? 'open' : 'partially_paid');

                            if ($status !== $expectedStatus) {
                                continue;
                            }

                            $collectionSummariesByOrder[(int) $receivable->sale_order_id] = [
                                'totalAmount' => $totalAmount,
                                'receivedAmount' => $receivedAmount,
                                'remainingAmount' => Decimal::subtract($totalAmount, $receivedAmount),
                                'currency' => $currency,
                                'status' => $status,
                            ];
                        }
                    }
                }

                $deliveredTotals = DB::table('industry_delivery_stop_lines as delivery_lines')
                    ->join('industry_workflow_items as delivery_stops', function ($join): void {
                        $join->on('delivery_stops.id', '=', 'delivery_lines.delivery_stop_id')
                            ->on('delivery_stops.tenant_id', '=', 'delivery_lines.tenant_id')
                            ->on('delivery_stops.workspace_id', '=', 'delivery_lines.workspace_id');
                    })
                    ->where('delivery_lines.tenant_id', $tenant->getKey())
                    ->where('delivery_lines.workspace_id', $lockedWorkspace->getKey())
                    ->where('delivery_lines.branch_id', $lockedBranch->getKey())
                    ->where('delivery_stops.branch_id', $lockedBranch->getKey())
                    ->whereColumn('delivery_stops.linked_sales_order_id', 'delivery_lines.sales_order_id')
                    ->where('delivery_stops.domain_key', 'distribution')
                    ->where('delivery_stops.record_type', 'delivery_stop')
                    ->whereNotIn('delivery_stops.status', ['failed', 'cancelled'])
                    ->select('delivery_lines.sales_order_item_id')
                    ->selectRaw('SUM(delivery_lines.quantity_delivered) AS delivered_quantity')
                    ->groupBy('delivery_lines.sales_order_item_id');

                $lineRows = DB::table('industry_workflow_items as stops')
                    ->join('operations_sales_orders as sales_orders', function ($join): void {
                        $join->on('sales_orders.id', '=', 'stops.linked_sales_order_id')
                            ->on('sales_orders.tenant_id', '=', 'stops.tenant_id')
                            ->on('sales_orders.workspace_id', '=', 'stops.workspace_id');
                    })
                    ->join('operations_warehouses as sales_warehouses', function ($join): void {
                        $join->on('sales_warehouses.id', '=', 'sales_orders.warehouse_id')
                            ->on('sales_warehouses.tenant_id', '=', 'sales_orders.tenant_id')
                            ->on('sales_warehouses.workspace_id', '=', 'sales_orders.workspace_id');
                    })
                    ->join('operations_sales_order_items as order_lines', function ($join): void {
                        $join->on('order_lines.tenant_id', '=', 'stops.tenant_id')
                            ->on('order_lines.workspace_id', '=', 'stops.workspace_id')
                            ->on('order_lines.sale_order_id', '=', 'stops.linked_sales_order_id');
                    })
                    ->join('operations_products as products', function ($join): void {
                        $join->on('products.tenant_id', '=', 'order_lines.tenant_id')
                            ->on('products.workspace_id', '=', 'order_lines.workspace_id')
                            ->on('products.id', '=', 'order_lines.product_id');
                    })
                    ->leftJoin('operations_units as base_units', function ($join): void {
                        $join->on('base_units.tenant_id', '=', 'products.tenant_id')
                            ->on('base_units.workspace_id', '=', 'products.workspace_id')
                            ->on('base_units.id', '=', 'products.unit_id');
                    })
                    ->leftJoin('operations_units as entered_units', function ($join): void {
                        $join->on('entered_units.tenant_id', '=', 'order_lines.tenant_id')
                            ->on('entered_units.workspace_id', '=', 'order_lines.workspace_id')
                            ->on('entered_units.id', '=', 'order_lines.entered_unit_id');
                    })
                    ->leftJoinSub(
                        $deliveredTotals,
                        'delivery_totals',
                        'delivery_totals.sales_order_item_id',
                        '=',
                        'order_lines.id',
                    )
                    ->leftJoin('industry_delivery_stop_lines as current_delivery_lines', function ($join): void {
                        $join->on('current_delivery_lines.tenant_id', '=', 'stops.tenant_id')
                            ->on('current_delivery_lines.workspace_id', '=', 'stops.workspace_id')
                            ->on('current_delivery_lines.branch_id', '=', 'stops.branch_id')
                            ->on('current_delivery_lines.delivery_stop_id', '=', 'stops.id')
                            ->on('current_delivery_lines.sales_order_id', '=', 'stops.linked_sales_order_id')
                            ->on('current_delivery_lines.sales_order_item_id', '=', 'order_lines.id');
                    })
                    ->where('stops.tenant_id', $tenant->getKey())
                    ->where('stops.workspace_id', $lockedWorkspace->getKey())
                    ->where('stops.branch_id', $lockedBranch->getKey())
                    ->where('stops.domain_key', 'distribution')
                    ->where('stops.record_type', 'delivery_stop')
                    ->where('sales_orders.status', 'posted')
                    ->whereNotNull('sales_orders.posted_at')
                    ->where('sales_warehouses.branch_id', $lockedBranch->getKey())
                    ->whereIn('stops.id', $deliveryStopIds)
                    ->whereColumn('order_lines.sale_order_id', 'stops.linked_sales_order_id')
                    ->where('products.type', 'product')
                    ->orderBy('stops.id')
                    ->orderBy('order_lines.id')
                    ->get([
                        'stops.id as delivery_stop_id',
                        'order_lines.id as order_item_id',
                        'order_lines.quantity as ordered_quantity',
                        'order_lines.entered_quantity',
                        'order_lines.returned_quantity',
                        'products.sku',
                        'products.name as product_name',
                        'products.unit as legacy_unit_name',
                        'base_units.name as current_base_unit_name',
                        'base_units.symbol as current_base_unit_symbol',
                        'entered_units.name as entered_unit_name',
                        'current_delivery_lines.base_unit_name as snapshot_base_unit_name',
                        'current_delivery_lines.base_unit_symbol as snapshot_base_unit_symbol',
                        'current_delivery_lines.quantity_delivered as current_delivered_quantity',
                        'delivery_totals.delivered_quantity as total_delivered_quantity',
                    ]);

                foreach ($lineRows as $lineRow) {
                    $stopId = (int) $lineRow->delivery_stop_id;
                    $ordered = Decimal::add((string) $lineRow->ordered_quantity, '0');
                    $current = Decimal::add((string) ($lineRow->current_delivered_quantity ?? '0'), '0');
                    $total = Decimal::add((string) ($lineRow->total_delivered_quantity ?? '0'), '0');
                    $elsewhere = Decimal::compare($total, $current) >= 0
                        ? Decimal::subtract($total, $current)
                        : '0.0000';
                    $returned = Decimal::add((string) $lineRow->returned_quantity, '0');
                    $resolvedTotal = Decimal::add($total, $returned);
                    $resolvedElsewhere = Decimal::add($elsewhere, $returned);
                    $remaining = Decimal::compare($ordered, $resolvedTotal) >= 0
                        ? Decimal::subtract($ordered, $resolvedTotal)
                        : '0.0000';
                    $maximumThisStop = Decimal::compare($ordered, $resolvedElsewhere) >= 0
                        ? Decimal::subtract($ordered, $resolvedElsewhere)
                        : '0.0000';

                    $deliveryLinesByStop[$stopId][] = [
                        'orderItemId' => (int) $lineRow->order_item_id,
                        'sku' => (string) $lineRow->sku,
                        'productName' => (string) $lineRow->product_name,
                        'orderedQuantity' => $ordered,
                        'returnedQuantity' => $returned,
                        'deliveredQuantity' => $current,
                        'deliveredElsewhereQuantity' => $elsewhere,
                        'totalDeliveredQuantity' => $total,
                        'remainingQuantity' => $remaining,
                        'maximumQuantity' => $maximumThisStop,
                        'baseUnit' => (string) (
                            $lineRow->snapshot_base_unit_name
                            ?: $lineRow->current_base_unit_name
                            ?: $lineRow->legacy_unit_name
                        ),
                        'baseUnitSymbol' => $lineRow->snapshot_base_unit_symbol
                            ?: $lineRow->current_base_unit_symbol,
                        'enteredQuantity' => $lineRow->entered_quantity === null
                            ? null
                            : Decimal::add((string) $lineRow->entered_quantity, '0'),
                        'enteredUnit' => $lineRow->entered_unit_name,
                    ];
                }
            }
        }

        $itemsPayload = $items->map(function (IndustryWorkflowItem $item) use (
            $definition,
            $canManage,
            $canViewStoreOrders,
            $deliveryLinesByStop,
            $canViewDistributionCollections,
            $collectionSummariesByOrder,
            $sportsAttendanceSummaries,
            $sportsAttendanceSummaryLimited,
            $canCollectDistributionPayments,
            $canViewOperations,
            $canManageOperations,
            $linkedProductsById,
            $linkedSuppliersById,
            $linkedInventoryLotsByItemId,
            $linkedInventorySerialByItemId,
            $linkedStockReservationsById,
            $storeWarehouseOptionLabels,
        ): array {
            $record = IndustryWorkflowCatalog::forRecordType($definition['key'], $item->record_type);
            if (
                $definition['key'] === 'auto_service'
                && $item->record_type === 'part_request'
                && $canViewOperations
            ) {
                $record['fields']['store_warehouse_id']['option_labels'] = $storeWarehouseOptionLabels;
            }
            $statusLabels = $record['statuses'];
            $details = $item->details ?? [];
            $restrictedOrderFields = $item->record_type === 'delivery_stop'
                ? ['order_reference']
                : ($item->record_type === 'delivery_run' ? ['order_references'] : []);
            $detailRows = [];
            foreach ($details as $key => $value) {
                if (
                    (! $canViewStoreOrders && in_array($key, $restrictedOrderFields, true))
                    || (! $canViewOperations && in_array($key, [
                        'store_sku', 'store_warehouse_id', 'store_lot_number', 'store_serial_numbers',
                        'supplier_code', 'rma_reference', 'rma_supplier_code',
                    ], true))
                ) {
                    continue;
                }

                $field = $record['fields'][$key] ?? [];
                $optionLabels = $field['option_labels'] ?? [];
                $displayValue = is_string($value) && array_key_exists($value, $optionLabels)
                    ? $optionLabels[$value]
                    : $value;

                $detailRows[] = [
                    'key' => (string) $key,
                    'label' => $field['label'] ?? (string) $key,
                    'value' => $displayValue,
                ];
            }

            $editableDetails = $canManage ? ($item->details ?? []) : [];
            if (! $canViewStoreOrders) {
                foreach ($restrictedOrderFields as $restrictedField) {
                    unset($editableDetails[$restrictedField]);
                }
            }
            if (! $canViewOperations) {
                unset(
                    $editableDetails['store_sku'],
                    $editableDetails['store_warehouse_id'],
                    $editableDetails['store_lot_number'],
                    $editableDetails['store_serial_numbers'],
                    $editableDetails['supplier_code'],
                    $editableDetails['rma_reference'],
                    $editableDetails['rma_supplier_code'],
                );
            }

            return [
                'id' => (int) $item->getKey(),
                'reference' => $item->reference,
                'recordType' => $item->record_type,
                'recordTypeLabel' => $record['label'],
                'title' => $item->title,
                'contactName' => $definition['key'] === 'medical_practice' ? null : $item->contact_name,
                'contactPhone' => $definition['key'] === 'medical_practice' ? null : $item->contact_phone,
                'scheduledAt' => $item->scheduled_at?->toIso8601String(),
                'dueOn' => $item->due_on?->toDateString(),
                'quantity' => $item->quantity === null ? null : (string) $item->quantity,
                'unit' => $item->unit,
                'amount' => $item->amount === null ? null : (string) $item->amount,
                'currency' => $item->currency,
                'status' => $item->status,
                'statusLabel' => $statusLabels[$item->status] ?? $item->status,
                'details' => $detailRows,
                'editableDetails' => $editableDetails,
                'linkedProduct' => $canViewOperations && $item->linked_product_id !== null
                    ? ($linkedProductsById[(int) $item->linked_product_id] ?? null)
                    : null,
                'linkedStockReservation' => $canViewOperations
                    && $definition['key'] === 'auto_service'
                    && $item->record_type === 'part_request'
                    && $item->linked_stock_reservation_id !== null
                    ? ($linkedStockReservationsById[(int) $item->linked_stock_reservation_id] ?? null)
                    : null,
                'linkedSupplier' => $canViewOperations && $item->linked_supplier_party_id !== null
                    ? ($linkedSuppliersById[(int) $item->linked_supplier_party_id] ?? null)
                    : null,
                'linkedInventoryLot' => $canViewOperations
                    && (
                        in_array($item->record_type, ['food_lot', 'food_batch'], true)
                        || ($definition['key'] === 'recycling' && $item->record_type === 'material_lot')
                        || ($definition['key'] === 'bakery_grains' && $item->record_type === 'production_batch')
                    )
                    ? ($linkedInventoryLotsByItemId[(int) $item->getKey()] ?? null)
                    : null,
                'linkedInventorySerial' => $canViewOperations
                    && $definition['key'] === 'after_sales'
                    && $item->record_type === 'support_case'
                    ? ($linkedInventorySerialByItemId[(int) $item->getKey()] ?? [
                        'matched' => false,
                        'traceUnitCount' => 0,
                        'physicalRemaining' => '0.0000',
                    ])
                    : null,
                'deliveryLines' => $definition['key'] === 'distribution'
                    && $canViewStoreOrders
                    && $item->record_type === 'delivery_stop'
                    ? ($deliveryLinesByStop[(int) $item->getKey()] ?? [])
                    : null,
                // Monetary summaries are separate from Store data and require
                // the additional finance.view permission for this branch.
                'collectionSummary' => $definition['key'] === 'distribution'
                    && $canViewDistributionCollections
                    && $item->record_type === 'delivery_stop'
                    && $item->linked_sales_order_id !== null
                    ? ($collectionSummariesByOrder[(int) $item->linked_sales_order_id] ?? null)
                    : null,
                'canCollectPayment' => $canCollectDistributionPayments
                    && $item->record_type === 'delivery_stop'
                    && $item->linked_sales_order_id !== null
                    && in_array($item->status, ['partially_delivered', 'delivered'], true)
                    && in_array(
                        (string) ($collectionSummariesByOrder[(int) $item->linked_sales_order_id]['status'] ?? ''),
                        ['open', 'partially_paid'],
                        true,
                    ),
                'attendanceSummary' => $definition['key'] === 'sports_facility'
                    && $item->record_type === 'facility_booking'
                    ? (function () use ($details, $sportsAttendanceSummaries, $sportsAttendanceSummaryLimited): array {
                        if ($sportsAttendanceSummaryLimited) {
                            return ['limited' => true];
                        }

                        $bookingReference = Str::lower(trim((string) ($details['booking_reference'] ?? '')));
                        $summary = $sportsAttendanceSummaries[$bookingReference] ?? [
                            'total' => 0,
                            'present' => 0,
                            'late' => 0,
                        ];
                        $capacity = isset($details['capacity']) ? (int) $details['capacity'] : null;
                        $summary['capacity'] = $capacity;
                        $summary['remainingCapacity'] = $capacity === null
                            ? null
                            : max(0, $capacity - (int) $summary['total']);
                        $summary['overCapacity'] = $capacity !== null
                            && (int) $summary['total'] > $capacity;
                        $summary['limited'] = false;

                        return $summary;
                    })()
                    : null,
                'revision' => (int) $item->revision,
                'updatedAt' => $item->updated_at?->toIso8601String(),
                'transitions' => $canManage
                    ? array_map(
                        static fn (string $status): array => [
                            'key' => $status,
                            'label' => $statusLabels[$status] ?? $status,
                        ],
                        array_values(array_filter(
                            IndustryWorkflowCatalog::allowedTransitions($definition['key'], $item->record_type, $item->status),
                            static function (string $status) use ($definition, $item, $canManageOperations): bool {
                                if ($definition['key'] !== 'auto_service') {
                                    return true;
                                }

                                if ($item->record_type === 'labor_entry') {
                                    return $canManageOperations || ! in_array($status, ['approved', 'rejected'], true);
                                }

                                if ($item->record_type !== 'part_request' || $canManageOperations) {
                                    return true;
                                }

                                // Reservation, consumption and release mutate the
                                // canonical Store stock ledger and require operations.manage.
                                if ($item->status === 'reserved') {
                                    return false;
                                }

                                return $status !== 'reserved';
                            },
                        )),
                    )
                    : [],
            ];
        })->values()->all();

        $events = IndustryWorkflowEvent::query()
            ->with(['actor:id,name', 'item:id,record_type,title'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->whereIn('item_id', $items->modelKeys())
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(static function (IndustryWorkflowEvent $event) use (
                $definition,
                $canViewStoreOrders,
                $canViewOperations,
            ): array {
                $record = IndustryWorkflowCatalog::forRecordType(
                    $definition['key'],
                    (string) $event->item?->record_type,
                );

                return [
                    'id' => (int) $event->getKey(),
                    'itemId' => (int) $event->item_id,
                    'revision' => (int) $event->revision,
                    'eventType' => $event->event_type,
                    'fromStatus' => $event->from_status,
                    'fromStatusLabel' => $event->from_status === null
                        ? null
                        : ($record['statuses'][$event->from_status] ?? $event->from_status),
                    'toStatus' => $event->to_status,
                    'toStatusLabel' => $record['statuses'][$event->to_status] ?? $event->to_status,
                    'changedFields' => in_array($event->event_type, ['details_updated', 'delivery_lines_updated'], true)
                        ? array_values(array_filter(array_map(
                            static function (string $fieldKey) use ($record, $event, $canViewStoreOrders, $canViewOperations): ?string {
                                if (! $canViewStoreOrders
                                    && $event->item?->record_type === 'delivery_stop'
                                    && $fieldKey === 'order_reference') {
                                    return null;
                                }
                                if (! $canViewStoreOrders
                                    && $event->item?->record_type === 'delivery_run'
                                    && $fieldKey === 'order_references') {
                                    return null;
                                }
                                if (! $canViewOperations && in_array($fieldKey, [
                                    'store_sku', 'store_warehouse_id', 'store_lot_number', 'store_serial_numbers',
                                    'supplier_code', 'rma_reference', 'rma_supplier_code',
                                ], true)) {
                                    return null;
                                }

                                if ($fieldKey === 'delivery_lines') {
                                    return $canViewStoreOrders ? 'اقلام تحویل' : null;
                                }

                                return $record['fields'][$fieldKey]['label'] ?? null;
                            },
                            $event->payload['changed_fields'] ?? [],
                        )))
                        : [],
                    'itemTitle' => $event->item?->title,
                    'actor' => $event->actor?->name ?? 'سامانه',
                    'createdAt' => $event->created_at?->toIso8601String(),
                ];
            })->values()->all();

        $typeOptions = [];
        $statusLabels = [];
        foreach ($definition['record_types'] as $key => $record) {
            $statusLabels += $record['statuses'];
            $typeOptions[] = [
                'key' => $key,
                'label' => $record['label'],
                'initialStatus' => $record['initial_status'],
                'fields' => array_map(
                    static fn (string $fieldKey, array $field): array => [
                        'key' => $fieldKey,
                        'label' => $field['label'],
                        'type' => $field['type'],
                        'required' => (bool) ($field['required'] ?? false),
                        'options' => array_map(
                            static fn (string $option): array => [
                                'value' => $option,
                                'label' => $field['option_labels'][$option] ?? $option,
                            ],
                            $field['options'] ?? [],
                        ),
                    ],
                    array_keys($record['fields']),
                    array_values($record['fields']),
                ),
            ];
        }

        return [
            'workspace' => [
                'id' => (int) $lockedWorkspace->getKey(),
                'name' => $lockedWorkspace->name,
                'profileId' => (string) $profile['id'],
            ],
            'branch' => [
                'id' => (int) $lockedBranch->getKey(),
                'name' => $lockedBranch->name,
            ],
            'definition' => [
                'key' => $definition['key'],
                'title' => $definition['title'],
                'workflowTitle' => $definition['workflow_title'] ?? $definition['title'],
                'description' => $definition['description'],
                'privacyMode' => $definition['privacy_mode'] ?? null,
                'recordTypes' => $typeOptions,
                'statuses' => $statusCounts,
                'statusLabels' => $statusLabels,
                'total' => (clone $baseQuery)->count(),
            ],
            'items' => $itemsPayload,
            'collectionAccounts' => $collectionAccounts->all(),
            'autoServiceResources' => $autoServiceResources->map(fn ($resource): array => [
                'id' => (int) $resource->id,
                'resourceType' => (string) $resource->resource_type,
                'code' => (string) $resource->code,
                'name' => (string) $resource->name,
                'capacityUnits' => (int) $resource->capacity_units,
                'calendarConfigured' => $resource->calendar_configured_at !== null,
                'weeklySchedule' => is_array($resource->weekly_schedule)
                    ? $resource->weekly_schedule
                    : (json_decode((string) $resource->weekly_schedule, true) ?: []),
            ])->values()->all(),
            'canManageOperations' => $canManageOperations,
            'events' => $events,
            'filters' => [
                'q' => $search,
                'record_type' => $recordTypeFilter,
                'status' => $statusFilter,
            ],
            'pagination' => $pagination,
            'canManage' => $canManage,
        ];
    }

    /** @param array<string, mixed> $data */
    /**
     * Saves exact base-unit quantities delivered for a posted sales order line.
     * This is an operational snapshot only; inventory, returns and financial
     * records remain owned by the Store/Sales services.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateDistributionDeliveryLines(
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        User $actor,
        array $data,
    ): IndustryWorkflowItem {
        return DB::transaction(function () use ($workspace, $branch, $item, $actor, $data): IndustryWorkflowItem {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile] = $this->context(
                $workspace,
                $branch,
                $actor,
                true,
            );

            if (($profile['workflow_domain'] ?? null) !== 'distribution') {
                throw new AuthorizationException('ثبت اقلام تحویل فقط در گردش‌کار توزیع مجاز است.');
            }

            $this->assertStoreOrderReadPermission($tenant, $lockedWorkspace, $actor);

            $validated = Validator::make($data, [
                'revision' => ['required', 'integer', 'min:1'],
                'idempotency_key' => ['required', 'string', 'min:20', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
                'items' => ['required', 'array', 'min:1', 'max:100'],
                'items.*.order_item_id' => ['required', 'integer', 'min:1', 'distinct'],
                'items.*.quantity_delivered' => ['required', 'numeric', 'gte:0', 'decimal:0,4', 'max:100000000'],
            ])->validate();

            $lockedItem = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_stop')
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $eventKey = 'distribution-delivery-lines-'.hash('sha256', (string) $validated['idempotency_key']);
            $normalizedLines = collect($validated['items'])
                ->map(static fn (array $line): array => [
                    'order_item_id' => (int) $line['order_item_id'],
                    'quantity_delivered' => Decimal::add((string) $line['quantity_delivered'], '0'),
                ])
                ->sortBy('order_item_id')
                ->values()
                ->all();
            $payloadHash = $this->canonicalPayloadHash([
                'stop_id' => (int) $lockedItem->getKey(),
                'sales_order_id' => (int) $lockedItem->linked_sales_order_id,
                'revision' => (int) $validated['revision'],
                'items' => $normalizedLines,
            ]);

            $existingEvent = IndustryWorkflowEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $eventKey)
                ->lockForUpdate()
                ->first();

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید ثبت اقلام تحویل با اطلاعات متفاوت قابل استفاده نیست.',
                    ]);
                }

                return $lockedItem;
            }

            // Resolve a committed idempotent retry before mutable lifecycle
            // guards: the original request may have succeeded while its response
            // was lost, and the stop may since have advanced to a terminal state.
            if ($lockedItem->linked_sales_order_id === null) {
                throw ValidationException::withMessages([
                    'items' => 'توقف تحویل به سفارش فروش نهایی‌شده متصل نیست.',
                ]);
            }

            if (! in_array($lockedItem->status, ['arrived', 'partially_delivered'], true)) {
                throw ValidationException::withMessages([
                    'items' => 'ثبت یا اصلاح اقلام تحویل فقط پس از ثبت رسیدن توقف و پیش از تحویل نهایی مجاز است.',
                ]);
            }

            if ((int) $lockedItem->revision !== (int) $validated['revision']) {
                throw ValidationException::withMessages([
                    'revision' => 'این توقف توسط کاربر دیگری تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
                ]);
            }

            $order = DB::table('operations_sales_orders as sales_orders')
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.id', '=', 'sales_orders.warehouse_id')
                        ->on('warehouses.tenant_id', '=', 'sales_orders.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'sales_orders.workspace_id');
                })
                ->where('sales_orders.tenant_id', $tenant->getKey())
                ->where('sales_orders.workspace_id', $lockedWorkspace->getKey())
                ->where('sales_orders.id', $lockedItem->linked_sales_order_id)
                ->where('warehouses.branch_id', $lockedBranch->getKey())
                ->where('sales_orders.status', 'posted')
                ->whereNotNull('sales_orders.posted_at')
                ->lockForUpdate()
                ->first(['sales_orders.id', 'sales_orders.number']);

            if (! $order) {
                throw ValidationException::withMessages([
                    'items' => 'سفارش فروش مرتبط دیگر در این شعبه نهایی و معتبر نیست.',
                ]);
            }

            $orderLines = DB::table('operations_sales_order_items as order_lines')
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'order_lines.product_id')
                        ->on('products.tenant_id', '=', 'order_lines.tenant_id')
                        ->on('products.workspace_id', '=', 'order_lines.workspace_id');
                })
                ->leftJoin('operations_units as units', function ($join): void {
                    $join->on('units.id', '=', 'products.unit_id')
                        ->on('units.tenant_id', '=', 'products.tenant_id')
                        ->on('units.workspace_id', '=', 'products.workspace_id');
                })
                ->where('order_lines.tenant_id', $tenant->getKey())
                ->where('order_lines.workspace_id', $lockedWorkspace->getKey())
                ->where('order_lines.sale_order_id', $order->id)
                ->where('products.type', 'product')
                ->orderBy('order_lines.id')
                ->lockForUpdate()
                ->get([
                    'order_lines.id',
                    'order_lines.quantity',
                    'order_lines.returned_quantity',
                    'products.unit as legacy_unit_name',
                    'units.name as base_unit_name',
                    'units.symbol as base_unit_symbol',
                ]);

            if ($orderLines->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'این سفارش فروش قلم کالای قابل تحویل ندارد.',
                ]);
            }

            $expectedIds = $orderLines->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->sort()
                ->values()
                ->all();
            $providedIds = array_column($normalizedLines, 'order_item_id');

            if ($expectedIds !== $providedIds) {
                throw ValidationException::withMessages([
                    'items' => 'فهرست باید تمام و فقط اقلام کالایی همین سفارش فروش را شامل شود.',
                ]);
            }

            $otherAllocations = DB::table('industry_delivery_stop_lines as delivery_lines')
                ->join('industry_workflow_items as delivery_stops', function ($join): void {
                    $join->on('delivery_stops.id', '=', 'delivery_lines.delivery_stop_id')
                        ->on('delivery_stops.tenant_id', '=', 'delivery_lines.tenant_id')
                        ->on('delivery_stops.workspace_id', '=', 'delivery_lines.workspace_id');
                })
                ->where('delivery_lines.tenant_id', $tenant->getKey())
                ->where('delivery_lines.workspace_id', $lockedWorkspace->getKey())
                ->where('delivery_lines.branch_id', $lockedBranch->getKey())
                ->where('delivery_stops.branch_id', $lockedBranch->getKey())
                ->where('delivery_lines.sales_order_id', $order->id)
                ->whereColumn('delivery_stops.linked_sales_order_id', 'delivery_lines.sales_order_id')
                ->where('delivery_lines.delivery_stop_id', '<>', $lockedItem->getKey())
                ->where('delivery_stops.domain_key', 'distribution')
                ->where('delivery_stops.record_type', 'delivery_stop')
                ->whereNotIn('delivery_stops.status', ['failed', 'cancelled'])
                ->whereIn('delivery_lines.sales_order_item_id', $expectedIds)
                ->lockForUpdate()
                ->get(['delivery_lines.sales_order_item_id', 'delivery_lines.quantity_delivered']);

            $deliveredElsewhere = [];
            foreach ($otherAllocations as $allocation) {
                $lineId = (int) $allocation->sales_order_item_id;
                $deliveredElsewhere[$lineId] = Decimal::add(
                    (string) ($deliveredElsewhere[$lineId] ?? '0.0000'),
                    (string) $allocation->quantity_delivered,
                );
            }

            $lineById = $orderLines->keyBy('id');
            $stopTotal = '0.0000';
            $allocationRows = [];

            foreach ($normalizedLines as $line) {
                $orderLine = $lineById->get($line['order_item_id']);
                if (! $orderLine) {
                    throw ValidationException::withMessages([
                        'items' => 'یکی از اقلام به سفارش فروش انتخاب‌شده تعلق ندارد.',
                    ]);
                }

                $quantity = $line['quantity_delivered'];
                $orderedQuantity = Decimal::add((string) $orderLine->quantity, '0');
                $returnedQuantity = Decimal::add((string) ($orderLine->returned_quantity ?? '0'), '0');
                $deliveredElsewhereQuantity = Decimal::add(
                    (string) ($deliveredElsewhere[(int) $orderLine->id] ?? '0.0000'),
                    '0',
                );

                if (
                    Decimal::compare($returnedQuantity, '0') < 0
                    || Decimal::compare($returnedQuantity, $orderedQuantity) > 0
                ) {
                    throw ValidationException::withMessages([
                        'items' => 'مقدار مرجوعی ثبت‌شده برای یکی از اقلام خارج از محدوده سفارش است؛ اصلاح آن باید در فروش انجام شود.',
                    ]);
                }

                $resolvedElsewhereQuantity = Decimal::add(
                    $deliveredElsewhereQuantity,
                    $returnedQuantity,
                );
                if (Decimal::compare($resolvedElsewhereQuantity, $orderedQuantity) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'سوابق تحویل و مرجوعی سایر توقف‌ها از مقدار سفارش بیشتر است؛ ثبت جدید تا رفع مغایرت متوقف شد.',
                    ]);
                }

                $maximum = Decimal::subtract(
                    $orderedQuantity,
                    $resolvedElsewhereQuantity,
                );

                if (Decimal::compare($quantity, $maximum) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'مقدار تحویل یک قلم از مقدار باقی‌مانده آن در سایر توقف‌ها بیشتر است.',
                    ]);
                }

                $stopTotal = Decimal::add($stopTotal, $quantity);
                $allocationRows[] = [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'branch_id' => $lockedBranch->getKey(),
                    'delivery_stop_id' => $lockedItem->getKey(),
                    'sales_order_id' => $order->id,
                    'sales_order_item_id' => $orderLine->id,
                    'base_unit_name' => (string) ($orderLine->base_unit_name ?: $orderLine->legacy_unit_name),
                    'base_unit_symbol' => $orderLine->base_unit_symbol,
                    'quantity_delivered' => $quantity,
                    'created_by' => $actor->getKey(),
                    'updated_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $updatedDetails = is_array($lockedItem->details) ? $lockedItem->details : [];
            $updatedDetails['quantity_delivered'] = $stopTotal;
            $this->assertDistributionStopQuantities(
                'distribution',
                'delivery_stop',
                $updatedDetails,
            );

            DB::table('industry_delivery_stop_lines')->upsert(
                $allocationRows,
                ['tenant_id', 'workspace_id', 'delivery_stop_id', 'sales_order_item_id'],
                [
                    'branch_id',
                    'sales_order_id',
                    'base_unit_name',
                    'base_unit_symbol',
                    'quantity_delivered',
                    'updated_by',
                    'updated_at',
                ],
            );

            $lockedItem->forceFill([
                'details' => $updatedDetails,
                'revision' => (int) $lockedItem->revision + 1,
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->appendEvent(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $actor,
                'delivery_lines_updated',
                $lockedItem->status,
                $lockedItem->status,
                $eventKey,
                $payloadHash,
                [
                    'changed_fields' => ['delivery_lines', 'quantity_delivered'],
                    'line_count' => count($allocationRows),
                    'quantity_delivered' => $stopTotal,
                ],
            );

            return $lockedItem->refresh();
        }, 3);
    }

    /**
     * Collect cash at an arrived delivery stop against its canonical sales receivable.
     * The finance service owns receipt, journal and receivable balance posting.
     *
     * @param  array<string, mixed>  $data
     */
    public function collectDistributionStopPayment(
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspace, $branch, $item, $actor, $data): int {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile, $role] = $this->context(
                $workspace,
                $branch,
                $actor,
                true,
            );

            if (($profile['workflow_domain'] ?? null) !== 'distribution') {
                throw new AuthorizationException('ثبت دریافت وجه در محل فقط در گردش‌کار توزیع مجاز است.');
            }

            $this->assertStoreOrderReadPermission($tenant, $lockedWorkspace, $actor);
            $this->permissions->assert($role, 'finance.manage', (int) $lockedWorkspace->getKey());

            $lockedStop = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_stop')
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedStop->linked_sales_order_id === null) {
                throw ValidationException::withMessages([
                    'order' => 'توقف تحویل به سفارش فروش نهایی‌شده متصل نیست.',
                ]);
            }

            $order = DB::table('operations_sales_orders as orders')
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'orders.workspace_id')
                        ->on('warehouses.id', '=', 'orders.warehouse_id');
                })
                ->where('orders.tenant_id', $tenant->getKey())
                ->where('orders.workspace_id', $lockedWorkspace->getKey())
                ->where('orders.id', (int) $lockedStop->linked_sales_order_id)
                ->where('orders.status', 'posted')
                ->whereNotNull('orders.posted_at')
                ->where('warehouses.branch_id', $lockedBranch->getKey())
                ->lockForUpdate()
                ->first(['orders.id', 'orders.number']);

            if (! $order) {
                throw ValidationException::withMessages([
                    'order' => 'سفارش فروش مرتبط دیگر در این شعبه نهایی و معتبر نیست.',
                ]);
            }

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای دریافت در محل معتبر نیست.',
                ]);
            }

            $amount = Decimal::add((string) ($data['amount'] ?? ''), '0');
            $accountId = (int) ($data['financial_account_id'] ?? 0);
            $exchangeRate = filled($data['exchange_rate'] ?? null)
                ? Decimal::add((string) $data['exchange_rate'], '0')
                : null;
            $note = trim((string) ($data['note'] ?? ''));
            $eventKey = 'distribution-stop-collection-'.hash('sha256', $idempotencyKey);

            // Replay before checking the live receivable status: a successful
            // first payment may have changed the receivable to "paid".
            $existingEvent = IndustryWorkflowEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $eventKey)
                ->lockForUpdate()
                ->first();

            if ($existingEvent) {
                $eventPayload = is_array($existingEvent->payload) ? $existingEvent->payload : [];
                $existingReceivableId = filter_var(
                    $eventPayload['receivable_id'] ?? null,
                    FILTER_VALIDATE_INT,
                );
                $existingPaymentId = filter_var(
                    $eventPayload['payment_id'] ?? null,
                    FILTER_VALIDATE_INT,
                );

                if (
                    $existingReceivableId === false
                    || $existingReceivableId < 1
                    || $existingPaymentId === false
                    || $existingPaymentId < 1
                    || (int) ($eventPayload['sales_order_id'] ?? 0) !== (int) $order->id
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'سابقه دریافت با شناسه درخواستی معتبر نیست؛ برای جلوگیری از ثبت تکراری عملیات متوقف شد.',
                    ]);
                }

                $existingReceivableExists = DB::table('financial_receivables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('sale_order_id', (int) $order->id)
                    ->where('id', $existingReceivableId)
                    ->exists();

                if (! $existingReceivableExists) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'سند دریافتنی ثبت‌شده دیگر به همان سفارش و شعبه تعلق ندارد.',
                    ]);
                }

                $replayPayloadHash = $this->canonicalPayloadHash([
                    'stop_id' => (int) $lockedStop->getKey(),
                    'sales_order_id' => (int) $order->id,
                    'receivable_id' => $existingReceivableId,
                    'amount' => $amount,
                    'financial_account_id' => $accountId,
                    'exchange_rate' => $exchangeRate,
                    'note' => $note,
                ]);

                if (! hash_equals((string) $existingEvent->payload_hash, $replayPayloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه برای دریافت متفاوتی استفاده شده است.',
                    ]);
                }

                return $existingPaymentId;
            }

            if (! in_array($lockedStop->status, ['partially_delivered', 'delivered'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'دریافت در محل فقط پس از ثبت تحویل جزئی یا کامل مجاز است.',
                ]);
            }

            $deliveredLinesExist = DB::table('industry_delivery_stop_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('delivery_stop_id', $lockedStop->getKey())
                ->where('sales_order_id', (int) $order->id)
                ->where('quantity_delivered', '>', 0)
                ->exists();

            if (! $deliveredLinesExist) {
                throw ValidationException::withMessages([
                    'items' => 'پیش از دریافت وجه، مقدار واقعی اقلام تحویل را ثبت کنید.',
                ]);
            }

            $receivable = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('sale_order_id', (int) $order->id)
                ->whereIn('status', ['open', 'partially_paid'])
                ->lockForUpdate()
                ->first(['id', 'total_amount', 'received_amount', 'currency', 'status']);

            if (! $receivable) {
                throw ValidationException::withMessages([
                    'receivable' => 'برای این سفارش سند دریافتنی با مانده قابل وصول پیدا نشد؛ فاکتور یا وصول قبلی را بررسی کنید.',
                ]);
            }

            $payloadHash = $this->canonicalPayloadHash([
                'stop_id' => (int) $lockedStop->getKey(),
                'sales_order_id' => (int) $order->id,
                'receivable_id' => (int) $receivable->id,
                'amount' => $amount,
                'financial_account_id' => $accountId,
                'exchange_rate' => $exchangeRate,
                'note' => $note,
            ]);

            // FinancialDocumentService performs an authoritative branch,
            // account, currency, balance and idempotency check before posting.
            $paymentId = $this->financialDocuments->receiveReceivable(
                (int) $lockedWorkspace->getKey(),
                (int) $receivable->id,
                $actor,
                [
                    'amount' => $amount,
                    'financial_account_id' => $accountId,
                    'exchange_rate' => $exchangeRate,
                    'note' => $note,
                    'idempotency_key' => 'distribution.receivable.'.hash('sha256', $idempotencyKey),
                ],
            );

            // Workflow event revisions are unique per item. A payment collection
            // is an auditable mutation even though it does not change delivery
            // status, so advance the locked stop revision before appending it.
            $currentRevision = (int) $lockedStop->revision;
            $nextRevision = $currentRevision + 1;
            $revisionUpdated = DB::table('industry_workflow_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('id', $lockedStop->getKey())
                ->where('revision', $currentRevision)
                ->update([
                    'revision' => $nextRevision,
                    'updated_by' => $actor->getKey(),
                    'updated_at' => now(),
                ]);

            if ($revisionUpdated !== 1) {
                throw ValidationException::withMessages([
                    'revision' => 'توقف تحویل هم‌زمان تغییر کرده است؛ فهرست را تازه‌سازی و دریافت را دوباره بررسی کنید.',
                ]);
            }

            $lockedStop->revision = $nextRevision;
            $lockedStop->updated_by = $actor->getKey();

            $this->appendEvent(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedStop,
                $actor,
                'payment_collected',
                $lockedStop->status,
                $lockedStop->status,
                $eventKey,
                $payloadHash,
                [
                    'payment_id' => $paymentId,
                    'receivable_id' => (int) $receivable->id,
                    'sales_order_id' => (int) $order->id,
                    'payment_recorded' => true,
                ],
            );

            return $paymentId;
        }, 3);
    }

    /**
     * Branch-scoped summary report. Deliberately excludes customer contact data,
     * free-form details and financial amounts from this operational projection.
     *
     * @return array<string,mixed>
     */
    public function reportData(Workspace $workspace, Branch $branch, User $actor): array
    {
        [$tenant, $lockedWorkspace, $lockedBranch, $profile] = $this->context($workspace, $branch, $actor, false);
        $definition = IndustryWorkflowCatalog::forProfile($profile);
        $canViewStoreOrders = $definition['key'] === 'distribution'
            && $this->canViewStoreOrderRecords($tenant, $lockedWorkspace, $actor);
        $baseQuery = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('domain_key', $definition['key']);

        $total = (clone $baseQuery)->count();
        $typeCounts = (clone $baseQuery)
            ->select('record_type')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('record_type')
            ->pluck('total', 'record_type')
            ->map(static fn ($count): int => (int) $count)
            ->all();

        $statusRows = (clone $baseQuery)
            ->select('record_type', 'status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('record_type', 'status')
            ->orderBy('record_type')
            ->orderBy('status')
            ->get();

        $statusCounts = [];
        foreach ($statusRows as $row) {
            $statusCounts[(string) $row->record_type][(string) $row->status] = (int) $row->total;
        }

        $terminalStatuses = [];
        foreach ($definition['record_types'] as $recordType => $record) {
            foreach (array_keys($record['statuses']) as $status) {
                if (IndustryWorkflowCatalog::allowedTransitions($definition['key'], $recordType, $status) === []) {
                    $terminalStatuses[] = $status;
                }
            }
        }
        $terminalStatuses = array_values(array_unique($terminalStatuses));

        $today = CarbonImmutable::now()->startOfDay();
        $todayEnd = $today->endOfDay();
        $weekEnd = $today->addDays(7)->endOfDay();

        $overdueQuery = clone $baseQuery;
        $overdueQuery->whereNotNull('due_on')
            ->whereDate('due_on', '<', $today->toDateString());
        if ($terminalStatuses !== []) {
            $overdueQuery->whereNotIn('status', $terminalStatuses);
        }
        $overdueCount = (clone $overdueQuery)->count();

        $upcomingQuery = (clone $baseQuery)
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [$today->toDateTimeString(), $weekEnd->toDateTimeString()]);
        if ($terminalStatuses !== []) {
            $upcomingQuery->whereNotIn('status', $terminalStatuses);
        }
        $upcomingScheduledCount = (clone $upcomingQuery)->count();

        $recentTrendRows = (clone $baseQuery)
            ->where('created_at', '>=', $today->subDays(29)->toDateTimeString())
            ->selectRaw('DATE(created_at) AS report_date, COUNT(*) AS total')
            ->groupBy('report_date')
            ->orderBy('report_date')
            ->get();

        $trendCounts = $recentTrendRows->mapWithKeys(static fn ($row): array => [
            (string) $row->report_date => (int) $row->total,
        ])->all();
        $dailyTrend = [];
        $trendMaximum = 0;
        for ($offset = 29; $offset >= 0; $offset--) {
            $date = $today->subDays($offset)->toDateString();
            $count = (int) ($trendCounts[$date] ?? 0);
            $trendMaximum = max($trendMaximum, $count);
            $dailyTrend[] = ['date' => $date, 'count' => $count];
        }

        $recordTypeLabels = [];
        $statusLabels = [];
        foreach ($definition['record_types'] as $key => $record) {
            $recordTypeLabels[$key] = $record['label'];
            $statusLabels += $record['statuses'];
        }

        // Summarize only the explicit generic quantity/unit columns. Monetary
        // amount/currency and specialist detail JSON are deliberately excluded.
        // Decimal addition keeps totals exact and the cursor avoids loading all rows.
        $quantityTotals = [];
        $quantityRows = (clone $baseQuery)
            ->whereNotNull('quantity')
            ->whereNotNull('unit')
            ->where('unit', '<>', '')
            ->orderBy('record_type')
            ->orderBy('unit')
            ->orderBy('id')
            ->select(['record_type', 'quantity', 'unit'])
            ->toBase()->cursor();

        foreach ($quantityRows as $quantityRow) {
            $recordType = (string) $quantityRow->record_type;
            $unit = (string) $quantityRow->unit;
            $key = $recordType.'\\0'.$unit;

            if (! isset($quantityTotals[$key])) {
                $quantityTotals[$key] = [
                    'recordType' => $recordType,
                    'recordTypeLabel' => $recordTypeLabels[$recordType] ?? $recordType,
                    'unit' => $unit,
                    'totalQuantity' => '0.0000',
                    'records' => 0,
                ];
            }

            $quantityTotals[$key]['totalQuantity'] = Decimal::add(
                $quantityTotals[$key]['totalQuantity'],
                (string) $quantityRow->quantity,
            );
            $quantityTotals[$key]['records']++;
        }

        $aggregateOnlyReportDomains = [
            'auto_service',
            'car_wash',
            'after_sales',
            'insurance_agency',
            'sports_facility',
            'bakery_grains',
            'wood_mdf',
            'medical_practice',
            'beauty_clinic',
            'food_retail',
            'recycling',
            'print_service',
            'hvac_service',
            'catering_service',
        ];

        if (in_array($definition['key'], $aggregateOnlyReportDomains, true)) {
            // These reports are intentionally aggregate-only. Do not select or
            // serialize user-entered titles, raw references or per-record labels.
            $overdueItems = [];
            $upcomingItems = [];
        } else {
            $overdueItems = (clone $overdueQuery)
                ->orderBy('due_on')
                ->orderBy('id')
                ->limit(12)
                ->get(['id', 'record_type', 'reference', 'title', 'status', 'due_on'])
                ->map(static fn (IndustryWorkflowItem $item): array => [
                    'id' => (int) $item->getKey(),
                    'recordType' => $item->record_type,
                    'recordTypeLabel' => $recordTypeLabels[$item->record_type] ?? $item->record_type,
                    'reference' => $item->reference,
                    'title' => $item->title,
                    'status' => $item->status,
                    'statusLabel' => $statusLabels[$item->status] ?? $item->status,
                    'dueOn' => $item->due_on?->toDateString(),
                ])->values()->all();

            $upcomingItems = (clone $upcomingQuery)
                ->orderBy('scheduled_at')
                ->orderBy('id')
                ->limit(12)
                ->get(['id', 'record_type', 'reference', 'title', 'status', 'scheduled_at'])
                ->map(static fn (IndustryWorkflowItem $item): array => [
                    'id' => (int) $item->getKey(),
                    'recordType' => $item->record_type,
                    'recordTypeLabel' => $recordTypeLabels[$item->record_type] ?? $item->record_type,
                    'reference' => $item->reference,
                    'title' => $item->title,
                    'status' => $item->status,
                    'statusLabel' => $statusLabels[$item->status] ?? $item->status,
                    'scheduledAt' => $item->scheduled_at?->toIso8601String(),
                ])->values()->all();
        }

        $distributionFulfilment = null;
        $foodRetailAnalytics = null;
        $recyclingAnalytics = null;
        $printAnalytics = null;
        $cateringAnalytics = null;
        $hvacAnalytics = null;
        $carWashAnalytics = null;
        $afterSalesAnalytics = null;
        $autoServiceAnalytics = null;
        $bakeryAnalytics = null;
        $woodMdfAnalytics = null;
        $medicalAnalytics = null;
        $beautyAnalytics = null;
        $insuranceAnalytics = null;
        $sportsAnalytics = null;

        if ($definition['key'] === 'food_retail') {
            $expiryToday = $today->toDateString();
            $expirySevenDays = $today->addDays(7)->toDateString();
            $expiryThirtyDays = $today->addDays(30)->toDateString();
            $lotExpiry = [
                'totalLots' => 0,
                'expired' => 0,
                'expiresWithin7Days' => 0,
                'expiresWithin8To30Days' => 0,
                'missingExpiry' => 0,
                'qualityHold' => 0,
                'invalidExpiry' => 0,
            ];

            $lotRows = (clone $baseQuery)
                ->where('record_type', 'food_lot')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->expires_on as expires_on',
                ])
                ->toBase()->cursor();

            foreach ($lotRows as $lotRow) {
                $lotExpiry['totalLots']++;
                if ($lotRow->status === 'quality_hold') {
                    $lotExpiry['qualityHold']++;
                }

                $expiresOn = trim((string) ($lotRow->expires_on ?? ''));
                if ($expiresOn === '') {
                    $lotExpiry['missingExpiry']++;

                    continue;
                }

                try {
                    $expiryDate = CarbonImmutable::parse($expiresOn)->toDateString();
                } catch (\Throwable) {
                    $lotExpiry['invalidExpiry']++;

                    continue;
                }

                if ($expiryDate < $expiryToday) {
                    $lotExpiry['expired']++;
                } elseif ($expiryDate <= $expirySevenDays) {
                    $lotExpiry['expiresWithin7Days']++;
                } elseif ($expiryDate <= $expiryThirtyDays) {
                    $lotExpiry['expiresWithin8To30Days']++;
                }
            }

            $batchTotalsByUnit = [];
            $invalidBatchCount = 0;
            $batchRows = (clone $baseQuery)
                ->where('record_type', 'food_batch')
                ->orderBy('id')
                ->select([
                    'details->planned_quantity as planned_quantity',
                    'details->actual_quantity as actual_quantity',
                    'details->waste_quantity as waste_quantity',
                    'details->unit as unit',
                ])
                ->toBase()->cursor();

            foreach ($batchRows as $batchRow) {
                $unit = trim((string) ($batchRow->unit ?? ''));
                if ($unit === '') {
                    continue;
                }

                $batchTotalsByUnit[$unit] ??= [
                    'unit' => $unit,
                    'records' => 0,
                    'plannedQuantity' => '0.0000',
                    'actualQuantity' => '0.0000',
                    'wasteQuantity' => '0.0000',
                ];

                try {
                    $plannedQuantity = Decimal::add(
                        $batchTotalsByUnit[$unit]['plannedQuantity'],
                        (string) ($batchRow->planned_quantity ?? '0'),
                    );
                    $actualQuantity = Decimal::add(
                        $batchTotalsByUnit[$unit]['actualQuantity'],
                        (string) ($batchRow->actual_quantity ?? '0'),
                    );
                    $wasteQuantity = Decimal::add(
                        $batchTotalsByUnit[$unit]['wasteQuantity'],
                        (string) ($batchRow->waste_quantity ?? '0'),
                    );
                } catch (\Throwable) {
                    $invalidBatchCount++;

                    continue;
                }

                $batchTotalsByUnit[$unit]['records']++;
                $batchTotalsByUnit[$unit]['plannedQuantity'] = $plannedQuantity;
                $batchTotalsByUnit[$unit]['actualQuantity'] = $actualQuantity;
                $batchTotalsByUnit[$unit]['wasteQuantity'] = $wasteQuantity;
            }

            ksort($batchTotalsByUnit, SORT_NATURAL);
            $validBatchTotals = array_filter(
                $batchTotalsByUnit,
                static fn (array $totals): bool => $totals['records'] > 0,
            );

            $foodRetailAnalytics = [
                'lotExpiry' => $lotExpiry,
                'batchTotals' => array_values($validBatchTotals),
                'invalidBatchCount' => $invalidBatchCount,
            ];
        }

        if ($definition['key'] === 'recycling') {
            $recyclingAnalytics = [
                'totalLots' => 0,
                'receivedLots' => 0,
                'weighedLots' => 0,
                'gradedLots' => 0,
                'pricedLots' => 0,
                'settledLots' => 0,
                'rejectedLots' => 0,
                'sourceReferenceMissing' => 0,
                'weighTicketReferenceMissing' => 0,
                'qualityGradeMissing' => 0,
                'settlementEvidenceMissing' => 0,
                'invalidWeightRecords' => 0,
                'weightTotals' => [],
                'qualityGradeCounts' => [
                    'A' => 0,
                    'B' => 0,
                    'C' => 0,
                    'unspecified' => 0,
                ],
            ];

            $materialGroupLabels = [
                'paper' => 'کاغذ',
                'cardboard' => 'مقوا و کارتن',
                'glass' => 'شیشه',
                'plastic' => 'پلاستیک',
                'ferrous_metal' => 'فلزات آهنی',
                'non_ferrous_metal' => 'فلزات غیرآهنی',
            ];
            $weightRows = (clone $baseQuery)
                ->where('record_type', 'material_lot')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->material_group as material_group',
                    'details->net_weight as net_weight',
                    'details->weight_unit as weight_unit',
                    'details->quality_grade as quality_grade',
                    'details->source_reference as source_reference',
                    'details->weigh_ticket_reference as weigh_ticket_reference',
                    'details->settlement_reference as settlement_reference',
                    'details->settled_on as settled_on',
                ])
                ->toBase()->cursor();

            foreach ($weightRows as $weightRow) {
                $recyclingAnalytics['totalLots']++;
                $status = (string) $weightRow->status;

                if (isset($recyclingAnalytics[$status.'Lots'])) {
                    $recyclingAnalytics[$status.'Lots']++;
                }

                if (trim((string) ($weightRow->source_reference ?? '')) === '') {
                    $recyclingAnalytics['sourceReferenceMissing']++;
                }

                if (
                    in_array($status, ['weighed', 'graded', 'priced', 'settled'], true)
                    && trim((string) ($weightRow->weigh_ticket_reference ?? '')) === ''
                ) {
                    $recyclingAnalytics['weighTicketReferenceMissing']++;
                }

                if (
                    in_array($status, ['graded', 'priced', 'settled'], true)
                    && ! in_array((string) ($weightRow->quality_grade ?? ''), ['A', 'B', 'C'], true)
                ) {
                    $recyclingAnalytics['qualityGradeMissing']++;
                }

                if (
                    $status === 'settled'
                    && (
                        trim((string) ($weightRow->settlement_reference ?? '')) === ''
                        || trim((string) ($weightRow->settled_on ?? '')) === ''
                    )
                ) {
                    $recyclingAnalytics['settlementEvidenceMissing']++;
                }

                $grade = (string) ($weightRow->quality_grade ?? '');
                $gradeKey = in_array($grade, ['A', 'B', 'C'], true) ? $grade : 'unspecified';
                $recyclingAnalytics['qualityGradeCounts'][$gradeKey]++;

                $materialGroup = trim((string) ($weightRow->material_group ?? ''));
                $unit = trim((string) ($weightRow->weight_unit ?? ''));
                if (! isset($materialGroupLabels[$materialGroup]) || ! in_array($unit, ['kg', 'ton'], true)) {
                    $recyclingAnalytics['invalidWeightRecords']++;

                    continue;
                }

                try {
                    $weight = Decimal::add((string) ($weightRow->net_weight ?? ''), '0');
                    if (Decimal::compare($weight, '0') <= 0) {
                        throw new InvalidArgumentException('Recorded weight must be positive.');
                    }
                } catch (\Throwable) {
                    $recyclingAnalytics['invalidWeightRecords']++;

                    continue;
                }

                $groupKey = $materialGroup.'|'.$unit;
                $recyclingAnalytics['weightTotals'][$groupKey] ??= [
                    'materialGroup' => $materialGroup,
                    'materialGroupLabel' => $materialGroupLabels[$materialGroup],
                    'unit' => $unit,
                    'records' => 0,
                    'totalWeight' => '0.0000',
                ];
                $recyclingAnalytics['weightTotals'][$groupKey]['records']++;
                $recyclingAnalytics['weightTotals'][$groupKey]['totalWeight'] = Decimal::add(
                    $recyclingAnalytics['weightTotals'][$groupKey]['totalWeight'],
                    $weight,
                );
            }

            $weightTotals = array_values($recyclingAnalytics['weightTotals']);
            usort($weightTotals, static fn (array $left, array $right): int => [$left['materialGroup'], $left['unit']] <=> [$right['materialGroup'], $right['unit']]
            );
            $recyclingAnalytics['weightTotals'] = $weightTotals;
        }

        if ($definition['key'] === 'print_service') {
            $printAnalytics = [
                'totalJobs' => 0,
                'overdueJobs' => 0,
                'dueWithin7Days' => 0,
                'missingPromisedDate' => 0,
                'invalidPromisedDate' => 0,
                'copiesTotal' => 0,
                'pageImpressionsTotal' => 0,
                'missingPageCount' => 0,
                'invalidNumericCount' => 0,
                'byColorMode' => [
                    'mono' => ['jobs' => 0, 'copies' => 0, 'pageImpressions' => 0],
                    'color' => ['jobs' => 0, 'copies' => 0, 'pageImpressions' => 0],
                    'unspecified' => ['jobs' => 0, 'copies' => 0, 'pageImpressions' => 0],
                ],
            ];

            $printRows = (clone $baseQuery)
                ->where('record_type', 'print_job')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->promised_date as promised_date',
                    'details->page_count as page_count',
                    'details->copy_count as copy_count',
                    'details->color_mode as color_mode',
                ])
                ->toBase()->cursor();

            foreach ($printRows as $printRow) {
                $printAnalytics['totalJobs']++;

                $promisedDate = trim((string) ($printRow->promised_date ?? ''));
                if ($promisedDate === '') {
                    $printAnalytics['missingPromisedDate']++;
                } else {
                    try {
                        $promisedOn = CarbonImmutable::parse($promisedDate)->startOfDay();
                        $isTerminal = in_array((string) $printRow->status, ['delivered', 'cancelled'], true);
                        if (! $isTerminal && $promisedOn->lt($today)) {
                            $printAnalytics['overdueJobs']++;
                        } elseif (
                            ! $isTerminal
                            && $promisedOn->gte($today)
                            && $promisedOn->lte($today->addDays(7))
                        ) {
                            $printAnalytics['dueWithin7Days']++;
                        }
                    } catch (\Throwable) {
                        $printAnalytics['invalidPromisedDate']++;
                    }
                }

                $rawCopies = trim((string) ($printRow->copy_count ?? ''));
                if (! ctype_digit($rawCopies) || (int) $rawCopies < 1 || (int) $rawCopies > 100000) {
                    $printAnalytics['invalidNumericCount']++;

                    continue;
                }

                $copies = (int) $rawCopies;
                $rawPages = trim((string) ($printRow->page_count ?? ''));
                $pageImpressions = 0;
                if ($rawPages === '') {
                    $printAnalytics['missingPageCount']++;
                } elseif (! ctype_digit($rawPages) || (int) $rawPages < 1 || (int) $rawPages > 100000) {
                    $printAnalytics['invalidNumericCount']++;
                } else {
                    $pageImpressions = (int) $rawPages * $copies;
                }

                $colorMode = in_array($printRow->color_mode, ['mono', 'color'], true)
                    ? (string) $printRow->color_mode
                    : 'unspecified';
                $printAnalytics['copiesTotal'] += $copies;
                $printAnalytics['pageImpressionsTotal'] += $pageImpressions;
                $printAnalytics['byColorMode'][$colorMode]['jobs']++;
                $printAnalytics['byColorMode'][$colorMode]['copies'] += $copies;
                $printAnalytics['byColorMode'][$colorMode]['pageImpressions'] += $pageImpressions;
            }
        }

        if ($definition['key'] === 'catering_service') {
            $cateringAnalytics = [
                'totalOrders' => 0,
                'pastIncompleteEvents' => 0,
                'upcoming7Days' => 0,
                'upcoming8To30Days' => 0,
                'missingEventDate' => 0,
                'invalidEventDate' => 0,
                'missingFoodSafetyReference' => 0,
                'guestCountTotal' => 0,
                'invalidGuestCount' => 0,
            ];

            $cateringRows = (clone $baseQuery)
                ->where('record_type', 'catering_order')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->event_date as event_date',
                    'details->guest_count as guest_count',
                    'details->food_safety_check_reference as food_safety_check_reference',
                ])
                ->toBase()->cursor();

            foreach ($cateringRows as $cateringRow) {
                $cateringAnalytics['totalOrders']++;
                $status = (string) $cateringRow->status;
                $isCancelled = $status === 'cancelled';

                if (! $isCancelled && trim((string) ($cateringRow->food_safety_check_reference ?? '')) === '') {
                    $cateringAnalytics['missingFoodSafetyReference']++;
                }

                $eventDate = trim((string) ($cateringRow->event_date ?? ''));
                if ($eventDate === '') {
                    $cateringAnalytics['missingEventDate']++;
                } else {
                    try {
                        $eventOn = CarbonImmutable::parse($eventDate)->startOfDay();
                        $isTerminal = in_array($status, ['completed', 'cancelled'], true);
                        if (! $isTerminal && $eventOn->lt($today)) {
                            $cateringAnalytics['pastIncompleteEvents']++;
                        } elseif (
                            ! $isTerminal
                            && $eventOn->gte($today)
                            && $eventOn->lte($today->addDays(7))
                        ) {
                            $cateringAnalytics['upcoming7Days']++;
                        } elseif (
                            ! $isTerminal
                            && $eventOn->gt($today->addDays(7))
                            && $eventOn->lte($today->addDays(30))
                        ) {
                            $cateringAnalytics['upcoming8To30Days']++;
                        }
                    } catch (\Throwable) {
                        $cateringAnalytics['invalidEventDate']++;
                    }
                }

                $rawGuests = trim((string) ($cateringRow->guest_count ?? ''));
                if (! ctype_digit($rawGuests) || (int) $rawGuests < 1 || (int) $rawGuests > 100000) {
                    $cateringAnalytics['invalidGuestCount']++;

                    continue;
                }

                if (! $isCancelled) {
                    $cateringAnalytics['guestCountTotal'] += (int) $rawGuests;
                }
            }
        }

        if ($definition['key'] === 'auto_service') {
            $autoServiceAnalytics = [
                'totalOrders' => 0,
                'openOrders' => 0,
                'inService' => 0,
                'qualityCheck' => 0,
                'readyForDelivery' => 0,
                'deliveredOrders' => 0,
                'missingInspectionEvidence' => 0,
                'missingEstimateReference' => 0,
                'missingCustomerApprovalReference' => 0,
                'missingTechnicianReference' => 0,
                'missingQualityCheckReference' => 0,
                'missingDeliveryEvidence' => 0,
                'overduePromisedOrders' => 0,
                'missingPromisedDate' => 0,
                'invalidPromisedDate' => 0,
                'submittedLaborEntries' => 0,
                'approvedLaborEntries' => 0,
                'approvedLaborMinutes' => 0,
                'invalidApprovedLaborEntries' => 0,
                'approvedLaborByWorkType' => [],
            ];

            $autoServiceRows = (clone $baseQuery)
                ->where('record_type', 'service_order')
                ->orderBy('id')
                // Evidence presence is counted by SQL below. Only the promised
                // date is materialized; raw references and technician names stay
                // outside the report process.
                ->select([
                    'status',
                    'details->promised_date as promised_date',
                ])
                ->toBase()->cursor();

            $postInspectionStatuses = ['estimate_pending', 'approved', 'in_service', 'quality_check', 'ready', 'delivered'];
            $postEstimateStatuses = ['approved', 'in_service', 'quality_check', 'ready', 'delivered'];
            $postApprovalStatuses = ['in_service', 'quality_check', 'ready', 'delivered'];
            $postTechnicianStatuses = ['in_service', 'quality_check', 'ready', 'delivered'];
            $postQualityStatuses = ['ready', 'delivered'];

            foreach ($autoServiceRows as $autoServiceRow) {
                $autoServiceAnalytics['totalOrders']++;
                $status = (string) $autoServiceRow->status;
                $terminal = in_array($status, ['delivered', 'cancelled'], true);

                if (! $terminal) {
                    $autoServiceAnalytics['openOrders']++;
                }

                if ($status === 'in_service') {
                    $autoServiceAnalytics['inService']++;
                } elseif ($status === 'quality_check') {
                    $autoServiceAnalytics['qualityCheck']++;
                } elseif ($status === 'ready') {
                    $autoServiceAnalytics['readyForDelivery']++;
                } elseif ($status === 'delivered') {
                    $autoServiceAnalytics['deliveredOrders']++;
                }

                if ($terminal) {
                    continue;
                }

                $promisedDate = trim((string) ($autoServiceRow->promised_date ?? ''));
                if ($promisedDate === '') {
                    $autoServiceAnalytics['missingPromisedDate']++;

                    continue;
                }

                try {
                    $promisedOn = CarbonImmutable::parse($promisedDate)->startOfDay();
                    if ($promisedOn->lt($today)) {
                        $autoServiceAnalytics['overduePromisedOrders']++;
                    }
                } catch (\Throwable) {
                    $autoServiceAnalytics['invalidPromisedDate']++;
                }
            }

            $countMissingServiceEvidence = static function (array $statuses, string $field) use ($baseQuery): int {
                $wrappedField = DB::query()->getGrammar()->wrap('details->'.$field);

                return (clone $baseQuery)
                    ->where('record_type', 'service_order')
                    ->whereIn('status', $statuses)
                    ->whereRaw("COALESCE(TRIM({$wrappedField}), '') = ''")
                    ->count();
            };

            $autoServiceAnalytics['missingInspectionEvidence'] = $countMissingServiceEvidence(
                $postInspectionStatuses,
                'inspection_summary',
            );
            $autoServiceAnalytics['missingEstimateReference'] = $countMissingServiceEvidence(
                $postEstimateStatuses,
                'estimate_reference',
            );
            $autoServiceAnalytics['missingCustomerApprovalReference'] = $countMissingServiceEvidence(
                $postApprovalStatuses,
                'customer_approval_reference',
            );
            $autoServiceAnalytics['missingTechnicianReference'] = $countMissingServiceEvidence(
                $postTechnicianStatuses,
                'technician',
            );
            $autoServiceAnalytics['missingQualityCheckReference'] = $countMissingServiceEvidence(
                $postQualityStatuses,
                'quality_check_reference',
            );

            $deliveryReferenceField = DB::query()->getGrammar()->wrap('details->delivery_reference');
            $deliveredOnField = DB::query()->getGrammar()->wrap('details->delivered_on');
            $autoServiceAnalytics['missingDeliveryEvidence'] = (clone $baseQuery)
                ->where('record_type', 'service_order')
                ->where('status', 'delivered')
                ->whereRaw(
                    "(COALESCE(TRIM({$deliveryReferenceField}), '') = '' OR COALESCE(TRIM({$deliveredOnField}), '') = '')",
                )
                ->count();

            // Technician reporting is aggregate-only. The query intentionally
            // selects no technician identity, order reference or free-form notes.
            $laborTypeLabels = [
                'inspection' => 'بازرسی',
                'diagnosis' => 'عیب‌یابی',
                'repair' => 'تعمیر',
                'testing' => 'آزمایش و کنترل',
            ];
            $laborTotals = [];
            foreach ($laborTypeLabels as $workType => $label) {
                $laborTotals[$workType] = [
                    'workType' => $workType,
                    'label' => $label,
                    'approvedEntries' => 0,
                    'approvedMinutes' => 0,
                ];
            }

            $laborRows = (clone $baseQuery)
                ->where('record_type', 'labor_entry')
                ->whereIn('status', ['submitted', 'approved'])
                ->orderBy('id')
                ->select([
                    'status',
                    'details->work_type as work_type',
                    'details->started_at as started_at',
                    'details->ended_at as ended_at',
                    'details->break_minutes as break_minutes',
                ])
                ->toBase()->cursor();

            $nowForLabor = CarbonImmutable::now();
            foreach ($laborRows as $laborRow) {
                if ((string) $laborRow->status === 'submitted') {
                    $autoServiceAnalytics['submittedLaborEntries']++;

                    continue;
                }

                $autoServiceAnalytics['approvedLaborEntries']++;
                $workType = (string) ($laborRow->work_type ?? '');
                if (! isset($laborTotals[$workType])) {
                    $autoServiceAnalytics['invalidApprovedLaborEntries']++;

                    continue;
                }

                $rawStartedAt = trim((string) ($laborRow->started_at ?? ''));
                $rawEndedAt = trim((string) ($laborRow->ended_at ?? ''));

                if ($rawStartedAt === '' || $rawEndedAt === '') {
                    $autoServiceAnalytics['invalidApprovedLaborEntries']++;

                    continue;
                }

                try {
                    $startedAt = CarbonImmutable::parse($rawStartedAt);
                    $endedAt = CarbonImmutable::parse($rawEndedAt);
                } catch (\Throwable) {
                    $autoServiceAnalytics['invalidApprovedLaborEntries']++;

                    continue;
                }

                $elapsedSeconds = $endedAt->getTimestamp() - $startedAt->getTimestamp();
                $rawBreakMinutes = $laborRow->break_minutes;
                $breakMinutes = $rawBreakMinutes === null || $rawBreakMinutes === ''
                    ? 0
                    : (ctype_digit((string) $rawBreakMinutes) ? (int) $rawBreakMinutes : -1);

                if (
                    $elapsedSeconds < 60
                    || $elapsedSeconds > 86400
                    || ($elapsedSeconds % 60) !== 0
                    || $endedAt->greaterThan($nowForLabor)
                    || $breakMinutes < 0
                    || $breakMinutes > 1440
                    || ($breakMinutes * 60) >= $elapsedSeconds
                ) {
                    $autoServiceAnalytics['invalidApprovedLaborEntries']++;

                    continue;
                }

                $workedMinutes = intdiv($elapsedSeconds - ($breakMinutes * 60), 60);
                $autoServiceAnalytics['approvedLaborMinutes'] += $workedMinutes;
                $laborTotals[$workType]['approvedEntries']++;
                $laborTotals[$workType]['approvedMinutes'] += $workedMinutes;
            }

            $autoServiceAnalytics['approvedLaborByWorkType'] = array_values($laborTotals);
        }

        if ($definition['key'] === 'bakery_grains') {
            $bakeryAnalytics = [
                'totalBatches' => 0,
                'plannedBatches' => 0,
                'preparingBatches' => 0,
                'producedBatches' => 0,
                'qualityHoldBatches' => 0,
                'releasedBatches' => 0,
                'soldBatches' => 0,
                'cancelledBatches' => 0,
                'missingActualQuantity' => 0,
                'missingQualityCheckReference' => 0,
                'missingBestBefore' => 0,
                'expiredBatches' => 0,
                'expiresWithin7Days' => 0,
                'expiresWithin8To30Days' => 0,
                'invalidBestBeforeDates' => 0,
                'totalsByUnit' => [],
            ];

            $batchRows = (clone $baseQuery)
                ->where('record_type', 'production_batch')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->planned_quantity as planned_quantity',
                    'details->actual_quantity as actual_quantity',
                    'details->waste_quantity as waste_quantity',
                    'details->unit as unit',
                    'details->quality_check_reference as quality_check_reference',
                    'details->best_before as best_before',
                ])
                ->toBase()->cursor();

            $postProductionStatuses = ['produced', 'quality_hold', 'released', 'sold'];

            foreach ($batchRows as $batchRow) {
                $bakeryAnalytics['totalBatches']++;
                $status = (string) $batchRow->status;

                if ($status === 'planned') {
                    $bakeryAnalytics['plannedBatches']++;
                } elseif ($status === 'preparing') {
                    $bakeryAnalytics['preparingBatches']++;
                } elseif ($status === 'produced') {
                    $bakeryAnalytics['producedBatches']++;
                } elseif ($status === 'quality_hold') {
                    $bakeryAnalytics['qualityHoldBatches']++;
                } elseif ($status === 'released') {
                    $bakeryAnalytics['releasedBatches']++;
                } elseif ($status === 'sold') {
                    $bakeryAnalytics['soldBatches']++;
                } elseif ($status === 'cancelled') {
                    $bakeryAnalytics['cancelledBatches']++;
                }

                $unit = trim((string) ($batchRow->unit ?? ''));
                if ($unit !== '') {
                    $bakeryAnalytics['totalsByUnit'][$unit] ??= [
                        'unit' => $unit,
                        'batches' => 0,
                        'plannedQuantity' => '0.0000',
                        'actualQuantity' => '0.0000',
                        'wasteQuantity' => '0.0000',
                    ];
                    $bakeryAnalytics['totalsByUnit'][$unit]['batches']++;

                    if (is_numeric((string) ($batchRow->planned_quantity ?? ''))) {
                        $bakeryAnalytics['totalsByUnit'][$unit]['plannedQuantity'] = Decimal::add(
                            $bakeryAnalytics['totalsByUnit'][$unit]['plannedQuantity'],
                            (string) $batchRow->planned_quantity,
                        );
                    }

                    if (is_numeric((string) ($batchRow->actual_quantity ?? ''))) {
                        $bakeryAnalytics['totalsByUnit'][$unit]['actualQuantity'] = Decimal::add(
                            $bakeryAnalytics['totalsByUnit'][$unit]['actualQuantity'],
                            (string) $batchRow->actual_quantity,
                        );
                    }

                    if (is_numeric((string) ($batchRow->waste_quantity ?? ''))) {
                        $bakeryAnalytics['totalsByUnit'][$unit]['wasteQuantity'] = Decimal::add(
                            $bakeryAnalytics['totalsByUnit'][$unit]['wasteQuantity'],
                            (string) $batchRow->waste_quantity,
                        );
                    }
                }

                if (
                    in_array($status, $postProductionStatuses, true)
                    && ($batchRow->actual_quantity === null || (string) $batchRow->actual_quantity === '')
                ) {
                    $bakeryAnalytics['missingActualQuantity']++;
                }

                if (
                    in_array($status, ['quality_hold', 'released', 'sold'], true)
                    && trim((string) ($batchRow->quality_check_reference ?? '')) === ''
                ) {
                    $bakeryAnalytics['missingQualityCheckReference']++;
                }

                if ($status === 'released' && trim((string) ($batchRow->best_before ?? '')) === '') {
                    $bakeryAnalytics['missingBestBefore']++;
                }

                if (! in_array($status, ['quality_hold', 'released'], true)) {
                    continue;
                }

                $bestBefore = trim((string) ($batchRow->best_before ?? ''));
                if ($bestBefore === '') {
                    continue;
                }

                try {
                    $expiry = CarbonImmutable::parse($bestBefore)->startOfDay();
                    if ($expiry->lt($today)) {
                        $bakeryAnalytics['expiredBatches']++;
                    } elseif ($expiry->lte($today->addDays(7))) {
                        $bakeryAnalytics['expiresWithin7Days']++;
                    } elseif ($expiry->lte($today->addDays(30))) {
                        $bakeryAnalytics['expiresWithin8To30Days']++;
                    }
                } catch (\Throwable) {
                    $bakeryAnalytics['invalidBestBeforeDates']++;
                }
            }

            ksort($bakeryAnalytics['totalsByUnit']);
            $bakeryAnalytics['totalsByUnit'] = array_values($bakeryAnalytics['totalsByUnit']);
        }

        if ($definition['key'] === 'wood_mdf') {
            $woodMdfAnalytics = [
                'totalJobs' => 0,
                'draftJobs' => 0,
                'measuredJobs' => 0,
                'plannedJobs' => 0,
                'quotedJobs' => 0,
                'approvedJobs' => 0,
                'inProductionJobs' => 0,
                'assembledJobs' => 0,
                'deliveredJobs' => 0,
                'cancelledJobs' => 0,
                'totalSheets' => 0,
                'missingQuotationReference' => 0,
                'missingCustomerApprovalReference' => 0,
                'missingMaterialIssueReference' => 0,
                'missingQualityCheckReference' => 0,
                'missingDeliveryEvidence' => 0,
            ];

            $jobRows = (clone $baseQuery)
                ->where('record_type', 'production_job')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->sheet_count as sheet_count',
                    'details->quotation_reference as quotation_reference',
                    'details->customer_approval_reference as customer_approval_reference',
                    'details->material_issue_reference as material_issue_reference',
                    'details->quality_check_reference as quality_check_reference',
                    'details->delivery_reference as delivery_reference',
                    'details->delivery_date as delivery_date',
                ])
                ->toBase()->cursor();

            foreach ($jobRows as $jobRow) {
                $woodMdfAnalytics['totalJobs']++;
                $status = (string) $jobRow->status;

                $stageCounter = match ($status) {
                    'draft' => 'draftJobs',
                    'measured' => 'measuredJobs',
                    'planned' => 'plannedJobs',
                    'quoted' => 'quotedJobs',
                    'approved' => 'approvedJobs',
                    'in_production' => 'inProductionJobs',
                    'assembled' => 'assembledJobs',
                    'delivered' => 'deliveredJobs',
                    'cancelled' => 'cancelledJobs',
                    default => null,
                };

                if ($stageCounter !== null) {
                    $woodMdfAnalytics[$stageCounter]++;
                }

                $woodMdfAnalytics['totalSheets'] += max(0, (int) ($jobRow->sheet_count ?? 0));

                if (
                    in_array($status, ['quoted', 'approved', 'in_production', 'assembled', 'delivered'], true)
                    && trim((string) ($jobRow->quotation_reference ?? '')) === ''
                ) {
                    $woodMdfAnalytics['missingQuotationReference']++;
                }

                if (
                    in_array($status, ['approved', 'in_production', 'assembled', 'delivered'], true)
                    && trim((string) ($jobRow->customer_approval_reference ?? '')) === ''
                ) {
                    $woodMdfAnalytics['missingCustomerApprovalReference']++;
                }

                if (
                    in_array($status, ['in_production', 'assembled', 'delivered'], true)
                    && trim((string) ($jobRow->material_issue_reference ?? '')) === ''
                ) {
                    $woodMdfAnalytics['missingMaterialIssueReference']++;
                }

                if (
                    in_array($status, ['assembled', 'delivered'], true)
                    && trim((string) ($jobRow->quality_check_reference ?? '')) === ''
                ) {
                    $woodMdfAnalytics['missingQualityCheckReference']++;
                }

                if (
                    $status === 'delivered'
                    && (
                        trim((string) ($jobRow->delivery_reference ?? '')) === ''
                        || trim((string) ($jobRow->delivery_date ?? '')) === ''
                    )
                ) {
                    $woodMdfAnalytics['missingDeliveryEvidence']++;
                }
            }
        }

        if ($definition['key'] === 'medical_practice') {
            $medicalAnalytics = [
                'totalAppointments' => 0,
                'scheduledAppointments' => 0,
                'confirmedAppointments' => 0,
                'checkedInAppointments' => 0,
                'completedAppointments' => 0,
                'noShowAppointments' => 0,
                'cancelledAppointments' => 0,
                'overdueAppointments' => 0,
                'upcoming7Days' => 0,
                'missingConfirmationReference' => 0,
                'missingAttendanceReference' => 0,
                'invalidScheduleDates' => 0,
            ];

            $appointmentRows = (clone $baseQuery)
                ->where('record_type', 'appointment')
                ->orderBy('id')
                ->select([
                    'status',
                    'scheduled_at',
                    'details->confirmation_reference as confirmation_reference',
                    'details->attendance_reference as attendance_reference',
                ])
                ->toBase()->cursor();

            $now = CarbonImmutable::now();
            foreach ($appointmentRows as $appointmentRow) {
                $medicalAnalytics['totalAppointments']++;
                $status = (string) $appointmentRow->status;

                $stageCounter = match ($status) {
                    'scheduled' => 'scheduledAppointments',
                    'confirmed' => 'confirmedAppointments',
                    'checked_in' => 'checkedInAppointments',
                    'completed' => 'completedAppointments',
                    'no_show' => 'noShowAppointments',
                    'cancelled' => 'cancelledAppointments',
                    default => null,
                };

                if ($stageCounter !== null) {
                    $medicalAnalytics[$stageCounter]++;
                }

                if (
                    in_array($status, ['confirmed', 'checked_in', 'completed', 'no_show'], true)
                    && trim((string) ($appointmentRow->confirmation_reference ?? '')) === ''
                ) {
                    $medicalAnalytics['missingConfirmationReference']++;
                }

                if (
                    in_array($status, ['checked_in', 'completed'], true)
                    && trim((string) ($appointmentRow->attendance_reference ?? '')) === ''
                ) {
                    $medicalAnalytics['missingAttendanceReference']++;
                }

                if (! in_array($status, ['scheduled', 'confirmed'], true) || $appointmentRow->scheduled_at === null) {
                    continue;
                }

                try {
                    $scheduled = CarbonImmutable::parse((string) $appointmentRow->scheduled_at);
                    if ($scheduled->lt($now)) {
                        $medicalAnalytics['overdueAppointments']++;
                    } elseif ($scheduled->lte($now->addDays(7))) {
                        $medicalAnalytics['upcoming7Days']++;
                    }
                } catch (\Throwable) {
                    $medicalAnalytics['invalidScheduleDates']++;
                }
            }
        }

        if ($definition['key'] === 'beauty_clinic') {
            $beautyAnalytics = [
                'totalAppointments' => 0,
                'scheduledAppointments' => 0,
                'confirmedAppointments' => 0,
                'checkedInAppointments' => 0,
                'inServiceAppointments' => 0,
                'completedAppointments' => 0,
                'cancelledAppointments' => 0,
                'overdueAppointments' => 0,
                'upcoming7Days' => 0,
                'missingConsentReference' => 0,
                'missingCompletionReference' => 0,
                'invalidScheduleDates' => 0,
                'totalPackages' => 0,
                'activePackages' => 0,
                'pausedPackages' => 0,
                'consumedPackages' => 0,
                'expiredPackages' => 0,
                'packagesExpiringWithin30Days' => 0,
                'missingPackageExpiryDate' => 0,
                'invalidPackageExpiryDates' => 0,
            ];

            $beautyAppointments = (clone $baseQuery)
                ->where('record_type', 'appointment')
                ->orderBy('id')
                ->select([
                    'status',
                    'scheduled_at',
                    'details->consent_reference as consent_reference',
                    'details->service_completion_reference as service_completion_reference',
                ])
                ->toBase()->cursor();

            $now = CarbonImmutable::now();
            foreach ($beautyAppointments as $appointmentRow) {
                $beautyAnalytics['totalAppointments']++;
                $status = (string) $appointmentRow->status;

                $stageCounter = match ($status) {
                    'scheduled' => 'scheduledAppointments',
                    'confirmed' => 'confirmedAppointments',
                    'checked_in' => 'checkedInAppointments',
                    'in_service' => 'inServiceAppointments',
                    'completed' => 'completedAppointments',
                    'cancelled' => 'cancelledAppointments',
                    default => null,
                };

                if ($stageCounter !== null) {
                    $beautyAnalytics[$stageCounter]++;
                }

                if (
                    in_array($status, ['checked_in', 'in_service', 'completed'], true)
                    && trim((string) ($appointmentRow->consent_reference ?? '')) === ''
                ) {
                    $beautyAnalytics['missingConsentReference']++;
                }

                if (
                    $status === 'completed'
                    && trim((string) ($appointmentRow->service_completion_reference ?? '')) === ''
                ) {
                    $beautyAnalytics['missingCompletionReference']++;
                }

                if (! in_array($status, ['scheduled', 'confirmed'], true) || $appointmentRow->scheduled_at === null) {
                    continue;
                }

                try {
                    $scheduled = CarbonImmutable::parse((string) $appointmentRow->scheduled_at);
                    if ($scheduled->lt($now)) {
                        $beautyAnalytics['overdueAppointments']++;
                    } elseif ($scheduled->lte($now->addDays(7))) {
                        $beautyAnalytics['upcoming7Days']++;
                    }
                } catch (\Throwable) {
                    $beautyAnalytics['invalidScheduleDates']++;
                }
            }

            $packageRows = (clone $baseQuery)
                ->where('record_type', 'service_package')
                ->orderBy('id')
                ->select(['status', 'details->valid_until as valid_until'])
                ->toBase()->cursor();

            foreach ($packageRows as $packageRow) {
                $beautyAnalytics['totalPackages']++;
                $status = (string) $packageRow->status;

                if ($status === 'active') {
                    $beautyAnalytics['activePackages']++;
                } elseif ($status === 'paused') {
                    $beautyAnalytics['pausedPackages']++;
                } elseif ($status === 'consumed') {
                    $beautyAnalytics['consumedPackages']++;
                } elseif ($status === 'expired') {
                    $beautyAnalytics['expiredPackages']++;
                }

                if (in_array($status, ['active', 'paused'], true)) {
                    $validUntil = trim((string) ($packageRow->valid_until ?? ''));
                    if ($validUntil === '') {
                        $beautyAnalytics['missingPackageExpiryDate']++;
                    } else {
                        try {
                            $expiry = CarbonImmutable::parse($validUntil)->startOfDay();
                            if ($expiry->lt($today)) {
                                $beautyAnalytics['expiredPackages']++;
                            } elseif ($expiry->lte($today->addDays(30))) {
                                $beautyAnalytics['packagesExpiringWithin30Days']++;
                            }
                        } catch (\Throwable) {
                            $beautyAnalytics['invalidPackageExpiryDates']++;
                        }
                    }
                }
            }
        }

        if ($definition['key'] === 'insurance_agency') {
            $insuranceAnalytics = [
                'totalPolicies' => 0,
                'activePolicies' => 0,
                'renewalDuePolicies' => 0,
                'expiredPolicies' => 0,
                'expiringWithin30Days' => 0,
                'pastExpiryDate' => 0,
                'invalidPolicyDates' => 0,
                'missingPolicyReference' => 0,
                'missingInsurerQuoteReference' => 0,
                'totalClaims' => 0,
                'openClaims' => 0,
                'submittedClaims' => 0,
                'underReviewClaims' => 0,
                'decisionRecordedClaims' => 0,
                'missingDocumentationReference' => 0,
                'missingInsurerCaseReference' => 0,
                'missingInsurerDecisionReference' => 0,
            ];

            $policyRows = (clone $baseQuery)
                ->where('record_type', 'policy_record')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->policy_reference as policy_reference',
                    'details->insurer_quote_reference as insurer_quote_reference',
                    'details->expires_on as expires_on',
                ])
                ->toBase()->cursor();

            $policyReferenceStatuses = ['issued', 'active', 'renewal_due', 'renewed'];
            $quoteReferenceStatuses = ['quoted', 'awaiting_documents', 'issued', 'active', 'renewal_due', 'renewed'];

            foreach ($policyRows as $policyRow) {
                $insuranceAnalytics['totalPolicies']++;
                $status = (string) $policyRow->status;

                if ($status === 'active') {
                    $insuranceAnalytics['activePolicies']++;
                } elseif ($status === 'renewal_due') {
                    $insuranceAnalytics['renewalDuePolicies']++;
                } elseif ($status === 'expired') {
                    $insuranceAnalytics['expiredPolicies']++;
                }

                if (
                    in_array($status, $policyReferenceStatuses, true)
                    && trim((string) ($policyRow->policy_reference ?? '')) === ''
                ) {
                    $insuranceAnalytics['missingPolicyReference']++;
                }

                if (
                    in_array($status, $quoteReferenceStatuses, true)
                    && trim((string) ($policyRow->insurer_quote_reference ?? '')) === ''
                ) {
                    $insuranceAnalytics['missingInsurerQuoteReference']++;
                }

                $expiresOn = trim((string) ($policyRow->expires_on ?? ''));
                if ($expiresOn === '') {
                    continue;
                }

                try {
                    $expiry = CarbonImmutable::parse($expiresOn)->startOfDay();
                    if ($expiry->lt($today) && $status !== 'cancelled') {
                        $insuranceAnalytics['pastExpiryDate']++;
                    } elseif (
                        ! in_array($status, ['expired', 'cancelled'], true)
                        && $expiry->gte($today)
                        && $expiry->lte($today->addDays(30))
                    ) {
                        $insuranceAnalytics['expiringWithin30Days']++;
                    }
                } catch (\Throwable) {
                    $insuranceAnalytics['invalidPolicyDates']++;
                }
            }

            $claimRows = (clone $baseQuery)
                ->where('record_type', 'claim_case')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->documentation_reference as documentation_reference',
                    'details->insurer_case_reference as insurer_case_reference',
                    'details->insurer_decision_reference as insurer_decision_reference',
                ])
                ->toBase()->cursor();

            foreach ($claimRows as $claimRow) {
                $insuranceAnalytics['totalClaims']++;
                $status = (string) $claimRow->status;

                if (! in_array($status, ['closed', 'withdrawn'], true)) {
                    $insuranceAnalytics['openClaims']++;
                }

                if ($status === 'submitted_to_insurer') {
                    $insuranceAnalytics['submittedClaims']++;
                } elseif ($status === 'under_review') {
                    $insuranceAnalytics['underReviewClaims']++;
                } elseif ($status === 'decision_recorded') {
                    $insuranceAnalytics['decisionRecordedClaims']++;
                }

                if (
                    in_array($status, ['submitted_to_insurer', 'under_review', 'decision_recorded', 'closed'], true)
                    && trim((string) ($claimRow->documentation_reference ?? '')) === ''
                ) {
                    $insuranceAnalytics['missingDocumentationReference']++;
                }

                if (
                    in_array($status, ['under_review', 'decision_recorded', 'closed'], true)
                    && trim((string) ($claimRow->insurer_case_reference ?? '')) === ''
                ) {
                    $insuranceAnalytics['missingInsurerCaseReference']++;
                }

                if (
                    in_array($status, ['decision_recorded', 'closed'], true)
                    && trim((string) ($claimRow->insurer_decision_reference ?? '')) === ''
                ) {
                    $insuranceAnalytics['missingInsurerDecisionReference']++;
                }
            }
        }

        if ($definition['key'] === 'sports_facility') {
            $sportsAnalytics = [
                'totalMemberships' => 0,
                'activeMemberships' => 0,
                'suspendedMemberships' => 0,
                'expiredMemberships' => 0,
                'expiringWithin30Days' => 0,
                'missingMemberReference' => 0,
                'totalBookings' => 0,
                'confirmedBookings' => 0,
                'checkedInBookings' => 0,
                'completedBookings' => 0,
                'cancelledBookings' => 0,
                'overdueBookings' => 0,
                'upcoming7Days' => 0,
                'missingAttendanceReference' => 0,
                'totalAttendanceEntries' => 0,
                'presentEntries' => 0,
                'lateEntries' => 0,
            ];

            $membershipRows = (clone $baseQuery)
                ->where('record_type', 'membership')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->member_reference as member_reference',
                    'details->end_date as end_date',
                ])
                ->toBase()->cursor();

            foreach ($membershipRows as $membershipRow) {
                $sportsAnalytics['totalMemberships']++;
                $status = (string) $membershipRow->status;
                if ($status === 'active') {
                    $sportsAnalytics['activeMemberships']++;
                } elseif ($status === 'suspended') {
                    $sportsAnalytics['suspendedMemberships']++;
                } elseif ($status === 'expired') {
                    $sportsAnalytics['expiredMemberships']++;
                }

                if (
                    in_array($status, ['active', 'suspended'], true)
                    && trim((string) ($membershipRow->member_reference ?? '')) === ''
                ) {
                    $sportsAnalytics['missingMemberReference']++;
                }

                $endDate = trim((string) ($membershipRow->end_date ?? ''));
                if ($endDate === '' || in_array($status, ['expired', 'cancelled'], true)) {
                    continue;
                }

                try {
                    $expiry = CarbonImmutable::parse($endDate)->startOfDay();
                    if ($expiry->lt($today) && $status === 'active') {
                        $sportsAnalytics['expiredMemberships']++;
                    } elseif ($expiry->gte($today) && $expiry->lte($today->addDays(30))) {
                        $sportsAnalytics['expiringWithin30Days']++;
                    }
                } catch (\Throwable) {
                    // Invalid legacy dates are omitted from date-based metrics.
                }
            }

            $bookingRows = (clone $baseQuery)
                ->where('record_type', 'facility_booking')
                ->orderBy('id')
                ->select([
                    'status',
                    'scheduled_at',
                    'details->attendance_reference as attendance_reference',
                ])
                ->toBase()->cursor();

            foreach ($bookingRows as $bookingRow) {
                $sportsAnalytics['totalBookings']++;
                $status = (string) $bookingRow->status;

                if ($status === 'confirmed') {
                    $sportsAnalytics['confirmedBookings']++;
                } elseif ($status === 'checked_in') {
                    $sportsAnalytics['checkedInBookings']++;
                } elseif ($status === 'completed') {
                    $sportsAnalytics['completedBookings']++;
                } elseif ($status === 'cancelled') {
                    $sportsAnalytics['cancelledBookings']++;
                }

                if (
                    in_array($status, ['checked_in', 'completed'], true)
                    && trim((string) ($bookingRow->attendance_reference ?? '')) === ''
                ) {
                    $sportsAnalytics['missingAttendanceReference']++;
                }

                if (! in_array($status, ['booked', 'confirmed'], true) || $bookingRow->scheduled_at === null) {
                    continue;
                }

                try {
                    $scheduled = CarbonImmutable::parse((string) $bookingRow->scheduled_at)->startOfDay();
                    if ($scheduled->lt($today)) {
                        $sportsAnalytics['overdueBookings']++;
                    } elseif ($scheduled->gte($today) && $scheduled->lte($today->addDays(7))) {
                        $sportsAnalytics['upcoming7Days']++;
                    }
                } catch (\Throwable) {
                    // Invalid legacy schedules are omitted from date-based metrics.
                }
            }

            $attendanceRows = (clone $baseQuery)
                ->where('record_type', 'attendance_entry')
                ->orderBy('id')
                ->select(['status', 'details->attendance_result as attendance_result'])
                ->toBase()->cursor();

            foreach ($attendanceRows as $attendanceRow) {
                $sportsAnalytics['totalAttendanceEntries']++;
                if ($attendanceRow->status !== 'recorded') {
                    continue;
                }

                if ($attendanceRow->attendance_result === 'present') {
                    $sportsAnalytics['presentEntries']++;
                } elseif ($attendanceRow->attendance_result === 'late') {
                    $sportsAnalytics['lateEntries']++;
                }
            }
        }

        if ($definition['key'] === 'after_sales') {
            $afterSalesAnalytics = [
                'totalCases' => 0,
                'openCases' => 0,
                'awaitingParts' => 0,
                'inService' => 0,
                'readyForDelivery' => 0,
                'missingWarrantyReference' => 0,
                'missingPurchaseReference' => 0,
                'replacementCases' => 0,
                'replacementMissingRmaReference' => 0,
            ];

            $afterSalesRows = (clone $baseQuery)
                ->where('record_type', 'support_case')
                ->orderBy('id')
                ->select([
                    'status',
                    'details->warranty_reference as warranty_reference',
                    'details->purchase_reference as purchase_reference',
                    'details->resolution_type as resolution_type',
                    'details->rma_reference as rma_reference',
                ])
                ->toBase()->cursor();

            foreach ($afterSalesRows as $afterSalesRow) {
                $afterSalesAnalytics['totalCases']++;
                $status = (string) $afterSalesRow->status;
                $isTerminal = in_array($status, ['closed', 'rejected'], true);

                if (! $isTerminal) {
                    $afterSalesAnalytics['openCases']++;
                    if (trim((string) ($afterSalesRow->warranty_reference ?? '')) === '') {
                        $afterSalesAnalytics['missingWarrantyReference']++;
                    }
                    if (trim((string) ($afterSalesRow->purchase_reference ?? '')) === '') {
                        $afterSalesAnalytics['missingPurchaseReference']++;
                    }
                }

                if ($status === 'awaiting_parts') {
                    $afterSalesAnalytics['awaitingParts']++;
                } elseif ($status === 'in_service') {
                    $afterSalesAnalytics['inService']++;
                } elseif ($status === 'ready') {
                    $afterSalesAnalytics['readyForDelivery']++;
                }

                if (
                    ! $isTerminal
                    && (string) ($afterSalesRow->resolution_type ?? '') === 'replacement'
                ) {
                    $afterSalesAnalytics['replacementCases']++;
                    if (trim((string) ($afterSalesRow->rma_reference ?? '')) === '') {
                        $afterSalesAnalytics['replacementMissingRmaReference']++;
                    }
                }
            }
        }

        if ($definition['key'] === 'hvac_service') {
            $hvacAnalytics = [
                'totalOrders' => 0,
                'overdueVisits' => 0,
                'upcoming7Days' => 0,
                'missingScheduledAt' => 0,
                'invalidScheduledAt' => 0,
                'missingWarrantyReference' => 0,
            ];

            $hvacRows = (clone $baseQuery)
                ->where('record_type', 'service_order')
                ->orderBy('id')
                ->select([
                    'status',
                    'scheduled_at',
                    'details->warranty_reference as warranty_reference',
                ])
                ->toBase()->cursor();

            $scheduleRelevantStatuses = [
                'scheduled',
                'inspected',
                'quoted',
                'approved',
                'in_service',
                'ready',
                'completed',
            ];

            foreach ($hvacRows as $hvacRow) {
                $hvacAnalytics['totalOrders']++;
                $status = (string) $hvacRow->status;
                $scheduleRelevant = in_array($status, $scheduleRelevantStatuses, true);

                if (
                    $scheduleRelevant
                    && trim((string) ($hvacRow->warranty_reference ?? '')) === ''
                ) {
                    $hvacAnalytics['missingWarrantyReference']++;
                }

                if (! $scheduleRelevant) {
                    continue;
                }

                if ($hvacRow->scheduled_at === null) {
                    $hvacAnalytics['missingScheduledAt']++;

                    continue;
                }

                try {
                    $scheduledOn = CarbonImmutable::parse((string) $hvacRow->scheduled_at)->startOfDay();
                    $isTerminal = in_array($status, ['completed', 'cancelled'], true);
                    if (! $isTerminal && $scheduledOn->lt($today)) {
                        $hvacAnalytics['overdueVisits']++;
                    } elseif (
                        ! $isTerminal
                        && $scheduledOn->gte($today)
                        && $scheduledOn->lte($today->addDays(7))
                    ) {
                        $hvacAnalytics['upcoming7Days']++;
                    }
                } catch (\Throwable) {
                    $hvacAnalytics['invalidScheduledAt']++;
                }
            }
        }

        if ($definition['key'] === 'car_wash') {
            $carWashAnalytics = [
                'totalOrders' => 0,
                'queuedOrders' => 0,
                'assignedOrders' => 0,
                'inServiceOrders' => 0,
                'qualityCheckOrders' => 0,
                'readyOrders' => 0,
                'deliveredOrders' => 0,
                'cancelledOrders' => 0,
                'overdueScheduledOrders' => 0,
                'upcoming7Days' => 0,
                'missingScheduledAtAfterAssignment' => 0,
                'scheduledWithoutDuration' => 0,
                'invalidScheduledAt' => 0,
            ];

            $scheduleRelevantStatuses = ['queued', 'assigned', 'in_service', 'quality_check', 'ready'];
            $assignmentStatuses = ['assigned', 'in_service', 'quality_check', 'ready'];

            // Keep the projection aggregate-safe: never select plate, bay,
            // staff, customer, service description or free-form detail values.
            $carWashRows = (clone $baseQuery)
                ->where('record_type', 'service_order')
                ->orderBy('id')
                ->select([
                    'status',
                    'scheduled_at',
                    'details->duration_minutes as duration_minutes',
                ])
                ->toBase()->cursor();

            foreach ($carWashRows as $carWashRow) {
                $carWashAnalytics['totalOrders']++;
                $status = (string) $carWashRow->status;

                if ($status === 'queued') {
                    $carWashAnalytics['queuedOrders']++;
                } elseif ($status === 'assigned') {
                    $carWashAnalytics['assignedOrders']++;
                } elseif ($status === 'in_service') {
                    $carWashAnalytics['inServiceOrders']++;
                } elseif ($status === 'quality_check') {
                    $carWashAnalytics['qualityCheckOrders']++;
                } elseif ($status === 'ready') {
                    $carWashAnalytics['readyOrders']++;
                } elseif ($status === 'delivered') {
                    $carWashAnalytics['deliveredOrders']++;
                } elseif ($status === 'cancelled') {
                    $carWashAnalytics['cancelledOrders']++;
                }

                if (! in_array($status, $scheduleRelevantStatuses, true)) {
                    continue;
                }

                if ($carWashRow->scheduled_at === null) {
                    if (in_array($status, $assignmentStatuses, true)) {
                        $carWashAnalytics['missingScheduledAtAfterAssignment']++;
                    }

                    continue;
                }

                $rawDuration = trim((string) ($carWashRow->duration_minutes ?? ''));
                if (preg_match('/^\\d+$/D', $rawDuration) !== 1 || (int) $rawDuration < 1) {
                    $carWashAnalytics['scheduledWithoutDuration']++;
                }

                try {
                    $scheduledOn = CarbonImmutable::parse((string) $carWashRow->scheduled_at)->startOfDay();

                    if ($scheduledOn->lt($today)) {
                        $carWashAnalytics['overdueScheduledOrders']++;
                    } elseif (
                        $scheduledOn->gte($today)
                        && $scheduledOn->lte($today->addDays(7))
                    ) {
                        $carWashAnalytics['upcoming7Days']++;
                    }
                } catch (\Throwable) {
                    // The dedicated scheduled_at column is a database date/time.
                    // Keep a defensive guard for malformed legacy values.
                    $carWashAnalytics['invalidScheduledAt']++;
                }
            }
        }

        if ($definition['key'] === 'distribution') {
            $runStatusCounts = $statusCounts['delivery_run'] ?? [];
            $stopStatusCounts = $statusCounts['delivery_stop'] ?? [];
            $totalStops = (int) ($typeCounts['delivery_stop'] ?? 0);
            $linkedStopCount = $canViewStoreOrders ? DB::table('industry_workflow_items as stops')
                ->join('operations_sales_orders as sales_orders', function ($join): void {
                    $join->on('sales_orders.id', '=', 'stops.linked_sales_order_id')
                        ->on('sales_orders.tenant_id', '=', 'stops.tenant_id')
                        ->on('sales_orders.workspace_id', '=', 'stops.workspace_id');
                })
                ->join('operations_warehouses as sales_warehouses', function ($join): void {
                    $join->on('sales_warehouses.id', '=', 'sales_orders.warehouse_id')
                        ->on('sales_warehouses.tenant_id', '=', 'sales_orders.tenant_id')
                        ->on('sales_warehouses.workspace_id', '=', 'sales_orders.workspace_id');
                })
                ->where('stops.tenant_id', $tenant->getKey())
                ->where('stops.workspace_id', $lockedWorkspace->getKey())
                ->where('stops.branch_id', $lockedBranch->getKey())
                ->where('stops.domain_key', 'distribution')
                ->where('stops.record_type', 'delivery_stop')
                ->where('sales_warehouses.branch_id', $lockedBranch->getKey())
                ->where('sales_orders.status', 'posted')
                ->whereNotNull('sales_orders.posted_at')
                ->count() : null;

            $runColumns = [
                'id',
                'reference',
                'status',
                'details->route_name as route_name',
                'details->stop_count as stop_count',
                'updated_at',
            ];
            if ($canViewStoreOrders) {
                $runColumns[] = 'details->order_references as order_references';
            }

            $recentRunItems = (clone $baseQuery)
                ->where('record_type', 'delivery_run')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->limit(20)
                ->get($runColumns);
            $runReferences = $recentRunItems->pluck('reference')->map(
                static fn ($reference): string => (string) $reference,
            )->all();

            $recentStopItems = collect();
            if ($runReferences !== []) {
                // At most 20 runs × 500 stops per run are valid under the
                // Distribution manifest contract. Read one extra row to detect
                // historical data that violates that bound.
                $recentStopItems = (clone $baseQuery)
                    ->where('record_type', 'delivery_stop')
                    ->whereIn('details->run_reference', $runReferences)
                    ->orderBy('id')
                    ->limit(10001)
                    ->get($canViewStoreOrders
                        ? [
                            'status',
                            'details->run_reference as run_reference',
                            'details->stop_sequence as stop_sequence',
                            'linked_sales_order_id',
                        ]
                        : [
                            'status',
                            'details->run_reference as run_reference',
                            'details->stop_sequence as stop_sequence',
                        ]);
            }

            $recentStopSnapshotTruncated = $recentStopItems->count() > 10000;
            if ($recentStopSnapshotTruncated) {
                $recentStopItems = $recentStopItems->take(10000)->values();
            }

            $stopsByRun = [];
            foreach ($recentStopItems as $stopItem) {
                $runReference = trim((string) ($stopItem->run_reference ?? ''));
                if ($runReference !== '') {
                    $stopsByRun[$runReference][] = $stopItem;
                }
            }

            $linkedOrderIds = $canViewStoreOrders ? $recentStopItems
                ->pluck('linked_sales_order_id')
                ->filter(static fn ($id): bool => $id !== null)
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all() : [];
            $linkedOrderNumbers = [];
            if ($canViewStoreOrders && $linkedOrderIds !== []) {
                $linkedOrderNumbers = DB::table('operations_sales_orders as sales_orders')
                    ->join('operations_warehouses as sales_warehouses', function ($join): void {
                        $join->on('sales_warehouses.id', '=', 'sales_orders.warehouse_id')
                            ->on('sales_warehouses.tenant_id', '=', 'sales_orders.tenant_id')
                            ->on('sales_warehouses.workspace_id', '=', 'sales_orders.workspace_id');
                    })
                    ->where('sales_orders.tenant_id', $tenant->getKey())
                    ->where('sales_orders.workspace_id', $lockedWorkspace->getKey())
                    ->where('sales_warehouses.branch_id', $lockedBranch->getKey())
                    ->where('sales_orders.status', 'posted')
                    ->whereNotNull('sales_orders.posted_at')
                    ->whereIn('sales_orders.id', $linkedOrderIds)
                    ->get(['sales_orders.id', 'sales_orders.number'])
                    ->mapWithKeys(static fn (object $order): array => [
                        (int) $order->id => Str::upper(trim((string) $order->number)),
                    ])
                    ->all();
            }

            $recentRuns = [];
            foreach ($recentRunItems as $runItem) {
                $runDetails = [
                    'route_name' => $runItem->route_name,
                    'stop_count' => $runItem->stop_count,
                    'order_references' => $canViewStoreOrders ? $runItem->order_references : null,
                ];
                $runStops = $stopsByRun[(string) $runItem->reference] ?? [];
                $expectedStopCount = max(0, (int) ($runDetails['stop_count'] ?? 0));
                $stopSequences = [];
                $linkedOrderReferences = [];
                $unlinkedStops = 0;
                $stopStatusSummary = [];

                foreach ($runStops as $runStop) {
                    $stopStatus = (string) $runStop->status;
                    $stopStatusSummary[$stopStatus] = ($stopStatusSummary[$stopStatus] ?? 0) + 1;
                    $stopSequences[] = (int) ($runStop->stop_sequence ?? 0);

                    $linkedOrderId = ! $canViewStoreOrders || $runStop->linked_sales_order_id === null
                        ? null
                        : (int) $runStop->linked_sales_order_id;
                    $orderNumber = $linkedOrderId === null
                        ? null
                        : ($linkedOrderNumbers[$linkedOrderId] ?? null);

                    if ($canViewStoreOrders) {
                        if ($orderNumber === null) {
                            $unlinkedStops++;
                        } else {
                            $linkedOrderReferences[] = $orderNumber;
                        }
                    }
                }

                $rawManifest = $runDetails['order_references'] ?? null;
                $manifestConfigured = is_string($rawManifest) && trim($rawManifest) !== '';
                $manifestReferences = [];
                if ($manifestConfigured) {
                    $parts = preg_split('/[\r\n,;]+/u', $rawManifest) ?: [];
                    foreach ($parts as $part) {
                        $normalizedReference = Str::upper(trim($part));
                        if ($normalizedReference !== '') {
                            $manifestReferences[] = $normalizedReference;
                        }
                    }
                }

                $manifestValid = $manifestConfigured
                    ? $manifestReferences !== []
                        && count($manifestReferences) <= 500
                        && count(array_unique($manifestReferences)) === count($manifestReferences)
                    : null;
                $manifestComplete = null;
                $missingManifestOrders = null;
                if ($canViewStoreOrders && $manifestConfigured && $manifestValid && ! $recentStopSnapshotTruncated) {
                    $expectedReferences = $manifestReferences;
                    $actualReferences = array_values(array_unique($linkedOrderReferences));
                    sort($expectedReferences, SORT_STRING);
                    sort($actualReferences, SORT_STRING);
                    $manifestComplete = $expectedReferences === $actualReferences
                        && count($runStops) === count($manifestReferences);
                    $missingManifestOrders = count(array_diff($expectedReferences, $actualReferences));
                }

                $sortedSequences = $stopSequences;
                sort($sortedSequences, SORT_NUMERIC);
                $stopSetComplete = ! $recentStopSnapshotTruncated
                    && count($sortedSequences) === $expectedStopCount
                    && ($expectedStopCount === 0 || $sortedSequences === range(1, $expectedStopCount));
                $openStopCount = count(array_filter(
                    $runStops,
                    static fn ($runStop): bool => ! in_array(
                        (string) $runStop->status,
                        ['delivered', 'returned', 'cancelled'],
                        true,
                    ),
                ));

                $recentRuns[] = [
                    'reference' => (string) $runItem->reference,
                    'status' => (string) $runItem->status,
                    'statusLabel' => $statusLabels[$runItem->status] ?? (string) $runItem->status,
                    'routeName' => trim((string) ($runDetails['route_name'] ?? '')) ?: 'مسیر بدون عنوان',
                    'expectedStopCount' => $expectedStopCount,
                    'registeredStopCount' => count($runStops),
                    'linkedOrderCount' => $canViewStoreOrders ? count(array_unique($linkedOrderReferences)) : null,
                    'unlinkedStopCount' => $canViewStoreOrders && ! $recentStopSnapshotTruncated ? $unlinkedStops : null,
                    'openStopCount' => $openStopCount,
                    'deliveredStopCount' => (int) ($stopStatusSummary['delivered'] ?? 0),
                    'partiallyDeliveredStopCount' => (int) ($stopStatusSummary['partially_delivered'] ?? 0),
                    'returnedStopCount' => (int) ($stopStatusSummary['returned'] ?? 0),
                    'stopSetComplete' => $stopSetComplete,
                    'manifestConfigured' => $canViewStoreOrders ? $manifestConfigured : null,
                    'manifestValid' => $canViewStoreOrders ? $manifestValid : null,
                    'manifestOrderCount' => $canViewStoreOrders && $manifestConfigured ? count($manifestReferences) : null,
                    'manifestComplete' => $canViewStoreOrders ? $manifestComplete : null,
                    'missingManifestOrders' => $canViewStoreOrders ? $missingManifestOrders : null,
                    'snapshotTruncated' => $recentStopSnapshotTruncated,
                    'updatedAt' => $runItem->updated_at?->toIso8601String(),
                ];
            }

            $distributionFulfilment = [
                'runCounts' => $runStatusCounts,
                'stopCounts' => $stopStatusCounts,
                'totalRuns' => (int) ($typeCounts['delivery_run'] ?? 0),
                'totalStops' => $totalStops,
                'linkedStopCount' => $linkedStopCount,
                'unlinkedStopCount' => $canViewStoreOrders ? max(0, $totalStops - (int) $linkedStopCount) : null,
                'canViewStoreOrders' => $canViewStoreOrders,
                'recentRuns' => $recentRuns,
            ];
        }

        return [
            'workspace' => [
                'id' => (int) $lockedWorkspace->getKey(),
                'name' => (string) $lockedWorkspace->name,
                'profileId' => (string) $profile['id'],
            ],
            'branch' => [
                'id' => (int) $lockedBranch->getKey(),
                'name' => (string) $lockedBranch->name,
            ],
            'definition' => [
                'key' => $definition['key'],
                'title' => $definition['title'],
                'workflowTitle' => $definition['workflow_title'] ?? $definition['title'],
            ],
            'distributionFulfilment' => $distributionFulfilment,
            'foodRetailAnalytics' => $foodRetailAnalytics,
            'recyclingAnalytics' => $recyclingAnalytics,
            'printAnalytics' => $printAnalytics,
            'cateringAnalytics' => $cateringAnalytics,
            'hvacAnalytics' => $hvacAnalytics,
            'carWashAnalytics' => $carWashAnalytics,
            'afterSalesAnalytics' => $afterSalesAnalytics,
            'autoServiceAnalytics' => $autoServiceAnalytics,
            'insuranceAnalytics' => $insuranceAnalytics,
            'bakeryAnalytics' => $bakeryAnalytics,
            'woodMdfAnalytics' => $woodMdfAnalytics,
            'medicalAnalytics' => $medicalAnalytics,
            'beautyAnalytics' => $beautyAnalytics,
            'sportsAnalytics' => $sportsAnalytics,
            'summary' => [
                'total' => $total,
                'overdue' => $overdueCount,
                'upcomingScheduled' => $upcomingScheduledCount,
                'recordTypes' => array_map(
                    static fn (string $key, int $count): array => [
                        'key' => $key,
                        'label' => $recordTypeLabels[$key] ?? $key,
                        'count' => $count,
                    ],
                    array_keys($typeCounts),
                    array_values($typeCounts),
                ),
                'statuses' => $statusCounts,
                'quantityTotals' => array_values($quantityTotals),
            ],
            'statusLabels' => $statusLabels,
            'dailyTrend' => $dailyTrend,
            'trendMaximum' => $trendMaximum,
            'overdueItems' => $overdueItems,
            'upcomingItems' => $upcomingItems,
        ];
    }

    /**
     * Bounded, privacy-safe export query for the current domain and authorized branch.
     *
     * @return array{count:int,query:mixed}
     */
    /**
     * Branch-scoped line-level fulfilment export for Distribution.
     *
     * It reads Delivery allocations together with the canonical Sales order
     * lines and posted Sales returns. It never reads or exports financial
     * amounts and never creates stock, return, cash or ledger entries.
     *
     * @return array{count:int,query:mixed}
     */
    public function distributionDeliveryLinesExportData(
        Workspace $workspace,
        Branch $branch,
        User $actor,
    ): array {
        [$tenant, $lockedWorkspace, $lockedBranch, $profile] = $this->context(
            $workspace,
            $branch,
            $actor,
            false,
        );

        if (($profile['workflow_domain'] ?? null) !== 'distribution') {
            abort(404);
        }

        $this->assertStoreOrderReadPermission($tenant, $lockedWorkspace, $actor);

        $deliveredTotals = DB::table('industry_delivery_stop_lines as total_lines')
            ->join('industry_workflow_items as total_stops', function ($join): void {
                $join->on('total_stops.id', '=', 'total_lines.delivery_stop_id')
                    ->on('total_stops.tenant_id', '=', 'total_lines.tenant_id')
                    ->on('total_stops.workspace_id', '=', 'total_lines.workspace_id')
                    ->on('total_stops.branch_id', '=', 'total_lines.branch_id');
            })
            ->where('total_lines.tenant_id', $tenant->getKey())
            ->where('total_lines.workspace_id', $lockedWorkspace->getKey())
            ->where('total_lines.branch_id', $lockedBranch->getKey())
            ->where('total_stops.domain_key', 'distribution')
            ->where('total_stops.record_type', 'delivery_stop')
            ->whereColumn('total_stops.linked_sales_order_id', 'total_lines.sales_order_id')
            ->whereNotIn('total_stops.status', ['failed', 'cancelled'])
            ->select([
                'total_lines.sales_order_id',
                'total_lines.sales_order_item_id',
            ])
            ->selectRaw('SUM(total_lines.quantity_delivered) AS total_delivered_quantity')
            ->groupBy('total_lines.sales_order_id', 'total_lines.sales_order_item_id');

        $query = DB::table('industry_delivery_stop_lines as lines')
            ->join('industry_workflow_items as stops', function ($join): void {
                $join->on('stops.id', '=', 'lines.delivery_stop_id')
                    ->on('stops.tenant_id', '=', 'lines.tenant_id')
                    ->on('stops.workspace_id', '=', 'lines.workspace_id')
                    ->on('stops.branch_id', '=', 'lines.branch_id');
            })
            ->join('operations_sales_orders as sales_orders', function ($join): void {
                $join->on('sales_orders.id', '=', 'lines.sales_order_id')
                    ->on('sales_orders.tenant_id', '=', 'lines.tenant_id')
                    ->on('sales_orders.workspace_id', '=', 'lines.workspace_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'sales_orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'sales_orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'sales_orders.workspace_id');
            })
            ->join('operations_sales_order_items as order_lines', function ($join): void {
                $join->on('order_lines.id', '=', 'lines.sales_order_item_id')
                    ->on('order_lines.tenant_id', '=', 'lines.tenant_id')
                    ->on('order_lines.workspace_id', '=', 'lines.workspace_id')
                    ->on('order_lines.sale_order_id', '=', 'lines.sales_order_id');
            })
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'order_lines.product_id')
                    ->on('products.tenant_id', '=', 'order_lines.tenant_id')
                    ->on('products.workspace_id', '=', 'order_lines.workspace_id');
            })
            ->leftJoinSub(
                $deliveredTotals,
                'delivery_totals',
                function ($join): void {
                    $join->on('delivery_totals.sales_order_id', '=', 'lines.sales_order_id')
                        ->on('delivery_totals.sales_order_item_id', '=', 'lines.sales_order_item_id');
                },
            )
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $lockedWorkspace->getKey())
            ->where('lines.branch_id', $lockedBranch->getKey())
            ->where('stops.domain_key', 'distribution')
            ->where('stops.record_type', 'delivery_stop')
            ->whereColumn('stops.linked_sales_order_id', 'lines.sales_order_id')
            ->whereNotIn('stops.status', ['failed', 'cancelled'])
            ->where('sales_orders.status', 'posted')
            ->whereNotNull('sales_orders.posted_at')
            ->where('warehouses.branch_id', $lockedBranch->getKey())
            ->where('products.type', 'product')
            ->orderBy('stops.id')
            ->orderBy('order_lines.id')
            ->select([
                'stops.reference as stop_reference',
                'stops.status as stop_status',
                'sales_orders.number as order_number',
                'order_lines.quantity as ordered_quantity',
                'order_lines.returned_quantity',
                'products.sku',
                'products.name as product_name',
                'lines.base_unit_name',
                'lines.base_unit_symbol',
                'lines.quantity_delivered as stop_delivered_quantity',
                'stops.details->run_reference as run_reference',
                'stops.details->stop_sequence as stop_sequence',
            ])
            ->selectRaw(
                "COALESCE(delivery_totals.total_delivered_quantity, '0.0000') AS total_delivered_quantity",
            );

        return [
            'count' => (clone $query)->count('lines.id'),
            'query' => $query,
        ];
    }

    public function reportExportData(Workspace $workspace, Branch $branch, User $actor): array
    {
        [$tenant, $lockedWorkspace, $lockedBranch, $profile] = $this->context($workspace, $branch, $actor, false);
        $definition = IndustryWorkflowCatalog::forProfile($profile);
        if ($definition['key'] === 'distribution'
            && ! $this->canViewStoreOrderRecords($tenant, $lockedWorkspace, $actor)) {
            unset($definition['record_types']['delivery_stop']['fields']['order_reference']);
            unset($definition['record_types']['delivery_run']['fields']['order_references']);
        }
        $detailFieldsByType = [];
        $detailSelectKeys = [];
        foreach ($definition['record_types'] as $recordType => $recordDefinition) {
            $allowlistedFields = IndustryWorkflowCatalog::reportExportFields(
                (string) $definition['key'],
                (string) $recordType,
            );
            $detailFieldsByType[$recordType] = array_intersect_key(
                $allowlistedFields,
                $recordDefinition['fields'] ?? [],
            );
            $detailSelectKeys = array_merge(
                $detailSelectKeys,
                array_keys($detailFieldsByType[$recordType]),
            );
        }
        $detailSelectKeys = array_values(array_unique($detailSelectKeys));

        $baseQuery = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('domain_key', $definition['key']);

        $count = (clone $baseQuery)->count();
        // Free-form titles can contain personal data; they are not part of the reviewed CSV allowlist.
        $selectColumns = [
            'record_type',
            'reference',
            'status',
            'scheduled_at',
            'due_on',
            'quantity',
            'unit',
            'created_at',
            'updated_at',
        ];
        foreach ($detailSelectKeys as $fieldKey) {
            $selectColumns[] = 'details->'.$fieldKey.' as detail_'.$fieldKey;
        }

        $query = (clone $baseQuery)
            ->orderBy('record_type')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(5000)
            ->select($selectColumns);

        return [
            'count' => $count,
            'query' => $query,
            // The export is capped at 5,000 rows. Materialize this bounded
            // result before creating the streamed response so MySQL does not
            // have to resume a lazy cursor after response middleware teardown.
            'rows' => (clone $query)->get(),
            'recordTypes' => $definition['record_types'],
            'detailFieldsByType' => $detailFieldsByType,
            'domainKey' => $definition['key'],
        ];
    }

    public function create(Workspace $workspace, Branch $branch, User $actor, array $data): IndustryWorkflowItem
    {
        return DB::transaction(function () use ($workspace, $branch, $actor, $data): IndustryWorkflowItem {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile] = $this->context($workspace, $branch, $actor, true);
            $definition = IndustryWorkflowCatalog::forProfile($profile);
            $recordType = Validator::make($data, [
                'record_type' => ['required', 'string', Rule::in(array_keys($definition['record_types']))],
            ])->validate()['record_type'];
            $recordDefinition = IndustryWorkflowCatalog::forRecordType($definition['key'], $recordType);
            $rawDetails = $data['details'] ?? [];
            if (is_array($rawDetails)) {
                $unknownDetailKeys = array_diff(array_keys($rawDetails), array_keys($recordDefinition['fields']));

                if ($unknownDetailKeys !== []) {
                    throw ValidationException::withMessages([
                        'details' => 'فیلدهای خارج از تعریف گردش‌کار ارسال شده‌اند.',
                    ]);
                }
            }

            $validated = Validator::make(
                $data,
                IndustryWorkflowCatalog::createRules($definition['key'], $recordType),
            )->validate();
            $data = ['record_type' => $recordType, ...$validated];
            $record = IndustryWorkflowCatalog::forRecordType($definition['key'], (string) $data['record_type']);
            $details = $this->normalizeDetails($definition['key'], (string) $data['record_type'], $data['details'] ?? []);
            $this->assertAutoServicePartRequestStoreFieldsAccess(
                $tenant,
                $lockedWorkspace,
                $actor,
                $definition['key'],
                (string) $data['record_type'],
                is_array($rawDetails) ? $rawDetails : [],
            );
            $this->assertDistributionStopQuantities(
                $definition['key'],
                (string) $data['record_type'],
                $details,
            );
            $normalized = [
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $lockedWorkspace->getKey(),
                'branch_id' => (int) $lockedBranch->getKey(),
                'domain_key' => (string) $definition['key'],
                'record_type' => (string) $data['record_type'],
                'title' => match (true) {
                    $definition['key'] === 'medical_practice' => 'نوبت اداری',
                    $definition['key'] === 'sports_facility' && $recordType === 'attendance_entry' => 'ثبت حضور ورزشی',
                    $definition['key'] === 'auto_service' && $recordType === 'part_request' => 'درخواست قطعه خودرو',
                    $definition['key'] === 'auto_service' && $recordType === 'labor_entry' => 'ثبت زمان نیروی کار خودرو',
                    default => trim((string) ($data['title'] ?? '')),
                },
                'contact_name' => isset($data['contact_name']) ? trim((string) $data['contact_name']) : null,
                'contact_phone' => isset($data['contact_phone']) ? trim((string) $data['contact_phone']) : null,
                'scheduled_at' => $data['scheduled_at'] ?? ($details['scheduled_at'] ?? null),
                'due_on' => $data['due_on'] ?? null,
                'quantity' => $data['quantity'] ?? null,
                'unit' => $data['unit'] ?? null,
                'amount' => $data['amount'] ?? null,
                'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
                'details' => $details,
            ];
            $payloadHash = $this->payloadHash([
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $lockedWorkspace->getKey(),
                'branch_id' => (int) $lockedBranch->getKey(),
                ...$normalized,
            ]);
            $existing = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', (string) $data['idempotency_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکرار با اطلاعات متفاوت قابل استفاده نیست.',
                    ]);
                }

                return $existing;
            }

            $packSettings = $this->packSettings($tenant, $lockedWorkspace, $profile);
            $this->assertConfiguredCreatePolicy(
                $definition['key'],
                $recordType,
                $details,
                $packSettings,
            );

            $this->assertScheduleAvailability(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $definition['key'],
                $recordType,
                $details,
            );
            $linkedSalesOrderId = $this->assertLinkedRecordReferences(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $actor,
                $definition['key'],
                $recordType,
                $details,
            );
            $linkedProductId = $this->resolveLinkedStoreProductId(
                $tenant,
                $lockedWorkspace,
                $actor,
                $definition['key'],
                $recordType,
                $details,
            );
            $linkedSupplierPartyId = $this->resolveLinkedSupplierPartyId(
                $tenant,
                $lockedWorkspace,
                $actor,
                $definition['key'],
                $recordType,
                $details,
            );

            $organization = $lockedWorkspace->organization;
            $item = IndustryWorkflowItem::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $lockedBranch->getKey(),
                'linked_sales_order_id' => $linkedSalesOrderId,
                'linked_product_id' => $linkedProductId,
                'linked_supplier_party_id' => $linkedSupplierPartyId,
                'domain_key' => $definition['key'],
                'record_type' => $record['key'],
                'reference' => Str::upper(Str::random(10)),
                'title' => $normalized['title'],
                'contact_name' => $normalized['contact_name'],
                'contact_phone' => $normalized['contact_phone'],
                'scheduled_at' => $normalized['scheduled_at'],
                'due_on' => $normalized['due_on'],
                'quantity' => $normalized['quantity'],
                'unit' => $normalized['unit'],
                'amount' => $normalized['amount'],
                'currency' => $definition['key'] === 'currency_exchange'
                    ? null
                    : ($normalized['currency'] ?? $organization?->currency),
                'status' => $record['initial_status'],
                'details' => $details,
                'revision' => 1,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
                'idempotency_key' => (string) $data['idempotency_key'],
                'payload_hash' => $payloadHash,
            ]);

            $this->appendEvent(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $item,
                $actor,
                'created',
                null,
                $item->status,
                'create-'.hash('sha256', (string) $data['idempotency_key']),
                $payloadHash,
                [
                    'record_type' => $item->record_type,
                    'linked_sales_order_id' => $item->linked_sales_order_id === null ? null : (int) $item->linked_sales_order_id,
                    'linked_product_id' => $item->linked_product_id === null ? null : (int) $item->linked_product_id,
                    'linked_supplier_party_id' => $item->linked_supplier_party_id === null ? null : (int) $item->linked_supplier_party_id,
                ],
            );

            return $item;
        }, 3);
    }

    /**
     * Updates an allow-listed detail payload with revision and idempotency protection.
     *
     * @param  array<string, mixed>  $details
     */
    public function updateDetails(
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        User $actor,
        array $details,
        int $expectedRevision,
        string $idempotencyKey,
    ): IndustryWorkflowItem {
        Validator::make(
            ['revision' => $expectedRevision, 'idempotency_key' => $idempotencyKey],
            [
                'revision' => ['required', 'integer', 'min:1'],
                'idempotency_key' => ['required', 'string', 'min:20', 'max:100'],
            ],
        )->validate();

        return DB::transaction(function () use (
            $workspace,
            $branch,
            $item,
            $actor,
            $details,
            $expectedRevision,
            $idempotencyKey,
        ): IndustryWorkflowItem {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile] = $this->context($workspace, $branch, $actor, true);
            $definition = IndustryWorkflowCatalog::forProfile($profile);
            $lockedItem = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('domain_key', $definition['key'])
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $record = IndustryWorkflowCatalog::forRecordType($definition['key'], $lockedItem->record_type);
            $unknownFields = array_diff(array_keys($details), array_keys($record['fields']));

            if ($unknownFields !== []) {
                throw ValidationException::withMessages([
                    'details' => 'فیلدهای خارج از تعریف گردش‌کار ارسال شده‌اند.',
                ]);
            }

            $mergedDetails = array_replace($lockedItem->details ?? [], $details);
            $allRules = IndustryWorkflowCatalog::createRules($definition['key'], $lockedItem->record_type);
            $detailRules = array_filter(
                $allRules,
                static fn (string $key): bool => $key === 'details' || str_starts_with($key, 'details.'),
                ARRAY_FILTER_USE_KEY,
            );
            $validated = Validator::make(['details' => $mergedDetails], $detailRules)->validate();
            $normalizedDetails = $this->normalizeDetails(
                $definition['key'],
                $lockedItem->record_type,
                $validated['details'] ?? [],
            );
            $this->assertAutoServicePartRequestStoreFieldsAccess(
                $tenant,
                $lockedWorkspace,
                $actor,
                $definition['key'],
                $lockedItem->record_type,
                $details,
            );
            if ($definition['key'] === 'distribution' && $lockedItem->record_type === 'delivery_stop') {
                $savedDeliveryLines = DB::table('industry_delivery_stop_lines')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('delivery_stop_id', $lockedItem->getKey())
                    ->get(['quantity_delivered']);

                if ($savedDeliveryLines->isNotEmpty()) {
                    $savedDeliveredTotal = '0.0000';
                    foreach ($savedDeliveryLines as $savedLine) {
                        $savedDeliveredTotal = Decimal::add(
                            $savedDeliveredTotal,
                            (string) $savedLine->quantity_delivered,
                        );
                    }

                    if (
                        array_key_exists('quantity_delivered', $details)
                        && isset($normalizedDetails['quantity_delivered'])
                        && Decimal::compare(
                            (string) $normalizedDetails['quantity_delivered'],
                            $savedDeliveredTotal,
                        ) !== 0
                    ) {
                        throw ValidationException::withMessages([
                            'details.quantity_delivered' => 'مقدار تحویل از جمع اقلام سفارش محاسبه می‌شود؛ آن را در بخش اقلام تحویل ویرایش کنید.',
                        ]);
                    }

                    $normalizedDetails['quantity_delivered'] = $savedDeliveredTotal;
                }
            }

            $this->assertDistributionStopQuantities(
                $definition['key'],
                $lockedItem->record_type,
                $normalizedDetails,
            );

            $updatedScheduledAt = array_key_exists('scheduled_at', $details)
                ? (trim((string) $details['scheduled_at']) === ''
                    ? null
                    : ($normalizedDetails['scheduled_at'] ?? null))
                : $lockedItem->scheduled_at?->format('Y-m-d H:i:s');
            $updatedScheduledAt = $updatedScheduledAt === null
                ? null
                : CarbonImmutable::parse((string) $updatedScheduledAt)->format('Y-m-d H:i:s');
            $currentScheduledAt = $lockedItem->scheduled_at?->format('Y-m-d H:i:s');
            $normalizedPayload = [
                'item_id' => (int) $lockedItem->getKey(),
                'branch_id' => (int) $lockedBranch->getKey(),
                'revision' => $expectedRevision,
                'details' => $normalizedDetails,
                'scheduled_at' => $updatedScheduledAt,
            ];
            $payloadHash = $this->canonicalPayloadHash($normalizedPayload);
            $eventKey = 'update-v2-'.hash('sha256', $idempotencyKey);
            $existing = IndustryWorkflowEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $eventKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکرار با اطلاعات متفاوت قابل استفاده نیست.',
                    ]);
                }

                return $lockedItem;
            }

            if ((int) $lockedItem->revision !== $expectedRevision) {
                throw ValidationException::withMessages([
                    'revision' => 'این پرونده توسط کاربر دیگری تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
                ]);
            }

            $this->assertDetailsUpdateWindow(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $normalizedDetails,
            );

            $currentDetails = $lockedItem->details ?? [];

            if (
                $normalizedDetails === $currentDetails
                && $updatedScheduledAt === $currentScheduledAt
            ) {
                throw ValidationException::withMessages([
                    'details' => 'هیچ تغییری برای ثبت وجود ندارد.',
                ]);
            }

            $this->assertScheduleAvailability(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $definition['key'],
                $lockedItem->record_type,
                $normalizedDetails,
                (int) $lockedItem->getKey(),
            );
            $linkedSalesOrderId = $this->assertLinkedRecordReferences(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $actor,
                $definition['key'],
                $lockedItem->record_type,
                $normalizedDetails,
                (int) $lockedItem->getKey(),
                true,
            );
            $linkedProductId = $this->resolveLinkedStoreProductId(
                $tenant,
                $lockedWorkspace,
                $actor,
                $definition['key'],
                $lockedItem->record_type,
                $normalizedDetails,
                $lockedItem->linked_product_id === null ? null : (int) $lockedItem->linked_product_id,
                is_array($lockedItem->details) ? $lockedItem->details : [],
                $details,
            );
            $linkedSupplierPartyId = $this->resolveLinkedSupplierPartyId(
                $tenant,
                $lockedWorkspace,
                $actor,
                $definition['key'],
                $lockedItem->record_type,
                $normalizedDetails,
                $lockedItem->linked_supplier_party_id === null ? null : (int) $lockedItem->linked_supplier_party_id,
            );
            $this->assertDependentRecordsRemainValid(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $normalizedDetails,
            );

            $changedFields = array_values(array_unique(array_merge(
                array_keys(array_diff_assoc($currentDetails, $normalizedDetails)),
                array_keys(array_diff_assoc($normalizedDetails, $currentDetails)),
            )));
            sort($changedFields);

            $lockedItem->forceFill([
                'linked_sales_order_id' => $linkedSalesOrderId,
                'linked_product_id' => $linkedProductId,
                'linked_supplier_party_id' => $linkedSupplierPartyId,
                'details' => $normalizedDetails,
                'scheduled_at' => $updatedScheduledAt,
                'revision' => $expectedRevision + 1,
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->appendEvent(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $actor,
                'details_updated',
                $lockedItem->status,
                $lockedItem->status,
                $eventKey,
                $payloadHash,
                [
                    'changed_fields' => $changedFields,
                    'linked_sales_order_id' => $lockedItem->linked_sales_order_id === null ? null : (int) $lockedItem->linked_sales_order_id,
                    'linked_product_id' => $lockedItem->linked_product_id === null ? null : (int) $lockedItem->linked_product_id,
                    'linked_supplier_party_id' => $lockedItem->linked_supplier_party_id === null ? null : (int) $lockedItem->linked_supplier_party_id,
                ],
            );

            return $lockedItem->refresh();
        }, 3);
    }

    public function transition(
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        User $actor,
        string $toStatus,
        int $expectedRevision,
        string $idempotencyKey,
        ?string $reason = null,
    ): IndustryWorkflowItem {
        return DB::transaction(function () use (
            $workspace,
            $branch,
            $item,
            $actor,
            $toStatus,
            $expectedRevision,
            $idempotencyKey,
            $reason,
        ): IndustryWorkflowItem {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile, $role] = $this->context($workspace, $branch, $actor, true);
            $definition = IndustryWorkflowCatalog::forProfile($profile);

            if ($definition['key'] === 'medical_practice') {
                if (is_string($reason) && trim($reason) !== '') {
                    throw ValidationException::withMessages([
                        'reason' => 'یادداشت آزاد در گردش‌کار اداری مطب مجاز نیست.',
                    ]);
                }

                $reason = null;
            }

            $lockedItem = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('domain_key', $definition['key'])
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $transitionKey = 'transition-'.hash('sha256', $idempotencyKey);
            $payload = ['item_id' => (int) $lockedItem->getKey(), 'branch_id' => (int) $lockedBranch->getKey(), 'to_status' => $toStatus, 'revision' => $expectedRevision, 'reason' => $reason];
            $payloadHash = $this->payloadHash($payload);
            $existing = IndustryWorkflowEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $transitionKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکرار با وضعیت یا توضیح متفاوت قابل استفاده نیست.',
                    ]);
                }

                return $lockedItem;
            }

            if ((int) $lockedItem->revision !== $expectedRevision) {
                throw ValidationException::withMessages([
                    'revision' => 'این پرونده توسط کاربر دیگری تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
                ]);
            }

            $allowed = IndustryWorkflowCatalog::allowedTransitions(
                $definition['key'],
                $lockedItem->record_type,
                $lockedItem->status,
            );

            if (! in_array($toStatus, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => 'تغییر وضعیت انتخاب‌شده در گردش‌کار این شغل مجاز نیست.',
                ]);
            }

            $resolvedSalesOrderId = null;
            if ($definition['key'] === 'distribution' && $lockedItem->record_type === 'delivery_stop') {
                $this->assertStoreOrderReadPermission($tenant, $lockedWorkspace, $actor);
                $currentSalesOrderId = $this->resolvePostedDistributionSalesOrderId(
                    $tenant,
                    $lockedWorkspace,
                    $lockedBranch,
                    $lockedItem->details ?? [],
                );

                if ($lockedItem->linked_sales_order_id !== null
                    && (int) $lockedItem->linked_sales_order_id !== $currentSalesOrderId) {
                    throw ValidationException::withMessages([
                        'details.order_reference' => 'ارتباط سفارش فروش این توقف تغییر کرده است؛ ابتدا پرونده را بازبینی کنید.',
                    ]);
                }

                // Legacy stops created before the relation migration are linked
                // on their first valid transition, without an extra revision.
                $resolvedSalesOrderId = $currentSalesOrderId;
            }

            if ($definition['key'] === 'auto_service' && $lockedItem->record_type === 'labor_entry') {
                if (in_array($toStatus, ['approved', 'rejected'], true)) {
                    $this->permissions->assert($role, 'operations.manage', (int) $lockedWorkspace->getKey());
                }

                if (in_array($toStatus, ['submitted', 'approved'], true)) {
                    $this->assertAutoServiceLaborEntryReferences(
                        $tenant,
                        $lockedWorkspace,
                        $lockedBranch,
                        is_array($lockedItem->details) ? $lockedItem->details : [],
                        true,
                    );
                    $this->assertAutoServiceLaborEntryNoOverlap(
                        $tenant,
                        $lockedWorkspace,
                        $lockedBranch,
                        $lockedItem,
                    );
                }
            }

            $this->assertOccupationalTransition($lockedItem, $toStatus);
            $packSettings = $this->packSettings($tenant, $lockedWorkspace, $profile);
            $this->assertConfiguredTransitionPolicy($lockedItem, $toStatus, $packSettings);
            $this->assertSportsAttendanceTransition(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $toStatus,
            );
            if (
                $definition['key'] === 'distribution'
                && $lockedItem->record_type === 'delivery_run'
                && $toStatus === 'dispatched'
            ) {
                $this->assertStoreOrderReadPermission($tenant, $lockedWorkspace, $actor);
            }

            $this->assertDeliveryTransition(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $toStatus,
            );

            $fromStatus = $lockedItem->status;
            $linkedStockReservationId = $lockedItem->linked_stock_reservation_id === null
                ? null
                : (int) $lockedItem->linked_stock_reservation_id;
            if ($definition['key'] === 'auto_service' && $lockedItem->record_type === 'part_request') {
                $linkedStockReservationId = $this->syncAutoServicePartRequestReservation(
                    $tenant,
                    $lockedWorkspace,
                    $lockedBranch,
                    $lockedItem,
                    $actor,
                    $fromStatus,
                    $toStatus,
                    $idempotencyKey,
                );
            }
            $lockedItem->forceFill([
                'linked_sales_order_id' => $resolvedSalesOrderId ?? $lockedItem->linked_sales_order_id,
                'linked_stock_reservation_id' => $linkedStockReservationId,
                'status' => $toStatus,
                'revision' => $expectedRevision + 1,
                'updated_by' => $actor->getKey(),
            ])->save();

            $transitionEvent = $this->appendEvent(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $actor,
                'transitioned',
                $fromStatus,
                $toStatus,
                $transitionKey,
                $payloadHash,
                ['reason' => $reason],
            );

            if (
                $definition['key'] === 'distribution'
                && $lockedItem->record_type === 'delivery_stop'
                && in_array($toStatus, ['arrived', 'partially_delivered', 'delivered', 'failed', 'returned'], true)
                && $lockedItem->linked_sales_order_id !== null
            ) {
                $salesOrder = DB::table('operations_sales_orders')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('id', (int) $lockedItem->linked_sales_order_id)
                    ->where('status', 'posted')
                    ->whereNotNull('posted_at')
                    ->first(['id', 'number', 'party_id']);

                if ($salesOrder) {
                    $notification = [
                        'stop_reference' => (string) $lockedItem->reference,
                        'order_number' => (string) $salesOrder->number,
                        'status' => $toStatus,
                        'occurred_at' => now()->toIso8601String(),
                    ];

                    app(WebhookService::class)->queueEvent(
                        (int) $lockedWorkspace->getKey(),
                        $actor,
                        'distribution.delivery_stop.updated',
                        (int) $transitionEvent->getKey(),
                        $notification,
                        true,
                    );

                    if ($salesOrder->party_id !== null) {
                        app(SmsService::class)->queueEvent(
                            (int) $lockedWorkspace->getKey(),
                            (int) $salesOrder->party_id,
                            $actor,
                            'distribution.delivery_stop.updated',
                            (int) $transitionEvent->getKey(),
                            [
                                ...$notification,
                                'branch_name' => (string) $lockedBranch->name,
                            ],
                            true,
                        );
                    }
                }
            }

            return $lockedItem->refresh();
        }, 3);
    }

    /**
     * @return array{0: Tenant, 1: Workspace, 2: Branch, 3: array<string, mixed>, 4: string, 5: bool}
     */
    private function context(Workspace $workspace, Branch $branch, User $actor, bool $forWrite): array
    {
        $tenant = $this->currentTenant->require();
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey());

        if ($forWrite) {
            $workspaceQuery->lockForUpdate();
        }

        $lockedWorkspace = $workspaceQuery->firstOrFail();
        $lockedBranch = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('status', 'active')
            ->whereKey($branch->getKey())
            ->firstOrFail();

        $actorQuery = DB::table('users')->where('id', $actor->getKey());

        if (DB::transactionLevel() > 0) {
            $actorQuery->lockForUpdate();
        }

        $actorRecord = $actorQuery->first(['disabled_at']);

        if (! $actorRecord || $actorRecord->disabled_at !== null) {
            throw new AuthorizationException('An active account is required to access industry workflows.');
        }

        if (! $lockedWorkspace->isBusiness() || $lockedWorkspace->isArchived()) {
            throw new AuthorizationException('گردش‌کار تخصصی فقط در فضای کاری تجاری فعال مجاز است.');
        }

        $profile = $this->profileAccess->profile($lockedWorkspace);
        $this->profileAccess->assertSupportsModule($lockedWorkspace, 'industry_workflows');
        $membership = $this->membership($tenant, $lockedWorkspace, $actor);
        $branchScope = $this->financialAuthorization->branchScope($lockedWorkspace, $tenant, $actor);

        if ($branchScope !== null && ! in_array((int) $lockedBranch->getKey(), $branchScope, true)) {
            throw new AuthorizationException('این شعبه در محدوده دسترسی شما نیست.');
        }

        $branchMembership = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);
        $isBranchViewer = $branchMembership?->role === 'viewer';
        $canManage = ! $isBranchViewer
            && $this->permissions->allows($membership->role, 'industry_workflows.manage', (int) $lockedWorkspace->getKey());

        if ($forWrite) {
            if (! $canManage) {
                throw new AuthorizationException('مجوز مدیریت گردش‌کار تخصصی در این شعبه را ندارید.');
            }

            $this->permissions->assert($membership->role, 'industry_workflows.manage', (int) $lockedWorkspace->getKey());
        } elseif ($canManage) {
            try {
                $this->permissions->assert($membership->role, 'industry_workflows.manage', (int) $lockedWorkspace->getKey());
            } catch (AuthorizationException) {
                $canManage = false;
            }
        }

        if (! $this->permissions->allows($membership->role, 'industry_workflows.view', (int) $lockedWorkspace->getKey())) {
            throw new AuthorizationException('مجوز مشاهده گردش‌کار تخصصی را ندارید.');
        }

        return [$tenant, $lockedWorkspace, $lockedBranch, $profile, (string) $membership->role, $canManage];
    }

    /**
     * Return active resources only for the current branch.
     */
    private function autoServiceResources(Tenant $tenant, Workspace $workspace, Branch $branch): Collection
    {
        return DB::table('industry_auto_service_resources')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('is_active', true)
            ->orderBy('resource_type')
            ->orderBy('name')
            ->get([
                'id', 'resource_type', 'code', 'name', 'capacity_units',
                'weekly_schedule', 'calendar_configured_at',
            ]);
    }

    /** @param array<string,mixed> $definition */
    private function applyAutoServiceResourceOptions(array &$definition, Collection $resources): void
    {
        foreach ([
            'service_bay' => 'service_bay_resource_id',
            'technician' => 'technician_resource_id',
        ] as $resourceType => $fieldKey) {
            $matching = $resources->where('resource_type', $resourceType);
            $options = $matching->map(static fn ($resource): string => (string) $resource->id)->values()->all();
            $labels = $matching->mapWithKeys(static fn ($resource): array => [
                (string) $resource->id => (string) $resource->name,
            ])->all();

            if (isset($definition['record_types']['service_order']['fields'][$fieldKey])) {
                $definition['record_types']['service_order']['fields'][$fieldKey]['options'] = $options;
                $definition['record_types']['service_order']['fields'][$fieldKey]['option_labels'] = $labels;
            }
        }
    }

    /**
     * @param  array<string,mixed>  $details
     */
    private function assertAutoServiceResourceAvailability(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        array $details,
        string $scheduledAt,
        int $durationMinutes,
        ?int $excludeItemId,
    ): bool {
        $resources = DB::table('industry_auto_service_resources')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        // Preserve the text-based compatibility path until a branch registers
        // at least one resource in the new capacity registry.
        if ($resources->isEmpty()) {
            return false;
        }

        $start = CarbonImmutable::parse($scheduledAt);
        $end = $start->addMinutes($durationMinutes);
        if ($end->toDateString() !== $start->toDateString()) {
            throw ValidationException::withMessages([
                'details.duration_minutes' => 'رزرو سرویس باید در همان روز کاری پایان یابد؛ بازه‌های شیفت را جداگانه تنظیم کنید.',
            ]);
        }

        $fieldByType = [
            'service_bay' => 'service_bay_resource_id',
            'technician' => 'technician_resource_id',
        ];
        $selectedResources = [];
        foreach ($resources->pluck('resource_type')->unique() as $resourceType) {
            $field = $fieldByType[(string) $resourceType] ?? null;
            if ($field === null) {
                continue;
            }

            $resourceId = filter_var($details[$field] ?? null, FILTER_VALIDATE_INT);
            if ($resourceId === false || $resourceId < 1) {
                throw ValidationException::withMessages([
                    'details.'.$field => 'برای برنامه‌ریزی دقیق، یک منبع فعال از همین شعبه انتخاب کنید.',
                ]);
            }

            $resource = DB::table('industry_auto_service_resources')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('resource_type', $resourceType)
                ->where('id', (int) $resourceId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $resource) {
                throw ValidationException::withMessages([
                    'details.'.$field => 'منبع انتخاب‌شده فعال یا متعلق به همین شعبه نیست.',
                ]);
            }
            if ($resource->calendar_configured_at === null) {
                throw ValidationException::withMessages([
                    'details.'.$field => 'تقویم کاری این منبع هنوز تنظیم نشده است.',
                ]);
            }

            $weekly = is_array($resource->weekly_schedule)
                ? $resource->weekly_schedule
                : (json_decode((string) $resource->weekly_schedule, true) ?: []);
            $weekday = (int) $start->dayOfWeekIso;
            $day = collect($weekly)->first(
                static fn ($entry): bool => (int) ($entry['weekday'] ?? 0) === $weekday,
            );

            if (! is_array($day) || ! ($day['is_working_day'] ?? false)) {
                throw ValidationException::withMessages([
                    'details.scheduled_at' => 'منبع انتخاب‌شده در روز موردنظر طبق تقویم هفتگی فعال نیست.',
                ]);
            }

            if (! $this->autoServiceWindowContains($day['shift_windows'] ?? [], $start, $end)) {
                throw ValidationException::withMessages([
                    'details.scheduled_at' => 'زمان سرویس باید به‌طور کامل داخل یکی از بازه‌های شیفت منبع قرار بگیرد.',
                ]);
            }

            $selectedResources[] = [
                'id' => (int) $resource->id,
                'field' => $field,
                'capacity_units' => (int) $resource->capacity_units,
            ];
        }

        // All active bookings are read under the Workspace write lock; a new
        // booking cannot race another request past this capacity count.
        $record = IndustryWorkflowCatalog::forRecordType('auto_service', 'service_order');
        $nonBlocking = ['cancelled', 'delivered'];
        $blockingStatuses = array_values(array_diff(array_keys($record['statuses']), $nonBlocking));
        $candidates = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', 'auto_service')
            ->where('record_type', 'service_order')
            ->whereIn('status', $blockingStatuses)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<', $end)
            ->where('scheduled_at', '>=', $start->subHours(24))
            ->when($excludeItemId !== null, static fn ($query) => $query->where('id', '<>', $excludeItemId))
            ->orderBy('scheduled_at')
            ->lockForUpdate()
            ->get(['id', 'scheduled_at', 'details']);

        foreach ($selectedResources as $resource) {
            $overlapping = 0;
            foreach ($candidates as $candidate) {
                $candidateDetails = is_array($candidate->details) ? $candidate->details : [];
                if ((int) ($candidateDetails[$resource['field']] ?? 0) !== $resource['id']) {
                    continue;
                }

                $candidateStart = CarbonImmutable::parse($candidate->scheduled_at);
                $candidateDuration = (int) ($candidateDetails['duration_minutes'] ?? 0);
                if ($candidateDuration < 1) {
                    continue;
                }
                $candidateEnd = $candidateStart->addMinutes($candidateDuration);
                if ($candidateStart->lt($end) && $candidateEnd->gt($start)) {
                    $overlapping++;
                }
            }

            if ($overlapping >= $resource['capacity_units']) {
                throw ValidationException::withMessages([
                    'details.'.$resource['field'] => 'ظرفیت هم‌زمان منبع انتخاب‌شده در این بازه تکمیل است.',
                ]);
            }
        }

        return true;
    }

    /**
     * @param  array<int,mixed>  $windows
     */
    private function autoServiceWindowContains(
        mixed $windows,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): bool {
        if (! is_array($windows) || $windows === []) {
            return false;
        }

        $startMinute = ((int) $start->format('H') * 60) + (int) $start->format('i');
        $endMinute = ((int) $end->format('H') * 60) + (int) $end->format('i');

        foreach ($windows as $window) {
            if (! is_array($window)) {
                continue;
            }
            $from = trim((string) ($window['start_time'] ?? ''));
            $until = trim((string) ($window['end_time'] ?? ''));
            if (preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $from) !== 1
                || preg_match('/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/D', $until) !== 1) {
                continue;
            }
            $fromMinute = ((int) substr($from, 0, 2) * 60) + (int) substr($from, 3, 2);
            $untilMinute = $until === '24:00'
                ? 1440
                : ((int) substr($until, 0, 2) * 60) + (int) substr($until, 3, 2);
            if ($startMinute >= $fromMinute && $endMinute <= $untilMinute) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int,mixed>  $windows
     * @return list<array{start_time:string,end_time:string}>
     */
    private function normalizeAutoServiceShiftWindows(
        mixed $windows,
        bool $isWorkingDay,
        int $capacityMinutes,
        string $field,
    ): array {
        if (! $isWorkingDay) {
            if (is_array($windows) && $windows !== []) {
                throw ValidationException::withMessages([
                    $field => 'برای روز تعطیل نباید بازه کاری ثبت شود.',
                ]);
            }

            return [];
        }

        if (! is_array($windows) || count($windows) < 1 || count($windows) > 4) {
            throw ValidationException::withMessages([
                $field => 'برای هر روز کاری بین یک تا چهار بازه شیفت تعریف کنید.',
            ]);
        }

        $normalized = [];
        foreach ($windows as $index => $window) {
            $from = is_array($window) ? trim((string) ($window['start_time'] ?? '')) : '';
            $until = is_array($window) ? trim((string) ($window['end_time'] ?? '')) : '';
            if (preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $from) !== 1
                || preg_match('/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/D', $until) !== 1) {
                throw ValidationException::withMessages([
                    $field.'.'.$index => 'زمان شروع یا پایان شیفت معتبر نیست.',
                ]);
            }

            $startMinute = ((int) substr($from, 0, 2) * 60) + (int) substr($from, 3, 2);
            $endMinute = $until === '24:00'
                ? 1440
                : ((int) substr($until, 0, 2) * 60) + (int) substr($until, 3, 2);
            if ($endMinute <= $startMinute) {
                throw ValidationException::withMessages([
                    $field.'.'.$index => 'پایان شیفت باید بعد از شروع آن باشد.',
                ]);
            }

            $normalized[] = [
                'start_time' => $from,
                'end_time' => $until,
                'start_minute' => $startMinute,
                'end_minute' => $endMinute,
            ];
        }

        usort($normalized, static fn (array $left, array $right): int => $left['start_minute'] <=> $right['start_minute']);
        $availableMinutes = 0;
        $previousEnd = -1;
        foreach ($normalized as $window) {
            if ($window['start_minute'] < $previousEnd) {
                throw ValidationException::withMessages([
                    $field => 'بازه‌های شیفت نباید با هم هم‌پوشانی داشته باشند.',
                ]);
            }
            $availableMinutes += $window['end_minute'] - $window['start_minute'];
            $previousEnd = $window['end_minute'];
        }

        if ($capacityMinutes < 1 || $capacityMinutes > $availableMinutes) {
            throw ValidationException::withMessages([
                $field => 'ظرفیت روزانه نباید از مجموع بازه‌های شیفت بیشتر باشد.',
            ]);
        }

        return array_map(static fn (array $window): array => [
            'start_time' => $window['start_time'],
            'end_time' => $window['end_time'],
        ], $normalized);
    }

    /**
     * Create a branch-owned workshop resource. Its calendar remains disabled
     * until seven explicit weekday entries have been saved.
     *
     * @param  array<string,mixed>  $data
     */
    public function createAutoServiceResource(
        Workspace $workspace,
        Branch $branch,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspace, $branch, $actor, $data): int {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile, $role] = $this->context(
                $workspace,
                $branch,
                $actor,
                true,
            );
            if (($profile['workflow_domain'] ?? null) !== 'auto_service') {
                throw new AuthorizationException('منابع ظرفیت فقط برای پروفایل خدمات خودرو در دسترس است.');
            }
            $this->permissions->assert($role, 'operations.manage', (int) $lockedWorkspace->getKey());

            $resourceType = (string) ($data['resource_type'] ?? '');
            if (! in_array($resourceType, ['service_bay', 'technician'], true)) {
                throw ValidationException::withMessages([
                    'resource_type' => 'نوع منبع باید باکس سرویس یا تکنسین باشد.',
                ]);
            }

            $code = strtoupper(trim((string) ($data['code'] ?? '')));
            if (preg_match('/^[A-Z0-9][A-Z0-9._-]{1,63}$/D', $code) !== 1) {
                throw ValidationException::withMessages([
                    'code' => 'کد منبع باید ۲ تا ۶۴ نویسه از حروف لاتین، عدد، نقطه، خط تیره یا زیرخط باشد.',
                ]);
            }

            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120) {
                throw ValidationException::withMessages([
                    'name' => 'نام منبع باید بین ۱ تا ۱۲۰ نویسه باشد.',
                ]);
            }

            $capacity = filter_var($data['capacity_units'] ?? 1, FILTER_VALIDATE_INT);
            if ($capacity === false || $capacity < 1 || $capacity > 20) {
                throw ValidationException::withMessages([
                    'capacity_units' => 'ظرفیت هم‌زمان منبع باید بین ۱ تا ۲۰ باشد.',
                ]);
            }

            $exists = DB::table('industry_auto_service_resources')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('resource_type', $resourceType)
                ->where('code', $code)
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages([
                    'code' => 'این کد برای همین نوع منبع در شعبه انتخاب‌شده قبلاً ثبت شده است.',
                ]);
            }

            $id = (int) DB::table('industry_auto_service_resources')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $lockedBranch->getKey(),
                'resource_type' => $resourceType,
                'code' => $code,
                'name' => $name,
                'capacity_units' => $capacity,
                'is_active' => true,
                'weekly_schedule' => json_encode([], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'calendar_configured_at' => null,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'industry.auto_service.resource.created',
                'subject_type' => 'industry_auto_service_resource',
                'subject_id' => $id,
                'metadata' => json_encode([
                    'branch_id' => (int) $lockedBranch->getKey(),
                    'resource_type' => $resourceType,
                    'code' => $code,
                    'capacity_units' => $capacity,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    /**
     * Configure seven explicit weekly operating days and preserve every future
     * booking that already depends on the selected resource.
     *
     * @param  array<string,mixed>  $data
     */
    public function configureAutoServiceResourceCalendar(
        Workspace $workspace,
        Branch $branch,
        int $resourceId,
        User $actor,
        array $data,
    ): void {
        DB::transaction(function () use ($workspace, $branch, $resourceId, $actor, $data): void {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile, $role] = $this->context(
                $workspace,
                $branch,
                $actor,
                true,
            );
            if (($profile['workflow_domain'] ?? null) !== 'auto_service') {
                throw new AuthorizationException('تقویم منابع فقط برای پروفایل خدمات خودرو در دسترس است.');
            }
            $this->permissions->assert($role, 'operations.manage', (int) $lockedWorkspace->getKey());

            $resource = DB::table('industry_auto_service_resources')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('id', $resourceId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $resource) {
                abort(404);
            }

            $days = $data['days'] ?? null;
            if (! is_array($days) || count($days) !== 7) {
                throw ValidationException::withMessages([
                    'days' => 'تقویم هفتگی باید دقیقاً هفت روز داشته باشد.',
                ]);
            }

            $normalized = [];
            foreach ($days as $index => $day) {
                if (! is_array($day)) {
                    throw ValidationException::withMessages([
                        'days.'.$index => 'ساختار روز تقویم معتبر نیست.',
                    ]);
                }

                $weekday = filter_var($day['weekday'] ?? null, FILTER_VALIDATE_INT);
                $working = filter_var($day['is_working_day'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $capacity = filter_var($day['capacity_minutes'] ?? null, FILTER_VALIDATE_INT);

                if ($weekday === false || $weekday < 1 || $weekday > 7 || isset($normalized[$weekday])) {
                    throw ValidationException::withMessages([
                        'days.'.$index.'.weekday' => 'روز هفته تکراری یا نامعتبر است.',
                    ]);
                }
                if ($working === null || $capacity === false || $capacity < 0 || $capacity > 1440
                    || ($working && $capacity < 1) || (! $working && $capacity !== 0)) {
                    throw ValidationException::withMessages([
                        'days.'.$index.'.capacity_minutes' => 'روز کاری باید ظرفیت مثبت و روز تعطیل باید ظرفیت صفر داشته باشد.',
                    ]);
                }

                $windows = $this->normalizeAutoServiceShiftWindows(
                    $day['shift_windows'] ?? [],
                    $working,
                    (int) $capacity,
                    'days.'.$index.'.shift_windows',
                );

                $normalized[$weekday] = [
                    'weekday' => $weekday,
                    'is_working_day' => $working,
                    'capacity_minutes' => $capacity,
                    'shift_windows' => $windows,
                ];
            }

            if (count($normalized) !== 7) {
                throw ValidationException::withMessages([
                    'days' => 'هر روز هفته باید دقیقاً یک‌بار در تقویم وجود داشته باشد.',
                ]);
            }
            ksort($normalized);

            $resourceField = (string) $resource->resource_type === 'service_bay'
                ? 'service_bay_resource_id'
                : 'technician_resource_id';
            $bookings = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('domain_key', 'auto_service')
                ->where('record_type', 'service_order')
                ->whereNotNull('scheduled_at')
                ->whereDate('scheduled_at', '>=', today()->toDateString())
                ->whereNotIn('status', ['cancelled', 'delivered'])
                ->orderBy('scheduled_at')
                ->get(['id', 'scheduled_at', 'details']);

            $dailyLoad = [];
            foreach ($bookings as $booking) {
                $details = is_array($booking->details) ? $booking->details : [];
                if ((int) ($details[$resourceField] ?? 0) !== $resourceId) {
                    continue;
                }

                $start = CarbonImmutable::parse($booking->scheduled_at);
                $duration = (int) ($details['duration_minutes'] ?? 0);
                if ($duration < 1) {
                    throw ValidationException::withMessages([
                        'days' => 'یکی از رزروهای آینده مدت معتبر ندارد؛ تا اصلاح رزرو، تقویم قابل تغییر نیست.',
                    ]);
                }
                $end = $start->addMinutes($duration);
                $day = $normalized[(int) $start->dayOfWeekIso] ?? null;

                if ($end->toDateString() !== $start->toDateString()
                    || ! is_array($day)
                    || ! ($day['is_working_day'] ?? false)
                    || ! $this->autoServiceWindowContains($day['shift_windows'], $start, $end)) {
                    throw ValidationException::withMessages([
                        'days' => 'تقویم جدید یکی از رزروهای آینده را خارج از ساعات کاری قرار می‌دهد؛ ابتدا سفارش را دوباره برنامه‌ریزی کنید.',
                    ]);
                }

                $dateKey = $start->toDateString();
                $dailyLoad[$dateKey] = ($dailyLoad[$dateKey] ?? 0) + $duration;
            }

            foreach ($dailyLoad as $date => $usedMinutes) {
                $weekday = (int) CarbonImmutable::parse($date)->dayOfWeekIso;
                $day = $normalized[$weekday];
                $totalCapacity = (int) $day['capacity_minutes'] * (int) $resource->capacity_units;
                if ($usedMinutes > $totalCapacity) {
                    throw ValidationException::withMessages([
                        'days' => 'ظرفیت روز '.$date.' از مجموع زمان رزروهای فعال این منبع کمتر است.',
                    ]);
                }
            }

            DB::table('industry_auto_service_resources')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('id', $resourceId)
                ->update([
                    'weekly_schedule' => json_encode(array_values($normalized), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'calendar_configured_at' => now(),
                    'updated_by' => $actor->getKey(),
                    'updated_at' => now(),
                ]);

            DB::table('audit_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'industry.auto_service.resource.calendar_updated',
                'subject_type' => 'industry_auto_service_resource',
                'subject_id' => $resourceId,
                'metadata' => json_encode([
                    'branch_id' => (int) $lockedBranch->getKey(),
                    'weekly_schedule' => array_values($normalized),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }

    /**
     * Prevents double-booking of shared time-bound resources.
     *
     * Workspace writes lock the parent Workspace row in context(), so two
     * concurrent bookings in one Workspace cannot both pass this check.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertScheduleAvailability(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        string $domain,
        string $recordType,
        array $details,
        ?int $excludeItemId = null,
    ): void {
        $resourceFields = match ([$domain, $recordType]) {
            ['sports_facility', 'facility_booking'] => ['facility_name', 'instructor_name'],
            ['medical_practice', 'appointment'] => ['practitioner'],
            ['beauty_clinic', 'appointment'] => ['room_name', 'specialist_name'],
            ['hair_salon', 'appointment'] => ['staff_name', 'staff_schedule_reference'],
            ['auto_service', 'service_order'] => [
                'service_bay_resource_id', 'technician_resource_id',
                'service_bay_name', 'technician',
            ],
            ['car_wash', 'service_order'] => ['bay_name', 'wash_staff_reference'],
            default => [],
        };

        $scheduledAt = $details['scheduled_at'] ?? null;
        $hasScheduledAt = is_string($scheduledAt) && trim($scheduledAt) !== '';
        $rawDuration = $details['duration_minutes'] ?? null;
        $hasDuration = is_numeric($rawDuration) && (int) $rawDuration > 0;
        $isAutoServiceOrder = $domain === 'auto_service' && $recordType === 'service_order';
        $isCarWashServiceOrder = $domain === 'car_wash' && $recordType === 'service_order';
        $requiresScheduledResources = $isAutoServiceOrder || $isCarWashServiceOrder;

        if ($requiresScheduledResources && $hasScheduledAt !== $hasDuration) {
            $slotLabel = $isAutoServiceOrder ? 'سرویس' : 'شست‌وشو';

            throw ValidationException::withMessages([
                'details.scheduled_at' => "برای برنامه‌ریزی {$slotLabel}، زمان و مدت باید با هم ثبت شوند.",
                'details.duration_minutes' => "برای برنامه‌ریزی {$slotLabel}، زمان و مدت باید با هم ثبت شوند.",
            ]);
        }

        $durationMinutes = (int) ($rawDuration ?? 0);

        if (
            $isAutoServiceOrder
            && $hasScheduledAt
            && $durationMinutes > 0
            && $this->assertAutoServiceResourceAvailability(
                $tenant,
                $workspace,
                $branch,
                $details,
                (string) $scheduledAt,
                $durationMinutes,
                $excludeItemId,
            )
        ) {
            return;
        }

        if ($requiresScheduledResources && $hasScheduledAt && $hasDuration) {
            $hasAssignedResource = collect($resourceFields)
                ->contains(static fn (string $field): bool => trim((string) ($details[$field] ?? '')) !== '');

            if (! $hasAssignedResource) {
                $resourceErrorField = $isAutoServiceOrder
                    ? 'details.service_bay_name'
                    : 'details.bay_name';
                $resourceLabel = $isAutoServiceOrder
                    ? 'باکس یا تکنسین مسئول'
                    : 'جایگاه یا مرجع مسئول شست‌وشو';

                throw ValidationException::withMessages([
                    $resourceErrorField => "برای رزرو زمان، {$resourceLabel} را مشخص کنید.",
                ]);
            }
        }

        if ($resourceFields === [] || ! $hasScheduledAt || $durationMinutes < 1) {
            return;
        }

        $start = CarbonImmutable::parse($scheduledAt);
        $end = $start->addMinutes($durationMinutes);
        $record = IndustryWorkflowCatalog::forRecordType($domain, $recordType);
        $nonBlockingStatuses = [
            'cancelled',
            'completed',
            'no_show',
            'rejected',
            'withdrawn',
            'closed',
            'expired',
            'returned',
            'sold_out',
            'settled',
            'delivered',
        ];
        $blockingStatuses = array_values(array_diff(
            array_keys($record['statuses']),
            $nonBlockingStatuses,
        ));

        $candidates = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', $domain)
            ->where('record_type', $recordType)
            ->whereIn('status', $blockingStatuses)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<', $end)
            ->where('scheduled_at', '>=', $start->subHours(24))
            ->when(
                $excludeItemId !== null,
                static fn ($query) => $query->where('id', '<>', $excludeItemId),
            )
            ->lockForUpdate()
            ->get();

        foreach ($candidates as $candidate) {
            $candidateDetails = $candidate->details ?? [];
            $sharesResource = false;

            foreach ($resourceFields as $field) {
                $requestedResource = trim((string) ($details[$field] ?? ''));
                $existingResource = trim((string) ($candidateDetails[$field] ?? ''));

                if (
                    $requestedResource !== ''
                    && $existingResource !== ''
                    && Str::lower($requestedResource) === Str::lower($existingResource)
                ) {
                    $sharesResource = true;

                    break;
                }
            }

            if (! $sharesResource || $candidate->scheduled_at === null) {
                continue;
            }

            $candidateStart = CarbonImmutable::instance($candidate->scheduled_at);
            $candidateDuration = max(1, (int) ($candidateDetails['duration_minutes'] ?? 60));
            $candidateEnd = $candidateStart->addMinutes($candidateDuration);

            if ($candidateStart->lt($end) && $start->lt($candidateEnd)) {
                throw ValidationException::withMessages([
                    'details.scheduled_at' => 'این منبع یا ارائه‌دهنده خدمت در بازه انتخاب‌شده رزرو دیگری دارد.',
                ]);
            }
        }
    }

    /**
     * Validates references between records that form one occupational workflow.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertLinkedRecordReferences(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        User $actor,
        string $domain,
        string $recordType,
        array $details,
        ?int $excludeItemId = null,
        bool $allowInactiveReferences = false,
    ): ?int {
        $linkedSalesOrderId = null;

        if ($domain === 'auto_service' && $recordType === 'labor_entry') {
            $this->assertAutoServiceLaborEntryReferences(
                $tenant,
                $workspace,
                $branch,
                $details,
                $allowInactiveReferences,
            );
        }

        if ($domain === 'auto_service' && $recordType === 'part_request') {
            $serviceOrderReference = Str::upper(trim((string) ($details['service_order_reference'] ?? '')));
            $partReference = Str::lower(trim((string) ($details['part_reference'] ?? '')));
            $serviceOrder = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'auto_service')
                ->where('record_type', 'service_order')
                ->whereRaw('UPPER(reference) = ?', [$serviceOrderReference])
                ->lockForUpdate()
                ->first(['id', 'reference', 'status']);

            $allowedOrderStatuses = $allowInactiveReferences
                ? ['approved', 'in_service', 'quality_check', 'ready', 'delivered', 'cancelled']
                : ['approved', 'in_service', 'quality_check'];

            if (! $serviceOrder || ! in_array($serviceOrder->status, $allowedOrderStatuses, true)) {
                throw ValidationException::withMessages([
                    'details.service_order_reference' => 'درخواست قطعه فقط به سفارش سرویس تأییدشده و فعال همین شعبه متصل می‌شود.',
                ]);
            }

            $duplicatePartReference = $partReference !== '' && IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'auto_service')
                ->where('record_type', 'part_request')
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->get(['details'])
                ->contains(static fn (IndustryWorkflowItem $existing): bool => Str::upper(trim((string) ($existing->details['service_order_reference'] ?? '')))
                        === $serviceOrderReference
                    && Str::lower(trim((string) ($existing->details['part_reference'] ?? '')))
                        === $partReference
                );

            if ($duplicatePartReference) {
                throw ValidationException::withMessages([
                    'details.part_reference' => 'شناسه ردیف قطعه برای این سفارش سرویس قبلاً ثبت شده است.',
                ]);
            }
        }

        if ($domain === 'insurance_agency' && $recordType === 'policy_record') {
            $policyReference = trim((string) ($details['policy_reference'] ?? ''));

            // References are identifiers, not display text: compare them
            // case-insensitively so legacy mixed-case records cannot bypass
            // the branch-level uniqueness rule.
            $duplicatePolicy = $policyReference !== '' && IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'insurance_agency')
                ->where('record_type', 'policy_record')
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->get(['id', 'details'])
                ->contains(static fn (IndustryWorkflowItem $existing): bool => Str::lower(trim((string) ($existing->details['policy_reference'] ?? '')))
                    === Str::lower($policyReference)
                );

            if ($duplicatePolicy) {
                throw ValidationException::withMessages([
                    'details.policy_reference' => 'شناسه بیمه‌نامه در این شعبه قبلاً ثبت شده است.',
                ]);
            }
        }

        if ($domain === 'insurance_agency' && $recordType === 'claim_case') {
            $claimReference = trim((string) ($details['claim_reference'] ?? ''));
            $duplicateClaim = $claimReference !== '' && IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'insurance_agency')
                ->where('record_type', 'claim_case')
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->get(['id', 'details'])
                ->contains(static fn (IndustryWorkflowItem $existing): bool => Str::lower(trim((string) ($existing->details['claim_reference'] ?? '')))
                    === Str::lower($claimReference)
                );

            if ($duplicateClaim) {
                throw ValidationException::withMessages([
                    'details.claim_reference' => 'شناسه پرونده خسارت در این شعبه قبلاً ثبت شده است.',
                ]);
            }

            $policyReference = trim((string) ($details['policy_reference'] ?? ''));
            $normalizedPolicyReference = Str::lower($policyReference);
            $policy = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'insurance_agency')
                ->where('record_type', 'policy_record')
                ->lockForUpdate()
                ->get(['id', 'details', 'status'])
                ->first(static fn (IndustryWorkflowItem $candidate): bool => Str::lower(trim((string) ($candidate->details['policy_reference'] ?? '')))
                    === $normalizedPolicyReference
                );

            if (! $policy) {
                throw ValidationException::withMessages([
                    'details.policy_reference' => 'پرونده خسارت باید به بیمه‌نامه ثبت‌شده در همین شعبه متصل باشد.',
                ]);
            }

            if (! $allowInactiveReferences && ! in_array($policy->status, ['active', 'renewed'], true)) {
                throw ValidationException::withMessages([
                    'details.policy_reference' => 'پرونده خسارت جدید فقط به بیمه‌نامه صادرشده و فعال متصل می‌شود.',
                ]);
            }

            $policyDetails = $policy->details ?? [];
            $reportedOn = CarbonImmutable::parse((string) ($details['reported_on'] ?? ''))->startOfDay();
            $effectiveDate = isset($policyDetails['effective_date'])
                ? CarbonImmutable::parse((string) $policyDetails['effective_date'])->startOfDay()
                : null;
            $expiresOn = isset($policyDetails['expires_on'])
                ? CarbonImmutable::parse((string) $policyDetails['expires_on'])->startOfDay()
                : null;

            if (
                ($effectiveDate !== null && $reportedOn->lt($effectiveDate))
                || ($expiresOn !== null && $reportedOn->gt($expiresOn))
            ) {
                throw ValidationException::withMessages([
                    'details.reported_on' => 'تاریخ گزارش خسارت خارج از بازه اعتبار بیمه‌نامه ثبت‌شده است.',
                ]);
            }
        }

        if ($domain === 'food_retail' && in_array($recordType, ['food_lot', 'food_batch'], true)) {
            $referenceField = $recordType === 'food_lot' ? 'lot_reference' : 'batch_reference';
            $reference = trim((string) ($details[$referenceField] ?? ''));

            $duplicateReference = $reference !== '' && IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'food_retail')
                ->where('record_type', $recordType)
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->get(['id', 'details'])
                ->contains(static function (IndustryWorkflowItem $existing) use ($referenceField, $reference): bool {
                    return Str::lower(trim((string) ($existing->details[$referenceField] ?? '')))
                        === Str::lower($reference);
                });

            if ($duplicateReference) {
                throw ValidationException::withMessages([
                    'details.'.$referenceField => $recordType === 'food_lot'
                        ? 'شناسه محموله در این شعبه قبلاً ثبت شده است.'
                        : 'شناسه بچ تولید در این شعبه قبلاً ثبت شده است.',
                ]);
            }
        }

        if ($domain === 'sports_facility' && $recordType === 'attendance_entry') {
            $bookingReference = trim((string) ($details['booking_reference'] ?? ''));
            $memberReference = trim((string) ($details['member_reference'] ?? ''));
            $attendanceDate = CarbonImmutable::parse((string) ($details['attendance_date'] ?? ''))->startOfDay();

            $booking = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'facility_booking')
                ->lockForUpdate()
                ->get(['id', 'status', 'scheduled_at', 'details'])
                ->first(static fn (IndustryWorkflowItem $candidate): bool => Str::lower(trim((string) ($candidate->details['booking_reference'] ?? '')))
                    === Str::lower($bookingReference)
                );

            if (! $booking) {
                throw ValidationException::withMessages([
                    'details.booking_reference' => 'ثبت حضور باید به یک رزرو واقعی در همین شعبه متصل باشد.',
                ]);
            }

            if ($booking->status !== 'checked_in') {
                throw ValidationException::withMessages([
                    'details.booking_reference' => 'ثبت حضور فقط پس از ورود رزرو به وضعیت «حضور ثبت شد» و پیش از پایان جلسه مجاز است.',
                ]);
            }

            if (
                ! $booking->scheduled_at
                || CarbonImmutable::parse((string) $booking->scheduled_at)->toDateString()
                    !== $attendanceDate->toDateString()
            ) {
                throw ValidationException::withMessages([
                    'details.attendance_date' => 'تاریخ حضور باید با تاریخ رزرو ثبت‌شده در همان شعبه مطابقت داشته باشد.',
                ]);
            }

            $membershipReferenceExpression = match (DB::connection()->getDriverName()) {
                'mysql' => "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(industry_workflow_items.details, '$.member_reference'))))",
                'sqlite' => "LOWER(TRIM(json_extract(industry_workflow_items.details, '$.member_reference')))",
                default => null,
            };

            $membershipQuery = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'membership')
                ->orderBy('id')
                ->lockForUpdate();

            if ($membershipReferenceExpression !== null) {
                $membershipQuery->whereRaw($membershipReferenceExpression.' = ?', [Str::lower($memberReference)]);
            }

            $matchingMemberships = $membershipQuery
                ->get(['id', 'status', 'details'])
                ->filter(static fn (IndustryWorkflowItem $candidate): bool => Str::lower(trim((string) ($candidate->details['member_reference'] ?? '')))
                    === Str::lower($memberReference)
                )
                ->values();

            $eligibleMemberships = $matchingMemberships
                ->filter(static fn (IndustryWorkflowItem $candidate): bool => in_array($candidate->status, ['active', 'expired'], true))
                ->values();

            if ($eligibleMemberships->isEmpty()) {
                throw ValidationException::withMessages([
                    'details.member_reference' => 'شناسه عضویت باید به عضویت معتبر ثبت‌شده در همین شعبه اشاره کند.',
                ]);
            }

            $dateMatchingMemberships = $eligibleMemberships
                ->filter(static function (IndustryWorkflowItem $candidate) use ($attendanceDate): bool {
                    $membershipDetails = is_array($candidate->details) ? $candidate->details : [];

                    if (! isset($membershipDetails['start_date'], $membershipDetails['end_date'])) {
                        return false;
                    }

                    try {
                        $startsOn = CarbonImmutable::parse((string) $membershipDetails['start_date'])->startOfDay();
                        $endsOn = CarbonImmutable::parse((string) $membershipDetails['end_date'])->startOfDay();
                    } catch (\Throwable) {
                        return false;
                    }

                    return ! $attendanceDate->lt($startsOn) && ! $attendanceDate->gt($endsOn);
                })
                ->values();

            if ($dateMatchingMemberships->isEmpty()) {
                throw ValidationException::withMessages([
                    'details.attendance_date' => 'تاریخ حضور خارج از بازه اعتبار عضویت ثبت‌شده است.',
                ]);
            }

            if ($dateMatchingMemberships->count() !== 1) {
                throw ValidationException::withMessages([
                    'details.member_reference' => 'برای این شناسه، چند عضویت معتبر هم‌زمان وجود دارد؛ ابتدا سوابق عضویت را اصلاح کنید.',
                ]);
            }

            $duplicateAttendance = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'attendance_entry')
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->get(['id', 'details'])
                ->contains(static function (IndustryWorkflowItem $existing) use (
                    $bookingReference,
                    $memberReference,
                ): bool {
                    return Str::lower(trim((string) ($existing->details['booking_reference'] ?? '')))
                            === Str::lower($bookingReference)
                        && Str::lower(trim((string) ($existing->details['member_reference'] ?? '')))
                            === Str::lower($memberReference);
                });

            if ($duplicateAttendance) {
                throw ValidationException::withMessages([
                    'details.member_reference' => 'برای این عضو و رزرو، ثبت حضور دیگری در همین شعبه وجود دارد.',
                ]);
            }
            $bookingCapacity = isset($booking->details['capacity'])
                ? (int) $booking->details['capacity']
                : null;
            if ($bookingCapacity !== null) {
                $existingAttendanceCount = IndustryWorkflowItem::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->getKey())
                    ->where('domain_key', 'sports_facility')
                    ->where('record_type', 'attendance_entry')
                    ->lockForUpdate()
                    ->get(['details'])
                    ->filter(static fn (IndustryWorkflowItem $entry): bool => Str::lower(trim((string) ($entry->details['booking_reference'] ?? '')))
                        === Str::lower($bookingReference)
                    )
                    ->count();

                if ($existingAttendanceCount >= $bookingCapacity) {
                    throw ValidationException::withMessages([
                        'details.booking_reference' => 'ظرفیت رزرو تکمیل شده است و ثبت حضور عضو دیگری مجاز نیست.',
                    ]);
                }
            }

        }

        if ($domain === 'distribution' && $recordType === 'delivery_stop') {
            $this->assertStoreOrderReadPermission($tenant, $workspace, $actor);
            $runReference = trim((string) ($details['run_reference'] ?? ''));
            $run = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_run')
                ->where('reference', $runReference)
                ->lockForUpdate()
                ->first();

            if (! $run || ! in_array($run->status, ['draft', 'planned'], true)) {
                throw ValidationException::withMessages([
                    'details.run_reference' => 'توقف تحویل فقط پیش از اعزام و در سری ارسال همین شعبه ثبت می‌شود.',
                ]);
            }

            $sequence = (int) ($details['stop_sequence'] ?? 0);
            $stopCount = (int) ($run->details['stop_count'] ?? 0);

            if ($sequence < 1 || $sequence > $stopCount) {
                throw ValidationException::withMessages([
                    'details.stop_sequence' => 'ترتیب توقف باید در محدوده تعداد توقف‌های سری ارسال باشد.',
                ]);
            }

            $linkedSalesOrderId = $this->resolvePostedDistributionSalesOrderId(
                $tenant,
                $workspace,
                $branch,
                $details,
            );
            $this->assertDistributionOrderInRunManifest(
                $run,
                (string) ($details['order_reference'] ?? ''),
            );

            $orderReference = Str::upper(trim((string) ($details['order_reference'] ?? '')));
            $duplicateOrderReference = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_stop')
                ->where('details->run_reference', $runReference)
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->get(['details'])
                ->contains(static fn (IndustryWorkflowItem $existingStop): bool => Str::upper(trim((string) ($existingStop->details['order_reference'] ?? ''))) === $orderReference
                );

            if ($duplicateOrderReference) {
                throw ValidationException::withMessages([
                    'details.order_reference' => 'برای این سفارش در همین سری ارسال توقف دیگری ثبت شده است.',
                ]);
            }

            $duplicateSequence = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_stop')
                ->where('details->run_reference', $runReference)
                ->where('details->stop_sequence', $sequence)
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->exists();

            if ($duplicateSequence) {
                throw ValidationException::withMessages([
                    'details.stop_sequence' => 'برای این ترتیب توقف در سری ارسال، پرونده دیگری ثبت شده است.',
                ]);
            }
        }

        if ($domain === 'sports_facility' && $recordType === 'membership') {
            $memberReference = trim((string) ($details['member_reference'] ?? ''));

            $duplicateMemberReference = $memberReference !== '' && IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'membership')
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->get(['details'])
                ->contains(static fn (IndustryWorkflowItem $existing): bool => Str::lower(trim((string) ($existing->details['member_reference'] ?? '')))
                    === Str::lower($memberReference)
                );

            if ($duplicateMemberReference) {
                throw ValidationException::withMessages([
                    'details.member_reference' => 'شناسه عضویت در این شعبه قبلاً ثبت شده است.',
                ]);
            }
        }

        if ($domain === 'sports_facility' && $recordType === 'facility_booking') {
            $bookingReference = trim((string) ($details['booking_reference'] ?? ''));

            $duplicateBookingReference = $bookingReference !== '' && IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'facility_booking')
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->get(['details'])
                ->contains(static fn (IndustryWorkflowItem $existing): bool => Str::lower(trim((string) ($existing->details['booking_reference'] ?? '')))
                    === Str::lower($bookingReference)
                );

            if ($duplicateBookingReference) {
                throw ValidationException::withMessages([
                    'details.booking_reference' => 'مرجع رزرو ورزشی در این شعبه قبلاً ثبت شده است.',
                ]);
            }
        }

        return $linkedSalesOrderId;
    }

    /**
     * Split the optional manifest using comma, semicolon or newline separators.
     *
     * @return array<int, string>
     */
    private function distributionOrderManifest(IndustryWorkflowItem $run): array
    {
        $raw = $run->details['order_references'] ?? null;
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $references = preg_split('/[\r\n,;]+/u', $raw) ?: [];
        $normalized = [];
        foreach ($references as $reference) {
            $reference = Str::upper(trim($reference));
            if ($reference !== '') {
                $normalized[] = $reference;
            }
        }

        if ($normalized === [] || count($normalized) > 500) {
            throw ValidationException::withMessages([
                'details.order_references' => 'فهرست سفارش‌های سری ارسال معتبر نیست.',
            ]);
        }

        if (count(array_unique($normalized)) !== count($normalized)) {
            throw ValidationException::withMessages([
                'details.order_references' => 'شماره هر سفارش فقط یک‌بار در فهرست سری ارسال قابل ثبت است.',
            ]);
        }

        return $normalized;
    }

    private function assertDistributionOrderInRunManifest(
        IndustryWorkflowItem $run,
        string $orderReference,
    ): void {
        $manifest = $this->distributionOrderManifest($run);
        if ($manifest === []) {
            return;
        }

        if (! in_array(Str::upper(trim($orderReference)), $manifest, true)) {
            throw ValidationException::withMessages([
                'details.order_reference' => 'شماره سفارش توقف در فهرست سفارش‌های همین سری ارسال ثبت نشده است.',
            ]);
        }
    }

    /**
     * Before dispatch, reconcile the declared manifest with all registered stops
     * and backfill scoped order identities for legacy stops created before the FK.
     *
     * @param  Collection<int, IndustryWorkflowItem>  $stops
     */
    private function assertDistributionRunOrderManifest(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $run,
        $stops,
    ): void {
        $stopReferences = [];

        foreach ($stops as $stop) {
            $currentOrderId = $this->resolvePostedDistributionSalesOrderId(
                $tenant,
                $workspace,
                $branch,
                $stop->details ?? [],
            );

            if ($stop->linked_sales_order_id !== null
                && (int) $stop->linked_sales_order_id !== $currentOrderId) {
                throw ValidationException::withMessages([
                    'status' => 'ارتباط یکی از توقف‌ها با سفارش فروش با شماره ثبت‌شده تطبیق ندارد.',
                ]);
            }

            if ($stop->linked_sales_order_id === null) {
                DB::table('industry_workflow_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->getKey())
                    ->where('id', $stop->getKey())
                    ->whereNull('linked_sales_order_id')
                    ->update([
                        'linked_sales_order_id' => $currentOrderId,
                        'updated_at' => now(),
                    ]);
            }

            $stopReferences[] = Str::upper(trim((string) ($stop->details['order_reference'] ?? '')));
        }

        $manifest = $this->distributionOrderManifest($run);
        if ($manifest === []) {
            return;
        }

        sort($manifest, SORT_STRING);
        sort($stopReferences, SORT_STRING);

        if (count($manifest) !== count($stopReferences) || $manifest !== $stopReferences) {
            throw ValidationException::withMessages([
                'status' => 'فهرست سفارش‌های سری ارسال باید دقیقاً با سفارش‌های ثبت‌شده در توقف‌ها تطبیق داشته باشد.',
            ]);
        }
    }

    /**
     * Delivered and returned quantities use the same operational unit. A return
     * cannot exceed the amount recorded as delivered; order-line fulfilment is
     * not inferred because a delivery stop does not yet carry product/unit lines.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertDistributionStopQuantities(
        string $domain,
        string $recordType,
        array $details,
    ): void {
        if ($domain !== 'distribution' || $recordType !== 'delivery_stop') {
            return;
        }

        $delivered = $details['quantity_delivered'] ?? null;
        $returned = $details['quantity_returned'] ?? null;

        if ($returned !== null && Decimal::compare((string) $returned, '0') > 0 && $delivered === null) {
            throw ValidationException::withMessages([
                'details.quantity_delivered' => 'ثبت مقدار برگشتی بدون مقدار تحویل‌شده مجاز نیست.',
            ]);
        }

        if (
            $returned !== null
            && $delivered !== null
            && Decimal::compare((string) $returned, (string) $delivered) > 0
        ) {
            throw ValidationException::withMessages([
                'details.quantity_returned' => 'مقدار برگشتی نمی‌تواند از مقدار تحویل‌شده بیشتر باشد.',
            ]);
        }
    }

    private function canViewStoreOrderRecords(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
    ): bool {
        try {
            $this->assertStoreOrderReadPermission($tenant, $workspace, $actor);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    private function assertOperationsReadPermission(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
    ): void {
        $membership = $this->membership($tenant, $workspace, $actor);
        $this->permissions->assert(
            (string) $membership->role,
            'operations.view',
            (int) $workspace->getKey(),
        );
    }

    /**
     * Resolve an optional specialist SKU to a canonical Workspace Store
     * product. This creates only a scoped reference; it does not post stock,
     * reserve inventory, purchase, sell or create financial movements.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertAutoServicePartRequestStoreFieldsAccess(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        string $domain,
        string $recordType,
        array $submittedDetails,
    ): void {
        if ($domain !== 'auto_service' || $recordType !== 'part_request') {
            return;
        }

        $storeFields = ['store_sku', 'store_warehouse_id', 'store_lot_number', 'store_serial_numbers'];
        if (array_intersect($storeFields, array_keys($submittedDetails)) !== []) {
            $this->assertOperationsReadPermission($tenant, $workspace, $actor);
        }
    }

    /**
     * Reserve, consume or release canonical Operations inventory for an
     * Auto Service part request. All actions run inside the parent workflow
     * transaction and use their own idempotency keys.
     */
    private function syncAutoServicePartRequestReservation(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        User $actor,
        string $fromStatus,
        string $toStatus,
        string $idempotencyKey,
    ): ?int {
        $reservationId = $item->linked_stock_reservation_id === null
            ? null
            : (int) $item->linked_stock_reservation_id;

        if ($toStatus === 'reserved') {
            if ($reservationId !== null) {
                throw ValidationException::withMessages([
                    'status' => 'برای این درخواست قطعه قبلاً رزرو موجودی ثبت شده است.',
                ]);
            }

            $details = is_array($item->details) ? $item->details : [];
            $productId = $item->linked_product_id === null ? 0 : (int) $item->linked_product_id;
            if ($productId < 1) {
                throw ValidationException::withMessages([
                    'details.store_sku' => 'برای رزرو قطعه ابتدا SKU معتبر کالا را از Store انتخاب کنید.',
                ]);
            }

            $warehouseId = (int) ($details['store_warehouse_id'] ?? 0);
            if ($warehouseId < 1) {
                throw ValidationException::withMessages([
                    'details.store_warehouse_id' => 'برای رزرو قطعه، انبار فعال همین شعبه را انتخاب کنید.',
                ]);
            }

            $warehouseExists = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('id', $warehouseId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->exists();

            if (! $warehouseExists) {
                throw ValidationException::withMessages([
                    'details.store_warehouse_id' => 'انبار انتخاب‌شده فعال نیست یا به همین شعبه تعلق ندارد.',
                ]);
            }

            $rawSerialNumbers = $details['store_serial_numbers'] ?? '';
            if (is_array($rawSerialNumbers)) {
                $serialNumbers = array_values(array_filter(array_map(
                    static fn ($serial): string => is_scalar($serial) ? trim((string) $serial) : '',
                    $rawSerialNumbers,
                )));
            } else {
                $serialNumbers = preg_split('/[\r\n,;]+/', (string) $rawSerialNumbers, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $serialNumbers = array_values(array_filter(array_map('trim', $serialNumbers)));
            }

            $lotNumber = trim((string) ($details['store_lot_number'] ?? ''));

            try {
                $reservations = app(SharedOperationsService::class)->reserveManualInventory(
                    (int) $workspace->getKey(),
                    $actor,
                    [
                        'idempotency_key' => hash(
                            'sha256',
                            'industry-workflow.auto-service.part-request.reserve:'.$idempotencyKey,
                        ),
                        'warehouse_id' => $warehouseId,
                        'reference' => (string) $item->reference,
                        'reason' => 'رزرو قطعات برای درخواست '.$item->reference,
                        'items' => [[
                            'product_id' => $productId,
                            'quantity' => (string) ($details['requested_quantity'] ?? '0'),
                            'lot_number' => $lotNumber !== '' ? $lotNumber : null,
                            'serial_numbers' => $serialNumbers,
                        ]],
                    ],
                );
            } catch (ValidationException $exception) {
                $mappedErrors = [];
                foreach ($exception->errors() as $key => $messages) {
                    $target = match (true) {
                        str_contains($key, 'warehouse') => 'details.store_warehouse_id',
                        str_contains($key, 'serial') => 'details.store_serial_numbers',
                        str_contains($key, 'lot') => 'details.store_lot_number',
                        str_contains($key, 'product') => 'details.store_sku',
                        str_contains($key, 'quantity'), str_contains($key, 'stock'), str_contains($key, 'items') => 'details.requested_quantity',
                        default => $key,
                    };
                    $mappedErrors[$target] = array_merge($mappedErrors[$target] ?? [], $messages);
                }

                throw ValidationException::withMessages($mappedErrors !== [] ? $mappedErrors : $exception->errors());
            }

            $createdReservationId = isset($reservations[0]['id']) ? (int) $reservations[0]['id'] : 0;
            if ($createdReservationId < 1) {
                throw ValidationException::withMessages([
                    'details.store_sku' => 'رزرو موجودی برای قطعه ایجاد نشد؛ دوباره وضعیت درخواست را بررسی کنید.',
                ]);
            }

            return $createdReservationId;
        }

        if ($toStatus === 'consumed' && $fromStatus === 'reserved') {
            if ($reservationId === null) {
                throw ValidationException::withMessages([
                    'status' => 'رزرو موجودی این درخواست قطعه پیدا نشد.',
                ]);
            }

            app(SharedOperationsService::class)->consumeManualInventoryReservation(
                (int) $workspace->getKey(),
                $reservationId,
                $actor,
                hash('sha256', 'industry-workflow.auto-service.part-request.consume:'.$idempotencyKey),
            );

            return $reservationId;
        }

        if ($toStatus === 'cancelled' && $fromStatus === 'reserved') {
            if ($reservationId === null) {
                throw ValidationException::withMessages([
                    'status' => 'رزرو موجودی این درخواست قطعه پیدا نشد.',
                ]);
            }

            app(SharedOperationsService::class)->releaseManualInventoryReservation(
                (int) $workspace->getKey(),
                $reservationId,
                $actor,
                hash('sha256', 'industry-workflow.auto-service.part-request.release:'.$idempotencyKey),
            );

            return $reservationId;
        }

        return $reservationId;
    }

    /**
     * Validate technician time against its parent Service Order and bounded time window.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertAutoServiceLaborEntryReferences(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        array $details,
        bool $allowInactiveReferences,
    ): void {
        $serviceOrderReference = Str::upper(trim((string) ($details['service_order_reference'] ?? '')));
        $serviceOrder = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', 'auto_service')
            ->where('record_type', 'service_order')
            ->whereRaw('UPPER(reference) = ?', [$serviceOrderReference])
            ->lockForUpdate()
            ->first(['id', 'reference', 'status']);

        $allowedStatuses = $allowInactiveReferences
            ? ['in_service', 'quality_check', 'ready', 'delivered']
            : ['in_service', 'quality_check'];

        if (! $serviceOrder || ! in_array($serviceOrder->status, $allowedStatuses, true)) {
            throw ValidationException::withMessages([
                'details.service_order_reference' => 'ثبت زمان کار باید به سفارش سرویس فعال همین شعبه متصل باشد.',
            ]);
        }

        $technician = trim((string) ($details['technician'] ?? ''));
        if ($technician === '') {
            throw ValidationException::withMessages([
                'details.technician' => 'تعیین تکنسین برای ثبت زمان کار الزامی است.',
            ]);
        }

        try {
            $startedAt = CarbonImmutable::parse((string) ($details['started_at'] ?? ''));
            $endedAt = CarbonImmutable::parse((string) ($details['ended_at'] ?? ''));
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'details.started_at' => 'زمان شروع و پایان کار باید معتبر باشد.',
                'details.ended_at' => 'زمان شروع و پایان کار باید معتبر باشد.',
            ]);
        }

        $elapsedSeconds = $endedAt->getTimestamp() - $startedAt->getTimestamp();
        $breakMinutes = (int) ($details['break_minutes'] ?? 0);

        if (
            $elapsedSeconds < 60
            || $elapsedSeconds > 86400
            || ($elapsedSeconds % 60) !== 0
            || $endedAt->greaterThan(now())
            || $breakMinutes < 0
            || ($breakMinutes * 60) >= $elapsedSeconds
        ) {
            throw ValidationException::withMessages([
                'details.ended_at' => 'بازه ثبت‌شده باید مثبت، حداکثر ۲۴ ساعت، پایان‌یافته و با دقت یک دقیقه باشد؛ وقفه نیز باید از مدت کار کمتر باشد.',
                'details.break_minutes' => 'مدت وقفه باید نامنفی و کمتر از بازه ثبت‌شده باشد.',
            ]);
        }
    }

    /**
     * Prevents simultaneous overlapping submitted/approved entries for one technician.
     */
    private function assertAutoServiceLaborEntryNoOverlap(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
    ): void {
        $details = is_array($item->details) ? $item->details : [];
        $technician = Str::lower(trim((string) ($details['technician'] ?? '')));
        $startedAt = CarbonImmutable::parse((string) ($details['started_at'] ?? ''));
        $endedAt = CarbonImmutable::parse((string) ($details['ended_at'] ?? ''));

        $existingEntries = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', 'auto_service')
            ->where('record_type', 'labor_entry')
            ->whereIn('status', ['submitted', 'approved'])
            ->where('id', '<>', $item->getKey())
            ->lockForUpdate()
            ->get(['id', 'details']);

        foreach ($existingEntries as $existing) {
            $existingDetails = is_array($existing->details) ? $existing->details : [];
            if (Str::lower(trim((string) ($existingDetails['technician'] ?? ''))) !== $technician) {
                continue;
            }

            try {
                $existingStart = CarbonImmutable::parse((string) ($existingDetails['started_at'] ?? ''));
                $existingEnd = CarbonImmutable::parse((string) ($existingDetails['ended_at'] ?? ''));
            } catch (\Throwable) {
                continue;
            }

            if ($startedAt->lt($existingEnd) && $existingStart->lt($endedAt)) {
                throw ValidationException::withMessages([
                    'details.started_at' => 'زمان ثبت‌شده با کار تأییدشده یا در انتظار تأیید همین تکنسین هم‌پوشانی دارد.',
                ]);
            }
        }
    }

    private function resolveLinkedStoreProductId(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        string $domain,
        string $recordType,
        array $details,
        ?int $existingLinkedProductId = null,
        ?array $existingDetails = null,
        ?array $submittedDetails = null,
    ): ?int {
        $skuField = match (true) {
            $domain === 'food_retail' && in_array($recordType, ['food_lot', 'food_batch'], true) => 'store_sku',
            $domain === 'auto_service' && $recordType === 'part_request' => 'store_sku',
            $domain === 'recycling' && $recordType === 'material_lot' => 'store_sku',
            $domain === 'bakery_grains' && $recordType === 'production_batch' => 'store_sku',
            $domain === 'wood_mdf' && $recordType === 'production_job' => 'store_sku',
            $domain === 'after_sales' && $recordType === 'support_case' => 'store_sku',
            default => null,
        };

        if ($skuField === null) {
            return null;
        }

        $skuWasSubmitted = array_key_exists($skuField, $submittedDetails ?? $details);
        $sku = trim((string) ($details[$skuField] ?? ''));
        $storeLotNumber = (
            ($domain === 'recycling' && $recordType === 'material_lot')
            || ($domain === 'auto_service' && $recordType === 'part_request')
        )
            ? trim((string) ($details['store_lot_number'] ?? ''))
            : '';
        $previousStoreLotNumber = trim((string) ($existingDetails['store_lot_number'] ?? ''));
        $bakeryProductionLot = $domain === 'bakery_grains' && $recordType === 'production_batch'
            ? trim((string) ($details['production_lot'] ?? ''))
            : '';

        if ($existingDetails !== null && $storeLotNumber !== $previousStoreLotNumber) {
            $this->assertOperationsReadPermission($tenant, $workspace, $actor);
        }

        if ($existingLinkedProductId !== null) {
            $existingProduct = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $existingLinkedProductId)
                ->where('type', 'product')
                ->lockForUpdate()
                ->first(['id', 'sku', 'unit', 'tracking_mode']);

            $skuUnchanged = $existingProduct
                && (
                    ! $skuWasSubmitted
                    || ($sku !== '' && Str::lower(trim((string) $existingProduct->sku)) === Str::lower($sku))
                );

            if ($skuUnchanged) {
                if (
                    $domain === 'auto_service'
                    && $recordType === 'part_request'
                    && Str::lower(trim((string) $existingProduct->unit)) !== Str::lower(trim((string) ($details['unit'] ?? '')))
                ) {
                    throw ValidationException::withMessages([
                        'details.unit' => 'واحد درخواست قطعه باید با واحد پایه کالای متصل در Store یکسان بماند.',
                    ]);
                }

                if (
                    $domain === 'recycling'
                    && $recordType === 'material_lot'
                    && Str::lower(trim((string) $existingProduct->unit)) !== Str::lower(trim((string) ($details['weight_unit'] ?? '')))
                ) {
                    throw ValidationException::withMessages([
                        'details.weight_unit' => 'واحد وزن محموله باید با واحد پایه کالای متصل در Store یکسان باشد.',
                    ]);
                }

                if (
                    $domain === 'bakery_grains'
                    && $recordType === 'production_batch'
                    && Str::lower(trim((string) $existingProduct->unit)) !== Str::lower(trim((string) ($details['unit'] ?? '')))
                ) {
                    throw ValidationException::withMessages([
                        'details.unit' => 'واحد بچ تولید باید با واحد پایه محصول خروجی متصل در Store یکسان باشد.',
                    ]);
                }

                if ($bakeryProductionLot !== '' && $existingProduct->tracking_mode !== 'lot') {
                    throw ValidationException::withMessages([
                        'details.production_lot' => 'شناسه بچ تولید فقط برای محصول دارای رهگیری بچ در Store مجاز است.',
                    ]);
                }

                if ($storeLotNumber !== '' && $existingProduct->tracking_mode !== 'lot') {
                    throw ValidationException::withMessages([
                        'details.store_lot_number' => 'شماره بچ فقط برای کالای دارای رهگیری بچ در Store مجاز است.',
                    ]);
                }

                // An omitted sensitive field means the actor could not see
                // it. Preserve the canonical link for unrelated edits; an
                // explicit blank still clears it through the permission gate.
                return (int) $existingProduct->id;
            }
        }

        if ($sku === '' && $existingLinkedProductId === null) {
            if ($storeLotNumber !== '') {
                throw ValidationException::withMessages([
                    'details.store_lot_number' => 'برای اتصال شماره بچ، ابتدا کالای Store را انتخاب کنید.',
                ]);
            }

            return null;
        }

        // Creating, replacing or clearing a Store link is a Store-sensitive
        // action; only an Operations viewer may change that relationship.
        $this->assertOperationsReadPermission($tenant, $workspace, $actor);

        if ($sku === '') {
            if ($storeLotNumber !== '') {
                throw ValidationException::withMessages([
                    'details.store_lot_number' => 'برای حفظ سازگاری مرجع بچ، ابتدا شماره بچ را پاک کنید.',
                ]);
            }

            return null;
        }

        $product = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereRaw('LOWER(sku) = ?', [Str::lower($sku)])
            ->where('type', 'product')
            ->lockForUpdate()
            ->first(['id', 'sku', 'status', 'unit', 'tracking_mode']);

        if (! $product) {
            throw ValidationException::withMessages([
                'details.'.$skuField => 'SKU واردشده به کالای محصولی در فهرست Store همین فضای کاری اشاره نمی‌کند.',
            ]);
        }

        if ($product->status !== 'active') {
            throw ValidationException::withMessages([
                'details.'.$skuField => 'اتصال به کالای غیرفعال Store برای درخواست قطعه یا محموله جدید مجاز نیست.',
            ]);
        }

        if (
            $domain === 'auto_service'
            && $recordType === 'part_request'
            && Str::lower(trim((string) $product->unit)) !== Str::lower(trim((string) ($details['unit'] ?? '')))
        ) {
            throw ValidationException::withMessages([
                'details.unit' => 'واحد درخواست قطعه باید با واحد پایه کالای انتخاب‌شده در Store یکسان باشد.',
            ]);
        }

        if (
            $domain === 'recycling'
            && $recordType === 'material_lot'
            && Str::lower(trim((string) $product->unit)) !== Str::lower(trim((string) ($details['weight_unit'] ?? '')))
        ) {
            throw ValidationException::withMessages([
                'details.weight_unit' => 'واحد وزن محموله باید با واحد پایه کالای انتخاب‌شده در Store یکسان باشد.',
            ]);
        }

        if (
            $domain === 'bakery_grains'
            && $recordType === 'production_batch'
            && Str::lower(trim((string) $product->unit)) !== Str::lower(trim((string) ($details['unit'] ?? '')))
        ) {
            throw ValidationException::withMessages([
                'details.unit' => 'واحد بچ تولید باید با واحد پایه محصول خروجی انتخاب‌شده در Store یکسان باشد.',
            ]);
        }

        if ($bakeryProductionLot !== '' && $product->tracking_mode !== 'lot') {
            throw ValidationException::withMessages([
                'details.production_lot' => 'شناسه بچ تولید فقط برای محصول دارای رهگیری بچ در Store مجاز است.',
            ]);
        }

        if ($storeLotNumber !== '' && $product->tracking_mode !== 'lot') {
            throw ValidationException::withMessages([
                'details.store_lot_number' => 'شماره بچ فقط برای کالای دارای رهگیری بچ در Store مجاز است.',
            ]);
        }

        return (int) $product->id;
    }

    /**
     * Resolve an optional specialist supplier to an active canonical Operations
     * party. Food Retail lots and Recycling material lots support this link.
     * Supplier metadata remains hidden without operations.view.
     */
    private function resolveLinkedSupplierPartyId(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        string $domain,
        string $recordType,
        array $details,
        ?int $existingLinkedSupplierPartyId = null,
    ): ?int {
        $supplierField = match (true) {
            $domain === 'food_retail' && $recordType === 'food_lot' => 'supplier_code',
            $domain === 'recycling' && $recordType === 'material_lot' => 'supplier_code',
            $domain === 'after_sales' && $recordType === 'support_case' => 'rma_supplier_code',
            default => null,
        };

        if ($supplierField === null) {
            return null;
        }

        $supplierCode = trim((string) ($details[$supplierField] ?? ''));

        if ($existingLinkedSupplierPartyId !== null) {
            $existingSupplier = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $existingLinkedSupplierPartyId)
                ->whereIn('type', ['supplier', 'both'])
                ->lockForUpdate()
                ->first(['id', 'code']);

            if (
                $existingSupplier
                && $supplierCode !== ''
                && Str::lower(trim((string) $existingSupplier->code)) === Str::lower($supplierCode)
            ) {
                // Preserve the hidden supplier relationship during unrelated
                // workflow edits by users without Operations visibility.
                return (int) $existingSupplier->id;
            }
        }

        if ($supplierCode === '' && $existingLinkedSupplierPartyId === null) {
            return null;
        }

        $this->assertOperationsReadPermission($tenant, $workspace, $actor);

        if ($supplierCode === '') {
            return null;
        }

        $supplier = DB::table('operations_parties')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where(function ($query) use ($supplierCode): void {
                $normalizedCode = Str::lower(trim($supplierCode));
                $query->whereRaw('LOWER(TRIM(code)) = ?', [$normalizedCode])
                    ->orWhere('code', trim($supplierCode))
                    ->orWhere('code', Str::upper(trim($supplierCode)));
            })
            ->whereIn('type', ['supplier', 'both'])
            ->lockForUpdate()
            ->first(['id', 'status']);

        if (! $supplier) {
            throw ValidationException::withMessages([
                'details.'.$supplierField => 'کد واردشده به تأمین‌کننده یا مرکز خدماتی در فهرست Operations همین فضای کاری اشاره نمی‌کند.',
            ]);
        }

        if ($supplier->status !== 'active') {
            throw ValidationException::withMessages([
                'details.'.$supplierField => 'اتصال پرونده به تأمین‌کننده یا مرکز خدماتی غیرفعال مجاز نیست.',
            ]);
        }

        return (int) $supplier->id;
    }

    private function assertStoreOrderReadPermission(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
    ): void {
        $membership = $this->membership($tenant, $workspace, $actor);
        $this->permissions->assert(
            (string) $membership->role,
            'store.view',
            (int) $workspace->getKey(),
        );
    }

    /**
     * Resolves only finalized sales orders owned by the selected branch.
     *
     * The operational Delivery Stop keeps its own lifecycle; this link is a
     * reference to the authoritative sales order, not a second inventory or
     * accounting posting path.
     *
     * @param  array<string, mixed>  $details
     */
    private function resolvePostedDistributionSalesOrderId(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        array $details,
    ): int {
        $orderReference = Str::upper(trim((string) ($details['order_reference'] ?? '')));
        $postedSalesOrder = DB::table('operations_sales_orders as sales_orders')
            ->join('operations_warehouses as sales_warehouses', function ($join): void {
                $join->on('sales_warehouses.id', '=', 'sales_orders.warehouse_id')
                    ->on('sales_warehouses.tenant_id', '=', 'sales_orders.tenant_id')
                    ->on('sales_warehouses.workspace_id', '=', 'sales_orders.workspace_id');
            })
            ->where('sales_orders.tenant_id', $tenant->getKey())
            ->where('sales_orders.workspace_id', $workspace->getKey())
            ->where('sales_warehouses.branch_id', $branch->getKey())
            ->where('sales_orders.number', $orderReference)
            ->where('sales_orders.status', 'posted')
            ->whereNotNull('sales_orders.posted_at')
            ->lockForUpdate()
            ->first(['sales_orders.id', 'sales_orders.number']);

        if (! $postedSalesOrder) {
            throw ValidationException::withMessages([
                'details.order_reference' => 'توقف تحویل باید به شماره یک سفارش فروش نهایی‌شده در همین شعبه متصل باشد.',
            ]);
        }

        return (int) $postedSalesOrder->id;
    }

    /**
     * Enforces occupational prerequisites before a service order advances.
     */
    private function assertOccupationalTransition(
        IndustryWorkflowItem $item,
        string $toStatus,
    ): void {
        $details = $item->details ?? [];
        $requiredByStatus = match ([$item->domain_key, $item->record_type, $toStatus]) {
            ['auto_service', 'service_order', 'estimate_pending'] => ['inspection_summary', 'estimate_reference'],
            ['auto_service', 'service_order', 'approved'] => ['estimate_reference', 'customer_approval_reference'],
            ['auto_service', 'service_order', 'in_service'] => ['technician', 'customer_approval_reference'],
            ['auto_service', 'service_order', 'quality_check'] => ['labor_summary', 'technician'],
            ['auto_service', 'service_order', 'ready'] => ['quality_check_reference'],
            ['auto_service', 'service_order', 'delivered'] => ['quality_check_reference', 'delivery_reference', 'delivered_on'],
            ['sports_facility', 'membership', 'active'] => ['member_reference'],
            ['sports_facility', 'facility_booking', 'confirmed'] => ['booking_reference'],
            ['medical_practice', 'appointment', 'confirmed'] => ['confirmation_reference'],
            ['medical_practice', 'appointment', 'checked_in'] => ['attendance_reference'],
            ['medical_practice', 'appointment', 'completed'] => ['attendance_reference'],
            ['beauty_clinic', 'appointment', 'in_service'] => ['consent_reference'],
            ['beauty_clinic', 'appointment', 'completed'] => ['consent_reference', 'service_completion_reference'],
            ['wood_mdf', 'production_job', 'measured'] => ['work_order_reference'],
            ['wood_mdf', 'production_job', 'planned'] => ['formula_reference', 'waste_percent'],
            ['wood_mdf', 'production_job', 'quoted'] => ['quotation_reference'],
            ['wood_mdf', 'production_job', 'approved'] => ['customer_approval_reference'],
            ['wood_mdf', 'production_job', 'in_production'] => ['material_issue_reference'],
            ['wood_mdf', 'production_job', 'assembled'] => ['assembly_notes', 'quality_check_reference'],
            ['wood_mdf', 'production_job', 'delivered'] => ['delivery_reference', 'delivery_date'],
            ['bakery_grains', 'production_batch', 'produced'] => ['actual_quantity', 'waste_quantity', 'production_lot', 'production_date'],
            ['bakery_grains', 'production_batch', 'released'] => ['quality_check_reference', 'production_lot', 'production_date'],
            ['bakery_grains', 'production_batch', 'sold'] => ['sale_reference'],
            ['recycling', 'material_lot', 'weighed'] => ['weigh_ticket_reference'],
            ['recycling', 'material_lot', 'graded'] => ['quality_grade'],
            ['recycling', 'material_lot', 'priced'] => ['agreed_rate'],
            ['recycling', 'material_lot', 'settled'] => ['settlement_reference', 'settled_on'],
            ['insurance_agency', 'policy_record', 'issued'] => ['policy_reference'],
            ['insurance_agency', 'policy_record', 'active'] => ['policy_reference', 'effective_date', 'expires_on'],
            ['insurance_agency', 'policy_record', 'renewed'] => ['policy_reference', 'effective_date', 'expires_on'],
            ['insurance_agency', 'claim_case', 'submitted_to_insurer'] => ['documentation_reference'],
            ['insurance_agency', 'claim_case', 'under_review'] => ['insurer_case_reference'],
            ['insurance_agency', 'claim_case', 'decision_recorded'] => ['insurer_decision_reference'],
            ['insurance_agency', 'claim_case', 'closed'] => ['insurer_decision_reference'],
            default => [],
        };

        $missing = array_values(array_filter(
            $requiredByStatus,
            static fn (string $field): bool => trim((string) ($details[$field] ?? '')) === '',
        ));

        if ($missing !== []) {
            $record = IndustryWorkflowCatalog::forRecordType($item->domain_key, $item->record_type);
            $missingLabels = array_map(
                static fn (string $field): string => (string) ($record['fields'][$field]['label'] ?? $field),
                $missing,
            );
            $message = 'برای عبور پرونده از این مرحله، ابتدا این مدارک و شواهد عملیاتی را ثبت کنید: '
                .implode('، ', $missingLabels).'.';
            $errors = ['details' => $message];
            foreach ($missing as $field) {
                $errors['details.'.$field] = $message;
            }

            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Prevents edits to identities and operational details once a related process has started.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertDetailsUpdateWindow(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        array $details,
    ): void {
        if ($item->domain_key === 'distribution' && $item->record_type === 'delivery_run') {
            if (! in_array($item->status, ['draft', 'planned'], true)) {
                throw ValidationException::withMessages([
                    'details' => 'جزئیات سری ارسال پس از اعزام قابل ویرایش نیست.',
                ]);
            }
        }

        if ($item->domain_key === 'distribution' && $item->record_type === 'delivery_stop') {
            if ($item->status !== 'pending') {
                throw ValidationException::withMessages([
                    'details' => 'توقف لغوشده یا تعیین‌تکلیف‌شده قابل ویرایش نیست.',
                ]);
            }

            $runReference = trim((string) ($item->details['run_reference'] ?? ''));
            $run = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_run')
                ->where('reference', $runReference)
                ->lockForUpdate()
                ->first();

            if (! $run || ! in_array($run->status, ['draft', 'planned'], true)) {
                throw ValidationException::withMessages([
                    'details' => 'جزئیات توقف فقط پیش از اعزام سری ارسال قابل ویرایش است.',
                ]);
            }
        }

        if ($item->domain_key === 'auto_service' && $item->record_type === 'labor_entry') {
            $currentDetails = is_array($item->details) ? $item->details : [];
            $currentOrderReference = Str::upper(trim((string) ($currentDetails['service_order_reference'] ?? '')));
            $nextOrderReference = Str::upper(trim((string) ($details['service_order_reference'] ?? '')));

            if ($currentOrderReference !== $nextOrderReference) {
                throw ValidationException::withMessages([
                    'details.service_order_reference' => 'ثبت زمان کار پس از ایجاد به سفارش سرویس دیگری منتقل نمی‌شود.',
                ]);
            }

            if (! in_array($item->status, ['draft', 'rejected'], true)) {
                throw ValidationException::withMessages([
                    'details' => 'زمان کار پس از ارسال برای تأیید قابل ویرایش نیست.',
                ]);
            }
        }

        if ($item->domain_key === 'auto_service' && $item->record_type === 'part_request') {
            $currentDetails = is_array($item->details) ? $item->details : [];
            $currentOrderReference = Str::upper(trim((string) ($currentDetails['service_order_reference'] ?? '')));
            $nextOrderReference = Str::upper(trim((string) ($details['service_order_reference'] ?? '')));

            if ($currentOrderReference !== $nextOrderReference) {
                throw ValidationException::withMessages([
                    'details.service_order_reference' => 'درخواست قطعه پس از ثبت به سفارش سرویس دیگری منتقل نمی‌شود.',
                ]);
            }

            if ($item->status === 'reserved') {
                $reservationFields = [
                    'store_sku',
                    'store_warehouse_id',
                    'store_lot_number',
                    'store_serial_numbers',
                    'requested_quantity',
                    'unit',
                    'part_reference',
                ];
                foreach ($reservationFields as $field) {
                    $currentValue = is_scalar($currentDetails[$field] ?? null)
                        ? trim((string) $currentDetails[$field])
                        : '';
                    $nextValue = is_scalar($details[$field] ?? null)
                        ? trim((string) $details[$field])
                        : '';

                    if ($currentValue !== $nextValue) {
                        throw ValidationException::withMessages([
                            'details.'.$field => 'پس از رزرو موجودی، مشخصات قطعه و انبار قابل تغییر نیست؛ ابتدا رزرو را آزاد کنید.',
                        ]);
                    }
                }
            }
        }

        if ($item->domain_key === 'sports_facility' && $item->record_type === 'facility_booking') {
            $bookingReference = trim((string) (($item->details ?? [])['booking_reference'] ?? ''));
            $hasAttendance = $bookingReference !== '' && IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'attendance_entry')
                ->lockForUpdate()
                ->get(['details'])
                ->contains(static fn (IndustryWorkflowItem $attendance): bool => Str::lower(trim((string) ($attendance->details['booking_reference'] ?? '')))
                    === Str::lower($bookingReference)
                );

            if ($hasAttendance) {
                throw ValidationException::withMessages([
                    'details' => 'پس از ثبت حضور اعضا، جزئیات اصلی رزرو قابل ویرایش نیست.',
                ]);
            }
        }

        if (IndustryWorkflowCatalog::allowedTransitions($item->domain_key, $item->record_type, $item->status) === []) {
            throw ValidationException::withMessages([
                'details' => 'پرونده پس از رسیدن به وضعیت نهایی قابل ویرایش نیست.',
            ]);
        }

        if ($item->domain_key === 'sports_facility' && $item->record_type === 'membership') {
            $currentDetails = is_array($item->details) ? $item->details : [];
            $currentMemberReference = trim((string) ($currentDetails['member_reference'] ?? ''));
            $attendanceEntries = $currentMemberReference === ''
                ? collect()
                : IndustryWorkflowItem::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->getKey())
                    ->where('domain_key', 'sports_facility')
                    ->where('record_type', 'attendance_entry')
                    ->lockForUpdate()
                    ->get(['details'])
                    ->filter(static fn (IndustryWorkflowItem $attendance): bool => Str::lower(trim((string) ($attendance->details['member_reference'] ?? '')))
                        === Str::lower($currentMemberReference)
                    )
                    ->values();

            if (! $attendanceEntries->isEmpty()) {
                if (trim((string) ($details['member_reference'] ?? '')) !== $currentMemberReference) {
                    throw ValidationException::withMessages([
                        'details.member_reference' => 'شناسه عضویت پس از ثبت حضور مرتبط قابل تعویض نیست.',
                    ]);
                }

                $startDate = isset($details['start_date'])
                    ? CarbonImmutable::parse((string) $details['start_date'])->toDateString()
                    : null;
                $endDate = isset($details['end_date'])
                    ? CarbonImmutable::parse((string) $details['end_date'])->toDateString()
                    : null;

                foreach ($attendanceEntries as $attendanceEntry) {
                    $attendanceDate = isset($attendanceEntry->details['attendance_date'])
                        ? CarbonImmutable::parse((string) $attendanceEntry->details['attendance_date'])->toDateString()
                        : null;

                    if (
                        $attendanceDate === null
                        || $startDate === null
                        || $endDate === null
                        || $attendanceDate < $startDate
                        || $attendanceDate > $endDate
                    ) {
                        throw ValidationException::withMessages([
                            'details' => 'بازه اعتبار عضویت پس از ثبت حضور نباید طوری تغییر کند که سوابق حضور خارج از اعتبار قرار گیرند.',
                        ]);
                    }
                }
            }
        }

        if ($item->domain_key === 'insurance_agency' && $item->record_type === 'claim_case') {
            $current = $item->details ?? [];

            foreach (['claim_reference', 'policy_reference'] as $field) {
                if (
                    array_key_exists($field, $details)
                    && ($details[$field] ?? null) !== ($current[$field] ?? null)
                ) {
                    throw ValidationException::withMessages([
                        'details.'.$field => 'شناسه پرونده و مرجع بیمه‌نامه پس از ایجاد پرونده خسارت قابل تعویض نیست.',
                    ]);
                }
            }
        }

        if ($item->domain_key === 'insurance_agency' && $item->record_type === 'policy_record') {
            $protectedFields = ['policy_reference', 'effective_date', 'expires_on'];
            $current = $item->details ?? [];
            $changesProtectedIdentity = false;

            foreach ($protectedFields as $field) {
                if (
                    array_key_exists($field, $details)
                    && ($details[$field] ?? null) !== ($current[$field] ?? null)
                ) {
                    $changesProtectedIdentity = true;

                    break;
                }
            }

            if ($changesProtectedIdentity) {
                $hasClaims = IndustryWorkflowItem::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->getKey())
                    ->where('domain_key', 'insurance_agency')
                    ->where('record_type', 'claim_case')
                    ->where('details->policy_reference', (string) ($current['policy_reference'] ?? ''))
                    ->exists();

                if ($hasClaims) {
                    throw ValidationException::withMessages([
                        'details' => 'شناسه و بازه اعتبار بیمه‌نامه پس از ثبت پرونده خسارت وابسته قابل تغییر نیست.',
                    ]);
                }
            }
        }
    }

    /**
     * Prevents edits from invalidating child references or date constraints.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertDependentRecordsRemainValid(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        array $details,
    ): void {
        if ($item->domain_key === 'distribution' && $item->record_type === 'delivery_run') {
            $stopCount = (int) ($details['stop_count'] ?? 0);
            $existingStops = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_stop')
                ->where('details->run_reference', $item->reference)
                ->get(['id', 'details']);
            $existingStopCount = $existingStops->count();
            $highestSequence = (int) $existingStops->max(
                static fn (IndustryWorkflowItem $stop): int => (int) ($stop->details['stop_sequence'] ?? 0),
            );

            if ($stopCount < $existingStopCount || $stopCount < $highestSequence) {
                throw ValidationException::withMessages([
                    'details.stop_count' => 'تعداد توقف‌های سری ارسال نمی‌تواند کمتر از تعداد یا ترتیب توقف‌های ثبت‌شده باشد.',
                ]);
            }
        }

        if ($item->domain_key === 'insurance_agency' && $item->record_type === 'claim_case') {
            $policyReference = trim((string) ($details['policy_reference'] ?? ''));
            $policy = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'insurance_agency')
                ->where('record_type', 'policy_record')
                ->where('details->policy_reference', $policyReference)
                ->lockForUpdate()
                ->first();

            if (! $policy) {
                throw ValidationException::withMessages([
                    'details.policy_reference' => 'پرونده خسارت باید به بیمه‌نامه ثبت‌شده در همین شعبه متصل باشد.',
                ]);
            }

            $policyDetails = $policy->details ?? [];
            $reportedOn = CarbonImmutable::parse((string) ($details['reported_on'] ?? ''))->startOfDay();
            $effectiveDate = CarbonImmutable::parse((string) ($policyDetails['effective_date'] ?? ''))->startOfDay();
            $expiresOn = CarbonImmutable::parse((string) ($policyDetails['expires_on'] ?? ''))->startOfDay();

            if ($reportedOn->lt($effectiveDate) || $reportedOn->gt($expiresOn)) {
                throw ValidationException::withMessages([
                    'details.reported_on' => 'تاریخ گزارش خسارت خارج از بازه اعتبار بیمه‌نامه ثبت‌شده است.',
                ]);
            }
        }
    }

    /**
     * Keeps delivery-run state and delivery-stop child records consistent.
     */
    private function assertDeliveryTransition(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        string $toStatus,
    ): void {
        if ($item->domain_key !== 'distribution') {
            return;
        }

        if ($item->record_type === 'delivery_stop') {
            $runReference = trim((string) ($item->details['run_reference'] ?? ''));
            $run = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_run')
                ->where('reference', $runReference)
                ->lockForUpdate()
                ->first();

            if (
                $run
                && $toStatus === 'cancelled'
                && in_array($run->status, ['draft', 'planned'], true)
            ) {
                return;
            }

            if (! $run || ! in_array($run->status, ['dispatched', 'in_transit', 'partially_delivered'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'تغییر وضعیت توقف فقط پس از اعزام و تا پیش از بسته‌شدن سری ارسال مجاز است؛ لغو توقف فقط پیش از اعزام انجام می‌شود.',
                ]);
            }

            $this->assertDistributionDeliveryLineTransition($tenant, $workspace, $branch, $item, $toStatus);

            return;
        }

        if ($item->record_type !== 'delivery_run') {
            return;
        }

        $expectedStopCount = (int) ($item->details['stop_count'] ?? 0);
        $stops = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', 'distribution')
            ->where('record_type', 'delivery_stop')
            ->where('details->run_reference', $item->reference)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($toStatus === 'dispatched') {
            $this->assertDistributionRunOrderManifest($tenant, $workspace, $branch, $item, $stops);
            $sequences = $stops
                ->map(static fn (IndustryWorkflowItem $stop): int => (int) ($stop->details['stop_sequence'] ?? 0))
                ->sort()
                ->values()
                ->all();
            $allStopsReady = $stops->every(
                static fn (IndustryWorkflowItem $stop): bool => in_array($stop->status, ['pending', 'cancelled'], true),
            );
            $hasDispatchableStop = $stops->contains(
                static fn (IndustryWorkflowItem $stop): bool => $stop->status === 'pending',
            );

            if (
                count($sequences) !== $expectedStopCount
                || $sequences !== range(1, $expectedStopCount)
                || ! $allStopsReady
                || ! $hasDispatchableStop
            ) {
                throw ValidationException::withMessages([
                    'status' => 'برای اعزام باید همه توقف‌ها با ترتیب پیوسته ثبت شده، در وضعیت انتظار یا لغوشده باشند و دست‌کم یک توقف فعال باقی مانده باشد.',
                ]);
            }

            return;
        }

        if ($toStatus === 'cancelled') {
            $allStopsCancelled = $stops->every(
                static fn (IndustryWorkflowItem $stop): bool => $stop->status === 'cancelled',
            );

            if (! $stops->isEmpty() && ! $allStopsCancelled) {
                throw ValidationException::withMessages([
                    'status' => 'برای لغو سری ارسال، ابتدا همه توقف‌های ثبت‌شده را لغو کنید.',
                ]);
            }

            return;
        }

        if (in_array($toStatus, ['delivered', 'returned'], true)) {
            $allStopsClosed = $stops->every(
                static fn (IndustryWorkflowItem $stop): bool => in_array($stop->status, ['delivered', 'returned', 'cancelled'], true),
            );

            if (count($stops) !== $expectedStopCount || ! $allStopsClosed) {
                throw ValidationException::withMessages([
                    'status' => 'بستن سری ارسال منوط به تعیین تکلیف همه توقف‌ها و ثبت تحویل یا مرجوعی هر توقف است.',
                ]);
            }
        }
    }

    /**
     * Keep line-level fulfilment consistent with the posted Store/Sales order.
     * Legacy stops without line allocations retain their existing aggregate-only
     * behaviour; once an order uses line allocations, subsequent partial/final
     * transitions must reconcile every physical order line.
     */
    private function assertDistributionDeliveryLineTransition(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        string $toStatus,
    ): void {
        $stopAllocations = DB::table('industry_delivery_stop_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('delivery_stop_id', $item->getKey())
            ->lockForUpdate()
            ->get(['sales_order_item_id', 'quantity_delivered']);

        if ($toStatus === 'failed') {
            foreach ($stopAllocations as $allocation) {
                if (Decimal::compare((string) $allocation->quantity_delivered, '0') > 0) {
                    throw ValidationException::withMessages([
                        'status' => 'توقف دارای مقدار تحویل ثبت‌شده را نمی‌توان ناموفق اعلام کرد؛ ابتدا وضعیت تحویل را تعیین تکلیف کنید.',
                    ]);
                }
            }

            return;
        }

        if (! in_array($toStatus, ['partially_delivered', 'delivered'], true)
            || $item->linked_sales_order_id === null) {
            return;
        }

        $orderLines = DB::table('operations_sales_order_items as order_lines')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'order_lines.product_id')
                    ->on('products.tenant_id', '=', 'order_lines.tenant_id')
                    ->on('products.workspace_id', '=', 'order_lines.workspace_id');
            })
            ->where('order_lines.tenant_id', $tenant->getKey())
            ->where('order_lines.workspace_id', $workspace->getKey())
            ->where('order_lines.sale_order_id', $item->linked_sales_order_id)
            ->where('products.type', 'product')
            ->orderBy('order_lines.id')
            ->lockForUpdate()
            ->get([
                'order_lines.id',
                'order_lines.quantity',
                'order_lines.returned_quantity',
            ]);

        if ($orderLines->isEmpty()) {
            return;
        }

        $hasLineAllocation = DB::table('industry_delivery_stop_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sales_order_id', $item->linked_sales_order_id)
            ->where('branch_id', $branch->getKey())
            ->exists();

        if (! $hasLineAllocation) {
            return;
        }

        $deliveredByLine = [];
        $allocations = DB::table('industry_delivery_stop_lines as delivery_lines')
            ->join('industry_workflow_items as delivery_stops', function ($join): void {
                $join->on('delivery_stops.id', '=', 'delivery_lines.delivery_stop_id')
                    ->on('delivery_stops.tenant_id', '=', 'delivery_lines.tenant_id')
                    ->on('delivery_stops.workspace_id', '=', 'delivery_lines.workspace_id');
            })
            ->where('delivery_lines.tenant_id', $tenant->getKey())
            ->where('delivery_lines.workspace_id', $workspace->getKey())
            ->where('delivery_lines.sales_order_id', $item->linked_sales_order_id)
            ->where('delivery_lines.branch_id', $branch->getKey())
            ->where('delivery_stops.branch_id', $branch->getKey())
            ->whereColumn('delivery_stops.linked_sales_order_id', 'delivery_lines.sales_order_id')
            ->where('delivery_stops.domain_key', 'distribution')
            ->where('delivery_stops.record_type', 'delivery_stop')
            ->whereNotIn('delivery_stops.status', ['failed', 'cancelled'])
            ->get(['delivery_lines.sales_order_item_id', 'delivery_lines.quantity_delivered']);

        foreach ($allocations as $allocation) {
            $lineId = (int) $allocation->sales_order_item_id;
            $deliveredByLine[$lineId] = Decimal::add(
                (string) ($deliveredByLine[$lineId] ?? '0.0000'),
                (string) $allocation->quantity_delivered,
            );
        }

        $currentStopDeliveredByLine = [];
        foreach ($stopAllocations as $allocation) {
            $lineId = (int) $allocation->sales_order_item_id;
            $currentStopDeliveredByLine[$lineId] = Decimal::add(
                (string) ($currentStopDeliveredByLine[$lineId] ?? '0.0000'),
                (string) $allocation->quantity_delivered,
            );
        }

        $hasDeliveredQuantity = false;
        $hasOutstandingQuantity = false;

        foreach ($orderLines as $orderLine) {
            $delivered = (string) ($deliveredByLine[(int) $orderLine->id] ?? '0.0000');
            $currentStopDelivered = (string) ($currentStopDeliveredByLine[(int) $orderLine->id] ?? '0.0000');
            $returned = Decimal::add((string) $orderLine->returned_quantity, '0');
            $resolved = Decimal::add($delivered, $returned);
            $ordered = Decimal::add((string) $orderLine->quantity, '0');

            if (
                Decimal::compare($returned, '0') < 0
                || Decimal::compare($returned, $ordered) > 0
                || Decimal::compare($delivered, $ordered) > 0
                || Decimal::compare($resolved, $ordered) > 0
            ) {
                throw ValidationException::withMessages([
                    'status' => 'مجموع تحویل و مرجوعی ثبت‌شده برای یکی از اقلام از مقدار سفارش بیشتر است؛ ابتدا مغایرت سوابق فروش و تحویل را رفع کنید.',
                ]);
            }

            // A stop's partial status reflects the quantity recorded at this
            // stop, not deliveries made at other stops for the same order.
            $hasDeliveredQuantity = $hasDeliveredQuantity
                || Decimal::compare($currentStopDelivered, '0') > 0;
            $hasOutstandingQuantity = $hasOutstandingQuantity
                || Decimal::compare($currentStopDelivered, $ordered) < 0;

            if ($toStatus === 'delivered' && Decimal::compare($resolved, $ordered) < 0) {
                throw ValidationException::withMessages([
                    'status' => 'تحویل کامل تا زمان تعیین تکلیف همه اقلام سفارش ممکن نیست؛ مقادیر تحویل یا مرجوعی فروش را تطبیق دهید.',
                ]);
            }
        }

        if ($toStatus === 'delivered' && ! $hasDeliveredQuantity) {
            throw ValidationException::withMessages([
                'status' => 'توقف بدون ثبت حداقل یک قلم تحویل مثبت نمی‌تواند تحویل کامل شود.',
            ]);
        }

        if ($toStatus === 'partially_delivered' && (! $hasDeliveredQuantity || ! $hasOutstandingQuantity)) {
            throw ValidationException::withMessages([
                'status' => 'برای ثبت تحویل جزئی باید حداقل یک مقدار تحویل مثبت و دست‌کم یک مقدار باقی‌مانده در سفارش وجود داشته باشد.',
            ]);
        }
    }

    /**
     * Resolve only the active, server-owned pack settings for this Workspace.
     * Legacy installations retain common report preferences and receive defaults
     * for newly introduced profile-specific fields.
     *
     * @param  array<string, mixed>  $profile
     * @return array<string, bool|int|string>
     */
    private function packSettings(Tenant $tenant, Workspace $workspace, array $profile): array
    {
        $manifest = $this->packRegistry->forProfile((string) $profile['id']);
        $schemaId = $manifest->toArray()['settings_schema'] ?? null;

        if (! is_string($schemaId)) {
            return [];
        }

        $installation = IndustryPackInstallation::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('pack_id', $manifest->id())
            ->where('status', 'active')
            ->first(['settings']);

        $stored = is_array($installation?->settings) ? $installation->settings : [];

        try {
            return IndustryPackSettingsSchemaRegistry::normalize($schemaId, $stored);
        } catch (InvalidArgumentException) {
            return IndustryPackSettingsSchemaRegistry::defaults($schemaId);
        }
    }

    /**
     * Enforce profile-specific intake rules after idempotency replay has resolved,
     * so historical retries are not invalidated by later policy edits.
     *
     * @param  array<string, mixed>  $details
     * @param  array<string, bool|int|string>  $settings
     */
    private function assertConfiguredCreatePolicy(
        string $domain,
        string $recordType,
        array $details,
        array $settings,
    ): void {
        if ($domain !== 'food_retail' || ! in_array($recordType, ['food_lot', 'food_batch'], true)) {
            return;
        }

        $minimumDays = (int) ($settings['minimum_remaining_shelf_life_days'] ?? 0);
        $requiresExpiry = ($settings['require_expiry_date'] ?? false) === true;

        if ($recordType === 'food_lot') {
            $receivedOn = isset($details['received_on'])
                ? CarbonImmutable::parse((string) $details['received_on'])->startOfDay()
                : null;
            $expiresOn = isset($details['expires_on'])
                ? CarbonImmutable::parse((string) $details['expires_on'])->startOfDay()
                : null;

            if (($requiresExpiry || $minimumDays > 0) && $expiresOn === null) {
                throw ValidationException::withMessages([
                    'details.expires_on' => 'برای دریافت این محموله، ثبت تاریخ انقضا طبق سیاست فضای کاری الزامی است.',
                ]);
            }

            if (
                $expiresOn !== null
                && $receivedOn !== null
                && $expiresOn->lt($receivedOn->addDays($minimumDays))
            ) {
                throw ValidationException::withMessages([
                    'details.expires_on' => 'ماندگاری محموله از حداقل تعیین‌شده در تنظیمات این فضای کاری کمتر است.',
                ]);
            }

            return;
        }

        $productionOn = isset($details['production_date'])
            ? CarbonImmutable::parse((string) $details['production_date'])->startOfDay()
            : null;
        $bestBefore = isset($details['best_before'])
            ? CarbonImmutable::parse((string) $details['best_before'])->startOfDay()
            : null;

        if (($requiresExpiry || $minimumDays > 0) && $bestBefore === null) {
            throw ValidationException::withMessages([
                'details.best_before' => 'برای این بچ تولید، ثبت بهترین زمان مصرف طبق سیاست فضای کاری الزامی است.',
            ]);
        }

        if (
            $bestBefore !== null
            && $productionOn !== null
            && $bestBefore->lt($productionOn->addDays($minimumDays))
        ) {
            throw ValidationException::withMessages([
                'details.best_before' => 'ماندگاری بچ تولید از حداقل تعیین‌شده در تنظیمات این فضای کاری کمتر است.',
            ]);
        }
    }

    /**
     * Enforce operational settings at the state boundary, not just in the UI.
     *
     * @param  array<string, bool|int|string>  $settings
     */
    private function assertConfiguredTransitionPolicy(
        IndustryWorkflowItem $item,
        string $toStatus,
        array $settings,
    ): void {
        $details = is_array($item->details) ? $item->details : [];

        if ($item->domain_key === 'insurance_agency' && $item->record_type === 'policy_record') {
            $requiredFields = match ($toStatus) {
                'issued' => [
                    'require_quote_reference_before_issuance' => 'insurer_quote_reference',
                    'require_commission_policy_reference_before_issuance' => 'commission_policy_reference',
                ],
                'active' => [
                    'require_installment_plan_reference_before_activation' => 'installment_plan_reference',
                ],
                default => [],
            };

            $labels = [
                'insurer_quote_reference' => 'مرجع پیشنهاد بیمه‌گر',
                'commission_policy_reference' => 'مرجع قرارداد کارمزد',
                'installment_plan_reference' => 'مرجع برنامه اقساط',
            ];

            foreach ($requiredFields as $setting => $field) {
                if (
                    ($settings[$setting] ?? false) === true
                    && trim((string) ($details[$field] ?? '')) === ''
                ) {
                    throw ValidationException::withMessages([
                        'details.'.$field => 'طبق تنظیمات نمایندگی، ثبت '.$labels[$field].' برای عبور از این مرحله الزامی است.',
                    ]);
                }
            }
        }

        if ($item->domain_key === 'distribution') {
            $allowPartial = ($settings['allow_partial_delivery'] ?? true) === true;
            $requiresProof = ($settings['require_proof_of_delivery'] ?? false) === true;

            if (
                ! $allowPartial
                && $toStatus === 'partially_delivered'
                && in_array($item->record_type, ['delivery_stop', 'delivery_run'], true)
            ) {
                throw ValidationException::withMessages([
                    'status' => 'تحویل جزئی طبق سیاست عملیاتی این بسته غیرفعال است.',
                ]);
            }

            if (
                $requiresProof
                && $item->record_type === 'delivery_stop'
                && in_array($toStatus, ['partially_delivered', 'delivered'], true)
                && trim((string) ($details['proof_of_delivery_reference'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'details.proof_of_delivery_reference' => 'برای ثبت تحویل، مرجع رسید تحویل طبق تنظیمات این فضای کاری الزامی است.',
                ]);
            }
        }

        if ($item->domain_key === 'food_retail' && $item->record_type === 'food_batch') {
            if ($toStatus === 'produced' && ($details['actual_quantity'] ?? null) === null) {
                throw ValidationException::withMessages([
                    'details.actual_quantity' => 'برای ثبت تولید، مقدار خروجی واقعی بچ باید ثبت شود.',
                ]);
            }

            if ($toStatus === 'released') {
                $minimumDays = (int) ($settings['minimum_remaining_shelf_life_days'] ?? 0);
                $requiresExpiry = ($settings['require_expiry_date'] ?? false) === true;
                $bestBefore = isset($details['best_before'])
                    ? CarbonImmutable::parse((string) $details['best_before'])->startOfDay()
                    : null;

                if (($requiresExpiry || $minimumDays > 0) && $bestBefore === null) {
                    throw ValidationException::withMessages([
                        'details.best_before' => 'پیش از عرضه بچ، بهترین زمان مصرف باید ثبت شود.',
                    ]);
                }

                if (
                    $bestBefore !== null
                    && $bestBefore->lt(CarbonImmutable::today()->addDays($minimumDays))
                ) {
                    throw ValidationException::withMessages([
                        'details.best_before' => 'ماندگاری باقی‌مانده این بچ برای عرضه کافی نیست.',
                    ]);
                }

                if (
                    ($settings['require_quality_reference_before_release'] ?? false) === true
                    && trim((string) ($details['quality_check_reference'] ?? '')) === ''
                ) {
                    throw ValidationException::withMessages([
                        'details.quality_check_reference' => 'پیش از عرضه بچ، مرجع کنترل کیفیت باید ثبت شود.',
                    ]);
                }
            }
        }

        if ($item->domain_key === 'food_retail' && $item->record_type === 'food_lot' && $toStatus === 'available') {
            $minimumDays = (int) ($settings['minimum_remaining_shelf_life_days'] ?? 0);
            $requiresExpiry = ($settings['require_expiry_date'] ?? false) === true;
            $expiresOn = isset($details['expires_on'])
                ? CarbonImmutable::parse((string) $details['expires_on'])->startOfDay()
                : null;

            if (($requiresExpiry || $minimumDays > 0) && $expiresOn === null) {
                throw ValidationException::withMessages([
                    'details.expires_on' => 'پیش از عرضه، تاریخ انقضا باید ثبت شود.',
                ]);
            }

            if ($expiresOn !== null && $expiresOn->lt(CarbonImmutable::today()->addDays($minimumDays))) {
                throw ValidationException::withMessages([
                    'details.expires_on' => 'ماندگاری باقی‌مانده این محموله برای عرضه کافی نیست.',
                ]);
            }

            if (
                ($settings['require_quality_reference_before_release'] ?? false) === true
                && trim((string) ($details['quality_reference'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'details.quality_reference' => 'پیش از عرضه، مرجع کنترل کیفیت باید ثبت شود.',
                ]);
            }
        }

        if (
            $item->domain_key === 'bakery_grains'
            && $item->record_type === 'production_batch'
            && $toStatus === 'produced'
        ) {
            $maximumWaste = (int) ($settings['maximum_waste_percentage'] ?? 100);
            $plannedQuantity = (string) ($details['planned_quantity'] ?? '0');
            $wasteQuantity = (string) ($details['waste_quantity'] ?? '0');

            if (
                Decimal::compare($plannedQuantity, '0') > 0
                && Decimal::compare(Decimal::multiplyDivide($wasteQuantity, '100', $plannedQuantity), (string) $maximumWaste) > 0
            ) {
                throw ValidationException::withMessages([
                    'details.waste_quantity' => 'درصد ضایعات از سقف تعیین‌شده در تنظیمات تولید این فضای کاری بیشتر است.',
                ]);
            }
        }

        if (
            $item->domain_key === 'wood_mdf'
            && $item->record_type === 'production_job'
            && $toStatus === 'planned'
        ) {
            $maximumWaste = (int) ($settings['maximum_waste_percentage'] ?? 100);
            $estimatedWaste = (string) ($details['waste_percent'] ?? '0');

            if (Decimal::compare($estimatedWaste, (string) $maximumWaste) > 0) {
                throw ValidationException::withMessages([
                    'details.waste_percent' => 'درصد پرت برآوردی از سقف تعیین‌شده در تنظیمات تولید این فضای کاری بیشتر است.',
                ]);
            }
        }

        if (
            $item->domain_key === 'recycling'
            && $item->record_type === 'material_lot'
            && $toStatus === 'weighed'
            && ($settings['require_source_reference_before_weighing'] ?? false) === true
            && trim((string) ($details['source_reference'] ?? '')) === ''
        ) {
            throw ValidationException::withMessages([
                'details.source_reference' => 'پیش از ثبت وزن محموله، مرجع مبدأ آن طبق تنظیمات رهگیری باید ثبت شود.',
            ]);
        }

        if (
            $item->domain_key === 'medical_practice'
            && $item->record_type === 'appointment'
            && $toStatus === 'confirmed'
        ) {
            $maximumDuration = (int) ($settings['maximum_appointment_duration_minutes'] ?? 480);
            $duration = (int) ($details['duration_minutes'] ?? 0);

            if ($duration > $maximumDuration) {
                throw ValidationException::withMessages([
                    'details.duration_minutes' => 'مدت نوبت اداری از سقف تعیین‌شده در تنظیمات این مطب بیشتر است.',
                ]);
            }
        }

        if ($item->domain_key === 'contracting_projects' && $item->record_type === 'contract_record') {
            $requiredFields = match ($toStatus) {
                'approved' => [
                    'require_due_date_before_approval' => 'due_date',
                ],
                'certified' => [
                    'require_valuation_reference_before_certification' => 'valuation_reference',
                ],
                'completed' => [
                    'require_approval_reference_before_completion' => 'approval_reference',
                ],
                default => [],
            };

            foreach ($requiredFields as $setting => $field) {
                if (
                    ($settings[$setting] ?? false) === true
                    && trim((string) ($details[$field] ?? '')) === ''
                ) {
                    $labels = [
                        'due_date' => 'تاریخ هدف',
                        'valuation_reference' => 'مرجع صورت‌وضعیت',
                        'approval_reference' => 'مرجع تأیید ناظر یا کارفرما',
                    ];
                    throw ValidationException::withMessages([
                        'details.'.$field => 'طبق تنظیمات مدیریت پیمان، ثبت '.$labels[$field].' برای عبور از این مرحله الزامی است.',
                    ]);
                }
            }
        }

        if ($item->domain_key === 'general_manufacturing' && $item->record_type === 'production_job' && $toStatus === 'released') {
            if (
                ($settings['require_actual_quantity_before_release'] ?? false) === true
                && (
                    ! is_numeric($details['actual_quantity'] ?? null)
                    || Decimal::compare((string) $details['actual_quantity'], '0') < 0
                )
            ) {
                throw ValidationException::withMessages([
                    'details.actual_quantity' => 'طبق تنظیمات تولید، ثبت مقدار واقعی (حتی صفر) پیش از آزادسازی الزامی است.',
                ]);
            }

            if (
                ($settings['require_quality_reference_before_release'] ?? false) === true
                && trim((string) ($details['quality_check_reference'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'details.quality_check_reference' => 'طبق تنظیمات تولید، مرجع کنترل کیفیت پیش از آزادسازی الزامی است.',
                ]);
            }

            if (($settings['require_completed_manufacturing_order_before_release'] ?? false) === true) {
                $orderReference = trim((string) ($details['manufacturing_order_reference'] ?? ''));
                $expectedSku = strtoupper(trim((string) ($details['manufacturing_product_sku'] ?? '')));
                $actualQuantity = $details['actual_quantity'] ?? null;

                if ($orderReference === '') {
                    throw ValidationException::withMessages([
                        'details.manufacturing_order_reference' => 'برای آزادسازی، شماره سفارش تکمیل‌شده در ماژول تولید لنیا الزامی است.',
                    ]);
                }

                if ($expectedSku === '') {
                    throw ValidationException::withMessages([
                        'details.manufacturing_product_sku' => 'برای تطبیق سفارش تولید، شناسه کالای ثبت‌شده در موجودی الزامی است.',
                    ]);
                }

                if (! is_numeric($actualQuantity) || Decimal::compare((string) $actualQuantity, '0') < 0) {
                    throw ValidationException::withMessages([
                        'details.actual_quantity' => 'برای تطبیق سفارش تولید، مقدار واقعی معتبر باید ثبت شود.',
                    ]);
                }

                $manufacturingOrder = DB::table('manufacturing_production_orders as orders')
                    ->join('operations_products as products', function ($join): void {
                        $join->on('products.id', '=', 'orders.product_id')
                            ->on('products.tenant_id', '=', 'orders.tenant_id')
                            ->on('products.workspace_id', '=', 'orders.workspace_id');
                    })
                    ->where('orders.tenant_id', (int) $item->tenant_id)
                    ->where('orders.workspace_id', (int) $item->workspace_id)
                    ->where('orders.branch_id', (int) $item->branch_id)
                    ->where('orders.order_number', $orderReference)
                    ->where('orders.status', 'completed')
                    ->whereNotNull('orders.completed_at')
                    ->whereRaw('orders.produced_quantity >= orders.planned_quantity')
                    ->whereExists(function ($outputQuery): void {
                        $outputQuery->selectRaw('1')
                            ->from('manufacturing_production_outputs as outputs')
                            ->join('operations_inventory_movements as movements', function ($join): void {
                                $join->on('movements.id', '=', 'outputs.inventory_movement_id')
                                    ->on('movements.tenant_id', '=', 'outputs.tenant_id')
                                    ->on('movements.workspace_id', '=', 'outputs.workspace_id')
                                    ->on('movements.product_id', '=', 'outputs.product_id')
                                    ->on('movements.warehouse_id', '=', 'outputs.warehouse_id');
                            })
                            ->whereColumn('outputs.tenant_id', 'orders.tenant_id')
                            ->whereColumn('outputs.workspace_id', 'orders.workspace_id')
                            ->whereColumn('outputs.production_order_id', 'orders.id')
                            ->whereColumn('outputs.product_id', 'orders.product_id')
                            ->whereColumn('outputs.warehouse_id', 'orders.warehouse_id')
                            ->whereColumn('movements.quantity', 'outputs.quantity')
                            ->where('movements.type', 'manufacturing_output')
                            ->where('movements.reference_type', 'manufacturing_order')
                            ->whereColumn('movements.reference_id', 'orders.id');
                    })
                    ->first([
                        'orders.produced_quantity',
                        'products.name as product_name',
                        'products.sku as product_sku',
                    ]);

                if (! $manufacturingOrder) {
                    throw ValidationException::withMessages([
                        'details.manufacturing_order_reference' => 'سفارش تولید تکمیل‌شده‌ای با این شماره در همین شعبه و فضای کاری یافت نشد.',
                    ]);
                }

                if (
                    mb_strtolower(trim((string) $manufacturingOrder->product_name))
                    !== mb_strtolower(trim((string) ($details['product_name'] ?? '')))
                    || strtoupper(trim((string) $manufacturingOrder->product_sku)) !== $expectedSku
                ) {
                    throw ValidationException::withMessages([
                        'details.manufacturing_product_sku' => 'محصول و شناسه کالای سفارش تولید مرجع با این پرونده یکسان نیست.',
                    ]);
                }

                if (Decimal::compare((string) $manufacturingOrder->produced_quantity, (string) $actualQuantity) !== 0) {
                    throw ValidationException::withMessages([
                        'details.actual_quantity' => 'مقدار واقعی این پرونده باید دقیقاً با مقدار تولید ثبت‌شده در سفارش مرجع برابر باشد.',
                    ]);
                }
            }
        }

        if ($item->domain_key === 'catering_service' && $item->record_type === 'catering_order') {
            $requiredFields = match ($toStatus) {
                'confirmed' => [
                    'require_menu_reference_before_confirmation' => 'menu_reference',
                ],
                'preparing' => [
                    'require_preparation_reference_before_preparing' => 'preparation_reference',
                ],
                'ready' => [
                    'require_food_safety_reference_before_ready' => 'food_safety_check_reference',
                ],
                default => [],
            };

            foreach ($requiredFields as $setting => $field) {
                if (
                    ($settings[$setting] ?? false) === true
                    && trim((string) ($details[$field] ?? '')) === ''
                ) {
                    $labels = [
                        'menu_reference' => 'مرجع منو یا سفارش اقلام',
                        'preparation_reference' => 'مرجع برنامه آماده‌سازی',
                        'food_safety_check_reference' => 'مرجع کنترل ایمنی غذایی',
                    ];
                    throw ValidationException::withMessages([
                        'details.'.$field => 'طبق تنظیمات خدمات پذیرایی، ثبت '.$labels[$field].' برای عبور از این مرحله الزامی است.',
                    ]);
                }
            }
        }

        if ($item->domain_key === 'print_service' && $item->record_type === 'print_job') {
            $requiredFields = match ($toStatus) {
                'approved' => [
                    'require_file_reference_before_approval' => 'file_reference',
                    'require_promised_date_before_approval' => 'promised_date',
                ],
                'finishing' => [
                    'require_finishing_type_before_finishing' => 'finishing_type',
                ],
                default => [],
            };

            foreach ($requiredFields as $setting => $field) {
                if (
                    ($settings[$setting] ?? false) === true
                    && trim((string) ($details[$field] ?? '')) === ''
                ) {
                    $labels = [
                        'file_reference' => 'مرجع فایل سفارش',
                        'promised_date' => 'تاریخ وعده تحویل',
                        'finishing_type' => 'نوع تکمیل یا صحافی',
                    ];
                    throw ValidationException::withMessages([
                        'details.'.$field => 'طبق تنظیمات چاپخانه، ثبت '.$labels[$field].' برای عبور از این مرحله الزامی است.',
                    ]);
                }
            }
        }

        if ($item->domain_key === 'hvac_service' && $item->record_type === 'service_order') {
            $requiredFields = match ($toStatus) {
                'scheduled' => [
                    'require_site_location_before_scheduling' => 'site_location',
                ],
                'inspected' => [
                    'require_equipment_reference_before_inspection' => 'equipment_reference',
                ],
                'in_service' => [
                    'require_technician_before_service' => 'technician_name',
                ],
                default => [],
            };

            foreach ($requiredFields as $setting => $field) {
                if (
                    ($settings[$setting] ?? false) === true
                    && trim((string) ($details[$field] ?? '')) === ''
                ) {
                    $labels = [
                        'site_location' => 'محل ارائه خدمت',
                        'equipment_reference' => 'شناسه تجهیز',
                        'technician_name' => 'مسئول خدمات',
                    ];
                    throw ValidationException::withMessages([
                        'details.'.$field => 'طبق تنظیمات خدمات تأسیسات، ثبت '.$labels[$field].' برای عبور از این مرحله الزامی است.',
                    ]);
                }
            }
        }

        if ($item->domain_key === 'stone_processing' && $item->record_type === 'stone_job') {
            if (
                $toStatus === 'quoted'
                && ($settings['require_dimensions_before_quotation'] ?? false) === true
            ) {
                $hasArea = is_numeric($details['area_sqm'] ?? null)
                    && Decimal::compare((string) $details['area_sqm'], '0') > 0;
                $hasLengthAndWidth = is_numeric($details['length_mm'] ?? null)
                    && is_numeric($details['width_mm'] ?? null)
                    && Decimal::compare((string) $details['length_mm'], '0') > 0
                    && Decimal::compare((string) $details['width_mm'], '0') > 0;

                if (! $hasArea && ! $hasLengthAndWidth) {
                    throw ValidationException::withMessages([
                        'details.area_sqm' => 'برای ارائه برآورد، مساحت یا هر دو بُعد طول و عرض را ثبت کنید.',
                    ]);
                }
            }

            if (
                $toStatus === 'ready'
                && ($settings['require_quality_reference_before_ready'] ?? false) === true
                && trim((string) ($details['quality_check_reference'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'details.quality_check_reference' => 'طبق تنظیمات سفارش سنگ، مرجع کنترل کیفیت پیش از آماده تحویل الزامی است.',
                ]);
            }
        }

        if ($item->domain_key === 'after_sales' && $item->record_type === 'support_case') {
            $requiredFields = match ($toStatus) {
                'triaged' => [
                    'require_warranty_reference_before_triage' => 'warranty_reference',
                ],
                'in_service' => [
                    'require_inspection_summary_before_service' => 'inspection_summary',
                ],
                'ready' => [
                    'require_resolution_type_before_ready' => 'resolution_type',
                ],
                default => [],
            };

            foreach ($requiredFields as $setting => $field) {
                if (
                    ($settings[$setting] ?? false) === true
                    && trim((string) ($details[$field] ?? '')) === ''
                ) {
                    $labels = [
                        'warranty_reference' => 'مرجع ضمانت',
                        'inspection_summary' => 'خلاصه بررسی فنی',
                        'resolution_type' => 'نوع نتیجه خدمات',
                    ];
                    throw ValidationException::withMessages([
                        'details.'.$field => 'طبق تنظیمات خدمات پس از فروش، ثبت '.$labels[$field].' برای عبور از این مرحله الزامی است.',
                    ]);
                }
            }
        }

        if (
            $item->domain_key === 'after_sales'
            && $item->record_type === 'support_case'
            && $toStatus === 'ready'
            && ($settings['require_rma_reference_and_supplier_before_replacement'] ?? false) === true
            && ($details['resolution_type'] ?? null) === 'replacement'
        ) {
            if (trim((string) ($details['rma_reference'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'details.rma_reference' => 'طبق سیاست خدمات پس از فروش این فضای کاری، مرجع RMA پیش از آماده‌تحویل تعویض الزامی است.',
                ]);
            }

            $rmaSupplierCode = trim((string) ($details['rma_supplier_code'] ?? ''));
            $linkedRmaSupplier = $item->linked_supplier_party_id === null
                ? null
                : DB::table('operations_parties')
                    ->where('tenant_id', (int) $item->tenant_id)
                    ->where('workspace_id', (int) $item->workspace_id)
                    ->where('id', (int) $item->linked_supplier_party_id)
                    ->whereIn('type', ['supplier', 'both'])
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first(['id', 'code']);

            if (
                $rmaSupplierCode === ''
                || ! $linkedRmaSupplier
                || Str::lower(trim((string) $linkedRmaSupplier->code)) !== Str::lower($rmaSupplierCode)
            ) {
                throw ValidationException::withMessages([
                    'details.rma_supplier_code' => 'طبق سیاست خدمات پس از فروش این فضای کاری، مرکز خدمات فعال و متصل از فهرست Operations پیش از آماده‌تحویل تعویض الزامی است.',
                ]);
            }
        }

        if ($item->domain_key === 'car_wash' && $item->record_type === 'service_order') {
            if (
                $toStatus === 'assigned'
                && ($settings['require_bay_before_assignment'] ?? false) === true
                && trim((string) ($details['bay_name'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'details.bay_name' => 'طبق تنظیمات کارواش، تخصیص جایگاه پیش از تعیین وضعیت سفارش الزامی است.',
                ]);
            }

            if ($toStatus === 'in_service') {
                if (($settings['require_schedule_before_service'] ?? false) === true) {
                    $scheduledAt = trim((string) ($details['scheduled_at'] ?? ''));
                    if ($scheduledAt === '') {
                        throw ValidationException::withMessages([
                            'details.scheduled_at' => 'طبق تنظیمات کارواش، زمان برنامه‌ریزی باید پیش از شروع خدمت ثبت شود.',
                        ]);
                    }

                    $duration = trim((string) ($details['duration_minutes'] ?? ''));
                    if (preg_match('/^\\d+$/D', $duration) !== 1 || (int) $duration < 1) {
                        throw ValidationException::withMessages([
                            'details.duration_minutes' => 'طبق تنظیمات کارواش، مدت معتبر و مثبت خدمت باید پیش از شروع ثبت شود.',
                        ]);
                    }

                    try {
                        CarbonImmutable::parse($scheduledAt);
                    } catch (\Throwable) {
                        throw ValidationException::withMessages([
                            'details.scheduled_at' => 'زمان برنامه‌ریزی کارواش معتبر نیست.',
                        ]);
                    }
                }

                $requiredFields = [
                    'require_wash_staff_before_service' => 'wash_staff_reference',
                    'require_service_price_reference_before_service' => 'service_price_reference',
                ];
                foreach ($requiredFields as $setting => $field) {
                    if (
                        ($settings[$setting] ?? false) === true
                        && trim((string) ($details[$field] ?? '')) === ''
                    ) {
                        $labels = [
                            'wash_staff_reference' => 'مرجع مسئول شست‌وشو',
                            'service_price_reference' => 'مرجع قیمت خدمت',
                        ];
                        throw ValidationException::withMessages([
                            'details.'.$field => 'طبق تنظیمات کارواش، ثبت '.$labels[$field].' پیش از شروع خدمت الزامی است.',
                        ]);
                    }
                }
            }
        }

        if ($item->domain_key === 'hair_salon' && $item->record_type === 'appointment') {
            if ($toStatus === 'confirmed') {
                $maximumDuration = (int) ($settings['maximum_appointment_duration_minutes'] ?? 600);
                $duration = (int) ($details['duration_minutes'] ?? 0);

                if ($duration > $maximumDuration) {
                    throw ValidationException::withMessages([
                        'details.duration_minutes' => 'مدت رزرو از سقف تعیین‌شده در تنظیمات سالن بیشتر است.',
                    ]);
                }

                if (
                    ($settings['require_staff_schedule_reference_before_confirmation'] ?? false) === true
                    && trim((string) ($details['staff_schedule_reference'] ?? '')) === ''
                ) {
                    throw ValidationException::withMessages([
                        'details.staff_schedule_reference' => 'طبق تنظیمات سالن، مرجع برنامه کاری کارکنان باید پیش از تأیید رزرو ثبت شود.',
                    ]);
                }
            }

            if (
                $toStatus === 'in_service'
                && ($settings['require_service_price_reference_before_service'] ?? false) === true
                && trim((string) ($details['service_price_reference'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'details.service_price_reference' => 'طبق تنظیمات سالن، مرجع قیمت خدمت باید پیش از شروع ثبت شود.',
                ]);
            }
        }

        if ($item->domain_key === 'property_agency' && $item->record_type === 'property_listing') {
            if (
                $toStatus === 'negotiation'
                && ($settings['require_visit_schedule_before_negotiation'] ?? false) === true
                && trim((string) ($details['visit_at'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'details.visit_at' => 'طبق تنظیمات دفتر، زمان بازدید باید پیش از شروع مذاکره ثبت شود.',
                ]);
            }

            if (
                $toStatus === 'reserved'
                && ($settings['require_listing_reference_before_reservation'] ?? false) === true
                && trim((string) ($details['listing_reference'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'details.listing_reference' => 'طبق تنظیمات دفتر، مرجع فایل یا سند رزرو باید پیش از ثبت رزرو درج شود.',
                ]);
            }
        }

        if ($item->domain_key === 'auto_service' && $item->record_type === 'service_order') {
            $requiredFields = match ($toStatus) {
                'approved' => [
                    'require_promised_date_before_approval' => 'promised_date',
                ],
                'in_service' => [
                    'require_odometer_before_service' => 'odometer',
                ],
                default => [],
            };

            foreach ($requiredFields as $setting => $field) {
                if (
                    ($settings[$setting] ?? false) === true
                    && trim((string) ($details[$field] ?? '')) === ''
                ) {
                    $labels = [
                        'promised_date' => 'تاریخ وعده تحویل',
                        'odometer' => 'کارکرد خودرو',
                    ];

                    throw ValidationException::withMessages([
                        'details.'.$field => 'طبق تنظیمات این بسته، ثبت '.$labels[$field].' برای عبور از این مرحله الزامی است.',
                    ]);
                }
            }

            if (
                $toStatus === 'in_service'
                && ($settings['require_parts_summary_before_service'] ?? false) === true
                && trim((string) ($details['parts_summary'] ?? '')) === ''
                && ! $this->hasActiveAutoServicePartRequests($item)
            ) {
                throw ValidationException::withMessages([
                    'details.parts_summary' => 'برای شروع سرویس، یا خلاصه قطعات را ثبت کنید یا حداقل یک درخواست قطعه فعال برای همین سفارش ایجاد کنید.',
                ]);
            }
        }

        if ($item->domain_key === 'sports_facility' && $item->record_type === 'facility_booking' && $toStatus === 'confirmed') {
            $maximumDuration = (int) ($settings['maximum_booking_duration_minutes'] ?? 1440);
            $duration = (int) ($details['duration_minutes'] ?? 0);

            if ($duration > $maximumDuration) {
                throw ValidationException::withMessages([
                    'details.duration_minutes' => 'مدت رزرو از سقف تعیین‌شده در تنظیمات مجموعه ورزشی بیشتر است.',
                ]);
            }

            if (
                ($settings['require_instructor_before_confirmation'] ?? false) === true
                && trim((string) ($details['instructor_name'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'details.instructor_name' => 'طبق تنظیمات مجموعه، تعیین مربی پیش از تأیید رزرو الزامی است.',
                ]);
            }
        }

        if ($item->domain_key === 'beauty_clinic' && $item->record_type === 'appointment') {
            if ($toStatus === 'confirmed') {
                $maximumDuration = (int) ($settings['maximum_appointment_duration_minutes'] ?? 600);
                $duration = (int) ($details['duration_minutes'] ?? 0);

                if ($duration > $maximumDuration) {
                    throw ValidationException::withMessages([
                        'details.duration_minutes' => 'مدت نوبت از سقف تعیین‌شده در تنظیمات کلینیک بیشتر است.',
                    ]);
                }
            }

            if ($toStatus === 'in_service') {
                $requiredFields = [
                    'require_room_reference_before_service' => 'room_name',
                    'require_commission_policy_reference_before_service' => 'commission_policy_reference',
                ];

                foreach ($requiredFields as $setting => $field) {
                    if (
                        ($settings[$setting] ?? false) === true
                        && trim((string) ($details[$field] ?? '')) === ''
                    ) {
                        $labels = [
                            'room_name' => 'اتاق یا فضای رزرو',
                            'commission_policy_reference' => 'مرجع سیاست کارمزد کارکنان',
                        ];

                        throw ValidationException::withMessages([
                            'details.'.$field => 'طبق تنظیمات کلینیک، ثبت '.$labels[$field].' پیش از شروع خدمت الزامی است.',
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Require real, branch-scoped member attendance entries before a sports
     * booking can move into checked-in or completed state.
     */
    /**
     * A structured part request satisfies the legacy "parts summary required"
     * gate only while its own request state remains active.
     */
    private function hasActiveAutoServicePartRequests(IndustryWorkflowItem $serviceOrder): bool
    {
        $serviceOrderReference = Str::upper(trim((string) $serviceOrder->reference));
        if ($serviceOrderReference === '') {
            return false;
        }

        return IndustryWorkflowItem::query()
            ->where('tenant_id', $serviceOrder->tenant_id)
            ->where('workspace_id', $serviceOrder->workspace_id)
            ->where('branch_id', $serviceOrder->branch_id)
            ->where('domain_key', 'auto_service')
            ->where('record_type', 'part_request')
            ->where('status', 'requested')
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['details'])
            ->contains(static fn (IndustryWorkflowItem $partRequest): bool => Str::upper(trim((string) ($partRequest->details['service_order_reference'] ?? '')))
                === $serviceOrderReference
            );
    }

    private function assertSportsAttendanceTransition(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        string $toStatus,
    ): void {
        if (
            $item->domain_key !== 'sports_facility'
            || $item->record_type !== 'facility_booking'
            || $toStatus !== 'completed'
        ) {
            return;
        }

        $details = is_array($item->details) ? $item->details : [];
        $bookingReference = trim((string) ($details['booking_reference'] ?? ''));
        $bookingDate = isset($details['scheduled_at'])
            ? CarbonImmutable::parse((string) $details['scheduled_at'])->toDateString()
            : null;
        $entries = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', 'sports_facility')
            ->where('record_type', 'attendance_entry')
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['status', 'details'])
            ->filter(static fn (IndustryWorkflowItem $entry): bool => Str::lower(trim((string) ($entry->details['booking_reference'] ?? '')))
                === Str::lower($bookingReference)
            )
            ->values();

        if ($entries->isEmpty()) {
            throw ValidationException::withMessages([
                'status' => 'پیش از پایان رزرو، حداقل یک رکورد حضور واقعی برای اعضای همین جلسه لازم است.',
            ]);
        }

        $capacity = isset($details['capacity']) ? (int) $details['capacity'] : null;
        if ($capacity !== null && $entries->count() > $capacity) {
            throw ValidationException::withMessages([
                'status' => 'تعداد رکوردهای حضور از ظرفیت رزرو بیشتر است؛ ابتدا مغایرت ظرفیت را رفع کنید.',
            ]);
        }

        // Restrict the locked membership snapshot to the references actually
        // present in this booking; do not load unrelated branch memberships.
        $memberReferences = $entries
            ->map(static fn (IndustryWorkflowItem $entry): string => Str::lower(trim((string) (($entry->details ?? [])['member_reference'] ?? ''))))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $membershipsByReference = [];

        if ($memberReferences !== []) {
            $membershipReferenceExpression = match (DB::connection()->getDriverName()) {
                'mysql' => "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(industry_workflow_items.details, '$.member_reference'))))",
                'sqlite' => "LOWER(TRIM(json_extract(industry_workflow_items.details, '$.member_reference')))",
                default => null,
            };

            $membershipQuery = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'membership')
                ->orderBy('id')
                ->lockForUpdate();

            if ($membershipReferenceExpression !== null) {
                $membershipQuery->whereIn(DB::raw($membershipReferenceExpression), $memberReferences);
            }

            foreach ($membershipQuery->get(['status', 'details']) as $membershipRow) {
                $reference = Str::lower(trim((string) ($membershipRow->details['member_reference'] ?? '')));

                if ($reference !== '') {
                    $membershipsByReference[$reference][] = $membershipRow;
                }
            }
        }

        foreach ($entries as $entry) {
            $entryDetails = is_array($entry->details) ? $entry->details : [];
            $memberReference = trim((string) ($entryDetails['member_reference'] ?? ''));
            $attendanceDate = isset($entryDetails['attendance_date'])
                ? CarbonImmutable::parse((string) $entryDetails['attendance_date'])->toDateString()
                : null;
            $membershipReference = Str::lower(trim($memberReference));

            $dateMatchingMemberships = collect($membershipsByReference[$membershipReference] ?? [])
                ->filter(static function (IndustryWorkflowItem $membership) use ($attendanceDate): bool {
                    if (
                        ! in_array($membership->status, ['active', 'expired'], true)
                        || $attendanceDate === null
                    ) {
                        return false;
                    }

                    $membershipDetails = is_array($membership->details) ? $membership->details : [];

                    if (! isset($membershipDetails['start_date'], $membershipDetails['end_date'])) {
                        return false;
                    }

                    try {
                        $membershipStart = CarbonImmutable::parse((string) $membershipDetails['start_date'])->toDateString();
                        $membershipEnd = CarbonImmutable::parse((string) $membershipDetails['end_date'])->toDateString();
                    } catch (\Throwable) {
                        return false;
                    }

                    return $attendanceDate >= $membershipStart && $attendanceDate <= $membershipEnd;
                })
                ->values();

            if (
                $entry->status !== 'recorded'
                || $attendanceDate === null
                || $attendanceDate !== $bookingDate
                || $dateMatchingMemberships->count() !== 1
            ) {
                throw ValidationException::withMessages([
                    'status' => 'یکی از رکوردهای حضور با عضویت فعال یا تاریخ رزرو تطبیق ندارد؛ ابتدا اطلاعات را اصلاح کنید.',
                ]);
            }
        }
    }

    private function membership(Tenant $tenant, Workspace $workspace, User $actor): object
    {
        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();
        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        if (! $tenantMembership || ! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        return $membership;
    }

    /** @param array<string, mixed> $details */
    private function normalizeDetails(string $domain, string $recordType, array $details): array
    {
        try {
            return IndustryWorkflowCatalog::normalizeDetails($domain, $recordType, $details);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'details' => 'فیلدهای خارج از تعریف گردش‌کار ارسال شده‌اند.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws JsonException
     */
    private function payloadHash(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Canonicalizes object keys before hashing so JSON database engines that
     * reorder object properties still produce the same idempotency digest.
     *
     * @param  array<string|int, mixed>  $payload
     */
    private function canonicalPayloadHash(array $payload): string
    {
        $canonicalize = function (array $value) use (&$canonicalize): array {
            foreach ($value as $key => $nested) {
                if (is_array($nested)) {
                    $value[$key] = $canonicalize($nested);
                }
            }

            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }

            return $value;
        };

        return $this->payloadHash($canonicalize($payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function appendEvent(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        User $actor,
        string $eventType,
        ?string $fromStatus,
        string $toStatus,
        string $idempotencyKey,
        string $payloadHash,
        array $payload = [],
    ): IndustryWorkflowEvent {
        return IndustryWorkflowEvent::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'item_id' => $item->getKey(),
            'revision' => $item->revision,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $actor->getKey(),
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $payloadHash,
            'payload' => $payload,
        ]);
    }

    /**
     * Read linked lot and serial balances from the immutable inventory movement ledger.
     *
     * Industry workflows are branch-scoped, while traceability identities are
     * workspace-wide. Warehouse movements, not the identity row, determine
     * which branch currently holds each tracked unit.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function movementBasedTraceabilityLinks(
        array $definition,
        Collection $items,
        Tenant $tenant,
        Workspace $lockedWorkspace,
        Branch $lockedBranch,
        array $linkedProductsById,
        bool $canViewOperations,
    ): array {
        // The feature's earlier schema and the newer development schema use
        // different physical identity and expiry column names.
        $lotIdentityColumn = Schema::hasColumn('operations_inventory_traceability_units', 'lot_code')
            ? 'lot_code'
            : 'lot_number';
        $expiryColumn = Schema::hasColumn('operations_inventory_traceability_units', 'expiry_ai')
            ? 'expiry_ai'
            : 'expires_on';
        $kindColumn = Schema::hasColumn('operations_inventory_traceability_units', 'kind')
            ? 'kind'
            : 'tracking_mode';
        $traceabilityAllocations = static function () {
            if (Schema::hasTable('operations_inventory_traceability_events')) {
                return DB::table('operations_inventory_traceability_events as ledger_events')
                    ->select([
                        'ledger_events.tenant_id',
                        'ledger_events.workspace_id',
                        'ledger_events.traceability_unit_id',
                        DB::raw('ledger_events.inventory_movement_id as movement_id'),
                        'ledger_events.quantity',
                        'ledger_events.event_type',
                    ]);
            }

            return DB::table('operations_inventory_movement_traceability as legacy_allocations')
                ->select([
                    'legacy_allocations.tenant_id',
                    'legacy_allocations.workspace_id',
                    'legacy_allocations.traceability_unit_id',
                    'legacy_allocations.movement_id',
                    'legacy_allocations.quantity',
                    DB::raw('NULL as event_type'),
                ]);
        };

        $isInboundTraceabilityEvent = static function (?string $eventType, string $movementQuantity): bool {
            if ($eventType === 'receipt' || ($eventType !== null && str_ends_with($eventType, '_in'))) {
                return true;
            }

            if ($eventType !== null && str_ends_with($eventType, '_out')) {
                return false;
            }

            return Decimal::compare($movementQuantity, '0') > 0;
        };

        $linkedInventoryLotsByItemId = [];

        if (
            in_array($definition['key'], ['food_retail', 'recycling', 'bakery_grains'], true)
            && $canViewOperations
        ) {
            $lotCandidatesByItem = [];
            $lotPairs = [];

            foreach ($items as $workflowItem) {
                $isFoodLot = $definition['key'] === 'food_retail'
                    && in_array($workflowItem->record_type, ['food_lot', 'food_batch'], true);
                $isRecyclingLot = $definition['key'] === 'recycling'
                    && $workflowItem->record_type === 'material_lot';
                $isBakeryBatch = $definition['key'] === 'bakery_grains'
                    && $workflowItem->record_type === 'production_batch';

                if (
                    (! $isFoodLot && ! $isRecyclingLot && ! $isBakeryBatch)
                    || $workflowItem->linked_product_id === null
                ) {
                    continue;
                }

                $productId = (int) $workflowItem->linked_product_id;
                $product = $linkedProductsById[$productId] ?? null;
                $details = is_array($workflowItem->details) ? $workflowItem->details : [];
                $referenceKey = $isRecyclingLot
                    ? 'store_lot_number'
                    : ($isBakeryBatch
                        ? 'production_lot'
                        : ($workflowItem->record_type === 'food_batch' ? 'batch_reference' : 'lot_reference'));
                $expiryKey = $isRecyclingLot
                    ? null
                    : ($isBakeryBatch
                        ? 'best_before'
                        : ($workflowItem->record_type === 'food_batch' ? 'best_before' : 'expires_on'));
                $lotNumber = trim((string) ($details[$referenceKey] ?? ''));

                if (! $product || $product['trackingMode'] !== 'lot' || $lotNumber === '') {
                    continue;
                }

                $normalizedLot = Str::lower($lotNumber);
                $pairKey = $productId.'|'.$normalizedLot;
                $expectedExpiry = null;

                if ($expiryKey !== null && isset($details[$expiryKey])) {
                    try {
                        $expectedExpiry = CarbonImmutable::parse((string) $details[$expiryKey])->toDateString();
                    } catch (\Throwable) {
                        $expectedExpiry = null;
                    }
                }

                $lotCandidatesByItem[(int) $workflowItem->getKey()] = [
                    'pairKey' => $pairKey,
                    'lotNumber' => $lotNumber,
                    'expectedExpiry' => $expectedExpiry,
                ];
                $lotPairs[$pairKey] = [
                    'productId' => $productId,
                    'normalizedLot' => $normalizedLot,
                ];
            }

            if ($lotPairs !== []) {
                $traceRecords = DB::table('operations_inventory_traceability_units as trace_units')
                    ->joinSub($traceabilityAllocations(), 'trace_allocations', function ($join): void {
                        $join->on('trace_allocations.traceability_unit_id', '=', 'trace_units.id')
                            ->on('trace_allocations.tenant_id', '=', 'trace_units.tenant_id')
                            ->on('trace_allocations.workspace_id', '=', 'trace_units.workspace_id');
                    })
                    ->join('operations_inventory_movements as trace_movements', function ($join): void {
                        $join->on('trace_movements.id', '=', 'trace_allocations.movement_id')
                            ->on('trace_movements.tenant_id', '=', 'trace_allocations.tenant_id')
                            ->on('trace_movements.workspace_id', '=', 'trace_allocations.workspace_id')
                            ->on('trace_movements.product_id', '=', 'trace_units.product_id');
                    })
                    ->join('operations_warehouses as trace_warehouses', function ($join) use ($lockedBranch): void {
                        $join->on('trace_warehouses.id', '=', 'trace_movements.warehouse_id')
                            ->on('trace_warehouses.tenant_id', '=', 'trace_movements.tenant_id')
                            ->on('trace_warehouses.workspace_id', '=', 'trace_movements.workspace_id')
                            ->where('trace_warehouses.branch_id', $lockedBranch->getKey());
                    })
                    ->where('trace_units.tenant_id', $tenant->getKey())
                    ->where('trace_units.workspace_id', $lockedWorkspace->getKey())
                    ->where('trace_units.'.$kindColumn, 'lot')
                    ->whereIn(
                        'trace_units.product_id',
                        array_values(array_unique(array_column($lotPairs, 'productId'))),
                    )
                    ->where(function ($query) use ($lotPairs, $lotIdentityColumn): void {
                        foreach ($lotPairs as $pair) {
                            $query->orWhere(function ($pairQuery) use ($pair, $lotIdentityColumn): void {
                                $pairQuery->where('trace_units.product_id', $pair['productId'])
                                    ->whereRaw('LOWER(TRIM(trace_units.'.$lotIdentityColumn.')) = ?', [$pair['normalizedLot']]);
                            });
                        }
                    })
                    ->get(array_merge([
                        'trace_units.id as traceability_unit_id',
                        'trace_units.product_id',
                        DB::raw('trace_units.'.$lotIdentityColumn.' as lot_code'),
                        DB::raw('trace_units.'.$expiryColumn.' as expiry_value'),
                        'trace_allocations.quantity as allocated_quantity',
                        'trace_allocations.event_type',
                        'trace_movements.quantity as movement_quantity',
                    ], (Schema::hasColumn('operations_inventory_traceability_units', 'warehouse_id')
                        && Schema::hasColumn('operations_inventory_traceability_units', 'remaining_quantity')) ? [
                            'trace_units.remaining_quantity as snapshot_remaining',
                        ] : []));

                $traceRows = [];

                foreach ($traceRecords as $record) {
                    $pairKey = (int) $record->product_id.'|'.Str::lower((string) $record->lot_code);
                    if (! isset($lotPairs[$pairKey])) {
                        continue;
                    }

                    $unitId = (int) $record->traceability_unit_id;
                    if (! isset($traceRows[$pairKey])) {
                        $traceRows[$pairKey] = [
                            'canonicalLotNumber' => (string) $record->lot_code,
                            'units' => [],
                        ];
                    }

                    if (! isset($traceRows[$pairKey]['units'][$unitId])) {
                        $expiry = null;
                        $encodedExpiry = $record->expiry_value;

                        if (is_string($encodedExpiry) && trim($encodedExpiry) !== '') {
                            try {
                                if (preg_match('/^\d{6}$/', $encodedExpiry) === 1) {
                                    $parsedExpiry = CarbonImmutable::createFromFormat('!ymd', $encodedExpiry);
                                    $expiry = $parsedExpiry === false ? null : $parsedExpiry->toDateString();
                                } else {
                                    $expiry = CarbonImmutable::parse($encodedExpiry)->toDateString();
                                }
                            } catch (\Throwable) {
                                $expiry = null;
                            }
                        }

                        $traceRows[$pairKey]['units'][$unitId] = [
                            'expiry' => $expiry,
                            'quantity' => '0.0000',
                        ];
                    }

                    $currentQuantity = $traceRows[$pairKey]['units'][$unitId]['quantity'];
                    $allocationQuantity = (string) $record->allocated_quantity;
                    $traceRows[$pairKey]['units'][$unitId]['quantity'] = (Schema::hasColumn('operations_inventory_traceability_units', 'warehouse_id')
                        && Schema::hasColumn('operations_inventory_traceability_units', 'remaining_quantity'))
                        ? Decimal::add((string) $record->snapshot_remaining, '0')
                        : ($isInboundTraceabilityEvent(
                            $record->event_type === null ? null : (string) $record->event_type,
                            (string) $record->movement_quantity,
                        )
                            ? Decimal::add($currentQuantity, $allocationQuantity)
                            : Decimal::subtract($currentQuantity, $allocationQuantity));
                }

                $today = CarbonImmutable::today()->toDateString();

                foreach ($lotCandidatesByItem as $itemId => $candidate) {
                    $traceRow = $traceRows[$candidate['pairKey']] ?? null;

                    if ($traceRow === null) {
                        $linkedInventoryLotsByItemId[$itemId] = [
                            'matched' => false,
                            'lotNumber' => $candidate['lotNumber'],
                            'traceUnitCount' => 0,
                            'physicalRemaining' => '0.0000',
                            'earliestExpiry' => null,
                            'latestExpiry' => null,
                            'expiredRemaining' => '0.0000',
                            'expiredUnitCount' => 0,
                            'expiryMismatch' => null,
                        ];

                        continue;
                    }

                    $physicalRemaining = '0.0000';
                    $expiredRemaining = '0.0000';
                    $expiryDates = [];
                    $expiredUnitCount = 0;

                    foreach ($traceRow['units'] as $unit) {
                        $quantity = (string) $unit['quantity'];
                        $physicalRemaining = Decimal::add($physicalRemaining, $quantity);
                        $expiry = $unit['expiry'];

                        if ($expiry !== null) {
                            $expiryDates[] = $expiry;

                            if ($expiry < $today && Decimal::compare($quantity, '0') > 0) {
                                $expiredRemaining = Decimal::add($expiredRemaining, $quantity);
                                $expiredUnitCount++;
                            }
                        }
                    }

                    sort($expiryDates);
                    $earliestExpiry = $expiryDates[0] ?? null;
                    $latestExpiry = $expiryDates === [] ? null : $expiryDates[count($expiryDates) - 1];
                    $expectedExpiry = $candidate['expectedExpiry'];

                    $linkedInventoryLotsByItemId[$itemId] = [
                        'matched' => true,
                        'lotNumber' => $traceRow['canonicalLotNumber'],
                        'traceUnitCount' => count($traceRow['units']),
                        'physicalRemaining' => Decimal::add($physicalRemaining, '0'),
                        'earliestExpiry' => $earliestExpiry,
                        'latestExpiry' => $latestExpiry,
                        'expiredRemaining' => Decimal::add($expiredRemaining, '0'),
                        'expiredUnitCount' => $expiredUnitCount,
                        'expiryMismatch' => $expectedExpiry !== null
                            && ($earliestExpiry !== $expectedExpiry || $latestExpiry !== $expectedExpiry),
                    ];
                }
            }
        }

        $linkedInventorySerialByItemId = [];

        if ($definition['key'] === 'after_sales' && $canViewOperations) {
            $serialCandidatesByItem = [];
            $serialPairs = [];

            foreach ($items as $workflowItem) {
                if ($workflowItem->record_type !== 'support_case') {
                    continue;
                }

                $itemId = (int) $workflowItem->getKey();
                $linkedInventorySerialByItemId[$itemId] = [
                    'matched' => false,
                    'traceUnitCount' => 0,
                    'physicalRemaining' => '0.0000',
                ];

                if ($workflowItem->linked_product_id === null) {
                    continue;
                }

                $productId = (int) $workflowItem->linked_product_id;
                $product = $linkedProductsById[$productId] ?? null;

                if (! $product || $product['trackingMode'] !== 'serial') {
                    continue;
                }

                $details = is_array($workflowItem->details) ? $workflowItem->details : [];
                $serialNumber = trim((string) ($details['serial_number'] ?? ''));

                if ($serialNumber === '') {
                    continue;
                }

                $normalizedSerialNumber = Str::lower($serialNumber);
                $pairKey = $productId.'|'.$normalizedSerialNumber;
                $serialCandidatesByItem[$itemId] = ['pairKey' => $pairKey];
                $serialPairs[$pairKey] = [
                    'productId' => $productId,
                    'serialNumber' => $normalizedSerialNumber,
                ];
            }

            if ($serialPairs !== []) {
                $serialRecords = DB::table('operations_inventory_traceability_units as trace_units')
                    ->joinSub($traceabilityAllocations(), 'trace_allocations', function ($join): void {
                        $join->on('trace_allocations.traceability_unit_id', '=', 'trace_units.id')
                            ->on('trace_allocations.tenant_id', '=', 'trace_units.tenant_id')
                            ->on('trace_allocations.workspace_id', '=', 'trace_units.workspace_id');
                    })
                    ->join('operations_inventory_movements as trace_movements', function ($join): void {
                        $join->on('trace_movements.id', '=', 'trace_allocations.movement_id')
                            ->on('trace_movements.tenant_id', '=', 'trace_allocations.tenant_id')
                            ->on('trace_movements.workspace_id', '=', 'trace_allocations.workspace_id')
                            ->on('trace_movements.product_id', '=', 'trace_units.product_id');
                    })
                    ->join('operations_warehouses as trace_warehouses', function ($join) use ($lockedBranch): void {
                        $join->on('trace_warehouses.id', '=', 'trace_movements.warehouse_id')
                            ->on('trace_warehouses.tenant_id', '=', 'trace_movements.tenant_id')
                            ->on('trace_warehouses.workspace_id', '=', 'trace_movements.workspace_id')
                            ->where('trace_warehouses.branch_id', $lockedBranch->getKey());
                    })
                    ->where('trace_units.tenant_id', $tenant->getKey())
                    ->where('trace_units.workspace_id', $lockedWorkspace->getKey())
                    ->where('trace_units.kind', 'serial')
                    ->whereIn(
                        'trace_units.product_id',
                        array_values(array_unique(array_column($serialPairs, 'productId'))),
                    )
                    ->where(function ($query) use ($serialPairs): void {
                        foreach ($serialPairs as $pair) {
                            $query->orWhere(function ($pairQuery) use ($pair): void {
                                $pairQuery->where('trace_units.product_id', $pair['productId'])
                                    ->whereRaw('LOWER(TRIM(trace_units.identifier)) = ?', [$pair['serialNumber']]);
                            });
                        }
                    })
                    ->get(array_merge([
                        'trace_units.id as traceability_unit_id',
                        'trace_units.product_id',
                        'trace_units.identifier',
                        'trace_allocations.quantity as allocated_quantity',
                        'trace_allocations.event_type',
                        'trace_movements.quantity as movement_quantity',
                    ], (Schema::hasColumn('operations_inventory_traceability_units', 'warehouse_id')
                        && Schema::hasColumn('operations_inventory_traceability_units', 'remaining_quantity')) ? [
                            'trace_units.remaining_quantity as snapshot_remaining',
                        ] : []));

                $serialTraceByPair = [];

                foreach ($serialRecords as $record) {
                    $pairKey = (int) $record->product_id.'|'.Str::lower(trim((string) $record->identifier));

                    if (! isset($serialPairs[$pairKey])) {
                        continue;
                    }

                    $unitId = (int) $record->traceability_unit_id;
                    if (! isset($serialTraceByPair[$pairKey])) {
                        $serialTraceByPair[$pairKey] = ['units' => []];
                    }
                    if (! isset($serialTraceByPair[$pairKey]['units'][$unitId])) {
                        $serialTraceByPair[$pairKey]['units'][$unitId] = '0.0000';
                    }

                    $currentQuantity = $serialTraceByPair[$pairKey]['units'][$unitId];
                    $allocationQuantity = (string) $record->allocated_quantity;
                    $serialTraceByPair[$pairKey]['units'][$unitId] = (Schema::hasColumn('operations_inventory_traceability_units', 'warehouse_id')
                        && Schema::hasColumn('operations_inventory_traceability_units', 'remaining_quantity'))
                        ? Decimal::add((string) $record->snapshot_remaining, '0')
                        : ($isInboundTraceabilityEvent(
                            $record->event_type === null ? null : (string) $record->event_type,
                            (string) $record->movement_quantity,
                        )
                            ? Decimal::add($currentQuantity, $allocationQuantity)
                            : Decimal::subtract($currentQuantity, $allocationQuantity));
                }

                foreach ($serialCandidatesByItem as $itemId => $candidate) {
                    $traceRow = $serialTraceByPair[$candidate['pairKey']] ?? null;

                    if ($traceRow === null) {
                        continue;
                    }

                    $physicalRemaining = '0.0000';
                    foreach ($traceRow['units'] as $quantity) {
                        $physicalRemaining = Decimal::add($physicalRemaining, (string) $quantity);
                    }

                    $linkedInventorySerialByItemId[$itemId] = [
                        'matched' => true,
                        'traceUnitCount' => count($traceRow['units']),
                        'physicalRemaining' => Decimal::add($physicalRemaining, '0'),
                    ];
                }
            }
        }

        return [$linkedInventoryLotsByItemId, $linkedInventorySerialByItemId];
    }
}
