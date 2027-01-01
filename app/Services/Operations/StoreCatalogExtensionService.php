<?php

namespace App\Services\Operations;

use App\Models\AuditEvent;
use App\Models\User;
use App\Support\Financial\CurrencyPolicy;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Workspaces\AutomaticBusinessResourceCodeGenerator;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreCatalogExtensionService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly AutomaticBusinessResourceCodeGenerator $resourceCodes,
        private readonly ProductBarcodeRegistrySynchronizer $productBarcodeRegistry,
        private readonly CurrencyPolicy $currencyPolicy,
    ) {}

    /**
     * Read a bounded Store price-list directory without exposing internal selectors.
     * Financial unit prices are included only for readers with finance.view/manage.
     *
     * @return array{total: int, truncated: bool, financials_visible: bool, lists: list<array<string, mixed>>}
     */
    public function assistantPriceLists(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $allowedBranchIds] = $this->context($workspaceId, $actor);
        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $canViewFinancials = is_string($workspaceRole) && (
            $this->permissions->allows($workspaceRole, 'finance.view', (int) $workspace->getKey())
            || $this->permissions->allows($workspaceRole, 'finance.manage', (int) $workspace->getKey())
        );

        $query = DB::table('operations_price_lists as lists')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'lists.branch_id')
                    ->on('branches.tenant_id', '=', 'lists.tenant_id')
                    ->on('branches.workspace_id', '=', 'lists.workspace_id');
            })
            ->where('lists.tenant_id', $tenant->getKey())
            ->where('lists.workspace_id', $workspace->getKey())
            ->when($allowedBranchIds !== null, fn ($builder) => $builder->where(
                fn ($scope) => $scope->whereNull('lists.branch_id')
                    ->orWhereIn('lists.branch_id', $allowedBranchIds),
            ));

        $total = (clone $query)->count();
        $rows = (clone $query)
            ->orderByDesc('lists.updated_at')
            ->orderByDesc('lists.id')
            ->limit(21)
            ->get([
                'lists.id',
                'lists.code',
                'lists.name',
                'lists.currency',
                'lists.branch_id',
                'lists.valid_from',
                'lists.valid_until',
                'lists.status',
                'branches.name as branch_name',
            ]);

        $lists = $rows->take(20)->map(function (object $list) use ($tenant, $workspace, $canViewFinancials): array {
            $itemsQuery = DB::table('operations_price_list_items as items')
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'items.product_id')
                        ->on('products.tenant_id', '=', 'items.tenant_id')
                        ->on('products.workspace_id', '=', 'items.workspace_id');
                })
                ->where('items.tenant_id', $tenant->getKey())
                ->where('items.workspace_id', $workspace->getKey())
                ->where('items.price_list_id', $list->id);

            $itemsTotal = (clone $itemsQuery)->count();
            $itemColumns = ['products.sku', 'products.name'];
            if ($canViewFinancials) {
                $itemColumns[] = 'items.unit_price';
            }

            $items = (clone $itemsQuery)
                ->orderBy('products.sku')
                ->limit(51)
                ->get($itemColumns)
                ->take(50)
                ->map(static function (object $item) use ($canViewFinancials): array {
                    $result = [
                        'sku' => (string) $item->sku,
                        'name' => mb_substr((string) $item->name, 0, 180, 'UTF-8'),
                    ];

                    if ($canViewFinancials) {
                        $result['unit_price'] = (string) $item->unit_price;
                    }

                    return $result;
                })
                ->values()
                ->all();

            return [
                'code' => (string) $list->code,
                'name' => mb_substr((string) $list->name, 0, 140, 'UTF-8'),
                'currency' => strtoupper((string) $list->currency),
                'branch_name' => mb_substr((string) ($list->branch_name ?? 'همه شعب'), 0, 150, 'UTF-8'),
                'valid_from' => $list->valid_from === null ? '' : (string) $list->valid_from,
                'valid_until' => $list->valid_until === null ? '' : (string) $list->valid_until,
                'status' => (string) $list->status,
                'items_total' => $itemsTotal,
                'items_truncated' => $itemsTotal > count($items),
                'items' => $items,
            ];
        })->values()->all();

        return [
            'total' => $total,
            'truncated' => $total > count($lists),
            'financials_visible' => $canViewFinancials,
            'lists' => $lists,
        ];
    }

    /**
     * Return a bounded, branch-scoped count-only summary of Store stock reservations.
     *
     * @return array{
     *   total: int,
     *   truncated: bool,
     *   branches: list<array{
     *     branch_name: string,
     *     total_reservations: int,
     *     reserved_count: int,
     *     released_count: int,
     *     consumed_count: int
     *   }>
     * }
     */
    public function assistantStockReservationSummary(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $allowedBranchIds] = $this->context($workspaceId, $actor);

        $reservations = DB::table('operations_stock_reservations as reservations')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'reservations.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'reservations.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'reservations.workspace_id');
            })
            ->where('reservations.tenant_id', $tenant->getKey())
            ->where('reservations.workspace_id', $workspace->getKey())
            ->when($allowedBranchIds !== null, fn ($builder) => $builder->where(
                fn ($scope) => $scope->whereNull('warehouses.branch_id')
                    ->orWhereIn('warehouses.branch_id', $allowedBranchIds),
            ));

        $branchGroups = (clone $reservations)
            ->select('warehouses.branch_id')
            ->groupBy('warehouses.branch_id');

        $total = (int) DB::query()
            ->fromSub($branchGroups, 'reservation_branch_groups')
            ->count();

        $rows = (clone $reservations)
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'warehouses.branch_id')
                    ->on('branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'warehouses.workspace_id');
            })
            ->select('warehouses.branch_id')
            ->selectRaw("COALESCE(MAX(branches.name), 'همه شعب') AS branch_name")
            ->selectRaw('COUNT(*) AS total_reservations')
            ->selectRaw(
                "SUM(CASE WHEN reservations.status = 'reserved' AND reservations.released_at IS NULL AND reservations.consumed_at IS NULL THEN 1 ELSE 0 END) AS reserved_count",
            )
            ->selectRaw(
                "SUM(CASE WHEN reservations.status = 'released' OR reservations.released_at IS NOT NULL THEN 1 ELSE 0 END) AS released_count",
            )
            ->selectRaw(
                "SUM(CASE WHEN reservations.status = 'consumed' OR reservations.consumed_at IS NOT NULL THEN 1 ELSE 0 END) AS consumed_count",
            )
            ->groupBy('warehouses.branch_id')
            ->orderBy('branch_name')
            ->limit(51)
            ->get()
            ->take(50)
            ->map(static fn (object $row): array => [
                'branch_name' => mb_substr((string) $row->branch_name, 0, 150, 'UTF-8'),
                'total_reservations' => (int) $row->total_reservations,
                'reserved_count' => (int) $row->reserved_count,
                'released_count' => (int) $row->released_count,
                'consumed_count' => (int) $row->consumed_count,
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($rows),
            'branches' => $rows,
        ];
    }

    private function context(
        int $workspaceId,
        User $actor,
        bool $write = false,
        ?int $requiredBranchId = null,
    ): array {
        $tenant = $this->currentTenant->require();
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);

        if ($write) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->firstOrFail();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $tenantMembership = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()
            && DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

        $membership = $tenantMembership
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->first(['id']);

        abort_unless($organization, 404);

        $workspaceRole = (string) $membership->role;
        $canViewWorkspace = $this->permissions->allows($workspaceRole, 'operations.view', (int) $workspace->getKey());
        $canManageWorkspace = $this->permissions->allows($workspaceRole, 'operations.manage', (int) $workspace->getKey());

        $branchCanManage = $write && $requiredBranchId !== null
            && $this->canManageBranch(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $requiredBranchId,
                (int) $actor->getKey(),
            );

        if ($write && ! $canManageWorkspace && ! $branchCanManage) {
            throw new AuthorizationException('برای مدیریت کاتالوگ و موجودی مجوز عملیات لازم است.');
        }
        if (! $write && ! $canViewWorkspace) {
            $hasBranchAccess = DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

            if (! $hasBranchAccess) {
                throw new AuthorizationException('برای مشاهده کاتالوگ، عضویت مجاز لازم است.');
            }
        }

        if ($write) {
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        }

        $hasAnyBranchMembership = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        $isOrganizationManager = DB::table('branch_memberships as membership')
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
            ->where('branches.organization_id', $organization->id)
            ->exists();

        $canViewAllBranches = in_array($workspaceRole, ['owner', 'admin', 'manager'], true)
            || (! $hasAnyBranchMembership && $canViewWorkspace)
            || $isOrganizationManager;

        $allowedBranchIds = $canViewAllBranches ? null : DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        return [$tenant, $workspace, $allowedBranchIds];
    }

    private function isOrganizationManagerForOrganization(
        int $tenantId,
        int $workspaceId,
        int $actorId,
        int $organizationId,
    ): bool {
        return DB::table('branch_memberships as membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'membership.branch_id')
                    ->on('branches.tenant_id', '=', 'membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'membership.workspace_id');
            })
            ->where('membership.tenant_id', $tenantId)
            ->where('membership.workspace_id', $workspaceId)
            ->where('membership.user_id', $actorId)
            ->where('membership.role', 'organization_manager')
            ->where('membership.status', 'active')
            ->where('branches.organization_id', $organizationId)
            ->where('branches.status', 'active')
            ->exists();
    }

    private function canManageBranch(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        int $actorId,
    ): bool {
        $branch = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $branchId)
            ->where('status', 'active')
            ->first(['id', 'organization_id']);

        if (! $branch) {
            return false;
        }

        $isBranchManager = DB::table('branch_memberships')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->where('user_id', $actorId)
            ->where('role', 'branch_manager')
            ->where('status', 'active')
            ->exists();

        return $isBranchManager || $this->isOrganizationManagerForOrganization(
            $tenantId,
            $workspaceId,
            $actorId,
            (int) $branch->organization_id,
        );
    }

    private function assertBranchManage(int $tenantId, int $workspaceId, int $branchId, User $actor): void
    {
        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (! $this->permissions->allows((string) $workspaceRole, 'operations.manage', $workspaceId)
            && ! $this->canManageBranch($tenantId, $workspaceId, $branchId, (int) $actor->getKey())) {
            throw new AuthorizationException('مجوز مدیریت موجودی این شعبه را ندارید.');
        }

        abort_unless(
            DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists(),
            404,
        );
    }

    private function key(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $key) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای درخواست معتبر نیست.',
            ]);
        }
    }

    private function syncPrimaryBarcodeRegistry(
        int $tenantId,
        int $workspaceId,
        object $product,
        string $previousValue,
        User $actor,
        string $idempotencyKey,
    ): void {
        if (trim((string) ($product->barcode ?? '')) !== '') {
            $this->productBarcodeRegistry->ensureLegacyPrimaryBarcode(
                $tenantId,
                $workspaceId,
                $product,
                $actor,
                $idempotencyKey,
                $previousValue,
            );

            return;
        }

        $removedBarcode = $this->productBarcodeRegistry->deactivateLegacyPrimaryBarcode(
            $tenantId,
            $workspaceId,
            (int) $product->id,
            $previousValue,
            $actor,
            $idempotencyKey,
            'store_catalog_update',
        );

        if ($removedBarcode !== null) {
            $this->audit(
                $tenantId,
                $workspaceId,
                $actor,
                'operations.product.barcode.removed',
                'operations_product',
                (int) $product->id,
                [
                    'barcode_id' => $removedBarcode['barcode_id'],
                    'value_hash' => $removedBarcode['value_hash'],
                    'source' => $removedBarcode['source'],
                ],
            );
        }
    }

    private function audit(int $tenantId, int $workspaceId, User $actor, string $event, string $subject, int $id, array $metadata = []): void
    {
        if (array_key_exists('branch_id', $metadata) && $metadata['branch_id'] !== null) {
            $branchId = filter_var($metadata['branch_id'], FILTER_VALIDATE_INT);

            if ($branchId === false || $branchId < 1 || ! DB::table('branches')
                ->where('id', $branchId)
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->exists()) {
                throw new AuthorizationException('Audit branch does not belong to the active Tenant and Workspace.');
            }

            $metadata['branch_id'] = $branchId;
        }

        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actor->getKey(),
            'event_key' => $event,
            'subject_type' => $subject,
            'subject_id' => $id,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    private function resolveMeasurementUnit(
        int $tenantId,
        int $workspaceId,
        string $name,
        ?object $currentProductUnit = null,
    ): object {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 32) {
            throw ValidationException::withMessages([
                'unit' => 'نام واحد اندازه‌گیری باید بین ۱ تا ۳۲ نویسه باشد.',
            ]);
        }

        if ($currentProductUnit && (string) $currentProductUnit->name === $name) {
            return $currentProductUnit;
        }

        $activeUnit = DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('name', $name)
            ->where('status', 'active')
            ->orderBy('id')
            ->first();

        if ($activeUnit) {
            return $activeUnit;
        }

        $code = 'legacy-'.substr(hash('sha256', $name), 0, 24);

        DB::table('operations_units')->insertOrIgnore([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'code' => $code,
            'name' => $name,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unit = DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('code', $code)
            ->first();

        if (! $unit || $unit->status !== 'active') {
            throw ValidationException::withMessages([
                'unit' => 'واحد انتخاب‌شده غیرفعال است؛ ابتدا آن را فعال کنید یا واحد دیگری انتخاب کنید.',
            ]);
        }

        return $unit;
    }

    private function recordProductEvent(
        int $tenantId,
        int $workspaceId,
        int $productId,
        User $actor,
        string $eventKey,
        ?int $fromRevision,
        int $toRevision,
        string $idempotencyKey,
        string $payloadHash,
        array $metadata = [],
    ): void {
        DB::table('operations_product_catalog_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'product_id' => $productId,
            'actor_user_id' => $actor->getKey(),
            'event_key' => $eventKey,
            'from_revision' => $fromRevision,
            'to_revision' => $toRevision,
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $payloadHash,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Return a bounded, workspace-scoped product catalogue for read-only consumers.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listCatalogProducts(int $workspaceId, User $actor, array $filters = []): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor);

        $searchValue = $filters['q'] ?? '';
        $status = $filters['status'] ?? 'active';
        $type = $filters['type'] ?? '';
        $sort = $filters['sort'] ?? 'name';
        $page = filter_var($filters['page'] ?? 1, FILTER_VALIDATE_INT);
        $perPage = filter_var($filters['per_page'] ?? 15, FILTER_VALIDATE_INT);

        if (! is_string($searchValue)
            || ! is_string($status)
            || ! is_string($type)
            || ! is_string($sort)
            || $page === false
            || $perPage === false
            || $page < 1
            || $page > 1000
            || $perPage < 1
            || $perPage > 25
            || ! in_array($status, ['active', 'inactive'], true)
            || ! in_array($type, ['', 'product', 'service'], true)
            || ! in_array($sort, ['name', 'sku', 'newest'], true)) {
            throw ValidationException::withMessages([
                'filters' => 'فیلترهای کاتالوگ محصول معتبر نیستند.',
            ]);
        }

        $search = mb_substr(trim($searchValue), 0, 100);

        $productsQuery = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', $status)
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search): void {
                $nested->where('name', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%')
                    ->orWhere('barcode', 'like', '%'.$search.'%');
            }));

        match ($sort) {
            'sku' => $productsQuery->orderBy('sku')->orderBy('id'),
            'newest' => $productsQuery->orderByDesc('id'),
            default => $productsQuery->orderBy('name')->orderBy('id'),
        };

        $productPage = $productsQuery->paginate(
            $perPage,
            ['id', 'sku', 'barcode', 'name', 'type', 'unit', 'track_inventory', 'status'],
            'page',
            $page,
        );

        return [
            'workspace_name' => (string) $workspace->name,
            'total' => $productPage->total(),
            'current_page' => $productPage->currentPage(),
            'per_page' => $productPage->perPage(),
            'last_page' => $productPage->lastPage(),
            'has_more_pages' => $productPage->hasMorePages(),
            'products' => $productPage->getCollection()->map(static fn (object $product): array => [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'sku' => (string) $product->sku,
                'barcode' => (string) ($product->barcode ?? ''),
                'type' => (string) $product->type,
                'unit' => (string) $product->unit,
                'tracks_inventory' => (bool) $product->track_inventory,
                'status' => (string) $product->status,
            ])->values()->all(),
        ];
    }

    public function catalogData(int $workspaceId, User $actor, array $filters = []): array
    {
        [$tenant, $workspace, $allowedBranchIds] = $this->context($workspaceId, $actor);
        $branchFilter = isset($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        if ($branchFilter !== null) {
            $branchExists = DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $branchFilter)
                ->where('status', 'active')
                ->exists();

            if (! $branchExists || ($allowedBranchIds !== null && ! in_array($branchFilter, $allowedBranchIds, true))) {
                abort(404);
            }
        }
        $visibleBranchIds = $branchFilter !== null ? [$branchFilter] : $allowedBranchIds;
        $search = mb_substr(trim((string) ($filters['q'] ?? '')), 0, 100);
        $statusFilter = (string) ($filters['status'] ?? '');
        $typeFilter = (string) ($filters['type'] ?? '');
        $categoryFilter = isset($filters['category_id']) ? (int) $filters['category_id'] : null;
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(10, (int) ($filters['per_page'] ?? 50)));
        $sort = (string) ($filters['sort'] ?? 'name');
        if (! in_array($statusFilter, ['', 'active', 'inactive'], true)
            || ! in_array($typeFilter, ['', 'product', 'service'], true)
            || ! in_array($sort, ['name', 'sku', 'newest'], true)) {
            throw ValidationException::withMessages([
                'filters' => 'فیلتر یا مرتب‌سازی کاتالوگ معتبر نیست.',
            ]);
        }
        $warehouses = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($visibleBranchIds !== null, fn ($query) => $query->whereIn('branch_id', $visibleBranchIds))
            ->orderBy('name')
            ->get(['id', 'branch_id', 'code', 'name']);

        $balances = DB::table('operations_stock_balances as balances')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'balances.product_id')
                    ->on('products.tenant_id', '=', 'balances.tenant_id')
                    ->on('products.workspace_id', '=', 'balances.workspace_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'balances.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'balances.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'balances.workspace_id');
            })
            ->where('balances.tenant_id', $tenant->getKey())
            ->where('balances.workspace_id', $workspace->getKey())
            ->when($visibleBranchIds !== null, fn ($query) => $query->whereIn('warehouses.branch_id', $visibleBranchIds))
            ->get([
                'balances.id', 'balances.product_id', 'balances.warehouse_id',
                'balances.quantity', 'balances.reserved_quantity',
                'products.name as product_name', 'products.sku', 'products.barcode',
                'warehouses.name as warehouse_name', 'warehouses.branch_id',
            ])
            ->map(fn (object $balance): array => [
                'id' => (int) $balance->id,
                'productId' => (int) $balance->product_id,
                'warehouseId' => (int) $balance->warehouse_id,
                'branchId' => $balance->branch_id === null ? null : (int) $balance->branch_id,
                'productName' => $balance->product_name,
                'sku' => $balance->sku,
                'barcode' => $balance->barcode,
                'warehouseName' => $balance->warehouse_name,
                'quantity' => (string) $balance->quantity,
                'reservedQuantity' => (string) $balance->reserved_quantity,
                'availableQuantity' => Decimal::subtract((string) $balance->quantity, (string) $balance->reserved_quantity),
            ])->values();

        $priceLists = DB::table('operations_price_lists')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($visibleBranchIds !== null, fn ($query) => $query->where(function ($nested) use ($visibleBranchIds): void {
                $nested->whereNull('branch_id')->orWhereIn('branch_id', $visibleBranchIds);
            }))
            ->orderBy('name')
            ->get();

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $canManageWorkspaceCatalog = $this->permissions->allows((string) $workspaceRole, 'operations.manage', (int) $workspace->getKey());
        $canViewFinance = $workspaceRole !== null && (
            $this->permissions->allows((string) $workspaceRole, 'finance.view', (int) $workspace->getKey())
            || $this->permissions->allows((string) $workspaceRole, 'finance.manage', (int) $workspace->getKey())
        );

        $priceItems = DB::table('operations_price_list_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('price_list_id', $priceLists->pluck('id'))
            ->get([
                'price_list_id',
                'product_id',
                ...($canViewFinance ? ['unit_price'] : []),
            ])
            ->groupBy('price_list_id');

        $branchMemberships = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->get(['branch_id', 'role']);
        $organizationId = (int) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->value('id');
        $isOrganizationManager = $organizationId > 0
            && $this->isOrganizationManagerForOrganization(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                $organizationId,
            );

        $manageableBranchIds = $isOrganizationManager
            ? DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->orderBy('id')
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
            : $branchMemberships
                ->where('role', 'branch_manager')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

        $branches = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($visibleBranchIds !== null, fn ($query) => $query->whereIn('id', $visibleBranchIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $salesOrders = DB::table('operations_sales_orders as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->leftJoin('operations_parties as parties', function ($join): void {
                $join->on('parties.id', '=', 'orders.party_id')
                    ->on('parties.tenant_id', '=', 'orders.tenant_id')
                    ->on('parties.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('orders.tenant_id', $tenant->getKey())
            ->where('orders.workspace_id', $workspace->getKey())
            ->when($visibleBranchIds !== null, fn ($query) => $query->whereIn('warehouses.branch_id', $visibleBranchIds))
            ->orderByDesc('orders.id')
            ->limit(100)
            ->get([
                'orders.id',
                'orders.number',
                'orders.status',
                'orders.total_amount',
                'orders.currency',
                'orders.created_at',
                'orders.warehouse_id',
                'warehouses.branch_id',
                'warehouses.name as warehouse_name',
                'parties.name as customer_name',
            ]);

        $orderIds = $salesOrders->pluck('id');
        $stockReservationRows = DB::table('operations_stock_reservations as reservations')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'reservations.product_id')
                    ->on('products.tenant_id', '=', 'reservations.tenant_id')
                    ->on('products.workspace_id', '=', 'reservations.workspace_id');
            })
            ->where('reservations.tenant_id', $tenant->getKey())
            ->where('reservations.workspace_id', $workspace->getKey())
            ->whereIn('reservations.sale_order_id', $orderIds)
            ->orderBy('reservations.id')
            ->get([
                'reservations.id',
                'reservations.sale_order_id',
                'reservations.product_id',
                'reservations.warehouse_id',
                'reservations.quantity',
                'reservations.status',
                'reservations.created_at',
                'reservations.released_at',
                'reservations.consumed_at',
                'products.name as product_name',
                'products.sku',
            ]);

        $reservationEvents = DB::table('operations_stock_reservation_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->whereIn('events.reservation_id', $stockReservationRows->pluck('id'))
            ->orderBy('events.occurred_at')
            ->get([
                'events.id',
                'events.reservation_id',
                'events.from_status',
                'events.to_status',
                'events.event_key',
                'events.request_key',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->groupBy('reservation_id');

        $stockReservations = $stockReservationRows->groupBy('sale_order_id');

        $salesOrders = $salesOrders->map(function (object $order) use (
            $stockReservations,
            $reservationEvents,
            $manageableBranchIds,
            $canManageWorkspaceCatalog,
            $canViewFinance,
        ): array {
            $branchId = $order->branch_id === null ? null : (int) $order->branch_id;

            return [
                'id' => (int) $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'totalAmount' => $canViewFinance ? (string) $order->total_amount : null,
                'currency' => $order->currency,
                'createdAt' => $order->created_at,
                'warehouseId' => (int) $order->warehouse_id,
                'warehouseName' => $order->warehouse_name,
                'branchId' => $branchId,
                'customerName' => $order->customer_name,
                'canManageStock' => $canManageWorkspaceCatalog
                    || ($branchId !== null && in_array($branchId, $manageableBranchIds, true)),
                'reservations' => $stockReservations->get($order->id, collect())->map(function (object $reservation) use ($reservationEvents): array {
                    return [
                        'id' => (int) $reservation->id,
                        'productId' => (int) $reservation->product_id,
                        'productName' => $reservation->product_name,
                        'sku' => $reservation->sku,
                        'warehouseId' => (int) $reservation->warehouse_id,
                        'quantity' => (string) $reservation->quantity,
                        'status' => $reservation->status,
                        'createdAt' => $reservation->created_at,
                        'releasedAt' => $reservation->released_at,
                        'consumedAt' => $reservation->consumed_at,
                        'events' => $reservationEvents->get($reservation->id, collect())->map(fn (object $event): array => [
                            'id' => (int) $event->id,
                            'fromStatus' => $event->from_status,
                            'toStatus' => $event->to_status,
                            'eventKey' => $event->event_key,
                            'requestKey' => $event->request_key,
                            'actorName' => $event->actor_name,
                            'occurredAt' => $event->occurred_at,
                        ])->values(),
                    ];
                })->values(),
            ];
        })->values();

        $productsQuery = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search): void {
                $nested->where('name', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%')
                    ->orWhere('barcode', 'like', '%'.$search.'%');
            }))
            ->when($categoryFilter !== null, fn ($query) => $query->where('category_id', $categoryFilter))
            ->when($statusFilter !== '', fn ($query) => $query->where('status', $statusFilter))
            ->when($typeFilter !== '', fn ($query) => $query->where('type', $typeFilter));

        match ($sort) {
            'sku' => $productsQuery->orderBy('sku')->orderBy('id'),
            'newest' => $productsQuery->orderByDesc('id'),
            default => $productsQuery->orderBy('parent_product_id')->orderBy('name')->orderBy('id'),
        };

        $productPage = $productsQuery
            ->paginate($perPage, [
                'id', 'parent_product_id', 'category_id', 'sku', 'barcode', 'name',
                'type', 'unit', 'attributes', 'track_inventory', 'status', 'revision',
            ], 'page', $page)
            ->withQueryString();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canViewFinancials' => $canViewFinance,
            'canManageCatalog' => $canManageWorkspaceCatalog,
            'canManagePriceLists' => $canManageWorkspaceCatalog || $manageableBranchIds !== [],
            'manageableBranchIds' => $manageableBranchIds,
            'branches' => $branches->values(),
            'salesOrders' => $salesOrders,
            'products' => $productPage->items(),
            'productsPagination' => [
                'currentPage' => $productPage->currentPage(),
                'perPage' => $productPage->perPage(),
                'lastPage' => $productPage->lastPage(),
                'total' => $productPage->total(),
                'from' => $productPage->firstItem(),
                'to' => $productPage->lastItem(),
                'hasMorePages' => $productPage->hasMorePages(),
            ],
            'filters' => [
                'q' => $search,
                'status' => $statusFilter,
                'type' => $typeFilter,
                'category_id' => $categoryFilter,
                'branch_id' => $branchFilter,
                'sort' => $sort,
                'page' => $page,
                'per_page' => $perPage,
            ],
            'warehouses' => $warehouses,
            'balances' => $balances,
            'priceLists' => $priceLists->map(function (object $list) use ($priceItems, $canViewFinance): array {
                return [
                    'id' => (int) $list->id,
                    'branchId' => $list->branch_id === null ? null : (int) $list->branch_id,
                    'code' => $list->code,
                    'name' => $list->name,
                    'currency' => $list->currency,
                    'validFrom' => $list->valid_from,
                    'validUntil' => $list->valid_until,
                    'status' => $list->status,
                    'items' => $priceItems->get($list->id, collect())->map(function (object $item) use ($canViewFinance): array {
                        return [
                            'productId' => (int) $item->product_id,
                            ...($canViewFinance ? ['unitPrice' => (string) $item->unit_price] : []),
                        ];
                    })->values(),
                ];
            })->values(),
            'barcodeUniqueness' => 'workspace',
        ];
    }

    public function productDetail(int $workspaceId, int $productId, User $actor): array
    {
        [$tenant, $workspace, $allowedBranchIds] = $this->context($workspaceId, $actor);
        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $canViewFinance = $workspaceRole !== null && (
            $this->permissions->allows((string) $workspaceRole, 'finance.view', (int) $workspace->getKey())
            || $this->permissions->allows((string) $workspaceRole, 'finance.manage', (int) $workspace->getKey())
        );

        $product = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->first();

        abort_unless($product, 404);

        $parentId = $product->parent_product_id === null
            ? (int) $product->id
            : (int) $product->parent_product_id;

        $parent = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $parentId)
            ->first();

        abort_unless($parent, 404);

        $variants = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where(function ($query) use ($parentId, $product): void {
                $query->where('id', $parentId)
                    ->orWhere('parent_product_id', $parentId);
                if ($product->parent_product_id !== null) {
                    $query->orWhere('id', (int) $product->id);
                }
            })
            ->orderBy('parent_product_id')
            ->orderBy('name')
            ->get([
                'id', 'parent_product_id', 'category_id', 'sku', 'barcode', 'name',
                'type', 'unit', 'attributes', 'track_inventory', 'status', 'revision',
            ])
            ->map(fn (object $variant): array => [
                'id' => (int) $variant->id,
                'parentProductId' => $variant->parent_product_id === null ? null : (int) $variant->parent_product_id,
                'categoryId' => $variant->category_id === null ? null : (int) $variant->category_id,
                'sku' => $variant->sku,
                'barcode' => $variant->barcode,
                'name' => $variant->name,
                'type' => $variant->type,
                'unit' => $variant->unit,
                'attributes' => $variant->attributes === null ? [] : json_decode((string) $variant->attributes, true, 512, JSON_THROW_ON_ERROR),
                'tracksInventory' => (bool) $variant->track_inventory,
                'status' => $variant->status,
                'revision' => (int) $variant->revision,
            ])
            ->values();

        $productIds = $variants->pluck('id')->all();

        $catalogEvents = DB::table('operations_product_catalog_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->whereIn('events.product_id', $productIds)
            ->orderByDesc('events.occurred_at')
            ->get([
                'events.id',
                'events.product_id',
                'events.event_key',
                'events.from_revision',
                'events.to_revision',
                'events.metadata',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->groupBy('product_id');

        $variants = $variants->map(function (array $variant) use ($catalogEvents): array {
            $variant['events'] = $catalogEvents->get($variant['id'], collect())->map(fn (object $event): array => [
                'id' => (int) $event->id,
                'eventKey' => $event->event_key,
                'fromRevision' => $event->from_revision === null ? null : (int) $event->from_revision,
                'toRevision' => (int) $event->to_revision,
                'metadata' => $event->metadata === null
                    ? []
                    : (json_decode((string) $event->metadata, true) ?: []),
                'actorName' => $event->actor_name,
                'occurredAt' => $event->occurred_at,
            ])->values();

            return $variant;
        });

        $balances = DB::table('operations_stock_balances as balances')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'balances.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'balances.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'balances.workspace_id');
            })
            ->where('balances.tenant_id', $tenant->getKey())
            ->where('balances.workspace_id', $workspace->getKey())
            ->whereIn('balances.product_id', $productIds)
            ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('warehouses.branch_id', $allowedBranchIds))
            ->orderBy('warehouses.name')
            ->get([
                'balances.product_id', 'balances.warehouse_id', 'balances.quantity',
                'balances.reserved_quantity', 'warehouses.branch_id', 'warehouses.name as warehouse_name',
            ])
            ->map(fn (object $balance): array => [
                'productId' => (int) $balance->product_id,
                'warehouseId' => (int) $balance->warehouse_id,
                'branchId' => $balance->branch_id === null ? null : (int) $balance->branch_id,
                'warehouseName' => $balance->warehouse_name,
                'quantity' => (string) $balance->quantity,
                'reservedQuantity' => (string) $balance->reserved_quantity,
                'availableQuantity' => Decimal::subtract((string) $balance->quantity, (string) $balance->reserved_quantity),
            ])
            ->values();

        $movements = DB::table('operations_inventory_movements as movements')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'movements.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'movements.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'movements.workspace_id');
            })
            ->where('movements.tenant_id', $tenant->getKey())
            ->where('movements.workspace_id', $workspace->getKey())
            ->whereIn('movements.product_id', $productIds)
            ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('warehouses.branch_id', $allowedBranchIds))
            ->orderByDesc('movements.id')
            ->limit(100)
            ->get([
                'movements.id', 'movements.product_id', 'movements.warehouse_id',
                'movements.type', 'movements.quantity', 'movements.reference_type',
                'movements.reference_id', 'movements.created_at', 'warehouses.branch_id',
                'warehouses.name as warehouse_name',
            ])
            ->map(fn (object $movement): array => [
                'id' => (int) $movement->id,
                'productId' => (int) $movement->product_id,
                'warehouseId' => (int) $movement->warehouse_id,
                'branchId' => $movement->branch_id === null ? null : (int) $movement->branch_id,
                'warehouseName' => $movement->warehouse_name,
                'type' => $movement->type,
                'quantity' => (string) $movement->quantity,
                'referenceType' => $movement->reference_type,
                'referenceId' => $movement->reference_id === null ? null : (int) $movement->reference_id,
                'createdAt' => $movement->created_at,
            ])
            ->values();

        $priceLists = DB::table('operations_price_list_items as items')
            ->join('operations_price_lists as lists', function ($join): void {
                $join->on('lists.id', '=', 'items.price_list_id')
                    ->on('lists.tenant_id', '=', 'items.tenant_id')
                    ->on('lists.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenant->getKey())
            ->where('items.workspace_id', $workspace->getKey())
            ->whereIn('items.product_id', $productIds)
            ->where('lists.status', 'active')
            ->when($allowedBranchIds !== null, fn ($query) => $query->where(function ($nested) use ($allowedBranchIds): void {
                $nested->whereNull('lists.branch_id')->orWhereIn('lists.branch_id', $allowedBranchIds);
            }))
            ->orderBy('lists.name')
            ->get([
                'items.product_id',
                ...($canViewFinance ? ['items.unit_price'] : []),
                'lists.id as price_list_id',
                'lists.code', 'lists.name', 'lists.currency', 'lists.branch_id',
                'lists.valid_from', 'lists.valid_until',
            ])
            ->map(function (object $item) use ($canViewFinance): array {
                return [
                    'productId' => (int) $item->product_id,
                    'priceListId' => (int) $item->price_list_id,
                    'priceListCode' => $item->code,
                    'priceListName' => $item->name,
                    'currency' => $item->currency,
                    'branchId' => $item->branch_id === null ? null : (int) $item->branch_id,
                    'validFrom' => $item->valid_from,
                    'validUntil' => $item->valid_until,
                    ...($canViewFinance ? ['unitPrice' => (string) $item->unit_price] : []),
                ];
            })
            ->values();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canViewFinancials' => $canViewFinance,
            'productId' => $productId,
            'product' => $variants->firstWhere('id', $productId),
            'parent' => $variants->firstWhere('id', $parentId),
            'variants' => $variants->whereNotNull('parentProductId')->values(),
            'balances' => $balances,
            'movements' => $movements,
            'priceLists' => $priceLists,
        ];
    }

    /**
     * Return non-sensitive Store reference data for the current authorized workspace.
     *
     * @return array{
     *   workspace_name:string,
     *   branches:array<int, array{id:int,name:string}>,
     *   warehouses:array<int, array{id:int,name:string,code:string,branch_name:string}>,
     *   categories:array<int, array{id:int,name:string}>,
     *   units:array<int, array{id:int,code:string,name:string,category:string,dimension:string,symbol:string,ucum_code:string}>
     * }
     */
    public function referenceData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $allowedBranchIds] = $this->context($workspaceId, $actor);

        $branches = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('id', $allowedBranchIds))
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name'])
            ->map(static fn (object $branch): array => [
                'id' => (int) $branch->id,
                'name' => mb_substr((string) $branch->name, 0, 180, 'UTF-8'),
            ])
            ->all();

        $warehouses = DB::table('operations_warehouses')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'operations_warehouses.branch_id')
                    ->on('branches.tenant_id', '=', 'operations_warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'operations_warehouses.workspace_id');
            })
            ->where('operations_warehouses.tenant_id', $tenant->getKey())
            ->where('operations_warehouses.workspace_id', $workspace->getKey())
            ->where('operations_warehouses.status', 'active')
            ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('operations_warehouses.branch_id', $allowedBranchIds))
            ->orderBy('operations_warehouses.name')
            ->limit(100)
            ->get([
                'operations_warehouses.id',
                'operations_warehouses.name',
                'operations_warehouses.code',
                'branches.name as branch_name',
            ])
            ->map(static fn (object $warehouse): array => [
                'id' => (int) $warehouse->id,
                'name' => mb_substr((string) $warehouse->name, 0, 180, 'UTF-8'),
                'code' => mb_substr((string) ($warehouse->code ?? ''), 0, 80, 'UTF-8'),
                'branch_name' => mb_substr((string) ($warehouse->branch_name ?? ''), 0, 180, 'UTF-8'),
            ])
            ->all();

        $categories = DB::table('operations_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name'])
            ->map(static fn (object $category): array => [
                'id' => (int) $category->id,
                'name' => mb_substr((string) $category->name, 0, 180, 'UTF-8'),
            ])
            ->all();

        $units = DB::table('operations_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'code', 'name', 'category', 'dimension', 'symbol', 'ucum_code'])
            ->map(static fn (object $unit): array => [
                'id' => (int) $unit->id,
                'code' => mb_substr((string) $unit->code, 0, 64, 'UTF-8'),
                'name' => mb_substr((string) $unit->name, 0, 120, 'UTF-8'),
                'category' => mb_substr((string) $unit->category, 0, 32, 'UTF-8'),
                'dimension' => mb_substr((string) $unit->dimension, 0, 32, 'UTF-8'),
                'symbol' => mb_substr((string) ($unit->symbol ?? ''), 0, 24, 'UTF-8'),
                'ucum_code' => mb_substr((string) ($unit->ucum_code ?? ''), 0, 32, 'UTF-8'),
            ])
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'branches' => $branches,
            'warehouses' => $warehouses,
            'categories' => $categories,
            'units' => $units,
        ];
    }

    /**
     * Read bounded Store sales or purchase order status without exposing party or financial fields.
     *
     * @return array{
     *   workspace_name:string,
     *   kind:string,
     *   total:int,
     *   truncated:bool,
     *   orders:array<int, array{
     *     number:string,status:string,created_at:string,posted_at:string,
     *     warehouse_name:string,branch_name:string,item_count:int
     *   }>
     * }
     */
    public function orderSummaries(int $workspaceId, User $actor, string $kind, int $limit = 50): array
    {
        if (! in_array($kind, ['sales', 'purchases'], true)) {
            throw ValidationException::withMessages([
                'kind' => 'نوع سفارش معتبر نیست.',
            ]);
        }

        [$tenant, $workspace, $allowedBranchIds] = $this->context($workspaceId, $actor);
        $orderTable = $kind === 'sales' ? 'operations_sales_orders' : 'operations_purchase_orders';
        $itemTable = $kind === 'sales' ? 'operations_sales_order_items' : 'operations_purchase_order_items';
        $itemForeignKey = $kind === 'sales' ? 'sale_order_id' : 'purchase_order_id';

        $query = DB::table($orderTable.' as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'warehouses.branch_id')
                    ->on('branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'warehouses.workspace_id');
            })
            ->where('orders.tenant_id', $tenant->getKey())
            ->where('orders.workspace_id', $workspace->getKey())
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('warehouses.branch_id', $allowedBranchIds),
            );

        $total = (clone $query)->count('orders.id');
        $rows = (clone $query)
            ->orderByDesc('orders.id')
            ->limit(min(50, max(1, $limit)))
            ->get([
                'orders.id',
                'orders.number',
                'orders.status',
                'orders.created_at',
                'orders.posted_at',
                'warehouses.name as warehouse_name',
                'branches.name as branch_name',
            ]);

        $orderIds = $rows->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $itemCounts = $orderIds === []
            ? collect()
            : DB::table($itemTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn($itemForeignKey, $orderIds)
                ->groupBy($itemForeignKey)
                ->select($itemForeignKey)
                ->selectRaw('COUNT(*) as item_count')
                ->get()
                ->keyBy($itemForeignKey);

        $orders = $rows->map(static function (object $row) use ($itemCounts): array {
            $count = $itemCounts->get($row->id);

            return [
                'number' => mb_substr((string) $row->number, 0, 80, 'UTF-8'),
                'status' => mb_substr((string) $row->status, 0, 32, 'UTF-8'),
                'created_at' => mb_substr((string) $row->created_at, 0, 40, 'UTF-8'),
                'posted_at' => mb_substr((string) ($row->posted_at ?? ''), 0, 40, 'UTF-8'),
                'warehouse_name' => mb_substr((string) $row->warehouse_name, 0, 180, 'UTF-8'),
                'branch_name' => mb_substr((string) ($row->branch_name ?? ''), 0, 180, 'UTF-8'),
                'item_count' => (int) ($count->item_count ?? 0),
            ];
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'kind' => $kind,
            'total' => (int) $total,
            'truncated' => (int) $total > count($orders),
            'orders' => $orders,
        ];
    }

    /**
     * Read safe line-level details for one visible Store sale/purchase order.
     *
     * @return array{
     *   workspace_name:string,
     *   kind:string,
     *   order_number:string,
     *   status:string,
     *   created_at:string,
     *   posted_at:string,
     *   warehouse_name:string,
     *   branch_name:string,
     *   total_items:int,
     *   truncated:bool,
     *   items:array<int, array{product_name:string,sku:string,unit:string,quantity:string,returned_quantity:string}>
     * }
     */
    public function orderItems(int $workspaceId, User $actor, string $kind, string $orderNumber, int $limit = 100): array
    {
        if (! in_array($kind, ['sales', 'purchases'], true)) {
            throw ValidationException::withMessages([
                'kind' => 'نوع سفارش معتبر نیست.',
            ]);
        }

        $orderNumber = trim($orderNumber);
        if ($orderNumber === '' || mb_strlen($orderNumber, 'UTF-8') > 64) {
            throw ValidationException::withMessages([
                'order_number' => 'شماره سفارش معتبر نیست.',
            ]);
        }

        [$tenant, $workspace, $allowedBranchIds] = $this->context($workspaceId, $actor);
        $orderTable = $kind === 'sales' ? 'operations_sales_orders' : 'operations_purchase_orders';
        $itemTable = $kind === 'sales' ? 'operations_sales_order_items' : 'operations_purchase_order_items';
        $itemForeignKey = $kind === 'sales' ? 'sale_order_id' : 'purchase_order_id';

        $order = DB::table($orderTable.' as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'warehouses.branch_id')
                    ->on('branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'warehouses.workspace_id');
            })
            ->where('orders.tenant_id', $tenant->getKey())
            ->where('orders.workspace_id', $workspace->getKey())
            ->where('orders.number', $orderNumber)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('warehouses.branch_id', $allowedBranchIds),
            )
            ->first([
                'orders.id',
                'orders.number',
                'orders.status',
                'orders.created_at',
                'orders.posted_at',
                'warehouses.name as warehouse_name',
                'branches.name as branch_name',
            ]);

        abort_unless($order, 404);

        $itemsQuery = DB::table($itemTable.' as items')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')
                    ->on('products.tenant_id', '=', 'items.tenant_id')
                    ->on('products.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenant->getKey())
            ->where('items.workspace_id', $workspace->getKey())
            ->where("items.{$itemForeignKey}", $order->id);

        $totalItems = (clone $itemsQuery)->count('items.id');
        $items = (clone $itemsQuery)
            ->orderBy('items.id')
            ->limit(min(100, max(1, $limit)))
            ->get([
                'products.name as product_name',
                'products.sku',
                'products.unit',
                'items.quantity',
                'items.returned_quantity',
            ])
            ->map(static fn (object $item): array => [
                'product_name' => mb_substr((string) $item->product_name, 0, 180, 'UTF-8'),
                'sku' => mb_substr((string) $item->sku, 0, 80, 'UTF-8'),
                'unit' => mb_substr((string) $item->unit, 0, 32, 'UTF-8'),
                'quantity' => (string) $item->quantity,
                'returned_quantity' => (string) $item->returned_quantity,
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'kind' => $kind,
            'order_number' => mb_substr((string) $order->number, 0, 64, 'UTF-8'),
            'status' => mb_substr((string) $order->status, 0, 32, 'UTF-8'),
            'created_at' => mb_substr((string) $order->created_at, 0, 40, 'UTF-8'),
            'posted_at' => mb_substr((string) ($order->posted_at ?? ''), 0, 40, 'UTF-8'),
            'warehouse_name' => mb_substr((string) $order->warehouse_name, 0, 180, 'UTF-8'),
            'branch_name' => mb_substr((string) ($order->branch_name ?? ''), 0, 180, 'UTF-8'),
            'total_items' => (int) $totalItems,
            'truncated' => (int) $totalItems > count($items),
            'items' => $items,
        ];
    }

    public function createVariant(int $workspaceId, int $parentProductId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $parentProductId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $key = (string) $data['idempotency_key'];
            $this->key($key);
            $parent = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $parentProductId)
                ->whereNull('parent_product_id')
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            abort_unless($parent, 404);
            $name = trim((string) $data['name']);
            $barcode = trim((string) ($data['barcode'] ?? ''));
            $attributes = $data['attributes'] ?? [];
            if ($name === '' || mb_strlen((string) $parent->name.' — '.$name, 'UTF-8') > 180
                || ! is_array($attributes) || count($attributes) > 20) {
                throw ValidationException::withMessages(['variant' => 'مشخصات تنوع کالا معتبر نیست یا نام ترکیبی بیش از حد مجاز است.']);
            }
            foreach ($attributes as $attribute => $value) {
                if (! is_string($attribute) || trim($attribute) === '' || ! is_scalar($value)
                    || mb_strlen((string) $attribute) > 60 || mb_strlen((string) $value) > 100) {
                    throw ValidationException::withMessages(['attributes' => 'ویژگی‌های تنوع باید کلید و مقدار متنی معتبر داشته باشند.']);
                }
            }

            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'parent_product_id' => $parentProductId,
                'name' => $name, 'barcode' => $barcode,
                'attributes' => $attributes,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('variant_idempotency_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals((string) $existing->variant_payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای تنوع دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($barcode !== '') {
                $barcode = BarcodeValue::assertProductIdentifier($barcode, null, 'barcode');
            }

            $sku = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'workspace',
                'operations.product.sku',
                'SKU',
                'operations_products',
                'sku',
            );

            if (DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sku', $sku)
                ->exists()) {
                throw ValidationException::withMessages(['sku' => 'این کد کالا قبلاً ثبت شده است.']);
            }

            if ($barcode !== '' && DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('barcode', $barcode)
                ->exists()) {
                throw ValidationException::withMessages(['barcode' => 'این بارکد قبلاً در همین فضای کاری ثبت شده است.']);
            }

            $id = (int) DB::table('operations_products')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'category_id' => $parent->category_id,
                'parent_product_id' => $parent->id,
                'sku' => $sku,
                'barcode' => $barcode !== '' ? $barcode : null,
                'name' => $parent->name.' — '.$name,
                'type' => $parent->type,
                'unit' => $parent->unit,
                'unit_id' => $parent->unit_id,
                'attributes' => json_encode($attributes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'track_inventory' => (bool) $parent->track_inventory,
                'status' => 'active',
                'revision' => 1,
                'variant_idempotency_key' => $key,
                'variant_payload_hash' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->syncPrimaryBarcodeRegistry(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (object) ['id' => $id, 'barcode' => $barcode !== '' ? $barcode : null],
                '',
                $actor,
                $key,
            );

            $this->recordProductEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $id,
                $actor,
                'variant_created',
                null,
                1,
                $key,
                $hash,
                [
                    'parent_product_id' => $parentProductId,
                    'sku' => $sku,
                    'barcode_present' => $barcode !== '',
                ],
            );
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor, 'operations.product.variant_created', 'operations_product', $id, [
                'parent_product_id' => $parentProductId,
                'sku' => $sku,
                'barcode_present' => $barcode !== '',
            ]);

            return $id;
        });
    }

    public function updateBaseProduct(
        int $workspaceId,
        int $productId,
        User $actor,
        int $expectedRevision,
        array $data,
    ): void {
        DB::transaction(function () use ($workspaceId, $productId, $actor, $expectedRevision, $data): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $key = (string) $data['idempotency_key'];
            $this->key($key);

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)
                ->whereNull('parent_product_id')
                ->lockForUpdate()
                ->first();

            abort_unless($product, 404);

            $existingEvent = DB::table('operations_product_catalog_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->first();

            if ($existingEvent && (int) $existingEvent->product_id !== $productId) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید برای کالای دیگری ثبت شده است.',
                ]);
            }

            $existingEventMetadata = $existingEvent
                ? json_decode((string) $existingEvent->metadata, true)
                : null;
            $replayUnitId = $existingEvent && is_array($existingEventMetadata) && isset($existingEventMetadata['unit_id'])
                ? (int) $existingEventMetadata['unit_id']
                : (int) ($product->unit_id ?? 0);

            $name = trim((string) $data['name']);
            $sku = (string) $product->sku;
            $barcode = trim((string) ($data['barcode'] ?? ''));
            $unit = trim((string) $data['unit']);
            $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : null;
            $attributes = $data['attributes'] ?? [];

            if ($name === '' || $sku === '' || $unit === ''
                || mb_strlen($name) > 180 || mb_strlen($sku) > 80 || mb_strlen($unit) > 32
                || ! is_array($attributes) || count($attributes) > 20) {
                throw ValidationException::withMessages([
                    'product' => 'مشخصات کالا معتبر نیست.',
                ]);
            }

            foreach ($attributes as $attribute => $value) {
                if (! is_string($attribute) || trim($attribute) === '' || ! is_scalar($value)
                    || mb_strlen((string) $attribute) > 60 || mb_strlen((string) $value) > 100) {
                    throw ValidationException::withMessages([
                        'attributes' => 'ویژگی‌ها باید کلید و مقدار معتبر داشته باشند.',
                    ]);
                }
            }

            if (! $existingEvent && $categoryId !== null && $categoryId !== (int) ($product->category_id ?? 0)) {
                $categoryExists = DB::table('operations_categories')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $categoryId)
                    ->where('status', 'active')
                    ->exists();

                if (! $categoryExists) {
                    throw ValidationException::withMessages([
                        'category_id' => 'دسته‌بندی فعال و متعلق به همین فضای کاری انتخاب کنید.',
                    ]);
                }
            }

            $currentProductUnit = $replayUnitId
                ? DB::table('operations_units')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $replayUnitId)
                    ->first()
                : null;

            if ($existingEvent && (! $currentProductUnit || (string) $currentProductUnit->name !== $unit)) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید برای ویرایش کالایی با واحد دیگری ثبت شده است.',
                ]);
            }

            $unitRecord = $this->resolveMeasurementUnit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $unit,
                $currentProductUnit,
            );

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'product_id' => $productId,
                'expected_revision' => $expectedRevision,
                'name' => $name,
                'sku' => $sku,
                'barcode' => $barcode,
                'unit' => $unit,
                'category_id' => $categoryId,
                'attributes' => $attributes,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای ویرایش کالای دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            if ($barcode !== '') {
                $barcode = BarcodeValue::assertProductIdentifier($barcode, null, 'barcode');
            }

            if ((int) $product->revision !== $expectedRevision) {
                abort(409, 'کالا توسط کاربر دیگری تغییر کرده است.');
            }

            $duplicateSku = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sku', $sku)
                ->where('id', '!=', $productId)
                ->exists();

            if ($duplicateSku) {
                throw ValidationException::withMessages([
                    'sku' => 'این کد کالا قبلاً در همین فضای کاری استفاده شده است.',
                ]);
            }

            $duplicateBarcode = $barcode !== '' && DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('barcode', $barcode)
                ->where('id', '!=', $productId)
                ->exists();

            if ($duplicateBarcode) {
                throw ValidationException::withMessages([
                    'barcode' => 'این بارکد قبلاً در همین فضای کاری استفاده شده است.',
                ]);
            }

            $children = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('parent_product_id', $productId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $relatedProductIds = collect([$productId])
                ->merge($children->pluck('id'))
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            $hasOperationalHistory = false;
            foreach ([
                'operations_stock_balances',
                'operations_inventory_movements',
                'operations_inventory_transfers',
                'operations_stocktake_items',
                'operations_stock_reservations',
                'operations_purchase_order_items',
                'operations_sales_order_items',
                'operations_price_list_items',
                'branch_operation_transfer_items',
            ] as $historyTable) {
                if (DB::table($historyTable)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('product_id', $relatedProductIds)
                    ->exists()) {
                    $hasOperationalHistory = true;
                    break;
                }
            }

            if ($hasOperationalHistory && ((string) $product->name !== $name || (string) $product->sku !== $sku)) {
                throw ValidationException::withMessages([
                    'name' => 'نام و SKU کالای پایه پس از استفاده در اسناد، رزرو یا گردش موجودی ثابت می‌مانند تا تاریخچه تغییر نکند.',
                ]);
            }

            $categoryChanged = (int) ($product->category_id ?? 0) !== (int) ($categoryId ?? 0);
            if ($categoryChanged) {
                $relatedProductIds = collect([$productId])
                    ->merge($children->pluck('id'))
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $historyTables = [
                    'operations_stock_balances',
                    'operations_inventory_movements',
                    'operations_inventory_transfers',
                    'operations_stocktake_items',
                    'operations_stock_reservations',
                    'operations_purchase_order_items',
                    'operations_sales_order_items',
                    'operations_price_list_items',
                    'branch_operation_transfer_items',
                ];

                foreach ($historyTables as $historyTable) {
                    if (DB::table($historyTable)
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->whereIn('product_id', $relatedProductIds)
                        ->exists()) {
                        throw ValidationException::withMessages([
                            'category_id' => 'دسته‌بندی کالای دارای سابقه عملیاتی یا فروشگاهی قابل تغییر نیست.',
                        ]);
                    }
                }
            }

            $unitChanged = $unit !== $product->unit || (int) $unitRecord->id !== (int) ($product->unit_id ?? 0);
            if ($unitChanged && $children->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'unit' => 'واحد کالای پایه پس از ایجاد تنوع قابل تغییر نیست.',
                ]);
            }

            if ($unitChanged) {
                $hasBalances = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->exists();
                $hasMovements = DB::table('operations_inventory_movements')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->exists();
                $hasPurchaseLines = DB::table('operations_purchase_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->exists();
                $hasSaleLines = DB::table('operations_sales_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->exists();
                $hasPriceListItems = DB::table('operations_price_list_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->exists();
                $hasStocktakeHistory = DB::table('operations_stocktake_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->exists();
                $hasInventoryTransfers = DB::table('operations_inventory_transfers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->exists();
                $hasReservations = DB::table('operations_stock_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->exists();
                $hasBranchTransfers = DB::table('branch_operation_transfer_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->exists();

                if (
                    $hasBalances || $hasMovements || $hasPurchaseLines || $hasSaleLines
                    || $hasPriceListItems || $hasStocktakeHistory || $hasInventoryTransfers
                    || $hasReservations || $hasBranchTransfers
                ) {
                    throw ValidationException::withMessages([
                        'unit' => 'پس از ثبت مانده، گردش، انبارگردانی، قیمت‌نامه یا سند خرید/فروش، واحد اندازه‌گیری قابل تغییر نیست.',
                    ]);
                }
            }

            $nextRevision = $expectedRevision + 1;
            DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)
                ->update([
                    'name' => $name,
                    'sku' => $sku,
                    'barcode' => $barcode !== '' ? $barcode : null,
                    'unit' => $unit,
                    'unit_id' => $unitRecord->id,
                    'category_id' => $categoryId,
                    'attributes' => json_encode($attributes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'revision' => $nextRevision,
                    'updated_at' => now(),
                ]);

            $previousBarcode = (string) ($product->barcode ?? '');
            $product->barcode = $barcode !== '' ? $barcode : null;
            $this->syncPrimaryBarcodeRegistry(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $product,
                $previousBarcode,
                $actor,
                $key,
            );

            foreach ($children as $child) {
                $oldPrefix = (string) $product->name.' — ';
                $variantLabel = str_starts_with((string) $child->name, $oldPrefix)
                    ? mb_substr((string) $child->name, mb_strlen($oldPrefix))
                    : (string) $child->name;
                $childRevision = (int) $child->revision + 1;
                $childName = $name.' — '.$variantLabel;

                DB::table('operations_products')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $child->id)
                    ->update([
                        'name' => $childName,
                        'category_id' => $categoryId,
                        'revision' => $childRevision,
                        'updated_at' => now(),
                    ]);

                $childKey = hash('sha256', 'parent-product-update:'.$key.':'.$child->id);
                $childHash = hash('sha256', $payloadHash.'|'.$child->id.'|'.$childRevision);
                $this->recordProductEvent(
                    $tenant->getKey(),
                    $workspace->getKey(),
                    (int) $child->id,
                    $actor,
                    'variant_parent_updated',
                    (int) $child->revision,
                    $childRevision,
                    $childKey,
                    $childHash,
                    [
                        'parent_product_id' => $productId,
                        'category_id' => $categoryId,
                    ],
                );
            }

            $this->recordProductEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $productId,
                $actor,
                'product_updated',
                $expectedRevision,
                $nextRevision,
                $key,
                $payloadHash,
                [
                    'sku' => $sku,
                    'barcode_present' => $barcode !== '',
                    'unit' => $unit,
                    'unit_id' => (int) $unitRecord->id,
                    'category_id' => $categoryId,
                ],
            );

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor, 'operations.product.updated', 'operations_product', $productId, [
                'revision' => $nextRevision,
                'unit_changed' => $unitChanged,
                'barcode_present' => $barcode !== '',
            ]);
        });
    }

    public function updateVariant(
        int $workspaceId,
        int $variantId,
        User $actor,
        int $expectedRevision,
        array $data,
    ): void {
        DB::transaction(function () use ($workspaceId, $variantId, $actor, $expectedRevision, $data): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $key = (string) $data['idempotency_key'];
            $this->key($key);

            $variant = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $variantId)
                ->whereNotNull('parent_product_id')
                ->lockForUpdate()
                ->first();

            abort_unless($variant, 404);

            $label = trim((string) $data['name']);
            $sku = (string) $variant->sku;
            $barcode = trim((string) ($data['barcode'] ?? ''));
            $attributes = $data['attributes'] ?? [];

            if ($label === '' || $sku === '' || ! is_array($attributes) || count($attributes) > 20) {
                throw ValidationException::withMessages([
                    'variant' => 'مشخصات تنوع کالا معتبر نیست.',
                ]);
            }

            foreach ($attributes as $attribute => $value) {
                if (! is_string($attribute) || trim($attribute) === '' || ! is_scalar($value)
                    || mb_strlen((string) $attribute) > 60 || mb_strlen((string) $value) > 100) {
                    throw ValidationException::withMessages([
                        'attributes' => 'ویژگی‌های تنوع باید کلید و مقدار معتبر داشته باشند.',
                    ]);
                }
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'variant_id' => $variantId,
                'expected_revision' => $expectedRevision,
                'name' => $label,
                'sku' => $sku,
                'barcode' => $barcode,
                'attributes' => $attributes,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingEvent = DB::table('operations_product_catalog_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->first();

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای تغییر تنوع دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            if ($barcode !== '') {
                $barcode = BarcodeValue::assertProductIdentifier($barcode, null, 'barcode');
            }

            if ((int) $variant->revision !== $expectedRevision) {
                abort(409, 'تنوع کالا توسط کاربر دیگری تغییر کرده است.');
            }

            $duplicateSku = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sku', $sku)
                ->where('id', '!=', $variantId)
                ->exists();

            if ($duplicateSku) {
                throw ValidationException::withMessages([
                    'sku' => 'این کد کالا قبلاً در همین فضای کاری استفاده شده است.',
                ]);
            }

            $duplicateBarcode = $barcode !== '' && DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('barcode', $barcode)
                ->where('id', '!=', $variantId)
                ->exists();

            if ($duplicateBarcode) {
                throw ValidationException::withMessages([
                    'barcode' => 'این بارکد قبلاً در همین فضای کاری استفاده شده است.',
                ]);
            }

            $parent = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $variant->parent_product_id)
                ->lockForUpdate()
                ->first();

            abort_unless($parent, 404);
            $nextName = (string) $parent->name.' — '.$label;
            if (mb_strlen($nextName, 'UTF-8') > 180) {
                throw ValidationException::withMessages([
                    'name' => 'نام ترکیبی کالا و تنوع نباید بیشتر از ۱۸۰ نویسه باشد.',
                ]);
            }
            $nextRevision = $expectedRevision + 1;
            $hasOperationalHistory = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $variantId)
                ->exists()
                || DB::table('operations_inventory_movements')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $variantId)
                    ->exists()
                || DB::table('operations_inventory_transfers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $variantId)
                    ->exists()
                || DB::table('operations_stocktake_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $variantId)
                    ->exists()
                || DB::table('operations_stock_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $variantId)
                    ->exists()
                || DB::table('operations_purchase_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $variantId)
                    ->exists()
                || DB::table('operations_sales_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $variantId)
                    ->exists()
                || DB::table('operations_price_list_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $variantId)
                    ->exists()
                || DB::table('branch_operation_transfer_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $variantId)
                    ->exists();

            if ($hasOperationalHistory && ((string) $variant->sku !== $sku || (string) $variant->name !== $nextName)) {
                throw ValidationException::withMessages([
                    'sku' => 'نام و SKU تنوع پس از استفاده در اسناد، رزرو یا گردش موجودی ثابت می‌مانند تا تاریخچه تغییر نکند.',
                ]);
            }

            DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $variantId)
                ->update([
                    'sku' => $sku,
                    'barcode' => $barcode !== '' ? $barcode : null,
                    'name' => $nextName,
                    'attributes' => json_encode($attributes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'revision' => $nextRevision,
                    'updated_at' => now(),
                ]);

            $previousBarcode = (string) ($variant->barcode ?? '');
            $variant->barcode = $barcode !== '' ? $barcode : null;
            $this->syncPrimaryBarcodeRegistry(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $variant,
                $previousBarcode,
                $actor,
                $key,
            );

            $this->recordProductEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $variantId,
                $actor,
                'variant_updated',
                $expectedRevision,
                $nextRevision,
                $key,
                $payloadHash,
                [
                    'sku' => $sku,
                    'barcode_present' => $barcode !== '',
                ],
            );

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor, 'operations.product.variant_updated', 'operations_product', $variantId, [
                'parent_product_id' => (int) $parent->id,
                'revision' => $nextRevision,
            ]);
        });
    }

    public function setVariantStatus(
        int $workspaceId, int $variantId, User $actor, int $expectedRevision, string $status, string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $variantId, $actor, $expectedRevision, $status, $idempotencyKey): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $this->key($idempotencyKey);
            if (! in_array($status, ['active', 'inactive'], true)) {
                throw ValidationException::withMessages(['status' => 'وضعیت تنوع معتبر نیست.']);
            }
            $variant = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $variantId)->whereNotNull('parent_product_id')->lockForUpdate()->first();
            abort_unless($variant, 404);
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'variant_id' => $variantId,
                'expected_revision' => $expectedRevision,
                'status' => $status,
            ], JSON_THROW_ON_ERROR));

            $existingEvent = DB::table('operations_product_catalog_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای تغییر وضعیت تنوع دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            if ((int) $variant->revision !== $expectedRevision) {
                abort(409, 'تنوع کالا توسط کاربر دیگری تغییر کرده است.');
            }
            $nextRevision = $expectedRevision + 1;
            DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $variantId)
                ->update(['status' => $status, 'revision' => $nextRevision, 'updated_at' => now()]);
            $this->recordProductEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $variantId,
                $actor,
                'variant_status_changed',
                $expectedRevision,
                $nextRevision,
                $idempotencyKey,
                $payloadHash,
                ['from' => $variant->status, 'to' => $status],
            );
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor, 'operations.product.variant_status_changed', 'operations_product', $variantId, [
                'from' => $variant->status, 'to' => $status,
            ]);
        });
    }

    public function createPriceList(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchId);
            $key = (string) $data['idempotency_key'];
            $this->key($key);
            $name = trim((string) $data['name']);
            $currency = app(CurrencyPolicy::class)->assertCurrency((string) $data['currency']);
            $validFrom = isset($data['valid_from']) ? (string) $data['valid_from'] : null;
            $validUntil = isset($data['valid_until']) ? (string) $data['valid_until'] : null;
            $sourceReference = isset($data['source_reference'])
                ? trim((string) $data['source_reference'])
                : null;
            $sourceReference = $sourceReference === '' ? null : $sourceReference;

            if ($name === '' || mb_strlen($name) > 150
                || preg_match('/^[A-Z]{3}$/', $currency) !== 1
                || ($sourceReference !== null && mb_strlen($sourceReference) > 100)
                || ($validFrom !== null && $validUntil !== null && $validUntil < $validFrom)) {
                throw ValidationException::withMessages(['price_list' => 'مشخصات فهرست قیمت معتبر نیست.']);
            }
            if ($branchId !== null) {
                $this->assertBranchManage($tenant->getKey(), $workspace->getKey(), $branchId, $actor);
            }

            $hash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'name' => $name, 'currency' => $currency,
                'branch_id' => $branchId, 'valid_from' => $validFrom, 'valid_until' => $validUntil,
                'source_reference' => $sourceReference,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = DB::table('operations_price_lists')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای فهرست قیمت دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($sourceReference !== null) {
                $duplicateReference = DB::table('operations_price_lists')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('source_reference', $sourceReference)
                    ->lockForUpdate()
                    ->first(['id']);

                if ($duplicateReference !== null) {
                    throw ValidationException::withMessages([
                        'source_reference' => 'این شناسه فهرست مبدأ قبلاً در همین Workspace ثبت شده است.',
                    ]);
                }
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'workspace',
                'operations.price_list',
                'PL',
                'operations_price_lists',
                'code',
            );

            $id = (int) DB::table('operations_price_lists')->insertGetId([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId, 'code' => $code, 'name' => $name,
                'source_reference' => $sourceReference,
                'currency' => $currency, 'idempotency_key' => $key, 'payload_hash' => $hash,
                'valid_from' => $validFrom, 'valid_until' => $validUntil,
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor, 'operations.price_list.created', 'operations_price_list', $id, [
                'branch_id' => $branchId,
                'currency' => $currency,
                'source_reference' => $sourceReference,
            ]);

            return $id;
        });
    }

    public function setPriceListItem(
        int $workspaceId, int $priceListId, int $productId, User $actor, string $unitPrice,
    ): void {
        DB::transaction(function () use ($workspaceId, $priceListId, $productId, $actor, $unitPrice): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
            $listScope = DB::table('operations_price_lists')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $priceListId)
                ->where('status', 'active')
                ->first(['id', 'branch_id']);

            abort_unless($listScope, 404);
            [$tenant, $workspace] = $this->context(
                $workspaceId,
                $actor,
                true,
                $listScope->branch_id === null ? null : (int) $listScope->branch_id,
            );
            $price = trim($unitPrice);
            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $price)
                || ! preg_match('/[1-9]/', $price)) {
                throw ValidationException::withMessages(['unit_price' => 'قیمت باید مثبت و با حداکثر چهار رقم اعشار باشد.']);
            }
            $list = DB::table('operations_price_lists')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $priceListId)->where('status', 'active')->lockForUpdate()->first();
            abort_unless($list, 404);
            if ($list->branch_id !== null) {
                $this->assertBranchManage($tenant->getKey(), $workspace->getKey(), (int) $list->branch_id, $actor);
            }

            $currencyPrecision = $this->currencyPolicy->precision((string) $list->currency);
            $normalizedPrice = $this->currencyPolicy->normalize($price, $currencyPrecision);
            if (Decimal::compare($price, $normalizedPrice) !== 0) {
                throw ValidationException::withMessages([
                    'unit_price' => 'دقت قیمت با ارز فهرست سازگار نیست؛ برای '
                        .strtoupper((string) $list->currency)
                        .' حداکثر '.$currencyPrecision.' رقم اعشار مجاز است.',
                ]);
            }
            $price = $normalizedPrice;

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)->where('status', 'active')->lockForUpdate()->first();
            abort_unless($product, 404);

            $existing = DB::table('operations_price_list_items')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('price_list_id', $priceListId)->where('product_id', $productId)->lockForUpdate()->first();
            $previousUnitPrice = $existing === null ? null : (string) $existing->unit_price;

            if ($existing !== null && Decimal::compare($previousUnitPrice, $price) === 0) {
                return;
            }

            if ($existing) {
                DB::table('operations_price_list_items')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('id', $existing->id)->update(['unit_price' => $price, 'updated_at' => now()]);
            } else {
                DB::table('operations_price_list_items')->insert([
                    'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                    'price_list_id' => $priceListId, 'product_id' => $productId,
                    'unit_price' => $price, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor, 'operations.price_list.item_set', 'operations_price_list', $priceListId, [
                'branch_id' => $list->branch_id === null ? null : (int) $list->branch_id,
                'product_id' => $productId,
                'previous_unit_price' => $previousUnitPrice,
                'unit_price' => $price,
                'change_type' => $existing === null ? 'created' : 'updated',
                'currency' => $list->currency,
            ]);
        });
    }

    public function reserveSaleOrder(int $workspaceId, int $orderId, User $actor, string $requestKey): array
    {
        return DB::transaction(function () use ($workspaceId, $orderId, $actor, $requestKey): array {
            $this->key($requestKey);
            $tenant = $this->currentTenant->require();
            $order = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first(['id', 'status', 'warehouse_id', 'tenant_id', 'workspace_id']);
            abort_unless($order, 404);

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $order->warehouse_id)
                ->where('status', 'active')
                ->first(['id', 'branch_id']);
            abort_unless($warehouse, 404);
            $branchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;

            [$tenant, $workspace] = $this->context(
                $workspaceId,
                $actor,
                true,
                $branchId,
            );
            if ($branchId !== null) {
                $this->assertBranchManage($tenant->getKey(), $workspace->getKey(), $branchId, $actor);
            }
            if ($order->status !== 'draft') {
                throw ValidationException::withMessages(['order' => 'فقط سفارش فروش پیش‌نویس قابل رزرو موجودی است.']);
            }

            $lines = DB::table('operations_sales_order_items')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $orderId)->orderBy('product_id')->lockForUpdate()->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'سفارش فروش قلمی برای رزرو موجودی ندارد.']);
            }

            $productIds = $lines->pluck('product_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values();
            $products = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $productIds)
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $productIds->count()) {
                throw ValidationException::withMessages([
                    'product' => 'یکی از کالاهای سفارش غیرفعال است یا به این Workspace تعلق ندارد.',
                ]);
            }

            $quantities = [];
            foreach ($lines as $line) {
                $product = $products->get((int) $line->product_id);

                if (! $product) {
                    throw ValidationException::withMessages(['product' => 'کالای سفارش فعال نیست.']);
                }

                if ($product->type === 'service' && $product->track_inventory) {
                    throw ValidationException::withMessages([
                        'product' => 'خدمت سفارش نمی‌تواند موجودی انبار داشته باشد.',
                    ]);
                }

                if (! $product->track_inventory) {
                    continue;
                }

                $productId = (int) $line->product_id;
                $quantities[$productId] = Decimal::add($quantities[$productId] ?? '0.0000', (string) $line->quantity);
            }

            if ($quantities === []) {
                throw ValidationException::withMessages(['items' => 'این سفارش قلم دارای موجودی قابل رزرو ندارد.']);
            }

            ksort($quantities);

            $lockedWarehouseQuery = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $order->warehouse_id)
                ->where('status', 'active');

            if ($branchId === null) {
                $lockedWarehouseQuery->whereNull('branch_id');
            } else {
                $lockedWarehouseQuery->where('branch_id', $branchId);
            }

            $lockedWarehouse = $lockedWarehouseQuery->lockForUpdate()->first();
            if (! $lockedWarehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'انبار هنگام رزرو غیرفعال شده یا به شعبه دیگری منتقل شده است.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'order_id' => $orderId,
                'warehouse_id' => (int) $order->warehouse_id, 'quantities' => $quantities,
            ], JSON_THROW_ON_ERROR));

            $existing = DB::table('operations_stock_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('request_key', $requestKey)->lockForUpdate()->get();
            if ($existing->isNotEmpty()) {
                if (! hash_equals((string) $existing->first()->request_payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای رزرو موجودی دیگری استفاده شده است.']);
                }

                return $existing->map(fn (object $item): array => [
                    'id' => (int) $item->id, 'productId' => (int) $item->product_id,
                    'quantity' => (string) $item->quantity, 'status' => $item->status,
                ])->values()->all();
            }

            $activeHold = DB::table('operations_stock_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $orderId)->where('status', 'reserved')->exists();
            if ($activeHold) {
                throw ValidationException::withMessages(['order' => 'برای این سفارش قبلاً رزرو موجودی فعال ثبت شده است.']);
            }

            $records = [];
            foreach ($quantities as $productId => $quantity) {
                $balance = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('warehouse_id', $order->warehouse_id)->where('product_id', $productId)
                    ->lockForUpdate()->first();

                if (! $balance) {
                    DB::table('operations_stock_balances')->insert([
                        'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                        'warehouse_id' => $order->warehouse_id, 'product_id' => $productId,
                        'quantity' => '0.0000', 'reserved_quantity' => '0.0000',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $balance = DB::table('operations_stock_balances')
                        ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                        ->where('warehouse_id', $order->warehouse_id)->where('product_id', $productId)
                        ->lockForUpdate()->first();
                }

                $available = Decimal::subtract((string) $balance->quantity, (string) $balance->reserved_quantity);
                if (Decimal::compare($available, $quantity) < 0) {
                    throw ValidationException::withMessages([
                        'stock' => 'موجودی آزاد برای رزرو کامل سفارش کافی نیست.',
                    ]);
                }

                DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('id', $balance->id)
                    ->update([
                        'reserved_quantity' => Decimal::add((string) $balance->reserved_quantity, $quantity),
                        'updated_at' => now(),
                    ]);

                $lineKey = hash('sha256', $requestKey.'|'.$productId);
                $lineHash = hash('sha256', $payloadHash.'|'.$productId.'|'.$quantity);
                $id = (int) DB::table('operations_stock_reservations')->insertGetId([
                    'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                    'warehouse_id' => $order->warehouse_id, 'product_id' => $productId,
                    'sale_order_id' => $orderId, 'quantity' => $quantity, 'status' => 'reserved',
                    'request_key' => $requestKey, 'request_payload_hash' => $payloadHash,
                    'idempotency_key' => $lineKey, 'payload_hash' => $lineHash,
                    'created_by' => $actor->getKey(), 'released_at' => null, 'consumed_at' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $eventKey = hash('sha256', 'stock-reservation-created:'.$id);
                $eventPayloadHash = hash('sha256', json_encode([
                    'actor_id' => $actor->getKey(),
                    'order_id' => $orderId,
                    'reservation_id' => $id,
                    'product_id' => (int) $productId,
                    'quantity' => $quantity,
                ], JSON_THROW_ON_ERROR));

                DB::table('operations_stock_reservation_events')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'reservation_id' => $id,
                    'actor_user_id' => $actor->getKey(),
                    'from_status' => null,
                    'to_status' => 'reserved',
                    'event_key' => 'reserved',
                    'request_key' => $requestKey,
                    'request_payload_hash' => $payloadHash,
                    'idempotency_key' => $eventKey,
                    'payload_hash' => $eventPayloadHash,
                    'occurred_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $records[] = ['id' => $id, 'productId' => (int) $productId, 'quantity' => $quantity, 'status' => 'reserved'];
            }

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor, 'operations.stock.reserved', 'operations_sales_order', $orderId, [
                'branch_id' => $branchId,
                'reservation_count' => count($records),
            ]);

            return $records;
        });
    }

    public function releaseSaleOrderReservations(
        int $workspaceId, int $orderId, User $actor, string $requestKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $orderId, $actor, $requestKey): void {
            $this->key($requestKey);
            $tenant = $this->currentTenant->require();
            $order = DB::table('operations_sales_orders as orders')
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.id', '=', 'orders.warehouse_id')
                        ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
                })
                ->where('orders.tenant_id', $tenant->getKey())
                ->where('orders.workspace_id', $workspaceId)
                ->where('orders.id', $orderId)
                ->lockForUpdate()
                ->first(['orders.id', 'orders.status', 'orders.tenant_id', 'orders.workspace_id', 'warehouses.branch_id']);
            abort_unless($order, 404);
            [$tenant, $workspace] = $this->context(
                $workspaceId,
                $actor,
                true,
                $order->branch_id === null ? null : (int) $order->branch_id,
            );
            if ($order->branch_id !== null) {
                $this->assertBranchManage($tenant->getKey(), $workspace->getKey(), (int) $order->branch_id, $actor);
            }
            if ($order->status !== 'draft') {
                throw ValidationException::withMessages([
                    'order' => 'آزادسازی رزرو موجودی فقط برای پیش‌نویس فروش مجاز است.',
                ]);
            }

            $requestPayloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(), 'order_id' => $orderId, 'action' => 'release',
            ], JSON_THROW_ON_ERROR));
            $priorRelease = DB::table('operations_stock_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('request_key', $requestKey)
                ->first();

            if ($priorRelease) {
                if (! hash_equals((string) $priorRelease->request_payload_hash, $requestPayloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای آزادسازی موجودی دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            $reservations = DB::table('operations_stock_reservations')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $orderId)->where('status', 'reserved')
                ->orderBy('product_id')->orderBy('id')->lockForUpdate()->get();
            if ($reservations->isEmpty()) {
                throw ValidationException::withMessages(['reservations' => 'برای این سفارش رزرو فعالی وجود ندارد.']);
            }

            foreach ($reservations as $reservation) {
                $balance = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('warehouse_id', $reservation->warehouse_id)->where('product_id', $reservation->product_id)
                    ->lockForUpdate()->first();
                if (! $balance || Decimal::compare((string) $balance->reserved_quantity, (string) $reservation->quantity) < 0) {
                    throw ValidationException::withMessages(['reservations' => 'مانده رزروشده انبار با سند رزرو سازگار نیست.']);
                }

                DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('id', $balance->id)
                    ->update([
                        'reserved_quantity' => Decimal::subtract((string) $balance->reserved_quantity, (string) $reservation->quantity),
                        'updated_at' => now(),
                    ]);

                DB::table('operations_stock_reservations')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('id', $reservation->id)
                    ->update(['status' => 'released', 'released_at' => now(), 'updated_at' => now()]);

                $eventKey = hash('sha256', 'stock-reservation-release:'.$requestKey.':'.$reservation->id);
                $payloadHash = hash('sha256', json_encode([
                    'actor_id' => $actor->getKey(), 'order_id' => $orderId,
                    'reservation_id' => (int) $reservation->id, 'quantity' => (string) $reservation->quantity,
                ], JSON_THROW_ON_ERROR));
                DB::table('operations_stock_reservation_events')->insert([
                    'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                    'reservation_id' => $reservation->id, 'actor_user_id' => $actor->getKey(),
                    'from_status' => 'reserved', 'to_status' => 'released', 'event_key' => 'released',
                    'request_key' => $requestKey, 'request_payload_hash' => $requestPayloadHash,
                    'idempotency_key' => $eventKey, 'payload_hash' => $payloadHash,
                    'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor, 'operations.stock.reservations_released', 'operations_sales_order', $orderId, [
                'branch_id' => $order->branch_id === null ? null : (int) $order->branch_id,
                'reservation_count' => $reservations->count(),
            ]);
        });
    }
}
