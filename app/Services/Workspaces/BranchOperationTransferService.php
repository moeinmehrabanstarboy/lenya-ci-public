<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Operations\InventoryTraceabilityService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BranchOperationTransferService
{
    private const STATUSES = [
        'draft',
        'requested',
        'approved',
        'in_transit',
        'received',
        'completed',
        'rejected',
        'cancelled',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly SharedOperationsService $operations,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function pageData(Branch $branch, User $actor, array $filters = []): array
    {
        [$tenant, $workspace, $organization, $currentBranch] = $this->context($branch);
        $workspaceMembership = $this->workspaceMembership($tenant, $workspace, $actor);

        $canViewWorkspace = $workspaceMembership
            && in_array($workspaceMembership->role, ['owner', 'admin', 'manager'], true)
            && $this->permissions->allows($workspaceMembership->role, 'operations.view', (int) $workspace->getKey());
        $canViewBranch = $this->hasBranchRole(
            $tenant,
            $workspace,
            $organization,
            $currentBranch,
            $actor,
            ['organization_manager', 'branch_manager', 'supervisor', 'employee', 'viewer'],
        );

        if (! $canViewWorkspace && ! $canViewBranch) {
            throw new AuthorizationException('به انتقال‌های عملیاتی این شعبه دسترسی ندارید.');
        }

        $canManage = false;
        try {
            $this->assertCanManageBranch($tenant, $workspace, $organization, $currentBranch, $actor);
            $canManage = true;
        } catch (AuthorizationException) {
            $canManage = false;
        }

        $canManageAllBranches = ($workspaceMembership
            && $this->permissions->allows($workspaceMembership->role, 'operations.manage', (int) $workspace->getKey()))
            || $this->isOrganizationManager($tenant, $workspace, $organization, $actor);

        $authorizedTransferBranchIds = $canManageAllBranches
            ? null
            : DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('role', 'branch_manager')
                ->where('status', 'active')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;

        $query = DB::table('branch_operation_transfers as transfer')
            ->join('branches as source', function ($join): void {
                $join->on('source.id', '=', 'transfer.source_branch_id')
                    ->on('source.tenant_id', '=', 'transfer.tenant_id')
                    ->on('source.workspace_id', '=', 'transfer.workspace_id');
            })
            ->join('branches as destination', function ($join): void {
                $join->on('destination.id', '=', 'transfer.destination_branch_id')
                    ->on('destination.tenant_id', '=', 'transfer.tenant_id')
                    ->on('destination.workspace_id', '=', 'transfer.workspace_id');
            })
            ->where('transfer.tenant_id', $tenant->getKey())
            ->where('transfer.workspace_id', $workspace->getKey())
            ->where('transfer.organization_id', $organization->getKey())
            ->when(! $canViewWorkspace && ! $this->isOrganizationManager(
                $tenant,
                $workspace,
                $organization,
                $actor,
            ), function ($builder) use ($currentBranch): void {
                $builder->where(function ($nested) use ($currentBranch): void {
                    $nested->where('transfer.source_branch_id', $currentBranch->getKey())
                        ->orWhere('transfer.destination_branch_id', $currentBranch->getKey());
                });
            })
            ->when($status, fn ($builder) => $builder->where('transfer.status', $status))
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('transfer.reference', 'like', '%'.$search.'%')
                        ->orWhere('transfer.reason', 'like', '%'.$search.'%');
                });
            });

        $transfers = $query
            ->orderByDesc('transfer.created_at')
            ->select([
                'transfer.id',
                'transfer.reference',
                'transfer.status',
                'transfer.reason',
                'transfer.notes',
                'transfer.created_at',
                'transfer.requested_at',
                'transfer.approved_at',
                'transfer.shipped_at',
                'transfer.received_at',
                'transfer.completed_at',
                'transfer.source_branch_id',
                'transfer.destination_branch_id',
                'source.name as source_branch_name',
                'destination.name as destination_branch_name',
            ])
            ->paginate(15)
            ->withQueryString();

        $transferIds = collect($transfers->items())->pluck('id')->map(fn ($id): int => (int) $id);
        $itemsByTransfer = $transferIds->isEmpty()
            ? collect()
            : DB::table('branch_operation_transfer_items as item')
                ->join('operations_products as product', function ($join): void {
                    $join->on('product.id', '=', 'item.product_id')
                        ->on('product.tenant_id', '=', 'item.tenant_id')
                        ->on('product.workspace_id', '=', 'item.workspace_id');
                })
                ->join('operations_warehouses as source_warehouse', function ($join): void {
                    $join->on('source_warehouse.id', '=', 'item.source_warehouse_id')
                        ->on('source_warehouse.tenant_id', '=', 'item.tenant_id')
                        ->on('source_warehouse.workspace_id', '=', 'item.workspace_id');
                })
                ->join('operations_warehouses as destination_warehouse', function ($join): void {
                    $join->on('destination_warehouse.id', '=', 'item.destination_warehouse_id')
                        ->on('destination_warehouse.tenant_id', '=', 'item.tenant_id')
                        ->on('destination_warehouse.workspace_id', '=', 'item.workspace_id');
                })
                ->where('item.tenant_id', $tenant->getKey())
                ->where('item.workspace_id', $workspace->getKey())
                ->whereIn('item.transfer_id', $transferIds)
                ->orderBy('item.id')
                ->get([
                    'item.transfer_id',
                    'item.quantity',
                    'item.traceability_units',
                    'product.name as product_name',
                    'product.sku',
                    'source_warehouse.name as source_warehouse_name',
                    'destination_warehouse.name as destination_warehouse_name',
                ])
                ->groupBy('transfer_id');

        $selectedUnitIds = $itemsByTransfer->flatten(1)->flatMap(
            static function ($item): array {
                if (! is_string($item->traceability_units) || $item->traceability_units === '') {
                    return [];
                }

                $allocations = json_decode(
                    $item->traceability_units,
                    true,
                    512,
                    JSON_THROW_ON_ERROR,
                );

                return collect(is_array($allocations) ? $allocations : [])
                    ->pluck('traceability_unit_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->filter(static fn (int $id): bool => $id > 0)
                    ->all();
            },
        )->unique()->values();
        $selectedUnitsById = $selectedUnitIds->isEmpty()
            ? collect()
            : DB::table('operations_inventory_traceability_units')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $selectedUnitIds)
                ->get(['id', 'kind', 'identifier'])
                ->keyBy('id');

        foreach ($transfers->items() as $transfer) {
            $transfer->items = $itemsByTransfer->get($transfer->id, collect())->map(
                static function ($item) use ($selectedUnitsById): object {
                    $allocations = $item->traceability_units === null
                        ? []
                        : json_decode(
                            (string) $item->traceability_units,
                            true,
                            512,
                            JSON_THROW_ON_ERROR,
                        );
                    $item->traceability = collect(is_array($allocations) ? $allocations : [])
                        ->map(static function (array $allocation) use ($selectedUnitsById): ?array {
                            $unit = $selectedUnitsById->get((int) ($allocation['traceability_unit_id'] ?? 0));
                            if (! $unit) {
                                return null;
                            }

                            return [
                                'kind' => (string) $unit->kind,
                                'identifier' => (string) $unit->identifier,
                                'quantity' => (string) ($allocation['quantity'] ?? '0.0000'),
                            ];
                        })
                        ->filter()
                        ->values()
                        ->all();
                    unset($item->traceability_units);

                    return $item;
                },
            )->values();
        }

        $destinationBranches = collect();
        $sourceWarehouses = collect();
        $destinationWarehouses = collect();
        $products = collect();

        if ($canManage) {
            $destinationBranches = $workspace->branches()
                ->where('tenant_id', $tenant->getKey())
                ->where('organization_id', $organization->getKey())
                ->where('status', 'active')
                ->whereKeyNot($currentBranch->getKey())
                ->when($authorizedTransferBranchIds !== null, fn ($query) => $query->whereIn('id', $authorizedTransferBranchIds))
                ->orderBy('name')
                ->get(['id', 'name']);

            $sourceWarehouses = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $currentBranch->getKey())
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'code', 'name']);

            $destinationWarehouses = DB::table('operations_warehouses')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'operations_warehouses.branch_id')
                        ->on('branches.tenant_id', '=', 'operations_warehouses.tenant_id')
                        ->on('branches.workspace_id', '=', 'operations_warehouses.workspace_id');
                })
                ->where('operations_warehouses.tenant_id', $tenant->getKey())
                ->where('operations_warehouses.workspace_id', $workspace->getKey())
                ->where('operations_warehouses.status', 'active')
                ->where('branches.organization_id', $organization->getKey())
                ->where('branches.status', 'active')
                ->when($authorizedTransferBranchIds !== null, fn ($query) => $query->whereIn('branches.id', $authorizedTransferBranchIds))
                ->orderBy('branches.name')
                ->orderBy('operations_warehouses.name')
                ->get([
                    'operations_warehouses.id',
                    'operations_warehouses.branch_id',
                    'operations_warehouses.code',
                    'operations_warehouses.name',
                    'branches.name as branch_name',
                ]);

            $products = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->where('track_inventory', true)
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'sku', 'name', 'unit']);
        }

        return [
            'branch' => [
                ...$currentBranch->only(['id', 'name', 'code']),
                'workspace_id' => (int) $workspace->getKey(),
            ],
            'transfers' => $transfers,
            'canManage' => $canManage,
            'canCreate' => $canManage && $organization->isActive(),
            'canAdvance' => $organization->isActive(),
            'destinationBranches' => $destinationBranches,
            'sourceWarehouses' => $sourceWarehouses,
            'destinationWarehouses' => $destinationWarehouses,
            'products' => $products,
            'filters' => [
                'search' => $search,
                'status' => $status ?? 'all',
            ],
        ];
    }

    public function createDraft(Branch $sourceBranch, User $actor, array $data): int
    {
        return DB::transaction(function () use ($sourceBranch, $actor, $data): int {
            [$tenant, $workspace, $organization, $source] = $this->context($sourceBranch, true);
            $this->assertCanManageBranch($tenant, $workspace, $organization, $source, $actor);

            if (! $organization->isActive()) {
                throw ValidationException::withMessages([
                    'organization' => 'ایجاد انتقال جدید در سازمان غیرفعال مجاز نیست.',
                ]);
            }

            $destination = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organization->getKey())
                ->where('status', 'active')
                ->whereKey((int) $data['destination_branch_id'])
                ->lockForUpdate()
                ->first();

            if (! $destination || (int) $destination->getKey() === (int) $source->getKey()) {
                throw ValidationException::withMessages([
                    'destination_branch_id' => 'شعبه مقصد باید فعال و متفاوت از مبدأ و متعلق به همین سازمان باشد.',
                ]);
            }

            $this->assertCanManageBranch($tenant, $workspace, $organization, $destination, $actor);

            $items = $this->validateItems(
                $tenant,
                $workspace,
                $source,
                $destination,
                $data['items'] ?? [],
            );

            if ($items === []) {
                throw ValidationException::withMessages([
                    'items' => 'حداقل یک قلم موجودی برای انتقال ثبت کنید.',
                ]);
            }

            $idempotencyKey = trim((string) $data['idempotency_key']);
            $payloadHash = hash('sha256', json_encode([
                'source_branch_id' => (int) $source->getKey(),
                'destination_branch_id' => (int) $destination->getKey(),
                'reason' => trim((string) $data['reason']),
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'items' => $items,
            ], JSON_THROW_ON_ERROR));

            $existing = DB::table('branch_operation_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->created_by !== (int) $actor->getKey()
                    || (int) $existing->source_branch_id !== (int) $source->getKey()
                    || (int) $existing->destination_branch_id !== (int) $destination->getKey()
                    || ! isset($existing->payload_hash)
                    || ! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکرار قبلاً برای درخواست انتقال دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            try {
                $transferId = DB::table('branch_operation_transfers')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'organization_id' => $organization->getKey(),
                    'source_branch_id' => $source->getKey(),
                    'destination_branch_id' => $destination->getKey(),
                    'reference' => 'BT-'.Str::upper(Str::random(12)),
                    'status' => 'draft',
                    'idempotency_key' => $idempotencyKey,
                    'payload_hash' => $payloadHash,
                    'reason' => trim((string) $data['reason']),
                    'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (QueryException $exception) {
                $existing = DB::table('branch_operation_transfers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if (! $existing
                    || (int) $existing->created_by !== (int) $actor->getKey()
                    || (int) $existing->source_branch_id !== (int) $source->getKey()
                    || (int) $existing->destination_branch_id !== (int) $destination->getKey()
                    || ! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw $exception;
                }

                return (int) $existing->id;
            }

            foreach ($items as $item) {
                DB::table('branch_operation_transfer_items')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'transfer_id' => $transferId,
                    'product_id' => $item['product_id'],
                    'source_warehouse_id' => $item['source_warehouse_id'],
                    'destination_warehouse_id' => $item['destination_warehouse_id'],
                    'quantity' => $item['quantity'],
                    'traceability_units' => $item['traceability_units'] === []
                        ? null
                        : json_encode($item['traceability_units'], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->audit($tenant, $workspace, $actor, 'branch.operation_transfer.draft_created', $transferId, [
                'source_branch_id' => (int) $source->getKey(),
                'destination_branch_id' => (int) $destination->getKey(),
                'item_count' => count($items),
            ]);

            return (int) $transferId;
        });
    }

    public function request(Branch $routeBranch, User $actor, int $transferId): void
    {
        $this->transition($routeBranch, $actor, $transferId, 'draft', 'requested', 'source', function ($transfer, $tenant, $workspace, $actor): array {
            return [
                'requested_by' => $actor->getKey(),
                'requested_at' => now(),
            ];
        }, 'branch.operation_transfer.requested');
    }

    public function approve(Branch $routeBranch, User $actor, int $transferId): void
    {
        $this->transition($routeBranch, $actor, $transferId, 'requested', 'approved', 'destination', function ($transfer, $tenant, $workspace, $actor): array {
            return [
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
            ];
        }, 'branch.operation_transfer.approved');
    }

    public function reject(Branch $routeBranch, User $actor, int $transferId, string $reason): void
    {
        $this->transition($routeBranch, $actor, $transferId, 'requested', 'rejected', 'destination', function ($transfer, $tenant, $workspace, $actor) use ($reason): array {
            return [
                'rejected_by' => $actor->getKey(),
                'rejected_at' => now(),
                'rejection_reason' => trim($reason),
            ];
        }, 'branch.operation_transfer.rejected');
    }

    public function ship(Branch $routeBranch, User $actor, int $transferId): void
    {
        DB::transaction(function () use ($routeBranch, $actor, $transferId): void {
            [$tenant, $workspace, $organization, $source, $destination, $transfer] =
                $this->lockedTransfer($routeBranch, $transferId);

            $this->assertRouteBranch($routeBranch, $source, 'source');
            $this->assertCanManageBranch($tenant, $workspace, $organization, $source, $actor);

            if (! $organization->isActive()) {
                throw ValidationException::withMessages([
                    'organization' => 'ارسال انتقال جدید در سازمان غیرفعال مجاز نیست؛ انتقال‌های در حال حمل همچنان قابل دریافت هستند.',
                ]);
            }

            if ($transfer->status === 'in_transit') {
                return;
            }

            if ($transfer->status !== 'approved') {
                throw ValidationException::withMessages([
                    'status' => 'فقط انتقال تأییدشده قابل ارسال است.',
                ]);
            }

            $items = $this->items($tenant, $workspace, $transfer);
            $this->assertWarehouses($tenant, $workspace, $source, $destination, $items);

            $transitWarehouseId = DB::table('operations_warehouses')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => null,
                'code' => 'BT-'.(int) $transfer->id,
                'name' => 'انبار واسط انتقال '.$transfer->reference,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->operations->applyBranchTransferInventory(
                (int) $workspace->getKey(),
                $actor,
                (int) $tenant->getKey(),
                (int) $transfer->id,
                (int) $transitWarehouseId,
                $items,
                [(int) $source->getKey()],
                'ship',
            );

            DB::table('branch_operation_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $transfer->id)
                ->update([
                    'status' => 'in_transit',
                    'transit_warehouse_id' => $transitWarehouseId,
                    'shipped_by' => $actor->getKey(),
                    'shipped_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->audit($tenant, $workspace, $actor, 'branch.operation_transfer.in_transit', (int) $transfer->id, [
                'transit_warehouse_id' => (int) $transitWarehouseId,
                'item_count' => count($items),
            ]);
        });
    }

    public function receive(Branch $routeBranch, User $actor, int $transferId): void
    {
        DB::transaction(function () use ($routeBranch, $actor, $transferId): void {
            [$tenant, $workspace, $organization, $source, $destination, $transfer] =
                $this->lockedTransfer($routeBranch, $transferId);

            $this->assertRouteBranch($routeBranch, $destination, 'destination');
            $this->assertCanManageBranch($tenant, $workspace, $organization, $destination, $actor);

            if (in_array($transfer->status, ['received', 'completed'], true)) {
                return;
            }

            if ($transfer->status !== 'in_transit' || ! $transfer->transit_warehouse_id) {
                throw ValidationException::withMessages([
                    'status' => 'فقط انتقال در حال حمل قابل دریافت است.',
                ]);
            }

            $items = $this->items($tenant, $workspace, $transfer);
            $this->assertWarehouses($tenant, $workspace, $source, $destination, $items, false);

            $this->operations->applyBranchTransferInventory(
                (int) $workspace->getKey(),
                $actor,
                (int) $tenant->getKey(),
                (int) $transfer->id,
                (int) $transfer->transit_warehouse_id,
                $items,
                [(int) $destination->getKey()],
                'receive',
            );

            DB::table('branch_operation_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $transfer->id)
                ->update([
                    'status' => 'received',
                    'received_by' => $actor->getKey(),
                    'received_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->audit($tenant, $workspace, $actor, 'branch.operation_transfer.received', (int) $transfer->id, [
                'item_count' => count($items),
            ]);
        });
    }

    public function complete(Branch $routeBranch, User $actor, int $transferId): void
    {
        DB::transaction(function () use ($routeBranch, $actor, $transferId): void {
            [$tenant, $workspace, $organization, $source, $destination, $transfer] =
                $this->lockedTransfer($routeBranch, $transferId);

            $this->assertRouteBranch($routeBranch, $destination, 'destination');
            $this->assertCanManageBranch($tenant, $workspace, $organization, $destination, $actor);

            if ($transfer->status === 'completed') {
                return;
            }

            if ($transfer->status !== 'received' || ! $transfer->transit_warehouse_id) {
                throw ValidationException::withMessages([
                    'status' => 'فقط انتقال دریافت‌شده قابل تکمیل نهایی است.',
                ]);
            }

            $transitBalanceExists = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $transfer->transit_warehouse_id)
                ->where('quantity', '<>', 0)
                ->exists();

            if ($transitBalanceExists) {
                throw ValidationException::withMessages([
                    'status' => 'تا زمانی که موجودی در انبار واسط باقی مانده باشد، انتقال تکمیل نمی‌شود.',
                ]);
            }

            DB::table('branch_operation_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $transfer->id)
                ->update([
                    'status' => 'completed',
                    'completed_by' => $actor->getKey(),
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $transfer->transit_warehouse_id)
                ->update(['status' => 'inactive', 'updated_at' => now()]);

            $this->audit($tenant, $workspace, $actor, 'branch.operation_transfer.completed', (int) $transfer->id);
        });
    }

    public function cancel(Branch $routeBranch, User $actor, int $transferId, string $reason): void
    {
        DB::transaction(function () use ($routeBranch, $actor, $transferId, $reason): void {
            [$tenant, $workspace, $organization, $source, $destination, $transfer] =
                $this->lockedTransfer($routeBranch, $transferId);

            $this->assertRouteBranch($routeBranch, $source, 'source');
            $this->assertCanManageBranch($tenant, $workspace, $organization, $source, $actor);

            if ($transfer->status === 'cancelled') {
                return;
            }

            if (! in_array($transfer->status, ['draft', 'requested', 'approved'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'پس از ارسال، لغو مستقیم انتقال مجاز نیست؛ برای برگشت موجودی باید انتقال معکوس ثبت شود.',
                ]);
            }

            DB::table('branch_operation_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $transfer->id)
                ->update([
                    'status' => 'cancelled',
                    'cancelled_by' => $actor->getKey(),
                    'cancelled_at' => now(),
                    'cancellation_reason' => trim($reason),
                    'updated_at' => now(),
                ]);

            $this->audit($tenant, $workspace, $actor, 'branch.operation_transfer.cancelled', (int) $transfer->id, [
                'has_reason' => trim($reason) !== '',
            ]);
        });
    }

    private function transition(
        Branch $routeBranch,
        User $actor,
        int $transferId,
        string $expectedStatus,
        string $nextStatus,
        string $responsibleSide,
        callable $extraFields,
        string $event,
    ): void {
        DB::transaction(function () use (
            $routeBranch,
            $actor,
            $transferId,
            $expectedStatus,
            $nextStatus,
            $responsibleSide,
            $extraFields,
            $event,
        ): void {
            [$tenant, $workspace, $organization, $source, $destination, $transfer] =
                $this->lockedTransfer($routeBranch, $transferId);

            $responsibleBranch = $responsibleSide === 'source' ? $source : $destination;
            $this->assertRouteBranch($routeBranch, $responsibleBranch, $responsibleSide);
            $this->assertCanManageBranch($tenant, $workspace, $organization, $responsibleBranch, $actor);

            if ($transfer->status === $nextStatus) {
                return;
            }

            if ($transfer->status !== $expectedStatus) {
                throw ValidationException::withMessages([
                    'status' => 'تغییر وضعیت انتقال با گردش‌کار فعلی سازگار نیست.',
                ]);
            }

            if (in_array($nextStatus, ['requested', 'approved'], true) && ! $organization->isActive()) {
                throw ValidationException::withMessages([
                    'organization' => 'درخواست یا تأیید انتقال جدید در سازمان غیرفعال مجاز نیست.',
                ]);
            }

            if ($nextStatus === 'approved' && (int) $transfer->created_by === (int) $actor->getKey()) {
                throw new AuthorizationException('تأیید درخواست انتقال باید توسط کاربری غیر از ثبت‌کننده درخواست انجام شود.');
            }

            $fields = $extraFields($transfer, $tenant, $workspace, $actor);
            DB::table('branch_operation_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $transfer->id)
                ->update([
                    'status' => $nextStatus,
                    ...$fields,
                    'updated_at' => now(),
                ]);

            $this->audit($tenant, $workspace, $actor, $event, (int) $transfer->id);
        });
    }

    private function lockedTransfer(Branch $routeBranch, int $transferId): array
    {
        $tenant = $this->currentTenant->require();

        $preliminary = DB::table('branch_operation_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('id', $transferId)
            ->first();

        abort_unless($preliminary, 404);

        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($preliminary->workspace_id)
            ->lockForUpdate()
            ->firstOrFail();

        $organization = Organization::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($preliminary->organization_id)
            ->lockForUpdate()
            ->firstOrFail();

        $branchIds = [(int) $preliminary->source_branch_id, (int) $preliminary->destination_branch_id];
        sort($branchIds);

        $branches = [];
        foreach ($branchIds as $branchId) {
            $branches[$branchId] = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organization->getKey())
                ->whereKey($branchId)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $transfer = DB::table('branch_operation_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->where('id', $transferId)
            ->lockForUpdate()
            ->first();

        abort_unless($transfer, 404);

        abort_unless(
            in_array((int) $routeBranch->getKey(), $branchIds, true),
            404,
        );

        $source = $branches[(int) $transfer->source_branch_id] ?? null;
        $destination = $branches[(int) $transfer->destination_branch_id] ?? null;

        abort_unless($source && $destination, 404);

        return [$tenant, $workspace, $organization, $source, $destination, $transfer];
    }

    private function context(Branch $branch, bool $forUpdate = false): array
    {
        $tenant = $this->currentTenant->require();

        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($branch->workspace_id);

        if ($forUpdate) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->firstOrFail();

        $organizationQuery = Organization::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        if ($forUpdate) {
            $organizationQuery->lockForUpdate();
        }

        $organization = $organizationQuery->firstOrFail();

        $branchQuery = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->whereKey($branch->getKey());

        if ($forUpdate) {
            $branchQuery->lockForUpdate();
        }

        $lockedBranch = $branchQuery->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        return [$tenant, $workspace, $organization, $lockedBranch];
    }

    private function assertCanManageBranch(
        Tenant $tenant,
        Workspace $workspace,
        Organization $organization,
        Branch $branch,
        User $actor,
    ): void {
        if (! $branch->isActive()) {
            throw new AuthorizationException('عملیات جدید فقط روی شعبه فعال مجاز است.');
        }

        $membership = $this->workspaceMembership($tenant, $workspace, $actor);

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این Workspace لازم است.');
        }

        if ($this->permissions->allows($membership->role, 'operations.manage', (int) $workspace->getKey())) {
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);

            return;
        }

        $isOrganizationManager = $this->isOrganizationManager($tenant, $workspace, $organization, $actor);
        $isBranchManager = $this->hasBranchRole(
            $tenant,
            $workspace,
            $organization,
            $branch,
            $actor,
            ['branch_manager'],
        );

        if (! $isOrganizationManager && ! $isBranchManager) {
            throw new AuthorizationException('مجوز مدیریت انتقال‌های این شعبه را ندارید.');
        }

        $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
    }

    private function assertCanViewBranch(
        Tenant $tenant,
        Workspace $workspace,
        Organization $organization,
        Branch $branch,
        User $actor,
    ): void {
        $membership = $this->workspaceMembership($tenant, $workspace, $actor);

        if ($membership && $this->permissions->allows($membership->role, 'operations.view', (int) $workspace->getKey())) {
            return;
        }

        if (! $this->hasBranchRole(
            $tenant,
            $workspace,
            $organization,
            $branch,
            $actor,
            ['organization_manager', 'branch_manager', 'supervisor', 'employee', 'viewer'],
        )) {
            throw new AuthorizationException('مجوز مشاهده انتقال‌های این شعبه را ندارید.');
        }
    }

    private function workspaceMembership(Tenant $tenant, Workspace $workspace, User $actor): ?object
    {
        $hasTenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists();

        if (! $hasTenantMembership) {
            return null;
        }

        return DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();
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

    private function hasBranchRole(
        Tenant $tenant,
        Workspace $workspace,
        Organization $organization,
        Branch $branch,
        User $actor,
        array $roles,
    ): bool {
        return DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->whereIn('role', $roles)
            ->exists() || (
                in_array('organization_manager', $roles, true)
                && $this->isOrganizationManager($tenant, $workspace, $organization, $actor)
            );
    }

    private function validateItems(
        Tenant $tenant,
        Workspace $workspace,
        Branch $source,
        Branch $destination,
        array $items,
    ): array {
        if (count($items) > 100) {
            throw ValidationException::withMessages([
                'items' => 'در هر انتقال حداکثر ۱۰۰ قلم قابل ثبت است.',
            ]);
        }

        $validated = [];
        $seenItems = [];

        foreach ($items as $index => $item) {
            $quantity = trim((string) ($item['quantity'] ?? ''));

            if (! preg_match('/^\d+(?:\.\d{1,4})?$/D', $quantity) || Decimal::compare($quantity, '0') <= 0) {
                throw ValidationException::withMessages([
                    'items.'.$index.'.quantity' => 'مقدار انتقال باید عددی و بزرگ‌تر از صفر باشد.',
                ]);
            }

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $item['product_id'])
                ->where('status', 'active')
                ->where('track_inventory', true)
                ->lockForUpdate()
                ->first();

            $sourceWarehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $item['source_warehouse_id'])
                ->where('branch_id', $source->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            $destinationWarehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $item['destination_warehouse_id'])
                ->where('branch_id', $destination->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $product || ! $sourceWarehouse || ! $destinationWarehouse) {
                throw ValidationException::withMessages([
                    'items.'.$index => 'کالا یا انبار انتخاب‌شده به شعبه صحیح تعلق ندارد یا فعال نیست.',
                ]);
            }

            $identity = (int) $product->id.':'.(int) $sourceWarehouse->id.':'.(int) $destinationWarehouse->id;

            if (isset($seenItems[$identity])) {
                throw ValidationException::withMessages([
                    'items.'.$index => 'یک ترکیب یکسان کالا و انبار را فقط یک بار در هر انتقال ثبت کنید.',
                ]);
            }

            $seenItems[$identity] = true;

            $traceabilityScans = $item['traceability'] ?? [];
            if (! is_array($traceabilityScans)) {
                throw ValidationException::withMessages([
                    'items.'.$index.'.traceability' => 'ساختار داده‌های ردیابی انتقال معتبر نیست.',
                ]);
            }

            $traceabilityUnits = $traceabilityScans === []
                ? []
                : app(InventoryTraceabilityService::class)->resolveBranchTransferAllocations(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $product->id,
                    (int) $sourceWarehouse->id,
                    $quantity,
                    $traceabilityScans,
                );

            $validated[] = [
                'product_id' => (int) $product->id,
                'source_warehouse_id' => (int) $sourceWarehouse->id,
                'destination_warehouse_id' => (int) $destinationWarehouse->id,
                'quantity' => $quantity,
                'traceability_units' => $traceabilityUnits,
            ];
        }

        return $validated;
    }

    private function items(Tenant $tenant, Workspace $workspace, object $transfer): array
    {
        return DB::table('branch_operation_transfer_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('transfer_id', $transfer->id)
            ->orderBy('id')
            ->get([
                'id',
                'product_id',
                'source_warehouse_id',
                'destination_warehouse_id',
                'quantity',
                'traceability_units',
            ])
            ->map(static fn ($item): array => [
                'id' => (int) $item->id,
                'product_id' => (int) $item->product_id,
                'source_warehouse_id' => (int) $item->source_warehouse_id,
                'destination_warehouse_id' => (int) $item->destination_warehouse_id,
                'quantity' => (string) $item->quantity,
                'traceability_units' => $item->traceability_units === null
                    ? []
                    : json_decode((string) $item->traceability_units, true, 512, JSON_THROW_ON_ERROR),
            ])
            ->all();
    }

    private function assertWarehouses(
        Tenant $tenant,
        Workspace $workspace,
        Branch $source,
        Branch $destination,
        array $items,
        bool $requireSourceActive = true,
    ): void {
        foreach ($items as $index => $item) {
            $sourceQuery = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $item['source_warehouse_id'])
                ->where('branch_id', $source->getKey());

            if ($requireSourceActive) {
                $sourceQuery->where('status', 'active');
            }

            $sourceMatches = $sourceQuery->exists();

            $destinationMatches = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $item['destination_warehouse_id'])
                ->where('branch_id', $destination->getKey())
                ->where('status', 'active')
                ->exists();

            if (! $sourceMatches || ! $destinationMatches) {
                throw ValidationException::withMessages([
                    'items.'.$index => 'انبار مبدأ یا مقصد دیگر به شعبه تعیین‌شده تعلق ندارد یا فعال نیست.',
                ]);
            }
        }
    }

    private function assertRouteBranch(Branch $routeBranch, Branch $responsibleBranch, string $side): void
    {
        if ((int) $routeBranch->getKey() !== (int) $responsibleBranch->getKey()) {
            throw new AuthorizationException(
                $side === 'source'
                    ? 'این عملیات باید از صفحه شعبه مبدأ انجام شود.'
                    : 'این عملیات باید از صفحه شعبه مقصد انجام شود.',
            );
        }
    }

    private function audit(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        string $event,
        int $transferId,
        array $metadata = [],
    ): void {
        $this->auditEvents->execute(
            $tenant,
            $workspace,
            $actor,
            $event,
            $transferId,
            $metadata,
        );
    }
}
